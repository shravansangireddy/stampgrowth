<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * Google review collection (build 20261220a, migration 011).
 *
 * One neutral ask, the same for every customer: a Google review or private
 * feedback, their choice. Nothing here looks at a rating, so there is no
 * path by which a happy customer gets the Google link and an unhappy one
 * doesn't — that gating is what this service replaced. No reward, stamp or
 * discount is ever tied to clicking through or leaving a review.
 *
 * What we can honestly measure stops at the click. Google doesn't tell us
 * who reviewed or what they wrote, so `clicked_at` means "opened the Google
 * review page", never "reviewed". Copy built on stats() must say so.
 *
 * Everything DB-backed is fail-soft before migration 011 runs: reads return
 * empty/zero and createIfEligible() returns null, so deploying the code a
 * few minutes before the migration can't break stamps, redemptions or the
 * wallet.
 *
 * Phase 2 (build 20261220b, migration 012) adds the public side: the
 * /review/{slug} page behind counter QRs, NFC tags, receipts and wallet
 * links. A scan is a review_requests row like any other ask, only with
 * customer_id NULL, trigger 'public_page' and a salted visitor hash instead
 * of an identity, so one table still answers "how often did we ask and how
 * often did someone open Google". The page never asks how the visit went
 * before showing the Google button, joining the stamp card is never framed
 * as something you get for reviewing, and review_joins records only the
 * modest truth: this customer joined after visiting the review page.
 *
 * Webhooks follow the same restraint. review.requested fires for
 * customer-known and API-created asks, but not for public scans — a busy
 * counter QR would otherwise hammer an owner's endpoint with anonymous
 * events they can't act on. review.clicked fires on the first click of any
 * ask, public ones included, because "someone opened Google" is the signal
 * worth having and the per-visitor token cap keeps it honest. Payloads
 * carry ids, trigger, source, location and timestamps only: no name, email,
 * phone or comment ever leaves in a webhook.
 */
class ReviewService
{
    public const TRIGGERS = ['redemption', 'reward_unlocked', 'milestone', 'manual'];

    /**
     * Exact hosts a stored review link may point at. A review link has to be
     * a Google link, so anything else is rejected rather than trusted —
     * these URLs end up in a redirect we issue under our own domain
     * (/r/{token}), and an open redirect is not a feature.
     */
    public const GOOGLE_HOSTS = [
        'g.page',
        'search.google.com',
        'www.google.com',
        'google.com',
        'maps.app.goo.gl',
        'goo.gl',
        'maps.google.com',
        'business.google.com',
    ];

    public const DEFAULT_COOLDOWN_DAYS = 90;
    public const DEFAULT_MILESTONE_STAMPS = 5;
    /** How long an unanswered ask stays in the wallet. */
    public const PENDING_DAYS = 30;

    /**
     * Where a public review-page visit may claim to have come from. An
     * allowlist, because ?src= lands in the database and later in owner
     * reports: anything unrecognised (including a missing parameter) is
     * simply a link someone opened.
     *
     * kit_nfc / kit_qr (20261220g) are the paid physical kit, kept apart
     * from the free printed materials' nfc/qr on purpose: "is the kit
     * earning its keep against the card I printed myself?" is exactly the
     * question the owner paid to be able to answer. The source columns are
     * VARCHAR(20), so no migration is needed for two new words.
     */
    public const SOURCES = ['qr', 'nfc', 'kit_nfc', 'kit_qr', 'receipt', 'wallet', 'link'];
    /** A refresh, a back-button, a second scan at the counter: same ask. */
    public const PUBLIC_REUSE_SECONDS = 3600;
    /**
     * New public tokens one visitor may mint per business+location in a
     * rolling day. Past the cap the page still works and reuses their
     * latest token — the cap exists so one bored person (or a script)
     * can't inflate the owner's scan counts, not to lock anyone out of
     * leaving a review.
     */
    public const PUBLIC_DAILY_CAP = 8;
    /** How long a review-page visit may still explain a join. */
    public const ATTRIBUTION_SECONDS = 86400;

    // ---------- Pure logic (no DB) ----------

