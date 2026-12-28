<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * Google Business Profile reviews (build 20261220d, migration 014): the
 * owner connects their own profile, and Google shares that shop's reviews
 * with us because they said it could.
 *
 * This is the counterpart to ReviewAlertService's Places polling, and the
 * distinction is worth keeping straight because the dashboard copy depends
 * on it. Places tells anyone the public rating and count. The Business
 * Profile APIs tell a connected owner what their customers actually wrote,
 * and let them reply. Nothing here works without that OAuth consent, there's
 * no scraping fallback when it's missing, and when the platform hasn't been
 * given Google credentials at all, isConfigured() says so plainly instead of
 * the UI inventing a connection flow that dead-ends.
 *
 * Three rules shape most of the code below.
 *
 *   - Tokens are secrets. They live in the database only as AES-256-GCM
 *     ciphertext (CryptoService), they never appear in a return value a view
 *     could print — connection() strips them — and errors are reduced to
 *     Google's status word before they're stored, because Google's messages
 *     can echo request details back at us.
 *   - Review content is temporary. Google's policies cap stored Business
 *     Profile content at 30 days, so content_fetched_at is a clock rather
 *     than a nicety: every sync refreshes it for the reviews Google returned
 *     again, purgeExpiredContent() erases the words once 30 days pass
 *     without a refresh, and stars, dates and reply_state stay behind as the
 *     shop's own history. Alerts carry stars and ids only, for the same
 *     reason and because a customer's comment doesn't belong on a lock screen.
 *   - The first sync is a baseline. A shop that connects with 128 reviews
 *     already there shouldn't get 128 alerts about reviews they've probably
 *     read, and burying them would also bury the one that arrives tomorrow.
 *
 * Transport is injectable everywhere a network call happens, following
 * ReviewSnapshotService, with one deliberate extension: Places only ever
 * needed a GET, while OAuth, replies and notification settings need methods
 * and bodies. So the signature here is
 *
 *     fn(string $method, string $url, array $headers, ?string $body):
 *         [int $httpStatus, string $body]
 *
 * with headers as name => value. Tests stub that callable; production uses
 * cURL when it's there and a stream context when it isn't. Nothing about a
 * request is logged on any path.
 *
 * Reads fail soft before migration 014 (no connection, no reviews), matching
 * the rest of the review code. Writes the owner just asked for don't pretend:
 * a reply Google refused comes back refused, with the reason.
 */
class GoogleBusinessService
{
    public const FEATURE = 'review_monitoring';

    /** Six hours between scheduled syncs of one listing, plus a fixed jitter. */
    public const SYNC_SECONDS = 21600;
    /** Google's own cap on a reply, in bytes rather than characters. */
    public const REPLY_MAX_BYTES = 4096;
    /** How long review words may sit here without Google returning them again. */
    public const CONTENT_RETENTION_DAYS = 30;
    /** Pages of reviews one sync will walk (50 a page, newest first). */
    public const MAX_REVIEW_PAGES = 10;
    public const REVIEWS_PER_PAGE = 50;

    public const SCOPE = 'https://www.googleapis.com/auth/business.manage openid email';

    private const AUTH_URL = 'https://accounts.google.com/o/oauth2/v2/auth';
    private const TOKEN_URL = 'https://oauth2.googleapis.com/token';
    private const REVOKE_URL = 'https://oauth2.googleapis.com/revoke';
    private const ACCOUNTS_URL = 'https://mybusinessaccountmanagement.googleapis.com/v1/accounts';
    private const INFORMATION_URL = 'https://mybusinessbusinessinformation.googleapis.com/v1/';
    private const NOTIFICATIONS_URL = 'https://mybusinessnotifications.googleapis.com/v1/';
    /** Reviews and replies still live on v4; Google hasn't moved them. */
    private const V4_URL = 'https://mybusiness.googleapis.com/v4/';

