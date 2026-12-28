<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AiReplyService;
use App\Services\AuditService;
use App\Services\GoogleBusinessService;
use App\Services\PlanService;
use App\Services\UpgradePromptService;

/**
 * Google review monitoring + the Google reviews inbox (build 20261220d,
 * Phases C+D, GROWTH+).
 *
 * This is the real review feed the interim alerts page has been promising
 * without a date: the owner connects their Google Business Profile with
 * OAuth, maps each Google listing to a StampGrowth location, and the
 * reviews themselves — stars, text, reply state — land in an inbox where
 * replies can be written, optionally starting from an AI draft.
 *
 * Two honesty rules shape everything here, and both are worth stating once
 * at the top because the copy repeats them on every screen:
 *
 * 1. Until Google approves Business Profile API access and the platform
 *    credentials exist, isConfigured() is false and NONE of this works.
 *    The pages say "isn't switched on yet" in plain words, point at the
 *    interim review alerts that do work today, and warn a LITE owner not
 *    to upgrade for this feature alone. A connect button that can't
 *    connect would be exactly the kind of shady StampGrowth doesn't do.
 * 2. AI drafts are drafts. The review text goes to an AI provider, a
 *    suggested reply comes back into the reply box, and nothing reaches
 *    Google until the owner reads it, edits it if they like, and presses
 *    Post themselves. There is no auto-post setting anywhere, on purpose.
 *
 * Google's terms also limit how long review content may be cached, so the
 * backend purges text after 30 days; purged rows keep their stars and date
 * and the inbox says so rather than showing a mysteriously blank review.
 *
 * Plan gating follows ReviewAlertsController: GETs render an honest upsell
 * in place (limits in front of the owner, including "not switched on yet"),
 * writes redirect back to that upsell. The generic upgrade page isn't used
 * for the gate because it doesn't know this feature yet and would talk
 * about advanced statistics instead, which would be a lie by redirect.
 */
class ReviewMonitoringController
{
    public const FEATURE = 'review_monitoring';

    /** Session key for the in-flight OAuth handshake (state + PKCE verifier). */
    private const OAUTH_SESSION = '_google_oauth';

    /** How long an OAuth handshake stays valid, in seconds. */
    private const OAUTH_TTL = 600;

    /** Session key for reply-box text that must survive a redirect. */
    private const REPLY_SESSION = '_review_reply_text';

    /** Reply-box text older than this is forgotten rather than resurrected. */
    private const REPLY_TTL = 3600;

    /** Google's reply limit, in bytes — emoji count for several each. */
    public const REPLY_MAX = 4096;

    /** Manual "Sync now" cooldown per shop, so impatience can't burn quota. */
    private const SYNC_COOLDOWN = 60;

    /** Reviews requested per inbox load; the view says so when it hits the cap. */
    private const INBOX_LIMIT = 200;

    /** Rating filter values the inbox offers. */
    private const RATINGS = ['all', '5', '4', '3', '2', '1', 'high', 'low'];

    /** Reply-status filter values the inbox offers. */
    private const STATUSES = ['all', 'needs_response', 'replied'];

    private function biz(): array { return Middleware::requireOwner(); }

    // ------------------------------------------------------------------
    // Service availability, fail-soft
    // ------------------------------------------------------------------

    /**
     * Is the Google backend there at all? The UI ships in the same build as
     * the service, but a missing class or a service that throws on a
     * half-set-up server should read as "not switched on", never a 500 on
     * a page whose whole job is explaining the current state.
     */
    private static function googleConfigured(): bool
    {
        if (!class_exists(GoogleBusinessService::class)) return false;
        try {
            return (bool)GoogleBusinessService::isConfigured();
        } catch (\Throwable $e) {
            error_log('google review monitoring isConfigured failed: ' . $e->getMessage());
            return false;
        }
    }

    private static function aiConfigured(): bool
    {
        if (!class_exists(AiReplyService::class)) return false;
        try {
            return (bool)AiReplyService::isConfigured();
        } catch (\Throwable $e) {
            error_log('ai reply isConfigured failed: ' . $e->getMessage());
            return false;
        }
    }

    /**
     * One service call, fail-soft. Before migration 014 runs the tables
     * don't exist, and the page should say that plainly rather than 500 —
     * the same courtesy the review alerts page extends. Returns [value, failed].
     */
    private function tryCall(callable $fn, $fallback): array
    {
        try {
            return [$fn(), false];
        } catch (\Throwable $e) {
            error_log('review monitoring unavailable: ' . self::safeError($e->getMessage()));
            return [$fallback, true];
        }
    }

    /** First non-empty value among several plausible keys. */
    private static function pick(array $row, array $keys)
    {
        foreach ($keys as $key) {
            if (isset($row[$key]) && $row[$key] !== '' && $row[$key] !== null) return $row[$key];
        }
        return null;
    }

    /**
     * An error string that's safe to log or flash: truncated, and with
     * anything token-shaped removed. Service errors should already be
     * clean, but an OAuth failure is exactly where a raw Google response
     * could carry a code or a token, and those must never land in a log
     * file or on a screen.
     */
    private static function safeError($message): string
    {
        $message = trim((string)$message);
        $message = preg_replace(
            '/(access_token|refresh_token|id_token|client_secret|code|verifier|token|authorization)\b["\']?\s*[:=]\s*["\']?[^\s"\',}]+/i',
            '$1=[removed]', $message);
        $message = preg_replace('/[A-Za-z0-9_\-\.]{40,}/', '[removed]', $message);
        return self::clip($message, 300);
    }