    /**
     * A review URL we're willing to store and later redirect to, or null.
     *
     * http(s) only, exact Google host only (no subdomains beyond the list,
     * no lookalikes like google.com.evil.example), no embedded credentials.
     * The trimmed original comes back unchanged otherwise, because g.page
     * and goo.gl links are opaque and "tidying" one can break it.
     */
    public static function validateReviewUrl(?string $url): ?string
    {
        $url = trim((string)$url);
        if ($url === '' || strlen($url) > 500) return null;
        // Control characters and spaces have no business in a stored URL and
        // are how header-splitting and scheme tricks get in.
        if (preg_match('/[\x00-\x20\x7f]/', $url)) return null;
        $parts = parse_url($url);
        if (!is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) return null;
        if (!in_array(strtolower($parts['scheme']), ['http', 'https'], true)) return null;
        if (isset($parts['user']) || isset($parts['pass'])) return null;
        $host = rtrim(strtolower($parts['host']), '.');
        if (!in_array($host, self::GOOGLE_HOSTS, true)) return null;
        return $url;
    }

    /**
     * Google's write-a-review link for a Place ID, or null if the ID isn't
     * one. Place IDs are [A-Za-z0-9_-] (they usually start "ChIJ"); anything
     * with a slash, dot or space in it is a pasted URL or a mistake, and
     * encoding it anyway would produce a link that silently goes nowhere.
     */
    public static function urlFromPlaceId(?string $placeId): ?string
    {
        $placeId = trim((string)$placeId);
        if ($placeId === '' || strlen($placeId) > 255) return null;
        if (!preg_match('/\A[A-Za-z0-9_-]+\z/', $placeId)) return null;
        return 'https://search.google.com/local/writereview?placeid=' . rawurlencode($placeId);
    }

    /**
     * Which Google listing this ask points at (pure).
     *
     * Location Place ID, then location URL, then business Place ID, then
     * business URL. A Place ID wins over a pasted URL at the same level
     * because it's the one we can check the shape of. Invalid values fall
     * through to the next candidate instead of ending the search.
     *
     * It never borrows another location's listing. The old fallback took the
     * first location that had any URL, which meant a Charlotte customer
     * could be asked to review the Atlanta shop.
     */
    public static function resolveUrl(array $business, ?array $location = null): ?string
    {
        if ($location) {
            $url = self::urlFromPlaceId($location['google_place_id'] ?? null)
                ?? self::validateReviewUrl($location['google_review_url'] ?? null);
            if ($url) return $url;
        }
        return self::urlFromPlaceId($business['google_place_id'] ?? null)
            ?? self::validateReviewUrl($business['google_review_url'] ?? null);
    }

    /**
     * Has enough time passed since the last ask (pure)?
     *
     * The cooldown runs from the last request of any trigger and any
     * outcome — clicked, dismissed or ignored, they all count as "we asked".
     * That is the whole point of one shared table: a redemption ask in March
     * stops a milestone ask in April. 0 or fewer days turns the cooldown
     * off; a last-request timestamp in the future blocks, since it can only
     * mean a clock problem and asking again is the worse failure.
     */
    public static function cooldownEligible(?int $lastRequestAt, int $cooldownDays, int $now): bool
    {
        if ($lastRequestAt === null || $cooldownDays <= 0) return true;
        return ($now - $lastRequestAt) >= $cooldownDays * 86400;
    }

    /**
     * Did this stamp add cross a multiple of $milestone (pure)?
     *
     * Every N lifetime real stamps, not once at N: with N=5 a customer
     * qualifies at 5, 10, 15... and the cooldown decides which of those
     * actually becomes an ask. Crossing rather than landing exactly matters
     * because double-stamp days and multi-stamp adds jump over the number —
     * 4 + 2 qualifies, and 4 + 6 crosses both 5 and 10 but still earns one
     * ask, not two. N <= 0 means the owner turned milestone asks off.
     */
    public static function milestoneReached(int $beforeLifetime, int $added, int $milestone): bool
    {
        if ($milestone <= 0 || $added <= 0) return false;
        $before = max(0, $beforeLifetime);
        return intdiv($before + $added, $milestone) > intdiv($before, $milestone);
    }

    // ---------- Public review page: pure logic (Phase 2) ----------

    /** A ?src= value we're willing to store, or 'link' for anything else. */
    public static function normalizeSource(?string $source): string
    {
        $source = strtolower(trim((string)$source));
        return in_array($source, self::SOURCES, true) ? $source : 'link';
    }

    /**
     * A stable pseudonym for one browser, never an identity (pure given the
     * salt). HMAC-SHA256 over IP + user agent, keyed with APP_KEY (the same
     * secret QrService signs with) or CRON_SECRET; the static last resort
     * only exists so a misconfigured install still never stores a raw IP.
     *
     * It is deliberately coarse. A shop's wifi puts many customers behind
     * one IP, and the user agent is what usually tells their phones apart —
     * good enough to spot a refresh and cap token minting, not good enough
     * to follow a person, which is the right trade for a review counter.
     */
    public static function visitorHash(string $ip, string $userAgent, ?string $salt = null): string
    {
        $salt = $salt !== null && $salt !== '' ? $salt
            : (string)(Env::get('APP_KEY') ?: Env::get('CRON_SECRET') ?: 'stampgrowth-review-visitor-v1');
        return hash_hmac('sha256', trim($ip) . "\0" . substr(trim($userAgent), 0, 255), $salt);
    }