    private const MAX_BACKOFF_SECONDS = 86400;
    /** Refresh a little early, so a token doesn't expire mid-sync. */
    private const TOKEN_SKEW_SECONDS = 60;
    private const STARS = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];

    // ---------- Configuration ----------

    /**
     * Whether this platform can offer the connection at all. The enabled flag
     * is separate from the credentials on purpose: Google approves Business
     * Profile API access by application, and an operator may well have an
     * OAuth client weeks before the approval lands. Until they flip the flag,
     * the dashboard should describe monitoring as not available yet rather
     * than sending owners into a consent screen that ends in a 403.
     */
    public static function isConfigured(): bool
    {
        return Env::bool('GOOGLE_GBP_ENABLED')
            && self::clientId() !== '' && self::clientSecret() !== '';
    }

    /**
     * The pieces behind isConfigured(), for an admin or setup screen that
     * needs to say which one is missing. Booleans only — never the values.
     */
    public static function configuration(): array
    {
        return [
            'configured' => self::isConfigured(),
            'enabled' => Env::bool('GOOGLE_GBP_ENABLED'),
            'client_id_set' => self::clientId() !== '',
            'client_secret_set' => self::clientSecret() !== '',
            'encryption_key_set' => CryptoService::keyConfigured(),
            'pubsub_topic_set' => trim((string)Env::get('GOOGLE_PUBSUB_TOPIC', '')) !== '',
            'pubsub_token_set' => trim((string)Env::get('GOOGLE_PUBSUB_TOKEN', '')) !== '',
            'redirect_uri' => self::redirectUri(),
        ];
    }

    /** Exactly what has to be registered on the OAuth client, character for character. */
    public static function redirectUri(): string
    {
        return app_url('oauth/google/callback');
    }

    private static function clientId(): string
    {
        return trim((string)(Env::get('GOOGLE_GBP_CLIENT_ID') ?: Env::get('GOOGLE_CLIENT_ID', '')));
    }

    private static function clientSecret(): string
    {
        return trim((string)(Env::get('GOOGLE_GBP_CLIENT_SECRET') ?: Env::get('GOOGLE_CLIENT_SECRET', '')));
    }

    // ---------- OAuth ----------

    /** A fresh PKCE pair. The verifier belongs in the session, never in a URL. */
    public static function pkcePair(): array
    {
        $verifier = rtrim(strtr(base64_encode(random_bytes(48)), '+/', '-_'), '=');
        return ['verifier' => $verifier, 'challenge' => self::codeChallenge($verifier)];
    }

    public static function codeChallenge(string $verifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $verifier, true)), '+/', '-_'), '=');
    }

    /**
     * Where the owner goes to say yes.
     *
     * prompt=consent looks unfriendly and is the point: without it, Google
     * only returns a refresh token the very first time someone consents, so an
     * owner who reconnects after a disconnect would get an access token that
     * dies in an hour and a dashboard that quietly stops syncing. Asking again
     * costs one extra click and buys a connection that lasts.
     *
     * The caller owns $state and the PKCE verifier, and has to check the state
     * that comes back against the session before exchanging anything.
     */
    public static function authUrl(string $state, string $codeChallenge): string
    {
        return self::AUTH_URL . '?' . http_build_query([
            'client_id' => self::clientId(),
            'redirect_uri' => self::redirectUri(),
            'response_type' => 'code',
            'scope' => self::SCOPE,
            'access_type' => 'offline',
            'prompt' => 'consent',
            'state' => $state,
            'code_challenge' => $codeChallenge,
            'code_challenge_method' => 'S256',
        ], '', '&', PHP_QUERY_RFC3986);
    }

    /**
     * Trade the callback's code for tokens.
     *
     * The Google account's email comes from the id_token in the same response.
     * We don't verify its signature, and that's sound here rather than lazy:
     * the token arrived directly from Google's token endpoint over TLS in
     * answer to our own authenticated request, which is exactly the case
     * Google's OpenID guidance exempts. It's used for display only — nothing
     * is authorized on the strength of it.
     *
     * @return array{ok: bool, ...} tokens on success, status + error on refusal
     */
    public static function exchangeCode(string $code, string $verifier, ?callable $t = null): array
    {
        if (!self::isConfigured()) {
            return ['ok' => false, 'status' => 'NOT_CONFIGURED',
                    'error' => 'Google Business Profile isn\'t configured on this platform yet.'];
        }
        if (trim($code) === '' || trim($verifier) === '') {
            return ['ok' => false, 'status' => 'INVALID_REQUEST',
                    'error' => 'That Google sign-in didn\'t finish. Please try connecting again.'];
        }
        $response = self::request('POST', self::TOKEN_URL,
            ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'],
            http_build_query([
                'code' => $code,
                'client_id' => self::clientId(),
                'client_secret' => self::clientSecret(),
                'redirect_uri' => self::redirectUri(),
                'grant_type' => 'authorization_code',
                'code_verifier' => $verifier,
            ], '', '&', PHP_QUERY_RFC3986), $t);
        if ($response['network_error']) {
            return ['ok' => false, 'status' => 'NETWORK_ERROR',
                    'error' => 'Google couldn\'t be reached just now. Please try connecting again in a moment.'];
        }
        $json = $response['json'];
        if ($response['http_status'] < 200 || $response['http_status'] >= 300
            || empty($json['access_token'])) {
            $word = self::statusWord($json, $response['http_status']);
            return ['ok' => false, 'status' => $word, 'http_status' => $response['http_status'],
                    'error' => 'Google wouldn\'t complete the connection (' . $word . '). '
                        . 'Please try again, and make sure you pick the account that manages the listing.'];
        }
        return [
            'ok' => true,
            'access_token' => (string)$json['access_token'],
            'refresh_token' => isset($json['refresh_token']) ? (string)$json['refresh_token'] : null,
            'expires_in' => isset($json['expires_in']) ? (int)$json['expires_in'] : 3600,
            'scope' => isset($json['scope']) ? (string)$json['scope'] : self::SCOPE,
            'token_type' => (string)($json['token_type'] ?? 'Bearer'),
            'google_email' => self::emailFromIdToken($json['id_token'] ?? null),
        ];
    }

    /**
     * Save a connection, encrypted.
     *
     * Two refusals are deliberate. Without a trustworthy APP_KEY there's
     * nowhere safe to put a refresh token, so we don't store one. And without
     * a refresh token — new or already on file — the connection would work for
     * an hour and then stop, which is worse than telling the owner now that
     * Google didn't give us lasting access. prompt=consent means that second
     * case should be rare.
     */
    public static function storeConnection(int $bid, array $tokens, ?int $userId): bool
    {
        $access = trim((string)($tokens['access_token'] ?? ''));
        if ($bid <= 0 || $access === '' || !CryptoService::keyConfigured()) return false;
        $accessEnc = CryptoService::encrypt($access);
        if ($accessEnc === null) return false;
        try {
            $existing = DB::one(
                'SELECT refresh_token_enc, google_email FROM gbp_connections WHERE business_id=?', [$bid]);
            $refresh = trim((string)($tokens['refresh_token'] ?? ''));
            $refreshEnc = $refresh !== '' ? CryptoService::encrypt($refresh)
                : ($existing['refresh_token_enc'] ?? null);
            if (!$refreshEnc) return false;
            $now = time();
            $expires = !empty($tokens['expires_at']) ? (string)$tokens['expires_at']
                : self::dt($now + max(60, (int)($tokens['expires_in'] ?? 3600)));
            $fields = [
                'business_id' => $bid,
                'access_token_enc' => $accessEnc,
                'refresh_token_enc' => $refreshEnc,
                'token_expires_at' => $expires,
                'scopes' => self::clip((string)($tokens['scope'] ?? $tokens['scopes'] ?? self::SCOPE), 500),
                'google_email' => self::nullableClip(
                    $tokens['google_email'] ?? ($existing['google_email'] ?? null), 190),
                'status' => 'connected',
                'connected_by' => $userId,
                'connected_at' => self::dt($now),
                'last_error' => null,
            ];
            self::upsert('gbp_connections', $fields, ['business_id']);
        } catch (\Throwable $e) {
            return false; // pre-migration 014, or the row wouldn't land; either way, no fake success
        }
        AuditService::log('gbp.connected', $bid, 'business', $bid, [], $userId);
        return true;
    }

    /**
     * The connection as the dashboard may see it. The token columns aren't
     * selected at all, which is stronger than unsetting them afterwards: a
     * future edit can't accidentally start passing them to a view.
     */
    public static function connection(int $bid): ?array
    {
        try {
            $row = DB::one(
                'SELECT id, business_id, token_expires_at, scopes, google_email, status,
                        connected_by, connected_at, last_error, created_at, updated_at
                   FROM gbp_connections WHERE business_id=?', [$bid]);
        } catch (\Throwable $e) {
            return null;
        }
        if (!$row) return null;
        $row['id'] = (int)$row['id'];
        $row['business_id'] = (int)$row['business_id'];
        $row['connected_by'] = $row['connected_by'] !== null ? (int)$row['connected_by'] : null;
        $row['connected'] = $row['status'] === 'connected';
        $row['needs_reconnect'] = $row['status'] !== 'connected';
        return $row;
    }

    /**
     * A usable access token, refreshed when it's expired or about to be.
     *
     * Google answering invalid_grant means the consent is gone — the owner
     * removed our access, or the refresh token aged out — so the connection
     * is marked revoked and the dashboard can ask for a reconnect. Anything
     * else (a 500, a network blip) only stamps last_error, because treating a
     * bad minute at Google as a revoked connection would send owners
     * reconnecting for nothing.
     */
    public static function accessToken(int $bid, ?callable $t = null, ?int $now = null): ?string
    {
        $now = $now ?? time();
        try {
            $row = DB::one('SELECT * FROM gbp_connections WHERE business_id=?', [$bid]);
        } catch (\Throwable $e) {
            return null;
        }
        if (!$row || $row['status'] === 'revoked') return null;
        $access = CryptoService::decrypt($row['access_token_enc'] ?? null);
        $expires = !empty($row['token_expires_at']) ? strtotime((string)$row['token_expires_at']) : false;
        if ($access !== null && $access !== '' && $expires !== false
            && $expires > $now + self::TOKEN_SKEW_SECONDS) {
            return $access;
        }
        $refresh = CryptoService::decrypt($row['refresh_token_enc'] ?? null);
        if ($refresh === null || $refresh === '' || self::clientId() === '' || self::clientSecret() === '') {
            self::stampConnection($bid, ['last_error' => 'NO_REFRESH_TOKEN']);
            return ($access !== null && $expires !== false && $expires > $now) ? $access : null;
        }
        $response = self::request('POST', self::TOKEN_URL,
            ['Content-Type' => 'application/x-www-form-urlencoded', 'Accept' => 'application/json'],
            http_build_query([
                'client_id' => self::clientId(),
                'client_secret' => self::clientSecret(),
                'refresh_token' => $refresh,
                'grant_type' => 'refresh_token',
            ], '', '&', PHP_QUERY_RFC3986), $t);
        $json = $response['json'];
        if (!$response['network_error'] && $response['http_status'] >= 200
            && $response['http_status'] < 300 && !empty($json['access_token'])) {
            $fresh = (string)$json['access_token'];
            $fields = [
                'access_token_enc' => CryptoService::encrypt($fresh),
                'token_expires_at' => self::dt($now + max(60, (int)($json['expires_in'] ?? 3600))),
                'status' => 'connected',
                'last_error' => null,
            ];
            if (!empty($json['scope'])) $fields['scopes'] = self::clip((string)$json['scope'], 500);
            // Google occasionally rotates the refresh token; keeping the old
            // one would strand the connection at the next refresh.
            if (!empty($json['refresh_token'])) {
                $fields['refresh_token_enc'] = CryptoService::encrypt((string)$json['refresh_token']);
            }
            self::stampConnection($bid, array_filter($fields, fn($v) => $v !== null)
                + ['last_error' => null]);
            return $fresh;
        }
        $word = $response['network_error'] ? 'NETWORK_ERROR'
            : self::statusWord($json, $response['http_status']);
        $fields = ['last_error' => self::clip($word, 60)];
        if ($word === 'invalid_grant') $fields['status'] = 'revoked';
        self::stampConnection($bid, $fields);
        // A token with thirty seconds left is still a token. Using it beats
        // failing a sync because the refresh happened to hit a blip.
        return ($access !== null && $access !== '' && $expires !== false && $expires > $now)
            ? $access : null;
    }

    private static function stampConnection(int $bid, array $fields): void
    {
        if (!$fields) return;
        try {
            DB::update('gbp_connections', $fields, 'business_id=?', [$bid]);
        } catch (\Throwable $e) { /* bookkeeping shouldn't mask the real answer */ }
    }

    // ---------- Discovery and mapping ----------

    /**
     * Ask Google which accounts and listings this connection manages, and
     * bring gbp_locations up to date.
     *
     * Rediscovery refreshes what Google owns — title, address, Place ID, the
     * account a listing sits under — and leaves what the owner owns exactly
     * alone. Overwriting a mapping or switching sync back on because someone
     * pressed "refresh listings" would be the kind of surprise that makes
     * people distrust the button. Listings Google no longer returns aren't
     * deleted either: losing access to a listing shouldn't silently erase its
     * synced reviews, and the owner can turn sync off.
     *
     * New listings arrive with syncing off. Connecting an account that
     * happens to manage a dozen listings — an agency login, a former
     * employer's shop — shouldn't start fetching all of them, so the owner
     * switches on the ones that are theirs and nothing syncs until they do.
     *
     * A listing whose Place ID matches exactly one of the shop's locations is
     * mapped to it, since the owner already told us that ID belongs to that
     * branch. Anything ambiguous stays unmapped for them to decide.
     *
     * @return array{ok: bool, locations: array, discovered: int, accounts: int, ...}
     */
    public static function discoverLocations(int $bid, ?callable $t = null): array
    {
        $out = ['ok' => false, 'locations' => [], 'discovered' => 0, 'accounts' => 0,
                'failed_accounts' => 0, 'notifications' => null];
        if (!self::isConfigured()) {
            return $out + ['status' => 'NOT_CONFIGURED',
                'error' => 'Google Business Profile isn\'t configured on this platform yet.'];
        }
        $token = self::accessToken($bid, $t);
        if ($token === null) {
            return $out + ['status' => 'NOT_CONNECTED',
                'error' => 'This shop doesn\'t have a working Google connection. Please connect Google again.'];
        }
        $accounts = [];
        $pageToken = null;
        for ($page = 0; $page < 10; $page++) {
            $url = self::ACCOUNTS_URL . '?pageSize=100'
                . ($pageToken ? '&pageToken=' . rawurlencode($pageToken) : '');
            $response = self::googleGet($url, $token, $t);
            if (!$response['ok']) {
                self::stampConnection($bid, ['last_error' => self::clip($response['status'], 60)]);
                return $out + ['status' => $response['status'], 'error' => $response['error']];
            }
            foreach ($response['json']['accounts'] ?? [] as $account) {
                $name = trim((string)($account['name'] ?? ''));
                if (preg_match('#\Aaccounts/[^/]+\z#', $name)) $accounts[] = $name;
            }
            $pageToken = $response['json']['nextPageToken'] ?? null;
            if (!$pageToken) break;
        }
        $out['accounts'] = count($accounts);
        if (!$accounts) {
            return $out + ['ok' => true, 'status' => 'NO_ACCOUNTS',
                'note' => 'Google says this account doesn\'t manage any Business Profiles yet.'];
        }

        $lastFailure = null;
        foreach ($accounts as $account) {
            $pageToken = null;
            $accountOk = false;
            for ($page = 0; $page < 10; $page++) {
                $url = self::INFORMATION_URL . $account . '/locations?'
                    . http_build_query([
                        'readMask' => 'name,title,storefrontAddress,metadata',
                        'pageSize' => 100,
                    ] + ($pageToken ? ['pageToken' => $pageToken] : []), '', '&', PHP_QUERY_RFC3986);
                $response = self::googleGet($url, $token, $t);
                if (!$response['ok']) {
                    $lastFailure = $response;
                    break;
                }
                $accountOk = true;
                foreach ($response['json']['locations'] ?? [] as $listing) {
                    if (self::storeDiscoveredLocation($bid, $account, $listing)) $out['discovered']++;
                }
                $pageToken = $response['json']['nextPageToken'] ?? null;
                if (!$pageToken) break;
            }
            if (!$accountOk) $out['failed_accounts']++;
        }
        if ($out['failed_accounts'] === count($accounts) && $lastFailure) {
            self::stampConnection($bid, ['last_error' => self::clip($lastFailure['status'], 60)]);
            return $out + ['status' => $lastFailure['status'], 'error' => $lastFailure['error'],
                           'locations' => self::locations($bid)];
        }
        self::stampConnection($bid, ['last_error' => null]);
        $out['ok'] = true;
        $out['locations'] = self::locations($bid);
        // Best effort, and only when the operator set a topic up. A shop whose
        // notifications wouldn't register still syncs on the schedule, so this
        // never turns a good discovery into a failure.
        if (trim((string)Env::get('GOOGLE_PUBSUB_TOPIC', '')) !== '') {
            $out['notifications'] = self::registerNotifications($bid, $t);
        }
        return $out;
    }

    private static function storeDiscoveredLocation(int $bid, string $account, array $listing): bool
    {
        $name = trim((string)($listing['name'] ?? ''));
        if (!preg_match('#\Alocations/[^/]+\z#', $name)) return false;
        $placeId = ReviewSnapshotService::validPlaceId($listing['metadata']['placeId'] ?? null);
        $googleFields = [
            'google_account_name' => $account,
            'title' => self::nullableClip($listing['title'] ?? null, 255),
            'address' => self::nullableClip(self::formatAddress($listing['storefrontAddress'] ?? []), 500),
            'place_id' => $placeId,
        ];
        try {
            $existing = DB::one(
                'SELECT id, location_id FROM gbp_locations WHERE business_id=? AND google_location_name=?',
                [$bid, $name]);
            if ($existing) {
                if (empty($existing['location_id']) && $placeId) {
                    $match = self::locationByPlaceId($bid, $placeId);
                    if ($match) $googleFields['location_id'] = $match;
                }
                DB::update('gbp_locations', $googleFields, 'id=? AND business_id=?',
                    [(int)$existing['id'], $bid]);
                return true;
            }
            DB::insert('gbp_locations', $googleFields + [
                'business_id' => $bid,
                'google_location_name' => $name,
                'location_id' => $placeId ? self::locationByPlaceId($bid, $placeId) : null,
                'sync_enabled' => 0,
            ]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /** The one branch that already carries this Place ID, or null if it isn't clear. */
    private static function locationByPlaceId(int $bid, string $placeId): ?int
    {
        try {
            $rows = DB::all(
                'SELECT id FROM locations WHERE business_id=? AND google_place_id=? AND is_active=1',
                [$bid, $placeId]);
        } catch (\Throwable $e) {
            return null;
        }
        return count($rows) === 1 ? (int)$rows[0]['id'] : null;
    }

    private static function formatAddress($address): ?string
    {
        if (!is_array($address) || !$address) return null;
        $parts = [];
        foreach ($address['addressLines'] ?? [] as $line) {
            if (trim((string)$line) !== '') $parts[] = trim((string)$line);
        }
        $cityState = trim(trim((string)($address['locality'] ?? ''))
            . (trim((string)($address['administrativeArea'] ?? '')) !== ''
                ? ' ' . trim((string)$address['administrativeArea']) : '')
            . (trim((string)($address['postalCode'] ?? '')) !== ''
                ? ' ' . trim((string)$address['postalCode']) : ''));
        if ($cityState !== '') $parts[] = $cityState;
        if (trim((string)($address['regionCode'] ?? '')) !== '') $parts[] = trim((string)$address['regionCode']);
        return $parts ? implode(', ', $parts) : null;
    }

    /** Every listing this shop has connected, with its mapping and counts. */
    public static function locations(int $bid): array
    {
        try {
            $rows = DB::all(
                "SELECT g.*, l.name AS location_name,
                        (SELECT COUNT(*) FROM google_reviews r WHERE r.gbp_location_id=g.id) AS review_count,
                        (SELECT COUNT(*) FROM google_reviews r
                          WHERE r.gbp_location_id=g.id AND r.reply_state IS NULL) AS needs_response_count
                   FROM gbp_locations g
                   LEFT JOIN locations l ON l.id=g.location_id AND l.business_id=g.business_id
                  WHERE g.business_id=?
                  ORDER BY g.title, g.id", [$bid]);
        } catch (\Throwable $e) {
            return [];
        }
        return array_map(fn(array $row) => self::normalizeListing($row), $rows);
    }

    /**
     * Point a listing at one of the shop's branches (or at none) and say
     * whether it should sync. Reviews already synced follow the mapping,
     * because "these reviews belong to the Charlotte shop" is a statement
     * about the listing, not just about whatever arrives next.
     */
    public static function mapLocation(int $bid, int $gbpLocationId, ?int $locationId, bool $sync): bool
    {
        try {
            $listing = DB::one('SELECT id FROM gbp_locations WHERE id=? AND business_id=?',
                [$gbpLocationId, $bid]);
            if (!$listing) return false;
            if ($locationId !== null && !DB::one(
                'SELECT id FROM locations WHERE id=? AND business_id=?', [$locationId, $bid])) {
                return false; // another shop's branch, or one that no longer exists
            }
            DB::update('gbp_locations',
                ['location_id' => $locationId, 'sync_enabled' => $sync ? 1 : 0]
                    + ($sync ? [] : ['next_sync_at' => null]),
                'id=? AND business_id=?', [$gbpLocationId, $bid]);
            DB::query('UPDATE google_reviews SET location_id=? WHERE gbp_location_id=? AND business_id=?',
                [$locationId, $gbpLocationId, $bid]);
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Point each connected Google account's notifications at our Pub/Sub topic.
     *
     * Worth knowing before enabling it: a Google account has exactly one
     * notification setting, so registering ours replaces whatever was there.
     * If an owner also uses another review tool on the same account, one of us
     * stops getting instant notifications — scheduled syncs keep working
     * either way, which is why this is an operator opt-in through
     * GOOGLE_PUBSUB_TOPIC rather than something we do quietly.
     */
    public static function registerNotifications(int $bid, ?callable $t = null): array
    {
        $topic = trim((string)Env::get('GOOGLE_PUBSUB_TOPIC', ''));
        $out = ['ok' => false, 'registered' => 0, 'failed' => 0, 'accounts' => 0];
        if ($topic === '') {
            return $out + ['status' => 'NOT_CONFIGURED',
                'note' => 'GOOGLE_PUBSUB_TOPIC is not set; reviews sync on the schedule instead.'];
        }
        $token = self::accessToken($bid, $t);
        if ($token === null) return $out + ['status' => 'NOT_CONNECTED'];
        try {
            $accounts = array_column(DB::all(
                'SELECT DISTINCT google_account_name FROM gbp_locations WHERE business_id=?', [$bid]),
                'google_account_name');
        } catch (\Throwable $e) {
            return $out + ['status' => 'NOT_AVAILABLE'];
        }
        $out['accounts'] = count($accounts);
        foreach ($accounts as $account) {
            $response = self::request('PATCH',
                self::NOTIFICATIONS_URL . $account
                    . '/notificationSetting?updateMask=pubsubTopic,notificationTypes',
                ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json',
                 'Accept' => 'application/json'],
                json_encode([
                    'name' => $account . '/notificationSetting',
                    'pubsubTopic' => $topic,
                    'notificationTypes' => ['NEW_REVIEW', 'UPDATED_REVIEW'],
                ]), $t);
            if (!$response['network_error'] && $response['http_status'] >= 200
                && $response['http_status'] < 300) {
                $out['registered']++;
            } else {
                $out['failed']++;
                $out['status'] = $response['network_error'] ? 'NETWORK_ERROR'
                    : self::statusWord($response['json'], $response['http_status']);
            }
        }
        $out['ok'] = $out['failed'] === 0 && $out['accounts'] > 0;
        return $out;
    }

    /**
     * Disconnect Google and delete what it gave us.
     *
     * The order matters a little: we try to clear the notification setting and
     * revoke the token while we still hold it, then delete the reviews,
     * listings and connection whether Google answered or not. An owner who
     * pressed disconnect shouldn't be told their reviews are still here
     * because a revoke call timed out.
     *
     * The alert inbox stays. Those rows hold stars and ids, never words, and
     * they're the shop's own record of what they were told and what they
     * handled — deleting them would also let a reconnect re-announce reviews
     * the owner already dealt with. AI voice settings and usage stay too,
     * since neither came from Google.
     */
    public static function disconnect(int $bid, ?callable $t = null): bool
    {
        try {
            $row = DB::one('SELECT * FROM gbp_connections WHERE business_id=?', [$bid]);
            $hasListings = (int)DB::scalar(
                'SELECT COUNT(*) FROM gbp_locations WHERE business_id=?', [$bid]) > 0;
        } catch (\Throwable $e) {
            return false;
        }
        if (!$row && !$hasListings) return false;
        if ($row) {
            // Best effort, both of them. Failures here don't stop the deletion.
            $token = CryptoService::decrypt($row['access_token_enc'] ?? null);
            if ($token && trim((string)Env::get('GOOGLE_PUBSUB_TOPIC', '')) !== '') {
                try {
                    foreach (array_column(DB::all(
                        'SELECT DISTINCT google_account_name FROM gbp_locations WHERE business_id=?', [$bid]),
                        'google_account_name') as $account) {
                        self::request('PATCH',
                            self::NOTIFICATIONS_URL . $account
                                . '/notificationSetting?updateMask=pubsubTopic,notificationTypes',
                            ['Authorization' => 'Bearer ' . $token,
                             'Content-Type' => 'application/json', 'Accept' => 'application/json'],
                            json_encode(['name' => $account . '/notificationSetting',
                                         'pubsubTopic' => '', 'notificationTypes' => []]), $t);
                    }
                } catch (\Throwable $e) { /* the local deletion is the promise */ }
            }
            $revoke = CryptoService::decrypt($row['refresh_token_enc'] ?? null) ?: $token;
            if ($revoke) {
                self::request('POST', self::REVOKE_URL,
                    ['Content-Type' => 'application/x-www-form-urlencoded'],
                    http_build_query(['token' => $revoke], '', '&', PHP_QUERY_RFC3986), $t);
            }
        }
        try {
            DB::transaction(function () use ($bid) {
                DB::query('DELETE FROM google_reviews WHERE business_id=?', [$bid]);
                DB::query('DELETE FROM gbp_locations WHERE business_id=?', [$bid]);
                DB::query('DELETE FROM gbp_connections WHERE business_id=?', [$bid]);
            });
        } catch (\Throwable $e) {
            return false;
        }
        AuditService::log('gbp.disconnected', $bid, 'business', $bid, []);
        return true;
    }

    // ---------- Syncing reviews ----------

    /**
     * One Google review as our columns want it (pure, so the mapping is
     * testable without a database). Returns null for a review with no id we
     * could dedupe or reply to, since storing that would create a row nothing
     * can ever update.
     */
    public static function mapReview(array $review): ?array
    {
        $external = trim((string)($review['reviewId'] ?? ''));
        if ($external === '' && !empty($review['name'])) {
            $parts = explode('/reviews/', (string)$review['name'], 2);
            if (isset($parts[1])) $external = trim(rawurldecode($parts[1]), '/');
        }
        if ($external === '' || strlen($external) > 255 || str_contains($external, '/')) return null;
        $reply = is_array($review['reviewReply'] ?? null) ? $review['reviewReply'] : null;
        $comment = isset($review['comment']) ? trim((string)$review['comment']) : '';
        $replyComment = $reply && isset($reply['comment']) ? trim((string)$reply['comment']) : '';
        return [
            'external_review_id' => $external,
            'stars' => self::STARS[strtoupper((string)($review['starRating'] ?? ''))] ?? null,
            'comment' => $comment !== '' ? $comment : null,
            'reviewer_name' => !empty($review['reviewer']['isAnonymous'])
                ? null : self::nullableClip($review['reviewer']['displayName'] ?? null, 190),
            'review_created_at' => self::googleTime($review['createTime'] ?? null),
            'review_updated_at' => self::googleTime($review['updateTime'] ?? null),
            'reply_comment' => $replyComment !== '' ? $replyComment : null,
            'reply_updated_at' => $reply ? self::googleTime($reply['updateTime'] ?? null) : null,
            // A reply object with an empty comment still means someone replied
            // and Google trimmed it; presence is the honest signal.
            'reply_state' => $reply ? 'replied' : null,
        ];
    }

    /**
     * Sync one listing's reviews, newest first.
     *
     * $loc is a gbp_locations row. The page cap is a real limit and worth
     * saying out loud: ten pages of fifty means a listing with 2,000 reviews
     * keeps its newest 500 here, and totalReviewCount in the result is
     * Google's number so the dashboard can show both rather than implying we
     * hold everything. Reviews Google stops returning aren't deleted — with
     * pagination we can't tell "deleted" from "older than the cap" — but their
     * content still ages out at 30 days like everything else.
     *
     * New reviews alert only when this isn't the baseline sync. Edited reviews
     * update quietly: someone fixing a typo isn't news, and the inbox already
     * has the original if it mattered.
     */
    public static function syncLocation(array $loc, ?callable $t = null, ?int $now = null): array
    {
        $now = $now ?? time();
        $bid = (int)($loc['business_id'] ?? 0);
        $listingId = (int)($loc['id'] ?? 0);
        $out = ['ok' => false, 'business_id' => $bid, 'gbp_location_id' => $listingId,
                'baseline' => empty($loc['last_synced_at']), 'fetched' => 0, 'created' => 0,
                'updated' => 0, 'unchanged' => 0, 'alerts' => 0, 'alert_ids' => [],
                'pages' => 0, 'total_review_count' => null, 'average_rating' => null,
                'truncated' => false];
        if (!$bid || !$listingId) {
            return $out + ['status' => 'INVALID_REQUEST', 'error' => 'That listing doesn\'t exist.'];
        }
        if (!self::isConfigured()) {
            return $out + ['status' => 'NOT_CONFIGURED',
                'error' => 'Google Business Profile isn\'t configured on this platform yet.'];
        }
        if (!PlanService::hasFeature($bid, self::FEATURE)) {
            return $out + ['status' => 'PLAN_REQUIRED',
                'error' => 'Google review monitoring is included with REVIEWS, GROWTH and PREMIUM.'];
        }
        $token = self::accessToken($bid, $t, $now);
        if ($token === null) {
            return self::syncFailed($loc, $out, 'NOT_CONNECTED',
                'This shop doesn\'t have a working Google connection. Please connect Google again.', $now);
        }
        $base = self::V4_URL . $loc['google_account_name'] . '/' . $loc['google_location_name'] . '/reviews';
        $pageToken = null;
        $seen = [];
        for ($page = 0; $page < self::MAX_REVIEW_PAGES; $page++) {
            $url = $base . '?' . http_build_query([
                'pageSize' => self::REVIEWS_PER_PAGE,
                'orderBy' => 'updateTime desc',
            ] + ($pageToken ? ['pageToken' => $pageToken] : []), '', '&', PHP_QUERY_RFC3986);
            $response = self::googleGet($url, $token, $t);
            if (!$response['ok']) {
                // A failure part-way through keeps what earlier pages stored —
                // those reviews are real — but the sync itself didn't finish,
                // so last_synced_at doesn't move and a baseline stays a baseline.
                return self::syncFailed($loc, $out, $response['status'], $response['error'], $now);
            }
            $out['pages']++;
            if (isset($response['json']['totalReviewCount'])) {
                $out['total_review_count'] = (int)$response['json']['totalReviewCount'];
            }
            if (isset($response['json']['averageRating'])) {
                $out['average_rating'] = (float)$response['json']['averageRating'];
            }
            foreach ($response['json']['reviews'] ?? [] as $raw) {
                $mapped = is_array($raw) ? self::mapReview($raw) : null;
                if ($mapped === null || isset($seen[$mapped['external_review_id']])) continue;
                $seen[$mapped['external_review_id']] = true;
                $out['fetched']++;
                $result = self::storeReview($loc, $mapped, $out['baseline'], $now);
                $out[$result['result']]++;
                if (!empty($result['alert_id'])) {
                    $out['alerts']++;
                    $out['alert_ids'][] = (int)$result['alert_id'];
                }
            }
            $pageToken = $response['json']['nextPageToken'] ?? null;
            if (!$pageToken) break;
            if ($page === self::MAX_REVIEW_PAGES - 1) $out['truncated'] = true;
        }
        try {
            DB::update('gbp_locations', [
                'last_synced_at' => self::dt($now),
                'next_sync_at' => self::dt($now + self::SYNC_SECONDS + self::jitter($bid, $listingId)),
                'consecutive_failures' => 0,
                'last_error' => null,
            ], 'id=? AND business_id=?', [$listingId, $bid]);
        } catch (\Throwable $e) { /* the reviews landed; the bookkeeping can catch up */ }
        $out['ok'] = true;
        return $out;
    }

    private static function syncFailed(array $loc, array $out, string $status, string $error, int $now): array
    {
        $failures = (int)($loc['consecutive_failures'] ?? 0) + 1;
        $backoff = min(self::MAX_BACKOFF_SECONDS, self::SYNC_SECONDS * (2 ** min(3, $failures - 1)));
        try {
            DB::update('gbp_locations', [
                'next_sync_at' => self::dt($now + $backoff + self::jitter((int)$loc['business_id'], (int)$loc['id'])),
                'consecutive_failures' => $failures,
                'last_error' => self::clip($status, 60),
            ], 'id=? AND business_id=?', [(int)$loc['id'], (int)$loc['business_id']]);
        } catch (\Throwable $e) { /* nothing useful left to do with this */ }
        AuditService::log('gbp.sync_failed', (int)$loc['business_id'], 'gbp_location',
            (int)$loc['id'], ['status' => $status]);
        return $out + ['status' => $status, 'error' => $error, 'consecutive_failures' => $failures];
    }

    private static function storeReview(array $loc, array $mapped, bool $baseline, int $now): array
    {
        $bid = (int)$loc['business_id'];
        $fields = $mapped + [
            'business_id' => $bid,
            'gbp_location_id' => (int)$loc['id'],
            'location_id' => !empty($loc['location_id']) ? (int)$loc['location_id'] : null,
            'content_fetched_at' => self::dt($now),
            'content_purged_at' => null,
        ];
        $existing = DB::one(
            'SELECT * FROM google_reviews WHERE business_id=? AND external_review_id=?',
            [$bid, $mapped['external_review_id']]);
        if (!$existing) {
            try {
                $id = DB::insert('google_reviews', $fields);
            } catch (\Throwable $e) {
                // Pub/Sub and cron can arrive together. The unique key picks a
                // winner, and the loser treats the review as already here —
                // which also means it doesn't alert a second time.
                $existing = DB::one(
                    'SELECT * FROM google_reviews WHERE business_id=? AND external_review_id=?',
                    [$bid, $mapped['external_review_id']]);
                if (!$existing) throw $e;
                return ['result' => 'unchanged'];
            }
            $alertId = $baseline ? null
                : ReviewAlertService::recordNewReview($fields + ['id' => $id], $loc, $now);
            return ['result' => 'created', 'alert_id' => $alertId];
        }
        $changed = false;
        foreach (['stars', 'comment', 'reviewer_name', 'review_created_at', 'review_updated_at',
                  'reply_comment', 'reply_updated_at', 'reply_state', 'gbp_location_id',
                  'location_id'] as $key) {
            $old = $existing[$key] ?? null;
            $new = $fields[$key] ?? null;
            if ((string)($old ?? '') !== (string)($new ?? '')) { $changed = true; break; }
        }
        // Even an unchanged review gets its content clock refreshed. Google
        // just returned these words again, so they're fresh content, not a
        // 29-day-old copy we have to throw away tomorrow.
        DB::update('google_reviews', $fields, 'id=?', [(int)$existing['id']]);
        return ['result' => $changed ? 'updated' : 'unchanged'];
    }

    /**
     * Cron's turn: sync the listings that are due, oldest first.
     *
     * The plan join mirrors PlanService and ReviewAlertService::pollTargets()
     * — newest subscription decides, no subscription reads as LITE, read-only
     * shops are skipped — because a SQL shortcut that disagreed with the
     * dashboard's gate would either sync shops that didn't pay or skip shops
     * that did. The per-run cap keeps one five-minute cron from turning into a
     * burst against Google's quota; a backlog drains over a few runs.
     */
    public static function syncDue(int $limit = 10, ?callable $t = null, ?int $now = null): array
    {
        $now = $now ?? time();
        $out = ['configured' => self::isConfigured(), 'checked' => 0, 'synced' => 0,
                'failed' => 0, 'baselines' => 0, 'created' => 0, 'updated' => 0,
                'alerts' => 0, 'alert_ids' => [], 'results' => []];
        if (!$out['configured']) {
            return $out + ['note' => 'Google Business Profile is not configured; no listings are syncing'];
        }
        try {
            $targets = DB::all(
                "SELECT g.* FROM gbp_locations g
                   JOIN businesses b ON b.id=g.business_id
                   JOIN gbp_connections c ON c.business_id=g.business_id AND c.status='connected'
                   LEFT JOIN subscriptions sub ON sub.id=(SELECT MAX(id) FROM subscriptions WHERE business_id=b.id)
                   JOIN plans p ON p.id=COALESCE(sub.plan_id, (SELECT id FROM plans WHERE slug='lite'))
                   JOIN plan_features pf ON pf.plan_id=p.id AND pf.feature_key='" . self::FEATURE . "'
                        AND pf.feature_value NOT IN ('0','')
                  WHERE b.status='active' AND g.sync_enabled=1
                    AND (sub.id IS NULL OR sub.status<>'read_only')
                    AND (g.next_sync_at IS NULL OR g.next_sync_at <= ?)
                  ORDER BY g.next_sync_at IS NOT NULL, g.next_sync_at, g.id
                  LIMIT " . max(1, min(100, $limit)),
                [self::dt($now)]);
        } catch (\Throwable $e) {
            return $out + ['note' => 'Business Profile tables not available yet (migration 014)'];
        }
        foreach ($targets as $loc) {
            $out['checked']++;
            try {
                $result = self::syncLocation($loc, $t, $now);
            } catch (\Throwable $e) {
                // One listing's database hiccup shouldn't stop the run, and the
                // exception may quote request details, so it isn't logged.
                $out['failed']++;
                error_log('gbp sync failed for business ' . (int)$loc['business_id']);
                continue;
            }
            $out['results'][] = $result;
            if ($result['ok']) {
                $out['synced']++;
                if ($result['baseline']) $out['baselines']++;
            } else {
                $out['failed']++;
            }
            $out['created'] += (int)$result['created'];
            $out['updated'] += (int)$result['updated'];
            $out['alerts'] += (int)$result['alerts'];
            $out['alert_ids'] = array_merge($out['alert_ids'], $result['alert_ids']);
        }
        return $out;
    }

    /**
     * Erase review words Google hasn't returned again within 30 days.
     *
     * This runs whether or not the platform is still configured, because
     * switching the feature off doesn't make the stored content any younger.
     * Stars, dates, reply_state and the reply's date stay: they're what the
     * shop's averages and response rate are made of, and none of them is
     * anybody's words.
     */
    public static function purgeExpiredContent(?int $now = null): int
    {
        $now = $now ?? time();
        try {
            return DB::query(
                'UPDATE google_reviews
                    SET comment=NULL, reviewer_name=NULL, reply_comment=NULL, content_purged_at=?
                  WHERE content_fetched_at IS NOT NULL AND content_fetched_at < ?
                    AND (content_purged_at IS NULL OR comment IS NOT NULL
                         OR reviewer_name IS NOT NULL OR reply_comment IS NOT NULL)',
                [self::dt($now), self::dt($now - self::CONTENT_RETENTION_DAYS * 86400)]
            )->rowCount();
        } catch (\Throwable $e) {
            return 0; // pre-migration 014; there's nothing stored to purge
        }
    }

    // ---------- Pub/Sub ----------

    /**
     * Check the shared token on a Pub/Sub push.
     *
     * Fails closed when no token is configured. A webhook that accepts
     * anything because the operator forgot a variable is worse than one that
     * doesn't work, and the scheduled sync covers the gap either way.
     */
    public static function verifyPubSub(?string $token): bool
    {
        $expected = trim((string)Env::get('GOOGLE_PUBSUB_TOKEN', ''));
        if ($expected === '' || $token === null || $token === '') return false;
        return hash_equals($expected, $token);
    }

    /**
     * Pull the type and resource names out of a Pub/Sub message (pure).
     *
     * Google documents the notification types but has never published a schema
     * for the message body, and its own prose names the fields three different
     * ways across versions. So this reads every spelling we've seen documented
     * or observed — type/notificationType, review/reviewName/review_name,
     * location/locationName — and treats the message as a hint about which
     * listing changed, never as the review itself. The sync that follows asks
     * Google for the actual data, which is also why a forged hint that somehow
     * got past the token could only make us sync early.
     *
     * Accepts the full push envelope (message.data, base64) or an already
     * decoded body.
     */
    public static function parsePubSub(array $payload): array
    {
        $body = $payload;
        if (isset($payload['message']) && is_array($payload['message'])) {
            $data = $payload['message']['data'] ?? null;
            $decoded = null;
            if (is_string($data) && $data !== '') {
                $raw = base64_decode($data, true);
                $decoded = json_decode($raw === false ? $data : $raw, true);
                if (!is_array($decoded)) $decoded = json_decode($data, true);
            }
            $body = is_array($decoded) ? $decoded
                : (is_array($payload['message']['attributes'] ?? null)
                    ? $payload['message']['attributes'] : []);
        }
        $pick = function (array $keys) use ($body) {
            foreach ($keys as $key) {
                if (!isset($body[$key])) continue;
                $value = $body[$key];
                if (is_array($value)) {
                    foreach (['reviewName', 'review_name', 'locationName', 'location_name', 'name'] as $inner) {
                        if (!empty($value[$inner]) && is_string($value[$inner])) return trim($value[$inner]);
                    }
                    continue;
                }
                if (is_string($value) && trim($value) !== '') return trim($value);
            }
            return null;
        };
        $type = $pick(['type', 'notificationType', 'notification_type', 'notificationtype']);
        $reviewName = $pick(['review', 'reviewName', 'review_name']);
        $locationName = $pick(['location', 'locationName', 'location_name']);
        $source = (string)($locationName ?: $reviewName ?: '');
        $account = preg_match('#(accounts/[^/]+)#', $source, $m) ? $m[1] : null;
        $listing = preg_match('#(locations/[^/]+)#', $source, $m) ? $m[1] : null;
        return [
            'type' => $type !== null ? strtoupper($type) : null,
            'review_name' => $reviewName,
            'location_name' => $locationName,
            'google_account_name' => $account,
            'google_location_name' => $listing,
        ];
    }

    /**
     * A Pub/Sub hint arrived: sync the listing it names, now.
     *
     * Everything uninteresting comes back ok with handled=false rather than as
     * an error, because Pub/Sub retries anything that isn't a success and an
     * unknown listing or a GOOGLE_UPDATE would otherwise come back forever.
     * The controller should answer 200 for all of these.
     *
     * A listing the owner switched sync off for stays off. Instant
     * notifications aren't a reason to overrule a setting.
     */
    public static function handlePubSub(array $payload, ?callable $t = null): array
    {
        $parsed = self::parsePubSub($payload);
        $out = ['ok' => true, 'handled' => false, 'type' => $parsed['type'],
                'google_location_name' => $parsed['google_location_name'],
                'matched' => 0, 'synced' => 0, 'failed' => 0, 'alerts' => 0,
                'alert_ids' => [], 'results' => []];
        if (!in_array($parsed['type'], ['NEW_REVIEW', 'UPDATED_REVIEW'], true)) {
            return $out + ['note' => 'Not a review notification; nothing to sync.'];
        }
        if (!$parsed['google_location_name']) {
            return $out + ['note' => 'The notification didn\'t name a listing we could sync.'];
        }
        if (!self::isConfigured()) {
            return $out + ['note' => 'Google Business Profile is not configured on this platform.'];
        }
        try {
            // The same listing can legitimately be connected by two shops (an
            // agency and the owner), so this syncs every enabled match rather
            // than picking one and leaving the other stale.
            $where = 'g.google_location_name=? AND g.sync_enabled=1';
            $params = [$parsed['google_location_name']];
            if ($parsed['google_account_name']) {
                $where .= ' AND g.google_account_name=?';
                $params[] = $parsed['google_account_name'];
            }
            $listings = DB::all(
                "SELECT g.* FROM gbp_locations g
                   JOIN businesses b ON b.id=g.business_id AND b.status='active'
                  WHERE $where ORDER BY g.id", $params);
        } catch (\Throwable $e) {
            return $out + ['note' => 'Business Profile tables not available yet (migration 014).'];
        }
        $out['matched'] = count($listings);
        if (!$listings) {
            return $out + ['note' => 'No connected, sync-enabled listing matches that notification.'];
        }
        foreach ($listings as $loc) {
            try {
                $result = self::syncLocation($loc, $t);
            } catch (\Throwable $e) {
                $out['failed']++;
                continue;
            }
            $out['results'][] = $result;
            $result['ok'] ? $out['synced']++ : $out['failed']++;
            $out['alerts'] += (int)$result['alerts'];
            $out['alert_ids'] = array_merge($out['alert_ids'], $result['alert_ids']);
        }
        $out['handled'] = $out['synced'] > 0;
        return $out;
    }

    // ---------- Reading reviews ----------

    /**
     * The shop's synced reviews, newest first.
     *
     * Filters, all optional: gbp_location_id, location_id, stars (one number
     * or a list), min_stars, max_stars, needs_response (true for unanswered, false for answered),
     * search (comment or reviewer), since/until (datetimes), limit, offset.
     * Rows whose words aged out carry content_purged=true, so the dashboard
     * can say "we no longer store this one, here's the listing" instead of
     * showing a blank review that looks like a bug.
     */
    public static function reviews(int $bid, array $filters = []): array
    {
        $where = ['r.business_id=?'];
        $params = [$bid];
        if (!empty($filters['gbp_location_id'])) {
            $where[] = 'r.gbp_location_id=?';
            $params[] = (int)$filters['gbp_location_id'];
        }
        if (!empty($filters['location_id'])) {
            $where[] = 'r.location_id=?';
            $params[] = (int)$filters['location_id'];
        }
        if (isset($filters['stars']) && $filters['stars'] !== '' && $filters['stars'] !== null) {
            $stars = array_values(array_filter(
                array_map('intval', (array)$filters['stars']), fn($s) => $s >= 1 && $s <= 5));
            if ($stars) {
                $where[] = 'r.stars IN (' . implode(',', array_fill(0, count($stars), '?')) . ')';
                $params = array_merge($params, $stars);
            }
        }
        if (!empty($filters['min_stars'])) {
            $where[] = 'r.stars >= ?';
            $params[] = max(1, min(5, (int)$filters['min_stars']));
        }
        if (!empty($filters['max_stars'])) {
            $where[] = 'r.stars <= ?';
            $params[] = max(1, min(5, (int)$filters['max_stars']));
        }
        if (array_key_exists('needs_response', $filters) && $filters['needs_response'] !== null
            && $filters['needs_response'] !== '') {
            $where[] = self::truthy($filters['needs_response'])
                ? 'r.reply_state IS NULL' : 'r.reply_state IS NOT NULL';
        }
        if (!empty($filters['search'])) {
            $term = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'],
                trim((string)$filters['search'])) . '%';
            $where[] = '(r.comment LIKE ? OR r.reviewer_name LIKE ?)';
            $params[] = $term;
            $params[] = $term;
        }
        foreach (['since' => '>=', 'until' => '<='] as $key => $operator) {
            if (!empty($filters[$key]) && ($time = strtotime((string)$filters[$key])) !== false) {
                $where[] = "r.review_created_at $operator ?";
                $params[] = self::dt($time);
            }
        }
        $limit = max(1, min(500, (int)($filters['limit'] ?? 100)));
        $offset = max(0, (int)($filters['offset'] ?? 0));
        try {
            $rows = DB::all(
                'SELECT r.*, g.title AS gbp_location_title, g.google_location_name,
                        g.place_id, l.name AS location_name
                   FROM google_reviews r
                   JOIN gbp_locations g ON g.id=r.gbp_location_id
                   LEFT JOIN locations l ON l.id=r.location_id AND l.business_id=r.business_id
                  WHERE ' . implode(' AND ', $where) . '
                  ORDER BY r.review_created_at IS NULL, r.review_created_at DESC, r.id DESC
                  LIMIT ' . $limit . ' OFFSET ' . $offset,
                $params);
        } catch (\Throwable $e) {
            return [];
        }
        return array_map(fn(array $row) => self::normalizeReview($row), $rows);
    }

    public static function review(int $bid, int $id): ?array
    {
        try {
            $row = DB::one(
                'SELECT r.*, g.title AS gbp_location_title, g.google_location_name,
                        g.google_account_name, g.place_id, l.name AS location_name
                   FROM google_reviews r
                   JOIN gbp_locations g ON g.id=r.gbp_location_id
                   LEFT JOIN locations l ON l.id=r.location_id AND l.business_id=r.business_id
                  WHERE r.business_id=? AND r.id=?', [$bid, $id]);
        } catch (\Throwable $e) {
            return null;
        }
        return $row ? self::normalizeReview($row) : null;
    }

    /**
     * The numbers above the review list.
     *
     * They reconcile on purpose, because an owner will add them up:
     * responded + needs_response is total, the star buckets plus unrated is
     * total, and the per-listing totals sum to total (listings with no reviews
     * are included at zero rather than vanishing). The average covers rated
     * reviews only and comes back null when there aren't any, since 0.0 stars
     * is a claim and "no reviews yet" isn't.
     *
     * These describe the reviews we hold, which is the newest 500 a listing.
     * For a very large listing that isn't quite Google's all-time average, and
     * the dashboard has total_review_count from the last sync to say so.
     * velocity_30d is reviews created in the last 30 days, with the 30 before
     * that alongside so a trend doesn't have to be invented from one number.
     */
    public static function stats(int $bid): array
    {
        $out = ['total' => 0, 'rated' => 0, 'unrated' => 0, 'average_rating' => null,
                'avg_stars' => null, 'responded' => 0, 'needs_response' => 0,
                'response_rate' => null, 'velocity_30d' => 0, 'previous_30d' => 0,
                'by_stars' => [1 => 0, 2 => 0, 3 => 0, 4 => 0, 5 => 0],
                'content_purged' => 0, 'last_30_days' => 0, 'last_synced_at' => null,
                'per_location' => []];
        $now = time();
        try {
            $rows = DB::all(
                'SELECT stars, reply_state, review_created_at, content_purged_at
                   FROM google_reviews WHERE business_id=?', [$bid]);
            $listings = DB::all(
                'SELECT g.id, g.title, g.location_id, g.google_location_name, g.last_synced_at,
                        g.sync_enabled, l.name AS location_name,
                        COUNT(r.id) AS total,
                        SUM(r.reply_state IS NOT NULL) AS responded,
                        SUM(r.stars) AS star_sum, COUNT(r.stars) AS rated,
                        SUM(r.review_created_at >= ?) AS velocity_30d
                   FROM gbp_locations g
                   LEFT JOIN locations l ON l.id=g.location_id AND l.business_id=g.business_id
                   LEFT JOIN google_reviews r ON r.gbp_location_id=g.id
                  WHERE g.business_id=?
                  GROUP BY g.id, g.title, g.location_id, g.google_location_name,
                           g.last_synced_at, g.sync_enabled, l.name
                  ORDER BY g.title, g.id',
                [self::dt($now - 30 * 86400), $bid]);
        } catch (\Throwable $e) {
            return $out;
        }
        $starSum = 0;
        foreach ($rows as $row) {
            $out['total']++;
            $stars = $row['stars'] !== null ? (int)$row['stars'] : null;
            if ($stars !== null && $stars >= 1 && $stars <= 5) {
                $out['rated']++;
                $out['by_stars'][$stars]++;
                $starSum += $stars;
            } else {
                $out['unrated']++;
            }
            $row['reply_state'] !== null ? $out['responded']++ : $out['needs_response']++;
            if (!empty($row['content_purged_at'])) $out['content_purged']++;
            $created = !empty($row['review_created_at'])
                ? strtotime((string)$row['review_created_at']) : false;
            if ($created !== false) {
                if ($created >= $now - 30 * 86400) $out['velocity_30d']++;
                elseif ($created >= $now - 60 * 86400) $out['previous_30d']++;
            }
        }
        if ($out['rated']) {
            $out['average_rating'] = $out['avg_stars'] = round($starSum / $out['rated'], 2);
        }
        // A percentage, 0-100, and null with nothing to respond to.
        $out['response_rate'] = $out['total']
            ? round($out['responded'] / $out['total'] * 100, 1) : null;
        foreach ($listings as $listing) {
            $total = (int)$listing['total'];
            $responded = (int)($listing['responded'] ?? 0);
            $rated = (int)$listing['rated'];
            $out['per_location'][] = [
                'gbp_location_id' => (int)$listing['id'],
                'title' => $listing['title'],
                'location_id' => $listing['location_id'] !== null ? (int)$listing['location_id'] : null,
                'location_name' => $listing['location_name'],
                'google_location_name' => $listing['google_location_name'],
                'sync_enabled' => (int)$listing['sync_enabled'],
                'last_synced_at' => $listing['last_synced_at'],
                'total' => $total,
                'responded' => $responded,
                'needs_response' => $total - $responded,
                'response_rate' => $total ? round($responded / $total * 100, 1) : null,
                'average_rating' => $rated ? round((int)$listing['star_sum'] / $rated, 2) : null,
                'velocity_30d' => (int)($listing['velocity_30d'] ?? 0),
            ];
        }
        $out['last_30_days'] = $out['velocity_30d'];
        foreach ($out['per_location'] as $listing) {
            if (!empty($listing['last_synced_at'])
                && ($out['last_synced_at'] === null || $listing['last_synced_at'] > $out['last_synced_at'])) {
                $out['last_synced_at'] = $listing['last_synced_at'];
            }
        }
        return $out;
    }

    // ---------- Replying ----------

    /**
     * Post (or replace) the owner's reply on Google.
     *
     * The local row only changes once Google has accepted it. Updating first
     * and hoping would leave the dashboard showing a reply that isn't on the
     * listing, which is exactly the sort of quiet untruth an owner discovers
     * from a customer. Refusals come back with Google's status word and a
     * sentence that says what to do about it.
     *
     * Google's 4096 limit is bytes, so strlen() is the right measure here even
     * though it looks like the wrong one: an emoji-heavy reply can be well
     * inside the character count a form would check and still be refused.
     */
    public static function postReply(int $bid, int $reviewId, string $comment, ?callable $t = null): array
    {
        $comment = trim($comment);
        if ($comment === '') {
            return ['ok' => false, 'status' => 'EMPTY_REPLY',
                    'error' => 'Write a reply first — Google won\'t accept an empty one.'];
        }
        if (strlen($comment) > self::REPLY_MAX_BYTES) {
            return ['ok' => false, 'status' => 'REPLY_TOO_LONG',
                    'bytes' => strlen($comment), 'max_bytes' => self::REPLY_MAX_BYTES,
                    'error' => 'That reply is ' . number_format(strlen($comment))
                        . ' bytes, and Google allows 4,096. Shortening it a little will do it.'];
        }
        if (!self::isConfigured()) {
            return ['ok' => false, 'status' => 'NOT_CONFIGURED',
                    'error' => 'Google Business Profile isn\'t configured on this platform yet.'];
        }
        if (!PlanService::hasFeature($bid, self::FEATURE)) {
            return ['ok' => false, 'status' => 'PLAN_REQUIRED',
                    'error' => 'Replying to Google reviews is included with REVIEWS, GROWTH and PREMIUM.'];
        }
        $review = self::review($bid, $reviewId);
        if (!$review) {
            return ['ok' => false, 'status' => 'NOT_FOUND',
                    'error' => 'That review isn\'t here any more. It may have been removed, or Google may have been disconnected.'];
        }
        $token = self::accessToken($bid, $t);
        if ($token === null) {
            return ['ok' => false, 'status' => 'NOT_CONNECTED',
                    'error' => 'This shop doesn\'t have a working Google connection. Please connect Google again, then post the reply.'];
        }
        $url = self::V4_URL . $review['google_account_name'] . '/' . $review['google_location_name']
            . '/reviews/' . rawurlencode((string)$review['external_review_id']) . '/reply';
        $response = self::request('PUT', $url,
            ['Authorization' => 'Bearer ' . $token, 'Content-Type' => 'application/json',
             'Accept' => 'application/json'],
            json_encode(['comment' => $comment]), $t);
        if ($response['network_error']) {
            return ['ok' => false, 'status' => 'NETWORK_ERROR',
                    'error' => 'Google couldn\'t be reached, so the reply wasn\'t posted. Your text is still here — please try again.'];
        }
        if ($response['http_status'] < 200 || $response['http_status'] >= 300) {
            $word = self::statusWord($response['json'], $response['http_status']);
            return ['ok' => false, 'status' => $word, 'http_status' => $response['http_status'],
                    'error' => self::humanError($word, $response['http_status'],
                        'The reply wasn\'t posted.')];
        }
        $now = time();
        $posted = isset($response['json']['comment']) && trim((string)$response['json']['comment']) !== ''
            ? trim((string)$response['json']['comment']) : $comment;
        $updatedAt = self::googleTime($response['json']['updateTime'] ?? null) ?: self::dt($now);
        try {
            // content_fetched_at doesn't move: we didn't refetch the review, so
            // we shouldn't extend how long we may keep the customer's words.
            DB::update('google_reviews', [
                'reply_comment' => $posted,
                'reply_updated_at' => $updatedAt,
                'reply_state' => 'replied',
            ], 'id=? AND business_id=?', [$reviewId, $bid]);
        } catch (\Throwable $e) {
            // Google has it, which is what counts. The next sync will bring the
            // local row into line.
        }
        AuditService::log('gbp.reply_posted', $bid, 'google_review', $reviewId, []);
        return ['ok' => true, 'status' => 'OK', 'reply_comment' => $posted,
                'reply_updated_at' => $updatedAt, 'review' => self::review($bid, $reviewId)];
    }

    // ---------- HTTP and small shared pieces ----------

    private static function googleGet(string $url, string $token, ?callable $t): array
    {
        $response = self::request('GET', $url,
            ['Authorization' => 'Bearer ' . $token, 'Accept' => 'application/json'], null, $t);
        if ($response['network_error']) {
            return ['ok' => false, 'status' => 'NETWORK_ERROR', 'json' => [],
                    'error' => 'Google couldn\'t be reached just now. The next sync will try again.'];
        }
        if ($response['http_status'] < 200 || $response['http_status'] >= 300
            || !is_array($response['json'])) {
            $word = self::statusWord($response['json'], $response['http_status']);
            return ['ok' => false, 'status' => $word, 'json' => [],
                    'http_status' => $response['http_status'],
                    'error' => self::humanError($word, $response['http_status'], '')];
        }
        return ['ok' => true, 'status' => 'OK', 'json' => $response['json']];
    }

    /**
     * One HTTP call. The transport callable is
     * fn(string $method, string $url, array $headers, ?string $body): [int, string].
     */
    private static function request(string $method, string $url, array $headers, ?string $body, ?callable $t): array
    {
        try {
            [$status, $raw] = $t ? $t($method, $url, $headers, $body)
                : self::http($method, $url, $headers, $body);
        } catch (\Throwable $e) {
            // The exception can quote the request, tokens included. It goes nowhere.
            return ['http_status' => 0, 'json' => [], 'network_error' => true];
        }
        $json = json_decode((string)$raw, true);
        return ['http_status' => (int)$status, 'json' => is_array($json) ? $json : [],
                'network_error' => (int)$status === 0];
    }

    private static function http(string $method, string $url, array $headers, ?string $body): array
    {
        $lines = [];
        foreach ($headers as $name => $value) $lines[] = $name . ': ' . $value;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_CUSTOMREQUEST => $method,
                CURLOPT_TIMEOUT => 15,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER => $lines ?: ['Accept: application/json'],
            ]);
            if ($body !== null) curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
            $raw = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($raw === false) throw new \RuntimeException('google request failed');
            return [$status, (string)$raw];
        }
        $options = [
            'method' => $method, 'timeout' => 15, 'ignore_errors' => true,
            'header' => implode("\r\n", $lines ?: ['Accept: application/json']) . "\r\n",
        ];
        if ($body !== null) $options['content'] = $body;
        $raw = @file_get_contents($url, false, stream_context_create(['http' => $options]));
        if ($raw === false) throw new \RuntimeException('google request failed');
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#\AHTTP/\S+ (\d{3})#', $line, $m)) $status = (int)$m[1];
        }
        return [$status, $raw];
    }

    /**
     * Google's status word and nothing else. API errors carry it at
     * error.status, OAuth errors as a plain error string; both are checked
     * against a strict pattern so a message can never slip through as a "word".
     */
    public static function statusWord($json, int $httpStatus): string
    {
        $status = is_array($json) ? ($json['error']['status'] ?? null) : null;
        if (is_string($status) && preg_match('/\A[A-Z][A-Z_]{2,59}\z/', $status)) return $status;
        $error = is_array($json) ? ($json['error'] ?? null) : null;
        if (is_string($error) && preg_match('/\A[a-z][a-z_]{2,59}\z/', $error)) return $error;
        return $httpStatus > 0 ? 'HTTP_' . $httpStatus : 'BAD_RESPONSE';
    }

    private static function humanError(string $word, int $httpStatus, string $prefix): string
    {
        $sentence = match (true) {
            $word === 'PERMISSION_DENIED' || $httpStatus === 403 =>
                'Google wouldn\'t allow that. The connected account may not manage this listing, '
                . 'or this platform\'s Business Profile API access may not be approved yet.',
            $word === 'UNAUTHENTICATED' || $word === 'invalid_grant' || $httpStatus === 401 =>
                'Google no longer accepts this connection. Please connect Google again.',
            $word === 'RESOURCE_EXHAUSTED' || $httpStatus === 429 =>
                'Google\'s quota for the moment is used up. Waiting a little and trying again usually clears it.',
            $word === 'NOT_FOUND' || $httpStatus === 404 =>
                'Google says that listing or review isn\'t there any more. It may have been removed or merged.',
            $word === 'INVALID_ARGUMENT' || $httpStatus === 400 =>
                'Google rejected the request as invalid (' . $word . ').',
            $httpStatus >= 500 =>
                'Google had a problem on its side (' . $word . '). Trying again later is the honest next step.',
            default => 'Google refused the request (' . $word . ').',
        };
        return trim($prefix . ' ' . $sentence);
    }

    private static function emailFromIdToken($idToken): ?string
    {
        if (!is_string($idToken) || substr_count($idToken, '.') !== 2) return null;
        $payload = explode('.', $idToken)[1];
        $raw = base64_decode(strtr($payload, '-_', '+/')
            . str_repeat('=', (4 - strlen($payload) % 4) % 4), true);
        $claims = $raw === false ? null : json_decode($raw, true);
        $email = is_array($claims) ? trim((string)($claims['email'] ?? '')) : '';
        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }

    private static function upsert(string $table, array $fields, array $keys): void
    {
        $names = array_keys($fields);
        $updates = [];
        foreach ($names as $name) {
            if (in_array($name, $keys, true)) continue;
            $updates[] = "$name=VALUES($name)";
        }
        DB::query(
            "INSERT INTO $table (" . implode(',', $names) . ') VALUES ('
            . implode(',', array_fill(0, count($names), '?')) . ') ON DUPLICATE KEY UPDATE '
            . implode(',', $updates),
            array_values($fields));
    }

    private static function normalizeListing(array $row): array
    {
        foreach (['id', 'business_id', 'sync_enabled', 'consecutive_failures'] as $key) {
            if (isset($row[$key])) $row[$key] = (int)$row[$key];
        }
        $row['location_id'] = !empty($row['location_id']) ? (int)$row['location_id'] : null;
        foreach (['review_count', 'needs_response_count'] as $key) {
            if (isset($row[$key])) $row[$key] = (int)$row[$key];
        }
        $row['baseline'] = empty($row['last_synced_at']);
        $row['listing_url'] = ReviewAlertService::listingUrl($row['place_id'] ?? null);
        return $row;
    }

    private static function normalizeReview(array $row): array
    {
        foreach (['id', 'business_id', 'gbp_location_id'] as $key) {
            if (isset($row[$key])) $row[$key] = (int)$row[$key];
        }
        foreach (['location_id', 'stars'] as $key) {
            $row[$key] = isset($row[$key]) && $row[$key] !== null ? (int)$row[$key] : null;
        }
        $row['needs_response'] = ($row['reply_state'] ?? null) === null;
        $row['content_purged'] = !empty($row['content_purged_at']);
        $row['location_title'] = $row['gbp_location_title'] ?? null;
        $row['listing_url'] = ReviewAlertService::listingUrl($row['place_id'] ?? null);
        return $row;
    }

    /** A fixed per-listing offset, so every shop doesn't sync on the same minute. */
    private static function jitter(int $bid, int $listingId): int
    {
        return (int)(crc32($bid . ':gbp:' . $listingId) % 1801);
    }

    private static function googleTime($value): ?string
    {
        if (!is_string($value) || trim($value) === '') return null;
        $time = strtotime($value);
        return $time === false ? null : self::dt($time);
    }

    private static function dt(int $timestamp): string
    {
        return date('Y-m-d H:i:s', $timestamp);
    }

    private static function clip(string $text, int $max): string
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text) <= $max ? $text : mb_substr($text, 0, $max);
        }
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) return substr($text, 0, $max);
        return count($chars) <= $max ? $text : implode('', array_slice($chars, 0, $max));
    }

    private static function nullableClip($value, int $max): ?string
    {
        $text = trim((string)($value ?? ''));
        return $text === '' ? null : self::clip($text, $max);
    }

    private static function truthy($value): bool
    {
        if (is_bool($value)) return $value;
        if (is_numeric($value)) return (int)$value !== 0;
        return in_array(strtolower(trim((string)$value)), ['1', 'true', 'yes', 'on'], true);
    }
}