    /** Clip by characters where mbstring exists, bytes where it doesn't. */
    private static function clip(string $text, int $max): string
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text) <= $max ? $text : mb_substr($text, 0, $max);
        }
        return strlen($text) <= $max ? $text : substr($text, 0, $max);
    }

    /** The user-facing half of a service result: [ok, error-or-null]. */
    private static function result($result): array
    {
        if ($result === true) return [true, null];
        if ($result === false || $result === null) return [false, null];
        if (is_array($result)) {
            $error = self::pick($result, ['message', 'error', 'error_message']);
            if (isset($result['ok'])) {
                return [(bool)$result['ok'], $result['ok'] ? null : ($error ? self::safeError($error) : null)];
            }
            if ($error) return [false, self::safeError($error)];
            return [true, null];
        }
        return [(bool)$result, null];
    }

    // ------------------------------------------------------------------
    // Plan gate
    // ------------------------------------------------------------------

    /**
     * Gate for the writes and the OAuth start. A LITE owner goes back to
     * the monitoring page, where the upsell explains the limits — not to
     * the generic upgrade page, which doesn't know this feature and would
     * substitute a different one. Read-only accounts can't write either.
     */
    private function guard(array $biz): void
    {
        $bid = (int)$biz['id'];
        if (!PlanService::hasFeature($bid, self::FEATURE)) {
            UpgradePromptService::logShown($bid, self::FEATURE, 'locked_feature');
            flash('warning', 'Google review monitoring is on REVIEWS, GROWTH and PREMIUM, so nothing changed. '
                . 'The monitoring page explains exactly what it does — and what it can\'t do yet — before you pay for anything.');
            redirect('/dashboard/review-monitoring');
        }
        Middleware::guardWritable($bid);
    }

    // ------------------------------------------------------------------
    // Monitoring / connection page
    // ------------------------------------------------------------------

    public function index(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        $configured = self::googleConfigured();

        if (!PlanService::hasFeature($bid, self::FEATURE)) {
            UpgradePromptService::logShown($bid, self::FEATURE, 'locked_feature');
            View::render('dashboard/review_monitoring', [
                'title' => 'Google review monitoring',
                'business' => $biz,
                'locked' => true,
                'configured' => $configured,
                'aiConfigured' => self::aiConfigured(),
            ], 'layouts/app');
            return;
        }

        $connection = null;
        $gbpLocations = [];
        $unavailable = false;
        if ($configured) {
            [$rawConnection, $failed] = $this->tryCall(
                fn() => GoogleBusinessService::connection($bid), null);
            $unavailable = $unavailable || $failed;
            $connection = is_array($rawConnection) ? self::connectionView($rawConnection) : null;
            if ($connection !== null) {
                [$rawLocations, $failed] = $this->tryCall(
                    fn() => GoogleBusinessService::locations($bid), []);
                $unavailable = $unavailable || $failed;
                $gbpLocations = self::gbpLocationsView(is_array($rawLocations) ? $rawLocations : []);
            }
        }

        View::render('dashboard/review_monitoring', [
            'title' => 'Google review monitoring',
            'business' => $biz,
            'locked' => false,
            'configured' => $configured,
            'aiConfigured' => self::aiConfigured(),
            'connection' => $connection,
            'gbpLocations' => $gbpLocations,
            'sgLocations' => $this->sgLocations($bid),
            'unavailable' => $unavailable,
        ], 'layouts/app');
    }

    /** This shop's own locations, for the mapping selects. */
    private function sgLocations(int $bid): array
    {
        try {
            return DB::all(
                'SELECT id, name, city, state FROM locations WHERE business_id=? AND is_active=1 ORDER BY name, id',
                [$bid]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /**
     * The connection row, whitelisted down to what a screen may show.
     * Tokens — encrypted or not — never leave the service layer through
     * this controller, whatever keys the row happens to carry.
     */
    private static function connectionView(array $row): array
    {
        return [
            'email' => self::pick($row, ['google_email', 'account_email', 'email', 'google_account_email']),
            'account_name' => self::pick($row, ['google_account_name', 'account_name', 'name']),
            'status' => self::pick($row, ['status', 'state']),
            'connected_at' => self::pick($row, ['connected_at', 'created_at']),
            'last_synced_at' => self::pick($row, ['last_synced_at', 'last_sync_at']),
            'last_error' => ($e = self::pick($row, ['last_error', 'error', 'last_sync_error']))
                ? self::safeError($e) : null,
        ];
    }

    /**
     * Google listings normalised for the view. The service contract fixes
     * the review rows more tightly than the location rows, so each field
     * accepts the plausible spellings and the view only ever sees one.
     * 'key' is what the mapping form sends back as gbp_location_id.
     */
    private static function gbpLocationsView(array $rows): array
    {
        // Tolerate a wrapped list as well as the list itself.
        foreach (['locations', 'items', 'data'] as $wrap) {
            if (isset($rows[$wrap]) && is_array($rows[$wrap])) { $rows = $rows[$wrap]; break; }
        }
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) continue;
            $address = self::pick($row, ['address', 'formatted_address', 'storefront_address', 'address_line']);
            if (is_array($address)) $address = implode(', ', array_filter(array_map('strval', $address)));
            $sync = self::pick($row, ['sync_enabled', 'sync', 'is_syncing', 'syncing', 'enabled']);
            $out[] = [
                'key' => (string)(self::pick($row, ['gbp_location_id', 'google_location_id', 'resource_name', 'id']) ?? ''),
                'row_id' => isset($row['id']) ? (int)$row['id'] : null,
                'title' => (string)(self::pick($row, ['title', 'location_title', 'name', 'location_name']) ?? 'Google listing'),
                'address' => $address ? (string)$address : null,
                'location_id' => isset($row['location_id']) && $row['location_id'] !== null && $row['location_id'] !== ''
                    ? (int)$row['location_id'] : null,
                'sync' => $sync === null ? false : (bool)(is_numeric($sync) ? (int)$sync : $sync),
                'last_synced_at' => self::pick($row, ['last_synced_at', 'last_sync_at', 'synced_at']),
                'last_error' => ($e = self::pick($row, ['last_sync_error', 'last_error', 'sync_error', 'error']))
                    ? self::safeError($e) : null,
                'maps_url' => self::pick($row, ['listing_url', 'maps_url', 'google_maps_url', 'maps_uri', 'new_review_uri', 'review_url'])
                    ?? (!empty($row['place_id'])
                        ? 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode((string)$row['place_id']) : null),
                'place_id' => $row['place_id'] ?? null,
                'raw' => $row,
            ];
        }
        return $out;
    }

    // ------------------------------------------------------------------
    // OAuth: connect + callback
    // ------------------------------------------------------------------

    /** URL-safe base64 without padding, as PKCE requires. */
    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }

    /**
     * Start Google sign-in. State (CSRF for the callback) and the PKCE
     * verifier live in the session, bound to this user and this shop, for
     * ten minutes. The session cookie is SameSite=Lax, so it survives the
     * top-level GET back from Google — a Strict cookie would break this.
     */
    public function connect(): void
    {
        $biz = $this->biz();
        $this->guard($biz);
        if (!self::googleConfigured()) {
            flash('warning', 'Google review monitoring isn\'t switched on yet — Google hasn\'t approved '
                . 'StampGrowth for Business Profile access, so there\'s no sign-in to start. '
                . 'Your review alerts keep working in the meantime, and this page will offer the real '
                . 'connection the day approval lands.');
            redirect('/dashboard/review-monitoring');
        }

        $state = bin2hex(random_bytes(32));
        $verifier = self::base64Url(random_bytes(64)); // 86 chars, inside PKCE's 43–128
        $challenge = self::base64Url(hash('sha256', $verifier, true));
        $_SESSION[self::OAUTH_SESSION] = [
            'state' => $state,
            'verifier' => $verifier,
            'business_id' => (int)$biz['id'],
            'user_id' => (int)(Auth::user()['id'] ?? 0),
            'at' => time(),
        ];

        try {
            $url = (string)GoogleBusinessService::authUrl($state, $challenge);
        } catch (\Throwable $e) {
            error_log('google oauth authUrl failed: ' . self::safeError($e->getMessage()));
            $url = '';
        }
        if (!str_starts_with($url, 'https://')) {
            unset($_SESSION[self::OAUTH_SESSION]);
            flash('danger', 'The Google sign-in link couldn\'t be built, so nothing started. '
                . 'That\'s a StampGrowth setup problem, not anything you did — please try again shortly, '
                . 'and tell support if it keeps happening.');
            redirect('/dashboard/review-monitoring');
        }
        redirect($url);
    }

    /**
     * Google sends the owner back here. Every failure path says what
     * happened in owner words and leaves the shop exactly as it was; codes
     * and tokens appear in no flash, no log and no audit row.
     */
    public function callback(): void
    {
        $handshake = $_SESSION[self::OAUTH_SESSION] ?? null;
        // Single use, whatever happens next: a replayed callback finds nothing.
        unset($_SESSION[self::OAUTH_SESSION]);

        $biz = $this->biz(); // login + owner + active shop, as everywhere else
        $bid = (int)$biz['id'];
        $back = '/dashboard/review-monitoring';

        if (!is_array($handshake) || time() - (int)($handshake['at'] ?? 0) > self::OAUTH_TTL) {
            flash('warning', 'That Google sign-in had expired or didn\'t start from this browser, so we didn\'t '
                . 'accept it. Nothing changed — press Connect on the monitoring page and the whole thing takes a minute.');
            redirect($back);
        }
        if ((int)($handshake['business_id'] ?? 0) !== $bid
            || (int)($handshake['user_id'] ?? 0) !== (int)(Auth::user()['id'] ?? 0)) {
            flash('warning', 'The Google sign-in was started for a different shop or a different login than the one '
                . 'you\'re in now, so we didn\'t attach it anywhere. Switch to the shop you meant and connect from there.');
            redirect($back);
        }
        $state = (string)($_GET['state'] ?? '');
        if ($state === '' || !hash_equals((string)$handshake['state'], $state)) {
            error_log('google oauth callback rejected: state mismatch for business ' . $bid);
            flash('danger', 'Google\'s reply didn\'t match the sign-in this browser started, so we refused it. '
                . 'That check exists to stop someone else attaching their Google account to your shop. '
                . 'Nothing changed; please start the connection again from the monitoring page.');
            redirect($back);
        }
        if (!empty($_GET['error'])) {
            $denied = (string)$_GET['error'] === 'access_denied';
            flash('warning', $denied
                ? 'You closed Google\'s permission screen without approving, so nothing is connected and Google '
                  . 'shared nothing with us. That\'s a perfectly good answer — the Connect button will still be '
                  . 'here if you change your mind, and review alerts carry on either way.'
                : 'Google couldn\'t finish the sign-in (' . self::safeError($_GET['error']) . '), so nothing is '
                  . 'connected. Please try once more; if Google keeps refusing, the account you picked may not '
                  . 'manage a Business Profile.');
            redirect($back);
        }
        $code = (string)($_GET['code'] ?? '');
        if ($code === '' || !self::googleConfigured()) {
            flash('danger', 'Google sent you back without a sign-in code we can use, so nothing is connected. '
                . 'Please start again from the monitoring page.');
            redirect($back);
        }
        // The plan may have changed while the owner was at Google; the
        // guard on connect() isn't enough on its own.
        $this->guard($biz);

        try {
            $exchange = GoogleBusinessService::exchangeCode($code, (string)$handshake['verifier']);
        } catch (\Throwable $e) {
            error_log('google oauth exchange failed for business ' . $bid . ': ' . self::safeError($e->getMessage()));
            $exchange = null;
        }
        [$ok, $error] = self::result($exchange);
        $tokens = is_array($exchange)
            ? (isset($exchange['tokens']) && is_array($exchange['tokens']) ? $exchange['tokens'] : $exchange)
            : [];
        if (!$ok || empty($tokens['access_token'])) {
            flash('danger', 'Google approved the sign-in, but trading that approval for access failed'
                . ($error ? ' (' . $error . ')' : '') . '. Nothing is connected and no access was stored. '
                . 'This is usually temporary — please try connecting again in a few minutes.');
            redirect($back);
        }

        try {
            $stored = (bool)GoogleBusinessService::storeConnection(
                $bid, $tokens, isset(Auth::user()['id']) ? (int)Auth::user()['id'] : null);
        } catch (\Throwable $e) {
            error_log('google oauth store failed for business ' . $bid . ': ' . self::safeError($e->getMessage()));
            $stored = false;
        }
        if (!$stored) {
            flash('danger', 'Google approved the sign-in, but we couldn\'t save the connection — the database '
                . 'update for review monitoring may not have run yet. Nothing was stored, so please try again '
                . 'later rather than approving Google over and over.');
            redirect($back);
        }
        AuditService::log('review_monitoring.connected', $bid, 'business', $bid);

        // Discovery is a courtesy, not part of the connection: a shop whose
        // listing list fails to load is still connected, and the page
        // offers a refresh button instead of pretending otherwise.
        [$discovered, $discoverFailed] = $this->tryCall(
            fn() => GoogleBusinessService::discoverLocations($bid), []);
        [$discoverOk, $discoverError] = $discoverFailed ? [false, null] : self::result($discovered);
        $count = $discoverOk ? count(self::gbpLocationsView(is_array($discovered) ? $discovered : [])) : 0;

        if (!$discoverOk) {
            flash('warning', 'Your Google account is connected, but we couldn\'t list its Business Profile '
                . 'listings just now' . ($discoverError ? ' (' . $discoverError . ')' : '') . '. '
                . 'Use "Refresh Google listings" below in a minute or two — you won\'t need to sign in again.');
        } elseif ($count === 0) {
            flash('warning', 'Your Google account is connected, but it doesn\'t manage any Business Profile '
                . 'listings we can see. That usually means the shop\'s listing belongs to a different Google '
                . 'login. Disconnect below and connect the account that manages the listing, or ask whoever '
                . 'owns it to add you as a manager in Google first.');
        } else {
            flash('success', 'Connected. Google shows ' . $count . ' listing' . ($count === 1 ? '' : 's')
                . ' on this account — map each one to a StampGrowth location below and switch syncing on, '
                . 'and reviews start arriving in your Google reviews inbox. Nothing syncs until you say so.');
        }
        redirect($back);
    }

    // ------------------------------------------------------------------
    // Connection writes: discover, map, sync, disconnect
    // ------------------------------------------------------------------

    /** Shared preamble: CSRF, owner, plan, and a platform that's switched on. */
    private function readyBiz(): array
    {
        Csrf::guard();
        $biz = $this->biz();
        $this->guard($biz);
        if (!self::googleConfigured()) {
            flash('warning', 'Google review monitoring isn\'t switched on yet, so there\'s nothing to change. '
                . 'Your review alerts are the working version until Google approves access.');
            redirect('/dashboard/review-monitoring');
        }
        return $biz;
    }

    public function discover(): void
    {
        $biz = $this->readyBiz();
        $bid = (int)$biz['id'];
        [$discovered, $failed] = $this->tryCall(fn() => GoogleBusinessService::discoverLocations($bid), []);
        [$ok, $error] = $failed ? [false, null] : self::result($discovered);
        if (!$ok) {
            flash('danger', 'We couldn\'t refresh your Google listings' . ($error ? ' (' . $error . ')' : '')
                . '. Your connection and mappings are untouched — if this keeps happening, Google may have '
                . 'revoked the access, and disconnecting and reconnecting fixes that.');
            redirect('/dashboard/review-monitoring');
        }
        $count = count(self::gbpLocationsView(is_array($discovered) ? $discovered : []));
        flash('success', $count === 0
            ? 'Google still shows no Business Profile listings on the connected account. The listing probably '
              . 'belongs to a different Google login — disconnect and connect that one instead.'
            : 'Google shows ' . $count . ' listing' . ($count === 1 ? '' : 's')
              . ' on this account. Mappings you\'d already made stayed as they were.');
        redirect('/dashboard/review-monitoring');
    }

    public function mapLocation(): void
    {
        $biz = $this->readyBiz();
        $bid = (int)$biz['id'];
        $gbpId = trim((string)input('gbp_location_id'));
        $locationId = int_input('location_id') ?: null;
        $sync = (bool)input('sync');

        if ($gbpId === '') {
            flash('warning', 'That form didn\'t say which Google listing it meant, so nothing changed.');
            redirect('/dashboard/review-monitoring');
        }
        // Tenant check here as well as in the service: a hand-edited form
        // must not be able to map this listing onto someone else's location.
        if ($locationId !== null) {
            $owned = null;
            try {
                $owned = DB::one('SELECT id, name FROM locations WHERE id=? AND business_id=? AND is_active=1',
                    [$locationId, $bid]);
            } catch (\Throwable $e) { $owned = null; }
            if (!$owned) {
                flash('warning', 'That StampGrowth location isn\'t one of this shop\'s active locations, so nothing changed.');
                redirect('/dashboard/review-monitoring');
            }
        }

        try {
            $done = (bool)GoogleBusinessService::mapLocation($bid, (int)$gbpId, $locationId, $sync);
        } catch (\Throwable $e) {
            error_log('google location mapping failed for business ' . $bid . ': ' . self::safeError($e->getMessage()));
            $done = false;
        }
        if (!$done) {
            flash('danger', 'That mapping couldn\'t be saved — the listing may have left the connected Google '
                . 'account, or the database update hasn\'t run yet. Refresh the listings and try again.');
            redirect('/dashboard/review-monitoring');
        }
        AuditService::log('review_monitoring.location_mapped', $bid, 'business', $bid,
            ['location_id' => $locationId, 'sync' => $sync ? 1 : 0]);
        flash('success', 'Saved. ' . ($sync
            ? 'This listing syncs on the regular schedule from now on, and "Sync now" below pulls its reviews '
              . 'straight away if you don\'t feel like waiting.'
            : 'Syncing is off for this listing, so we won\'t fetch its reviews. The mapping stays saved for '
              . 'whenever you switch it back on.'));
        redirect('/dashboard/review-monitoring');
    }

    /**
     * Sync now: one listing when the form names one, every syncing listing
     * otherwise. A short cooldown keeps an impatient double-click from
     * spending Google quota that the scheduled sync needs.
     */
    public function sync(): void
    {
        $biz = $this->readyBiz();
        $bid = (int)$biz['id'];
        $wanted = trim((string)input('gbp_location_id'));

        $last = (int)($_SESSION['_google_manual_sync'][$bid] ?? 0);
        if (time() - $last < self::SYNC_COOLDOWN) {
            flash('warning', 'A sync ran less than a minute ago, so this one didn\'t. Google limits how often '
                . 'anyone may ask, and the scheduled sync needs its share — give it a minute, or check the inbox: '
                . 'the last run may already have brought in what you\'re looking for.');
            redirect('/dashboard/review-monitoring');
        }

        [$rawLocations, $failed] = $this->tryCall(fn() => GoogleBusinessService::locations($bid), []);
        $locations = self::gbpLocationsView(is_array($rawLocations) ? $rawLocations : []);
        $targets = $wanted !== ''
            ? array_values(array_filter($locations, fn($l) => $l['key'] === $wanted))
            : array_values(array_filter($locations, fn($l) => $l['sync']));

        if ($failed || !$locations) {
            flash('warning', 'There are no Google listings to sync yet. Refresh the listings first, then switch '
                . 'syncing on for the ones you want watched.');
            redirect('/dashboard/review-monitoring');
        }
        if (!$targets) {
            flash('warning', $wanted !== ''
                ? 'That listing isn\'t on the connected Google account anymore, so nothing synced. Refresh the listings to see what Google shows now.'
                : 'Syncing is switched off for every listing, so there was nothing to sync. Switch it on for at '
                  . 'least one listing below — we won\'t fetch reviews you didn\'t ask for.');
            redirect('/dashboard/review-monitoring');
        }

        $_SESSION['_google_manual_sync'][$bid] = time();
        $okCount = 0;
        $imported = 0;
        $firstError = null;
        foreach ($targets as $target) {
            try {
                $result = GoogleBusinessService::syncLocation($target['raw']);
            } catch (\Throwable $e) {
                error_log('google manual sync failed for business ' . $bid . ': ' . self::safeError($e->getMessage()));
                $result = null;
            }
            [$ok, $error] = self::result($result);
            if ($ok) {
                $okCount++;
                if (is_array($result)) {
                    $imported += (int)(self::pick($result,
                        ['imported', 'new_reviews', 'created', 'fetched', 'reviews', 'count']) ?? 0);
                }
            } elseif ($firstError === null) {
                $firstError = $error;
            }
        }
        AuditService::log('review_monitoring.manual_sync', $bid, 'business', $bid,
            ['listings' => count($targets), 'ok' => $okCount]);

        if ($okCount === 0) {
            flash('danger', 'The sync didn\'t go through' . ($firstError ? ' (' . $firstError . ')' : '')
                . '. Nothing was lost — the scheduled sync will try again on its own, and if Google has revoked '
                . 'the access, disconnecting and reconnecting is the fix.');
        } elseif ($okCount < count($targets)) {
            flash('warning', $okCount . ' of ' . count($targets) . ' listings synced; the rest hit a problem'
                . ($firstError ? ' (' . $firstError . ')' : '') . ' and will retry on the schedule. '
                . 'Whatever arrived is in your Google reviews inbox now.');
        } else {
            flash('success', 'Synced ' . $okCount . ' listing' . ($okCount === 1 ? '' : 's') . '.'
                . ($imported > 0
                    ? ' The inbox has the latest reviews, reply state included.'
                    : ' If the inbox looks unchanged, that\'s Google saying there\'s nothing new since the last check.'));
        }
        redirect('/dashboard/review-monitoring');
    }

    public function disconnect(): void
    {
        $biz = $this->readyBiz();
        $bid = (int)$biz['id'];
        try {
            $done = (bool)GoogleBusinessService::disconnect($bid);
        } catch (\Throwable $e) {
            error_log('google disconnect failed for business ' . $bid . ': ' . self::safeError($e->getMessage()));
            $done = false;
        }
        if ($done) {
            AuditService::log('review_monitoring.disconnected', $bid, 'business', $bid);
            unset($_SESSION['_google_manual_sync'][$bid]);
        }
        flash($done ? 'success' : 'danger', $done
            ? 'Disconnected. StampGrowth no longer holds Google access for this shop, nothing will sync, and '
              . 'the synced listings and reviews were removed from StampGrowth along with the connection. '
              . 'Reviews and replies already on Google stay exactly where they are — disconnecting here never '
              . 'deletes anything from your listing — and your interim review alerts keep watching the public totals.'
            : 'We couldn\'t remove the connection just now, so treat it as still connected. Please try again, '
              . 'and know you can always revoke StampGrowth from Google\'s own third-party access page, which '
              . 'cuts the access off at Google\'s end whatever our database thinks.');
        redirect('/dashboard/review-monitoring');
    }

    // ------------------------------------------------------------------
    // Google reviews inbox
    // ------------------------------------------------------------------

    /** The inbox filters, whitelisted, from the query or a form's hidden fields. */
    private function filters(): array
    {
        $rating = (string)input('rating', 'all');
        $status = (string)input('status', 'all');
        return [
            'rating' => in_array($rating, self::RATINGS, true) ? $rating : 'all',
            'status' => in_array($status, self::STATUSES, true) ? $status : 'all',
            'location' => trim((string)input('location', '')),
        ];
    }

    private function inboxUrl(array $filters, ?int $anchorReviewId = null): string
    {
        $query = array_filter([
            'rating' => $filters['rating'] !== 'all' ? $filters['rating'] : null,
            'status' => $filters['status'] !== 'all' ? $filters['status'] : null,
            'location' => $filters['location'] !== '' ? $filters['location'] : null,
        ], fn($v) => $v !== null);
        return '/dashboard/google-reviews' . ($query ? '?' . http_build_query($query) : '')
            . ($anchorReviewId ? '#review-' . $anchorReviewId : '');
    }

    /** Stars as an int, whether the row carries 5, "5" or Google's "FIVE". */
    private static function stars($value): ?int
    {
        if ($value === null || $value === '') return null;
        if (is_numeric($value)) {
            $stars = (int)round((float)$value);
            return $stars >= 1 && $stars <= 5 ? $stars : null;
        }
        $map = ['ONE' => 1, 'TWO' => 2, 'THREE' => 3, 'FOUR' => 4, 'FIVE' => 5];
        return $map[strtoupper(trim((string)$value))] ?? null;
    }

    /** Has this review been answered, by reply text or by state? */
    private static function replied(array $review): bool
    {
        if (trim((string)($review['reply_comment'] ?? '')) !== '') return true;
        $state = strtolower((string)($review['reply_state'] ?? ''));
        return in_array($state, ['replied', 'posted', 'approved', 'published', 'pending'], true);
    }

    /**
     * Does a review belong to the selected Google listing? The review row
     * may identify its listing by Google id, by the mapped StampGrowth
     * location, or only by title, so match in that order of trust and stop
     * at the first identifier the row actually carries — matching on all of
     * them at once is how two listings with colliding ids would bleed into
     * each other's filter.
     */
    private static function reviewAtLocation(array $review, array $listing): bool
    {
        $gbpId = self::pick($review, ['gbp_location_id', 'google_location_id', 'gbp_location_row_id']);
        if ($gbpId !== null) {
            return (string)$gbpId === $listing['key']
                || ($listing['row_id'] !== null && (string)$gbpId === (string)$listing['row_id']);
        }
        if (isset($review['location_id']) && $review['location_id'] !== null && $review['location_id'] !== '') {
            $locationId = (int)$review['location_id'];
            // location_id is the mapped StampGrowth location in the contract;
            // an unmapped listing has none, so fall through to the title
            // rather than making its reviews unfilterable.
            if ($listing['location_id'] !== null) return $locationId === $listing['location_id'];
            if ($listing['row_id'] !== null && $locationId === $listing['row_id']) return true;
        }
        $title = self::pick($review, ['location_title', 'location_name']);
        return $title !== null && (string)$title === $listing['title'];
    }

    public function inbox(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        $configured = self::googleConfigured();
        $base = [
            'title' => 'Google reviews',
            'business' => $biz,
            'configured' => $configured,
            'aiConfigured' => self::aiConfigured(),
            'replyMax' => self::REPLY_MAX,
            'inboxLimit' => self::INBOX_LIMIT,
        ];

        if (!PlanService::hasFeature($bid, self::FEATURE)) {
            UpgradePromptService::logShown($bid, self::FEATURE, 'locked_feature');
            View::render('dashboard/google_reviews', $base + ['locked' => true], 'layouts/app');
            return;
        }
        if (!$configured) {
            View::render('dashboard/google_reviews', $base + ['locked' => false], 'layouts/app');
            return;
        }

        [$rawConnection, $connectionFailed] = $this->tryCall(
            fn() => GoogleBusinessService::connection($bid), null);
        $connection = is_array($rawConnection) ? self::connectionView($rawConnection) : null;
        if ($connection === null) {
            View::render('dashboard/google_reviews', $base + [
                'locked' => false,
                'connection' => null,
                'unavailable' => $connectionFailed,
            ], 'layouts/app');
            return;
        }

        $filters = $this->filters();
        [$rawLocations, $locationsFailed] = $this->tryCall(
            fn() => GoogleBusinessService::locations($bid), []);
        $listings = self::gbpLocationsView(is_array($rawLocations) ? $rawLocations : []);
        $selected = null;
        foreach ($listings as $listing) {
            if ($filters['location'] !== '' && $listing['key'] === $filters['location']) $selected = $listing;
        }
        if ($filters['location'] !== '' && $selected === null) $filters['location'] = '';

        // Ask the service to filter, then filter again here. The SQL does
        // the real work; the PHP pass is cheap insurance that an inbox tab
        // never quietly shows something its label excludes.
        $serviceFilters = ['limit' => self::INBOX_LIMIT];
        if (is_numeric($filters['rating'])) {
            $serviceFilters['stars'] = [(int)$filters['rating']];
        } elseif ($filters['rating'] === 'high') {
            $serviceFilters['stars'] = [4, 5];
        } elseif ($filters['rating'] === 'low') {
            $serviceFilters['stars'] = [1, 2, 3];
        }
        if ($filters['status'] !== 'all') {
            $serviceFilters['needs_response'] = $filters['status'] === 'needs_response';
        }
        if ($selected !== null) {
            // The listing id alone: adding the mapped location_id would AND
            // the two, and a listing remapped since its reviews synced
            // shouldn't vanish from its own filter.
            $serviceFilters['gbp_location_id'] = (int)$selected['key'];
        }

        [$rawReviews, $reviewsFailed] = $this->tryCall(
            fn() => GoogleBusinessService::reviews($bid, $serviceFilters), []);
        foreach (['reviews', 'items', 'data'] as $wrap) {
            if (is_array($rawReviews) && isset($rawReviews[$wrap]) && is_array($rawReviews[$wrap])) {
                $rawReviews = $rawReviews[$wrap];
                break;
            }
        }
        $reviews = [];
        foreach (is_array($rawReviews) ? $rawReviews : [] as $review) {
            if (!is_array($review) || empty($review['id'])) continue;
            $review['stars'] = self::stars($review['stars'] ?? $review['rating'] ?? $review['star_rating'] ?? null);
            $review['_replied'] = self::replied($review);
            $review['_purged'] = !empty($review['content_purged_at']);
            if (is_numeric($filters['rating']) && $review['stars'] !== (int)$filters['rating']) continue;
            if ($filters['rating'] === 'high' && ($review['stars'] === null || $review['stars'] < 4)) continue;
            if ($filters['rating'] === 'low' && ($review['stars'] === null || $review['stars'] > 3)) continue;
            if ($filters['status'] === 'needs_response' && $review['_replied']) continue;
            if ($filters['status'] === 'replied' && !$review['_replied']) continue;
            if ($selected !== null && !self::reviewAtLocation($review, $selected)) continue;
            // Title and a Maps link from the listing, when the review row
            // doesn't carry them: the purged-text state needs somewhere
            // honest to send the owner, and the listing's Place ID is it.
            foreach ($listings as $listing) {
                if (self::reviewAtLocation($review, $listing)) {
                    if (empty($review['location_title'])) $review['location_title'] = $listing['title'];
                    if (empty($review['google_url'])) $review['google_url'] = $review['listing_url'] ?? $listing['maps_url'];
                    break;
                }
            }
            $reviews[] = $review;
        }

        [$rawStats, $statsFailed] = $this->tryCall(fn() => GoogleBusinessService::stats($bid), []);
        $ai = $this->aiState($bid);

        View::render('dashboard/google_reviews', $base + [
            'locked' => false,
            'connection' => $connection,
            'listings' => $listings,
            'filters' => $filters,
            'reviews' => $reviews,
            'stats' => self::statsView(is_array($rawStats) ? $rawStats : []),
            'ai' => $ai,
            'replyText' => $this->replyText($bid),
            'unavailable' => $locationsFailed || $reviewsFailed || $statsFailed,
        ], 'layouts/app');
    }

    /** Stats normalised; nulls stay null so the view can say "—", not invent a zero. */
    private static function statsView(array $stats): array
    {
        $average = self::pick($stats, ['average_stars', 'avg_stars', 'average', 'avg_rating', 'average_rating']);
        $distribution = [];
        $rawDistribution = $stats['by_stars'] ?? $stats['distribution'] ?? $stats['stars'] ?? [];
        if (is_array($rawDistribution)) {
            foreach ($rawDistribution as $stars => $count) {
                // Either [5 => 12, ...] or a list of ['stars' => 5, 'count' => 12].
                if (is_array($count)) {
                    $stars = $count['stars'] ?? $count['rating'] ?? $stars;
                    $count = $count['count'] ?? $count['total'] ?? 0;
                }
                $stars = self::stars($stars);
                if ($stars !== null) $distribution[$stars] = (int)$count;
            }
        }
        $int = fn($v) => $v === null ? null : (int)$v;
        return [
            'total' => $int(self::pick($stats, ['total', 'reviews', 'total_reviews', 'count'])),
            'average' => $average === null ? null : (float)$average,
            'needs_response' => $int(self::pick($stats,
                ['needs_response', 'unanswered', 'without_reply', 'awaiting_reply', 'unreplied'])),
            'replied' => $int(self::pick($stats, ['replied', 'responded', 'with_reply', 'answered'])),
            'last_30_days' => $int(self::pick($stats,
                ['velocity_30d', 'last_30_days', 'reviews_30d', 'this_month', 'recent', 'new_30_days'])),
            'by_stars' => $distribution,
            'last_synced_at' => self::pick($stats, ['last_synced_at', 'last_sync_at']),
            'response_rate' => isset($stats['response_rate']) ? (float)$stats['response_rate'] : null,
            'previous_30_days' => $int(self::pick($stats, ['previous_30d'])),
            'per_location' => is_array($stats['per_location'] ?? null) ? $stats['per_location'] : [],
        ];
    }

    // ------------------------------------------------------------------
    // AI drafts: settings, usage, drafting
    // ------------------------------------------------------------------

    /**
     * Everything the inbox needs to talk about AI honestly: whether it's
     * switched on, the owner's voice settings, and this month's usage
     * against the plan limit (GROWTH 50, PREMIUM 300 — the service owns
     * the numbers, this only displays them).
     */
    private function aiState(int $bid): array
    {
        $state = ['configured' => self::aiConfigured(), 'settings' => [], 'used' => null,
                  'limit' => null, 'remaining' => null, 'provider' => null, 'unavailable' => false];
        if (!$state['configured']) return $state;

        [$settings, $failed] = $this->tryCall(fn() => AiReplyService::settings($bid), []);
        $state['unavailable'] = $failed;
        $settings = is_array($settings) ? $settings : [];
        $state['settings'] = [
            'tone' => (string)(self::pick($settings, ['tone', 'voice', 'style']) ?? 'warm'),
            'sign_off' => (string)(self::pick($settings, ['sign_off', 'signature', 'signoff']) ?? ''),
            'low_rating_contact' => (string)(self::pick($settings,
                ['low_rating_contact', 'contact', 'complaints_contact']) ?? ''),
        ];
        $state['provider'] = self::pick($settings, ['provider', 'ai_provider', 'model']);

        [$usage, $failed] = $this->tryCall(fn() => AiReplyService::usage($bid), []);
        $state['unavailable'] = $state['unavailable'] || $failed;
        $usage = is_array($usage) ? $usage : [];
        [$limit] = $this->tryCall(fn() => AiReplyService::limitFor($bid), null);
        $used = self::pick($usage, ['used', 'count', 'drafts', 'drafts_used', 'drafts_this_month', 'this_month']);
        $state['used'] = $used === null ? null : (int)$used;
        $usageLimit = self::pick($usage, ['limit', 'monthly_limit', 'quota']);
        $state['limit'] = $usageLimit !== null ? (int)$usageLimit
            : ($limit === null ? null : (int)$limit);
        $remaining = self::pick($usage, ['remaining', 'left']);
        $state['remaining'] = $remaining !== null ? (int)$remaining
            : ($state['used'] !== null && $state['limit'] !== null
                ? max(0, $state['limit'] - $state['used']) : null);
        $state['provider'] = $state['provider'] ?? self::pick($usage, ['provider', 'ai_provider', 'model']);
        return $state;
    }

    public function aiSettingsSave(): void
    {
        $biz = $this->readyBiz();
        $bid = (int)$biz['id'];
        $filters = $this->filters();
        if (!self::aiConfigured()) {
            flash('warning', 'AI reply drafts aren\'t switched on yet, so there are no voice settings to save. '
                . 'Writing replies yourself works exactly the same either way.');
            redirect($this->inboxUrl($filters));
        }

        $tones = ['warm', 'friendly', 'professional', 'concise', 'brief', 'playful', 'formal', 'casual'];
        $tone = (string)input('tone', 'warm');
        $tone = in_array($tone, $tones, true) ? $tone : 'warm';
        $signOff = self::clip(trim((string)input('sign_off')), 190);
        $contact = self::clip(trim((string)input('low_rating_contact')), 255);

        try {
            // Canonical keys plus their aliases: the service whitelists what
            // it stores, and a voice form that silently saves nothing
            // because of a key spelling would be worse than a few extras.
            $result = AiReplyService::saveSettings($bid, [
                'tone' => $tone, 'voice' => $tone,
                'sign_off' => $signOff, 'signature' => $signOff,
                'low_rating_contact' => $contact,
            ]);
        } catch (\Throwable $e) {
            error_log('ai reply settings failed for business ' . $bid . ': ' . self::safeError($e->getMessage()));
            $result = null;
        }
        [$ok, $error] = self::result($result === null ? false : $result);
        // A service that returns nothing on success shouldn't read as failure.
        if ($result === null && !isset($e)) $ok = true;
        flash($ok ? 'success' : 'danger', $ok
            ? 'Voice settings saved. New drafts will use them; drafts already sitting in a reply box won\'t '
              . 'change behind your back, and nothing posts itself either way.'
            : 'Your voice settings couldn\'t be saved' . ($error ? ' (' . $error . ')' : '')
              . ', so drafts keep using whatever was there before.');
        redirect($this->inboxUrl($filters));
    }

    /** Reply-box text for this shop, pruned of anything stale. */
    private function replyText(int $bid): array
    {
        $all = $_SESSION[self::REPLY_SESSION] ?? [];
        $out = [];
        foreach (is_array($all) ? $all : [] as $key => $entry) {
            if (!is_array($entry) || time() - (int)($entry['at'] ?? 0) > self::REPLY_TTL) {
                unset($_SESSION[self::REPLY_SESSION][$key]);
                continue;
            }
            if ((int)($entry['business_id'] ?? 0) === $bid) $out[(int)$entry['review_id']] = $entry;
        }
        return $out;
    }

    private function keepReplyText(int $bid, int $reviewId, string $text, string $source): void
    {
        $_SESSION[self::REPLY_SESSION][$bid . ':' . $reviewId] = [
            'business_id' => $bid, 'review_id' => $reviewId,
            'text' => $text, 'source' => $source, 'at' => time(),
        ];
        // A session isn't a filing cabinet; keep the recent handful.
        if (count($_SESSION[self::REPLY_SESSION]) > 20) {
            $_SESSION[self::REPLY_SESSION] = array_slice($_SESSION[self::REPLY_SESSION], -20, null, true);
        }
    }

    private function forgetReplyText(int $bid, int $reviewId): void
    {
        unset($_SESSION[self::REPLY_SESSION][$bid . ':' . $reviewId]);
    }

    /** One review of this shop's, or null. Tenant scoping is the service's, checked again here. */
    private function reviewOrNull(int $bid, int $reviewId): ?array
    {
        [$review] = $this->tryCall(fn() => GoogleBusinessService::review($bid, $reviewId), null);
        if (!is_array($review) || empty($review['id'])) return null;
        if (isset($review['business_id']) && (int)$review['business_id'] !== $bid) return null;
        $review['stars'] = self::stars($review['stars'] ?? $review['rating'] ?? $review['star_rating'] ?? null);
        return $review;
    }

    /**
     * Ask for an AI draft and put it in the reply box — nowhere else. The
     * owner's own writing is never overwritten and never costs a draft:
     * if the box already holds their words, we keep them and say why.
     */
    public function draft(array $params): void
    {
        $biz = $this->readyBiz();
        $bid = (int)$biz['id'];
        $reviewId = (int)$params['id'];
        $filters = $this->filters();
        $back = $this->inboxUrl($filters, $reviewId);

        if (!self::aiConfigured()) {
            flash('warning', 'AI reply drafts aren\'t switched on yet, so no draft was made and nothing was '
                . 'sent anywhere. The reply box works as a plain reply box in the meantime.');
            redirect($back);
        }
        $review = $this->reviewOrNull($bid, $reviewId);
        if ($review === null) {
            flash('warning', 'That review wasn\'t found in this shop, so no draft was made.');
            redirect($this->inboxUrl($filters));
        }
        // Purged text is the one case a draft can't help with: the review
        // said something, we just aren't allowed to keep it, and a reply
        // drafted blind could apologise for the wrong thing entirely. A
        // stars-only review is different — there's genuinely nothing to
        // misread — so those still draft fine.
        if (!empty($review['content_purged_at'])) {
            flash('warning', 'That review\'s text aged past the 30 days Google lets us keep it without a fresh sync, so there\'s '
                . 'nothing here to draft from. A reply invented blind could apologise for the wrong thing, '
                . 'so we didn\'t spend one of your monthly drafts on it — read it on Google first, then '
                . 'the reply box below still works.');
            redirect($back);
        }

        $typed = trim((string)input('comment'));
        $kept = $this->replyText($bid)[$reviewId] ?? null;
        if ($typed !== '' && $typed !== trim((string)($kept['text'] ?? ''))) {
            $this->keepReplyText($bid, $reviewId, $typed, 'owner');
            flash('warning', 'You\'d already written something in that reply box, so we kept your words and '
                . 'didn\'t spend a draft overwriting them. Clear the box first if you\'d rather start from a draft.');
            redirect($back);
        }

        try {
            $draft = AiReplyService::draft($bid, $review, $biz);
        } catch (\Throwable $e) {
            error_log('ai draft failed for business ' . $bid . ': ' . self::safeError($e->getMessage()));
            $draft = null;
        }
        [$ok, $error] = self::result($draft);
        $text = is_array($draft) ? trim((string)(self::pick($draft, ['text', 'draft', 'reply']) ?? '')) : '';
        if (!$ok || $text === '') {
            flash('danger', 'The draft didn\'t come back' . ($error ? ' (' . $error . ')' : '')
                . '. Nothing was posted — drafts never post themselves — and a failed draft shouldn\'t count '
                . 'against your month. Try again in a moment, or just write the reply; you know the customer better anyway.');
            redirect($back);
        }
        $this->keepReplyText($bid, $reviewId, self::clip($text, self::REPLY_MAX), 'ai');
        AuditService::log('review_monitoring.ai_draft', $bid, 'google_review', $reviewId);
        flash('success', 'Draft\'s in the reply box below. Read it like a customer would — it can get facts '
            . 'wrong and it doesn\'t know what actually happened that day — edit anything you like, and it only '
            . 'reaches Google when you press Post reply.');
        redirect($back);
    }

    // ------------------------------------------------------------------
    // Posting a reply
    // ------------------------------------------------------------------

    public function reply(array $params): void
    {
        $biz = $this->readyBiz();
        $bid = (int)$biz['id'];
        $reviewId = (int)$params['id'];
        $filters = $this->filters();
        $back = $this->inboxUrl($filters, $reviewId);
        $comment = trim((string)input('comment'));

        if ($comment === '') {
            flash('warning', 'The reply box was empty, so nothing was posted. Google won\'t take a blank reply, and neither will we.');
            redirect($back);
        }
        if (strlen($comment) > self::REPLY_MAX) {
            $this->keepReplyText($bid, $reviewId, $comment, 'owner');
            flash('warning', 'That reply runs past ' . number_format(self::REPLY_MAX) . ' bytes (emoji count for several each), which is '
                . 'more than Google accepts. Your words are still in the box — trim them down and post again.');
            redirect($back);
        }
        $review = $this->reviewOrNull($bid, $reviewId);
        if ($review === null) {
            flash('warning', 'That review wasn\'t found in this shop, so nothing was posted.');
            redirect($this->inboxUrl($filters));
        }
        $wasReplied = self::replied($review);

        try {
            $result = GoogleBusinessService::postReply($bid, $reviewId, $comment);
        } catch (\Throwable $e) {
            error_log('google reply failed for business ' . $bid . ': ' . self::safeError($e->getMessage()));
            $result = null;
        }
        [$ok, $error] = self::result($result);
        if (!$ok) {
            // Never lose the owner's words to a Google hiccup.
            $this->keepReplyText($bid, $reviewId, $comment, 'owner');
            flash('danger', 'Google didn\'t accept the reply' . ($error ? ' (' . $error . ')' : '')
                . '. Your words are still in the box below, so nothing needs rewriting — wait a moment and post '
                . 'again, and if Google keeps refusing, the connection may need reconnecting on the monitoring page.');
            redirect($back);
        }
        $this->forgetReplyText($bid, $reviewId);
        AuditService::log('review_monitoring.reply_posted', $bid, 'google_review', $reviewId,
            ['edited' => $wasReplied ? 1 : 0]);
        flash('success', ($wasReplied ? 'Reply updated on Google.' : 'Reply posted to Google.')
            . ' Google sometimes takes a little while to show a new reply on the listing itself, '
            . 'so don\'t worry if the public page lags behind this inbox for a bit.');
        redirect($back);
    }

    // ------------------------------------------------------------------
    // Pub/Sub push notifications
    // ------------------------------------------------------------------

    /**
     * Google's Business Profile notifications arrive as Pub/Sub pushes.
     * No session and no CSRF here — Google has neither — so the shared
     * token is the whole gate, and it fails closed: no token, a wrong
     * token, or a backend that isn't switched on all get a 403 and no
     * processing. A handler failure answers 500 on purpose, because
     * Pub/Sub retries non-2xx deliveries and a dropped notification would
     * otherwise wait for the next scheduled sync.
     */
    public function pubsub(): void
    {
        $token = $_GET['token'] ?? $_SERVER['HTTP_X_GOOG_CHANNEL_TOKEN']
            ?? $_SERVER['HTTP_X_PUBSUB_TOKEN'] ?? null;
        if ($token === null && preg_match('/^Bearer\s+(.+)$/i', (string)($_SERVER['HTTP_AUTHORIZATION'] ?? ''), $m)) {
            $token = trim($m[1]);
        }

        $verified = false;
        if (class_exists(GoogleBusinessService::class)) {
            try {
                $verified = (bool)GoogleBusinessService::verifyPubSub($token !== null ? (string)$token : null);
            } catch (\Throwable $e) {
                error_log('google pubsub verification failed: ' . self::safeError($e->getMessage()));
                $verified = false;
            }
        }
        if (!$verified) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Forbidden']);
            return;
        }

        $payload = json_decode((string)file_get_contents('php://input'), true);
        if (!is_array($payload)) {
            // Malformed JSON won't get better on retry, but a 400 tells
            // Pub/Sub (and anyone debugging the subscription) the truth.
            http_response_code(400);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Invalid JSON']);
            return;
        }
        try {
            GoogleBusinessService::handlePubSub($payload);
        } catch (\Throwable $e) {
            error_log('google pubsub handler failed: ' . self::safeError($e->getMessage()));
            http_response_code(500);
            header('Content-Type: application/json');
            echo json_encode(['error' => 'Handler error']);
            return;
        }
        http_response_code(204);
    }
}