    /**
     * Reuse, create, or reuse because of the cap (pure).
     *
     * $recent is this visitor's public asks for the same business+location
     * inside the last day, each with created_ts (unix) and clicked_at. An
     * unclicked ask younger than an hour is the same visit happening again,
     * so it comes back as-is; that is what stops refreshes and double scans
     * from reading as fresh interest. A clicked ask doesn't get reused that
     * way — they went to Google, came back, and a new token is the honest
     * record of a new look — until the daily cap, where the latest token is
     * reused however it stands. The page must always have a working Google
     * button; the cap only decides whether we mint anything.
     *
     * Returns ['action' => 'reuse'|'create'|'reuse_capped', 'request' => ?row].
     */
    public static function publicRequestDecision(array $recent, int $now): array
    {
        $rows = array_values(array_filter($recent, fn($r) => isset($r['created_ts'])
            && (int)$r['created_ts'] > $now - 86400));
        usort($rows, fn($a, $b) => [(int)$b['created_ts'], (int)($b['id'] ?? 0)]
            <=> [(int)$a['created_ts'], (int)($a['id'] ?? 0)]);
        foreach ($rows as $row) {
            if (empty($row['clicked_at']) && $now - (int)$row['created_ts'] < self::PUBLIC_REUSE_SECONDS) {
                return ['action' => 'reuse', 'request' => $row];
            }
        }
        if (count($rows) >= self::PUBLIC_DAILY_CAP && $rows) {
            return ['action' => 'reuse_capped', 'request' => $rows[0]];
        }
        return ['action' => 'create', 'request' => null];
    }

    /** This location's own Google listing, ignoring the business-level one. */
    public static function ownLocationUrl(array $location): ?string
    {
        return self::resolveUrl([], $location);
    }

    /**
     * What the public page should show (pure): which listing, or a picker,
     * or an honest "not connected yet".
     *
     * The rule underneath every branch is Phase 1's rule: never another
     * location's listing. A chosen location without its own listing falls
     * back only to the business-level listing, and says so on the page; with
     * no business listing either, the visitor gets the picker (when other
     * locations do have listings) or private feedback alone. Without a
     * chosen location, several active locations with at least one listing
     * of their own also means a picker, listing every active location —
     * including the ones without a listing, because the person who visited
     * that shop deserves the honest version of its page, not a silent
     * redirect to a shop across town. One active location (or none) needs
     * no question at all.
     *
     * $locations is every location of the business, active or not: a poster
     * printed for a since-deactivated shop should still resolve to that
     * shop, while the picker only offers active ones.
     *
     * Returns mode ('location'|'business'|'picker'|'none'|'not_found'),
     * location (the chosen/resolved row or null), google_url (null unless
     * a listing is actually being offered), picker_locations, and
     * location_without_listing for the copy that admits the fallback.
     */
    public static function publicPageState(array $business, array $locations, ?int $locationId = null): array
    {
        $businessUrl = self::resolveUrl($business, null);
        $active = array_values(array_filter($locations,
            fn($l) => !isset($l['is_active']) || (int)$l['is_active'] === 1));
        $withOwn = array_values(array_filter($active, fn($l) => self::ownLocationUrl($l) !== null));
        $state = [
            'mode' => 'none', 'location' => null, 'google_url' => null,
            'business_url' => $businessUrl, 'picker_locations' => [],
            'location_without_listing' => false,
        ];

        if ($locationId !== null) {
            $chosen = null;
            foreach ($locations as $l) {
                if ((int)($l['id'] ?? 0) === $locationId) { $chosen = $l; break; }
            }
            if (!$chosen) return array_merge($state, ['mode' => 'not_found']);
            $state['location'] = $chosen;
            $own = self::ownLocationUrl($chosen);
            if ($own) return array_merge($state, ['mode' => 'location', 'google_url' => $own]);
            $state['location_without_listing'] = true;
            if ($businessUrl) {
                // The business listing, labelled as such by the view, plus a
                // way out for someone who scanned the wrong shop's poster.
                return array_merge($state, [
                    'mode' => 'business', 'google_url' => $businessUrl,
                    'picker_locations' => count($withOwn) ? $active : [],
                ]);
            }
            if ($withOwn) return array_merge($state, ['mode' => 'picker', 'picker_locations' => $active]);
            return $state;
        }

        if (count($active) > 1 && $withOwn) {
            return array_merge($state, ['mode' => 'picker', 'picker_locations' => $active]);
        }
        if (count($active) === 1) {
            $only = $active[0];
            $state['location'] = $only;
            $own = self::ownLocationUrl($only);
            if ($own) return array_merge($state, ['mode' => 'location', 'google_url' => $own]);
            $state['location_without_listing'] = true;
            if ($businessUrl) return array_merge($state, ['mode' => 'business', 'google_url' => $businessUrl]);
            return $state;
        }
        if ($businessUrl) return array_merge($state, ['mode' => 'business', 'google_url' => $businessUrl]);
        return $state;
    }

    /**
     * May this remembered review-page visit explain a join (pure)?
     *
     * The session entry has to name the same business and be recent. A
     * visit to one shop's review page says nothing about joining another,
     * and a session that has somehow survived for days shouldn't credit a
     * scan from last week.
     */
    public static function attributionEligible(?array $visit, int $businessId, int $now): bool
    {
        if (!$visit || (int)($visit['business_id'] ?? 0) !== $businessId) return false;
        $visitedAt = (int)($visit['visited_at'] ?? 0);
        return $visitedAt > 0 && $now - $visitedAt >= 0
            && $now - $visitedAt <= self::ATTRIBUTION_SECONDS;
    }

    /**
     * Did the membership actually begin after the visit (pure)?
     *
     * This is what keeps a long-time regular who scans the counter QR and
     * then opens their wallet from being recorded as a new join. A minute
     * of slack covers the visit and the join landing in the same breath
     * with clocks that don't quite agree.
     */
    public static function joinedAfterVisit(?int $joinedAt, int $visitedAt): bool
    {
        return $joinedAt !== null && $joinedAt >= $visitedAt - 60;
    }

    /** review.requested is for asks an owner can act on, not counter scans. */
    public static function shouldDispatchRequested(array $row): bool
    {
        return !empty($row['customer_id']) || ($row['trigger_type'] ?? '') === 'api';
    }

    /**
     * The whole webhook payload, deliberately (pure). Ids, trigger, source,
     * location and timestamps; no customer name, email or phone, and never
     * a private comment. An owner who wants the person can look the id up
     * in their own dashboard, where access is already controlled.
     */
    public static function webhookPayload(array $row): array
    {
        return [
            'review_request_id' => (int)($row['id'] ?? 0),
            'business_id' => (int)($row['business_id'] ?? 0),
            'customer_id' => !empty($row['customer_id']) ? (int)$row['customer_id'] : null,
            'location_id' => !empty($row['location_id']) ? (int)$row['location_id'] : null,
            'trigger' => (string)($row['trigger_type'] ?? ''),
            // The API path stamps source='api' onto the row just after
            // creating it, so say so here rather than reporting null.
            'source' => $row['source'] ?? (($row['trigger_type'] ?? '') === 'api' ? 'api' : null),
            'channel' => (string)($row['channel'] ?? ''),
            'created_at' => $row['created_at'] ?? null,
            'shown_at' => $row['shown_at'] ?? null,
            'clicked_at' => $row['clicked_at'] ?? null,
        ];
    }

    /** The public review-page URL for a poster, tag, receipt or link. */
    public static function publicUrl(string $slug, ?int $locationId = null, string $source = 'link'): string
    {
        $path = 'review/' . rawurlencode($slug) . ($locationId ? '/' . $locationId : '');
        return app_url($path . '?src=' . self::normalizeSource($source));
    }

    // ---------- DB-backed operations ----------

    /** One location, tenant-scoped; null if it isn't this business's. */
    private static function location(int $businessId, ?int $locationId): ?array
    {
        if (!$locationId) return null;
        try {
            return DB::one(
                'SELECT id, business_id, name, google_place_id, google_review_url FROM locations WHERE id=? AND business_id=?',
                [$locationId, $businessId]
            );
        } catch (\Throwable $e) {
            // Pre-migration 011: no google_place_id column yet. The pasted
            // URL still works, so ask for that on its own.
            try {
                return DB::one(
                    'SELECT id, business_id, name, google_review_url FROM locations WHERE id=? AND business_id=?',
                    [$locationId, $businessId]
                );
            } catch (\Throwable $e2) {
                return null;
            }
        }
    }

    /**
     * The review link for a business, optionally at one of its locations.
     * A location id that doesn't exist or belongs to someone else is simply
     * ignored and the business-level listing is used.
     */
    public static function reviewUrl(array $business, ?int $locationId = null): ?string
    {
        return self::resolveUrl($business, self::location((int)$business['id'], $locationId));
    }

    /**
     * Record one review ask if this customer is due one; null when they
     * aren't, for any reason. Callers don't need to tell the reasons apart —
     * stamps and redemptions must succeed either way.
     *
     * Skips when: the trigger isn't one we know, the owner switched review
     * asks off, no Google listing resolves (there is no point asking someone
     * to review a listing that isn't connected, and an unanswerable card
     * sitting in the wallet just looks broken), or the customer was asked
     * inside the cooldown. A null customer has no history to cool down, so
     * anonymous/manual asks always go through.
     *
     * $sourceId is whatever caused it (reward id, stamp id); $feedbackId
     * links the private-feedback row when one exists, which is how a click
     * can later mark that feedback as having opened Google. $push=false is
     * for callers that already notified the customer about the same moment.
     */
    public static function createIfEligible(
        int $businessId, ?int $customerId, ?int $locationId, string $trigger,
        ?int $sourceId = null, string $channel = 'wallet', ?int $feedbackId = null,
        bool $push = true
    ): ?array {
        // 'api' (migration 012) rides the same eligibility as the built-in
        // triggers; TRIGGERS itself stays the list the app generates on its
        // own. Pre-012 the enum rejects the insert and this fails soft.
        if (!in_array($trigger, self::TRIGGERS, true) && $trigger !== 'api') return null;
        try {
            $business = DB::one('SELECT * FROM businesses WHERE id=?', [$businessId]);
            if (!$business) return null;
            // isset() first: pre-migration the column isn't there at all, and
            // "not configured yet" must read as the default (on), not as off.
            if (isset($business['review_enabled']) && empty($business['review_enabled'])) return null;

            $location = self::location($businessId, $locationId);
            if (!self::resolveUrl($business, $location)) return null;
            // Store the location we verified, never the raw id: a stale or
            // cross-tenant id would otherwise fail the foreign key, or worse,
            // attribute the ask to someone else's shop.
            $locationId = $location ? (int)$location['id'] : null;

            if ($customerId) {
                $last = DB::scalar(
                    'SELECT UNIX_TIMESTAMP(MAX(created_at)) FROM review_requests WHERE business_id=? AND customer_id=?',
                    [$businessId, $customerId]
                );
                $cooldownDays = isset($business['review_cooldown_days'])
                    ? (int)$business['review_cooldown_days'] : self::DEFAULT_COOLDOWN_DAYS;
                if (!self::cooldownEligible($last ? (int)$last : null, $cooldownDays, time())) return null;
            }

            $feedbackToken = null;
            if ($feedbackId) {
                $feedback = DB::one('SELECT id, token FROM feedback WHERE id=? AND business_id=?', [$feedbackId, $businessId]);
                $feedbackId = $feedback ? (int)$feedback['id'] : null;
                $feedbackToken = $feedback['token'] ?? null;
            }

            $channel = substr(trim($channel), 0, 30) ?: 'wallet';
            // No Phase 2 columns here on purpose: a customer ask must keep
            // working on an install that has migration 011 but not 012 yet.
            $row = self::insertRequest([
                'business_id' => $businessId,
                'location_id' => $locationId,
                'customer_id' => $customerId,
                'trigger_type' => $trigger,
                'source_id' => $sourceId,
                'channel' => $channel,
                'feedback_id' => $feedbackId,
            ]);

            if ($row) self::dispatchRequested($row);
            if ($push && $customerId && $row) {
                self::pushAsk($customerId, $business, $feedbackToken);
            }
            return $row;
        } catch (\Throwable $e) {
            // Missing table (pre-migration), a deleted customer, anything:
            // a review ask is never worth failing the visit that earned it.
            return null;
        }
    }

    /**
     * The one place a review_requests row is born, whatever triggered it.
     * One table and one insert are what make the cooldown, the public token
     * cap and the owner's counts all describe the same reality.
     */
    private static function insertRequest(array $data): ?array
    {
        $id = DB::insert('review_requests', $data + ['token' => bin2hex(random_bytes(24))]);
        return DB::one('SELECT * FROM review_requests WHERE id=?', [$id]);
    }

    /**
     * review.requested, when the ask deserves one. Public so an API path
     * that creates its own row (idempotency and all) can still send exactly
     * the same conservative payload; shouldDispatchRequested() keeps
     * anonymous counter scans out either way.
     */
    public static function dispatchRequested(array $row): void
    {
        if (!self::shouldDispatchRequested($row)) return;
        try {
            WebhookService::dispatch((int)$row['business_id'], 'review.requested', self::webhookPayload($row));
        } catch (\Throwable $e) { /* a webhook must never break a visit */ }
    }

    /**
     * The neutral push. PushService::sendToCustomer() does gate the
     * lock-screen alert on consent, but notify() writes the in-app
     * notification row before that check runs, so an opted-out customer
     * would still collect asks in their inbox. Check consent here, first.
     */
    private static function pushAsk(int $customerId, array $business, ?string $feedbackToken): void
    {
        try {
            $consent = DB::scalar('SELECT consent FROM customers WHERE id=?', [$customerId]);
            if (!$consent) return;
            $path = $feedbackToken ? '/feedback/' . $feedbackToken : '/wallet';
            PushService::notify(
                $customerId, (int)$business['id'], 'review_request',
                'How was your visit?',
                'Tell ' . ($business['name'] ?? 'the shop') . ' how it went — leave a Google review '
                    . 'or share feedback privately, whichever you prefer: ' . app_url(ltrim($path, '/')),
                $path
            );
        } catch (\Throwable $e) { /* the wallet card is the ask; the push is a nudge */ }
    }

    /**
     * Asks still waiting on this customer, newest first: not clicked, not
     * dismissed, and recent enough that they remember the visit.
     *
     * Reading them doesn't mark them shown — the wallet calls markShown()
     * once it has actually rendered the card, so a prefetch or a failed page
     * load can't inflate the shown count. The Google URL is deliberately not
     * in here; the card links to /r/{token}, which is what makes the click
     * countable. `feedback_token` is set when a private-feedback page exists
     * for the same moment, so the card can offer both choices.
     */
    public static function pendingForCustomer(int $customerId): array
    {
        try {
            return DB::all(
                'SELECT rr.*, b.name AS business_name, b.slug AS business_slug,
                        b.primary_color AS business_color, l.name AS location_name,
                        f.token AS feedback_token
                   FROM review_requests rr
                   JOIN businesses b ON b.id = rr.business_id
                   LEFT JOIN locations l ON l.id = rr.location_id
                   LEFT JOIN feedback f ON f.id = rr.feedback_id
                  WHERE rr.customer_id=? AND rr.clicked_at IS NULL AND rr.dismissed_at IS NULL
                    AND rr.created_at >= DATE_SUB(NOW(), INTERVAL ' . self::PENDING_DAYS . ' DAY)
                  ORDER BY rr.created_at DESC, rr.id DESC',
                [$customerId]
            );
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** First sight of these cards. Returns how many were newly marked. */
    public static function markShown(array $ids): int
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $ids), fn($id) => $id > 0)));
        if (!$ids) return 0;
        try {
            return DB::query(
                'UPDATE review_requests SET shown_at=NOW() WHERE shown_at IS NULL AND id IN ('
                    . implode(',', array_fill(0, count($ids), '?')) . ')',
                $ids
            )->rowCount();
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Someone opened /r/{token}. Returns ['request' => row, 'url' => Google
     * link] for the controller to redirect to, or null if the token isn't
     * ours or the listing has since been disconnected.
     *
     * Only the first click counts, and a click implies the card was seen even
     * if markShown() never ran (a push tap goes straight here). When no URL
     * resolves any more, nothing is recorded: the customer didn't get to
     * Google, so the ask shouldn't be spent. A dismissed ask that gets
     * clicked anyway still counts — they changed their mind, and that's the
     * outcome we wanted.
     */
    public static function recordClick(string $token): ?array
    {
        if (!preg_match('/\A[a-f0-9]{48}\z/', $token)) return null;
        try {
            $row = DB::one('SELECT * FROM review_requests WHERE token=?', [$token]);
            if (!$row) return null;
            $business = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$row['business_id']]);
            if (!$business) return null;
            $url = self::reviewUrl($business, $row['location_id'] ? (int)$row['location_id'] : null);
            if (!$url) return null;

            // The WHERE makes "first click" atomic: two taps racing each
            // other produce one changed row, so review.clicked can't fire
            // twice for one ask however the requests interleave.
            $firstClick = DB::query(
                'UPDATE review_requests SET clicked_at=COALESCE(clicked_at, NOW()), shown_at=COALESCE(shown_at, NOW()) WHERE id=? AND clicked_at IS NULL',
                [(int)$row['id']]
            )->rowCount() > 0;
            if (!empty($row['feedback_id'])) {
                // Now true in the literal sense: the old code set this when a
                // URL merely existed on the page, click or no click.
                DB::query(
                    'UPDATE feedback SET redirected_to_google=1 WHERE id=? AND business_id=?',
                    [(int)$row['feedback_id'], (int)$row['business_id']]
                );
            }
            $fresh = DB::one('SELECT * FROM review_requests WHERE id=?', [(int)$row['id']]);
            if ($firstClick && $fresh) {
                // Any ask, public scans included: "someone opened Google"
                // is worth knowing, and first-click-only plus the token cap
                // keep a busy counter from becoming a webhook flood.
                try {
                    WebhookService::dispatch((int)$fresh['business_id'], 'review.clicked', self::webhookPayload($fresh));
                } catch (\Throwable $e) { /* the redirect matters more */ }
            }
            return ['request' => $fresh, 'url' => $url];
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** "No thanks", scoped to the customer who was asked. Idempotent. */
    public static function dismiss(string $token, int $customerId): bool
    {
        if (!preg_match('/\A[a-f0-9]{48}\z/', $token)) return false;
        try {
            $row = DB::one('SELECT id FROM review_requests WHERE token=? AND customer_id=?', [$token, $customerId]);
            if (!$row) return false;
            DB::query(
                'UPDATE review_requests SET dismissed_at=COALESCE(dismissed_at, NOW()) WHERE id=?',
                [(int)$row['id']]
            );
            return true;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * What the owner can honestly be told. `click_rate` is a percentage
     * (0–100, one decimal) of asks that opened the Google page; it is not a
     * review rate and nothing here can become one, because Google doesn't
     * report back who reviewed. `recent` carries the last 20 asks with
     * customer and location names for the dashboard list.
     */
    public static function stats(int $businessId): array
    {
        $empty = ['requests' => 0, 'shown' => 0, 'clicks' => 0, 'dismissed' => 0, 'click_rate' => 0.0, 'recent' => []];
        try {
            $totals = DB::one(
                'SELECT COUNT(*) AS requests,
                        COALESCE(SUM(shown_at IS NOT NULL),0) AS shown,
                        COALESCE(SUM(clicked_at IS NOT NULL),0) AS clicks,
                        COALESCE(SUM(dismissed_at IS NOT NULL),0) AS dismissed
                   FROM review_requests WHERE business_id=?',
                [$businessId]
            ) ?: [];
            $requests = (int)($totals['requests'] ?? 0);
            $clicks = (int)($totals['clicks'] ?? 0);
            return [
                'requests' => $requests,
                'shown' => (int)($totals['shown'] ?? 0),
                'clicks' => $clicks,
                'dismissed' => (int)($totals['dismissed'] ?? 0),
                'click_rate' => $requests > 0 ? round($clicks / $requests * 100, 1) : 0.0,
                'recent' => DB::all(
                    'SELECT rr.*, c.name AS customer_name, l.name AS location_name
                       FROM review_requests rr
                       LEFT JOIN customers c ON c.id = rr.customer_id
                       LEFT JOIN locations l ON l.id = rr.location_id
                      WHERE rr.business_id=?
                      ORDER BY rr.created_at DESC, rr.id DESC LIMIT 20',
                    [$businessId]
                ),
            ];
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    /**
     * customer_id => their most recent ask, for badges on the customers list
     * ("asked Mar 3", "opened Google"). Highest id rather than latest
     * created_at, so two asks in the same second can't both win.
     */
    public static function latestByCustomer(int $businessId): array
    {
        try {
            $rows = DB::all(
                'SELECT rr.* FROM review_requests rr
                   JOIN (SELECT MAX(id) AS id FROM review_requests
                          WHERE business_id=? AND customer_id IS NOT NULL GROUP BY customer_id) latest
                     ON latest.id = rr.id',
                [$businessId]
            );
        } catch (\Throwable $e) {
            return [];
        }
        $byCustomer = [];
        foreach ($rows as $row) $byCustomer[(int)$row['customer_id']] = $row;
        return $byCustomer;
    }

    // ---------- Public review page: DB-backed (Phase 2) ----------

    /** Every location of a business; SELECT * so pre-011 columns can't bite. */
    public static function locationsFor(int $businessId): array
    {
        try {
            return DB::all('SELECT * FROM locations WHERE business_id=? ORDER BY name, id', [$businessId]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    /** Is there any Google listing a review page could offer? */
    public static function hasListing(array $business): bool
    {
        if (self::resolveUrl($business, null)) return true;
        foreach (self::locationsFor((int)$business['id']) as $location) {
            if ((!isset($location['is_active']) || (int)$location['is_active'] === 1)
                && self::ownLocationUrl($location)) return true;
        }
        return false;
    }

    /**
     * Record (or reuse) the anonymous ask behind one public page view.
     *
     * The caller has already resolved a real listing through
     * publicPageState(), so a row here always means a Google button was
     * actually on the page. A picker view records nothing — counting a
     * scan that never reached a listing, then counting the chosen location
     * too, would inflate the owner's numbers with our own navigation.
     *
     * review_enabled is deliberately not consulted. That switch governs
     * asks we initiate; this visitor scanned a poster the owner printed
     * and put on their counter, and a dead QR because someone once turned
     * off wallet prompts would be a nasty surprise.
     *
     * Null before migration 012 (no public_page enum value, no source or
     * visitor_hash columns). The controller then links straight to Google,
     * untracked: a working page a few minutes before the migration beats a
     * broken one, and we simply don't claim the click.
     */
    public static function recordPublicRequest(array $business, ?int $locationId, string $source, string $visitorHash): ?array
    {
        try {
            $businessId = (int)$business['id'];
            // Verified location only, same as createIfEligible().
            $location = self::location($businessId, $locationId);
            $locationId = $location ? (int)$location['id'] : null;
            $recent = DB::all(
                "SELECT *, UNIX_TIMESTAMP(created_at) AS created_ts FROM review_requests
                  WHERE business_id=? AND visitor_hash=? AND trigger_type='public_page'
                    AND location_id <=> ? AND created_at >= DATE_SUB(NOW(), INTERVAL 24 HOUR)
                  ORDER BY created_at DESC, id DESC",
                [$businessId, $visitorHash, $locationId]
            );
            $decision = self::publicRequestDecision($recent, time());
            if ($decision['action'] !== 'create' && $decision['request']) {
                $row = $decision['request'];
                if (empty($row['shown_at'])) {
                    DB::query('UPDATE review_requests SET shown_at=NOW() WHERE id=? AND shown_at IS NULL', [(int)$row['id']]);
                }
                return $row;
            }
            return self::insertRequest([
                'business_id' => $businessId,
                'location_id' => $locationId,
                'customer_id' => null,
                'trigger_type' => 'public_page',
                'source_id' => null,
                'channel' => 'public_page',
                'source' => self::normalizeSource($source),
                'visitor_hash' => $visitorHash,
                'shown_at' => date('Y-m-d H:i:s'),
            ]);
            // No review.requested here: see the class docblock. The first
            // click still dispatches review.clicked from recordClick().
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Remember, for this session only, that this browser visited a shop's
     * review page. If they join the stamp card soon after, attributeJoin()
     * can say so — "joined after visiting the review page", never "left a
     * review", because we have no idea whether they did.
     */
    public static function rememberVisit(int $businessId, ?int $requestId, ?int $locationId, string $source): void
    {
        $_SESSION['review_visit'] = [
            'business_id' => $businessId,
            'review_request_id' => $requestId,
            'location_id' => $locationId,
            'source' => self::normalizeSource($source),
            'visited_at' => time(),
        ];
    }

    /**
     * A customer just joined; credit the review page only when the facts
     * support it. The remembered visit must be this business and recent,
     * and the membership itself must have begun after the visit, so an
     * existing regular re-opening their card is never counted as a join.
     * INSERT IGNORE leans on the (business, customer) unique key, which
     * makes a double submit harmless. Fail-soft before migration 012, and
     * never worth failing a join over.
     */
    public static function attributeJoin(int $businessId, int $customerId): bool
    {
        $visit = $_SESSION['review_visit'] ?? null;
        if (!self::attributionEligible(is_array($visit) ? $visit : null, $businessId, time())) return false;
        // This business's visit is spent either way; another shop's visit
        // would have returned above and stays available for its own join.
        unset($_SESSION['review_visit']);
        try {
            $joinedAt = DB::scalar(
                'SELECT UNIX_TIMESTAMP(joined_at) FROM business_customers WHERE business_id=? AND customer_id=?',
                [$businessId, $customerId]
            );
            if (!self::joinedAfterVisit($joinedAt ? (int)$joinedAt : null, (int)$visit['visited_at'])) return false;
            // Ids from the session are hints, not facts: keep only ones that
            // still belong to this business.
            $requestId = !empty($visit['review_request_id']) && DB::one(
                'SELECT id FROM review_requests WHERE id=? AND business_id=?',
                [(int)$visit['review_request_id'], $businessId]
            ) ? (int)$visit['review_request_id'] : null;
            $location = self::location($businessId, !empty($visit['location_id']) ? (int)$visit['location_id'] : null);
            return DB::query(
                'INSERT IGNORE INTO review_joins (business_id, location_id, customer_id, review_request_id, source)
                 VALUES (?,?,?,?,?)',
                [$businessId, $location ? (int)$location['id'] : null, $customerId, $requestId,
                 self::normalizeSource($visit['source'] ?? null)]
            )->rowCount() > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }
}
