<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * Public Google listing totals over time (build 20261220b, Phase 4,
 * migration 012 review_snapshots).
 *
 * This is the one honest way to answer "are we actually gaining reviews?":
 * Google never reports who reviewed, so review_requests can only count asks
 * and clicks. The listing's own public rating and review count, recorded
 * every so often, show the trend without pretending to attribute any single
 * review to any single ask. Copy built on this must keep that line — a count
 * going up in the same month as a lot of asks is a correlation the owner can
 * see, not proof we can claim.
 *
 * Two sources, and only two:
 *   manual      the owner reads the numbers off their own Google listing
 *               and types them in. Always available, every plan.
 *   places_api  the official Places API (New) place details endpoint,
 *               field mask rating,userRatingCount, and only when the
 *               platform has
 *               GOOGLE_PLACES_API_KEY in the server .env and the listing
 *               has a valid google_place_id. No scraping, ever — without
 *               a key the feature is manual-only and says so.
 *
 * The key is platform-wide and billed to us, so fetches are throttled here
 * rather than trusting callers: cron refreshes a listing at most once a
 * week, a failed fetch backs off for a day, and the owner's "Fetch now"
 * button won't refetch a listing that answered in the last hour. The key
 * itself never appears in a log, an audit row, an error message or a
 * response. The New API takes the key in the X-Goog-Api-Key header rather
 * than the query string, so the URL itself carries nothing secret either.
 * (Legacy Places is not an option: new Google Cloud projects can't enable
 * it at all.)
 *
 * DB-backed reads are fail-soft before migration 012 runs (empty history,
 * no last fetch), matching ReviewService. Writes are not: a manual entry
 * the owner just typed must either land or fail loudly in the controller,
 * never vanish silently.
 */
class ReviewSnapshotService
{
    public const SOURCES = ['manual', 'places_api'];

    /** Cron refreshes a listing only when its last places_api row is this old. */
    public const REFRESH_DAYS = 7;
    /** "Fetch now" won't spend another API call on a listing this fresh. */
    public const FETCH_NOW_THROTTLE_SECONDS = 3600;
    /** A listing Google refused (bad Place ID, quota, key problem) rests this long before cron tries again. */
    public const FAILURE_BACKOFF_SECONDS = 86400;
    /** Most listings one 5-minute cron run will fetch; the rest wait for the next run. */
    public const CRON_LIMIT = 25;

    private const PLACES_DETAILS_URL = 'https://places.googleapis.com/v1/places/';
    private const PLACES_FIELD_MASK = 'rating,userRatingCount';

    // ---------- Pure logic (no DB) ----------

    /**
     * Validate a manual snapshot (pure).
     *
     * Returns ['ok' => true, 'rating' => ?float, 'review_count' => int,
     * 'captured_at' => 'Y-m-d H:i:s'] or ['ok' => false, 'error' => string]
     * with a message the owner can act on.
     *
     * The rules are Google's own shape: a rating is 1.0–5.0 to one decimal,
     * a count is a whole number, and a listing with no reviews has no rating
     * at all — accepting "0 reviews, 5.0 stars" would put a number in the
     * trend that the listing never showed. Counts pasted with commas or
     * spaces ("1,234") are read as the owner meant them.
     *
     * $date is optional so an owner can backfill a baseline they remember
     * ("we had 87 at New Year"). Future dates are refused; a past date is
     * stored at midday so ordering within the day can't flip with timezones,
     * while today keeps the real time.
     */
    public static function validateManual($rating, $reviewCount, $date = null, ?int $now = null): array
    {
        $now = $now ?? time();

        $countRaw = str_replace([',', ' ', "\u{00A0}"], '', trim((string)($reviewCount ?? '')));
        if ($countRaw === '' || !preg_match('/\A\d+\z/', $countRaw)) {
            return ['ok' => false, 'error' => 'Enter the review count as a whole number, like 128.'];
        }
        // DECIMAL/INT columns aside, a count past this is a paste accident
        // (a phone number, a date), not a local business listing.
        if (strlen($countRaw) > 8) {
            return ['ok' => false, 'error' => 'That review count looks too large to be a listing total — check it and try again.'];
        }
        $count = (int)$countRaw;

        $ratingRaw = trim((string)($rating ?? ''));
        $ratingValue = null;
        if ($count === 0) {
            if ($ratingRaw !== '') {
                return ['ok' => false, 'error' => 'A listing with 0 reviews has no rating yet — leave the rating blank.'];
            }
        } else {
            if ($ratingRaw === '' || !is_numeric($ratingRaw)) {
                return ['ok' => false, 'error' => 'Enter the rating Google shows, like 4.7.'];
            }
            $ratingValue = round((float)$ratingRaw, 1);
            // Range-check the value as entered, not only as rounded: 5.04
            // isn't a rating Google shows even though it rounds to 5.0.
            if ((float)$ratingRaw < 1.0 || (float)$ratingRaw > 5.0) {
                return ['ok' => false, 'error' => 'Google ratings run from 1.0 to 5.0.'];
            }
        }

        $dateRaw = trim((string)($date ?? ''));
        if ($dateRaw === '' || $dateRaw === date('Y-m-d', $now)) {
            $capturedAt = date('Y-m-d H:i:s', $now);
        } else {
            $parsed = \DateTimeImmutable::createFromFormat('!Y-m-d', $dateRaw);
            if (!$parsed || $parsed->format('Y-m-d') !== $dateRaw) {
                return ['ok' => false, 'error' => 'Enter the date as YYYY-MM-DD, or leave it blank for today.'];
            }
            if ($dateRaw > date('Y-m-d', $now)) {
                return ['ok' => false, 'error' => 'That date is in the future — a snapshot records numbers the listing already shows.'];
            }
            if ($parsed->getTimestamp() < $now - 10 * 366 * 86400) {
                return ['ok' => false, 'error' => 'That date is more than ten years ago — check the year.'];
            }
            $capturedAt = $dateRaw . ' 12:00:00';
        }

        return ['ok' => true, 'rating' => $ratingValue, 'review_count' => $count, 'captured_at' => $capturedAt];
    }

    /**
     * Map a Places API (New) response to a snapshot (pure, no live call).
     *
     * Success is flat: {"rating": 4.7, "userRatingCount": 128}, and a
     * listing with no reviews simply omits both fields — that's 0 reviews
     * and no rating, not an error. Failure is Google's standard error
     * envelope {"error": {"code": 404, "message": ..., "status":
     * "NOT_FOUND"}}; only the status word is kept. The message is
     * deliberately not passed through: it can echo request details, and
     * the status already tells the owner (and us) which problem it is.
     * A legacy-shaped body (status/result) on a 200 is not guessed at —
     * if the shape isn't the New API's, something is wrong upstream and
     * BAD_RESPONSE says so.
     */
    public static function mapPlacesResponse(array $json, int $httpStatus = 200): array
    {
        $error = is_array($json['error'] ?? null) ? $json['error'] : null;
        $status = $error && is_string($error['status'] ?? null) ? $error['status'] : null;
        if ($httpStatus < 200 || $httpStatus >= 300) {
            return self::placesFailure($status ?: 'HTTP_' . $httpStatus);
        }
        if ($error !== null) return self::placesFailure($status ?: 'BAD_RESPONSE');
        if (isset($json['status']) || isset($json['result'])) {
            return self::placesFailure('BAD_RESPONSE'); // legacy shape; we don't call that API
        }

        $count = $json['userRatingCount'] ?? 0;
        if (!is_numeric($count) || (int)$count < 0 || (float)$count !== (float)(int)$count) {
            return self::placesFailure('BAD_RESPONSE');
        }
        $count = (int)$count;

        $rating = null;
        if ($count > 0 && isset($json['rating']) && is_numeric($json['rating'])) {
            $value = (float)$json['rating'];
            if ($value < 1.0 || $value > 5.0) return self::placesFailure('BAD_RESPONSE');
            $rating = round($value, 1);
        }
        return ['ok' => true, 'rating' => $rating, 'review_count' => $count];
    }

    /** One safe sentence per failure mode; no Google error message, no key, no URL. */
    private static function placesFailure(string $status): array
    {
        $messages = [
            'NOT_FOUND' => 'Google doesn\'t recognise that Place ID any more. Re-copy it from the listing and save it again.',
            'INVALID_ARGUMENT' => 'Google rejected the Place ID. Check it\'s the ChIJ… ID, not a pasted link.',
            'PERMISSION_DENIED' => 'Google refused the request — the platform Places API (New) key, its restrictions or its billing needs attention. Manual entry still works.',
            'UNAUTHENTICATED' => 'Google refused the request — the platform Places API (New) key needs attention. Manual entry still works.',
            'RESOURCE_EXHAUSTED' => 'The platform Places API quota is used up for now. Manual entry still works, and automatic fetches will resume.',
            'UNAVAILABLE' => 'Google had a temporary problem answering. Try again later, or enter the numbers manually.',
            'INTERNAL' => 'Google had a temporary problem answering. Try again later, or enter the numbers manually.',
            'ZERO_RESULTS' => 'Google returned no listing for that Place ID.',
        ];
        return [
            'ok' => false,
            'status' => preg_match('/\A[A-Z_0-9]{1,40}\z/', $status) ? $status : 'BAD_RESPONSE',
            'error' => $messages[$status]
                ?? 'Google didn\'t return the listing totals. Try again later, or enter the numbers manually.',
        ];
    }

    /**
     * Is a listing due its weekly automatic fetch (pure)?
     *
     * Only places_api rows count: an owner typing numbers in by hand
     * shouldn't switch off the automatic trend, and the two sources
     * interleaving is fine because every row says where it came from.
     * A last fetch in the future (clock problem) blocks, same as the review
     * cooldown — spending API calls is the worse failure.
     */
    public static function isDueForRefresh(?int $lastPlacesAt, int $now): bool
    {
        if ($lastPlacesAt === null) return true;
        return ($now - $lastPlacesAt) >= self::REFRESH_DAYS * 86400;
    }

    /** May the owner fetch this listing right now (pure)? */
    public static function fetchNowAllowed(?int $lastPlacesAt, int $now): bool
    {
        if ($lastPlacesAt === null) return true;
        return ($now - $lastPlacesAt) >= self::FETCH_NOW_THROTTLE_SECONDS;
    }

    /** Is a listing still resting after Google refused it (pure)? */
    public static function inFailureBackoff(?int $lastFailureAt, int $now): bool
    {
        if ($lastFailureAt === null) return false;
        return ($now - $lastFailureAt) < self::FAILURE_BACKOFF_SECONDS;
    }

    /**
     * Group raw snapshot rows by listing and work out each step's change
     * (pure). Rows may arrive in any order; each group comes back newest
     * first, trimmed to $perListing rows.
     *
     * Key 0 is the business-level ("main") listing, other keys are location
     * ids. A delta always compares against the previous snapshot of the same
     * listing whatever its source — the listing only has one public count —
     * and the oldest row kept still gets its delta when an older row was
     * trimmed away, because deltas are computed before trimming.
     * delta_rating is null unless both sides had a rating.
     */
    public static function groupHistory(array $rows, int $perListing = 12): array
    {
        $groups = [];
        foreach ($rows as $row) {
            $key = !empty($row['location_id']) ? (int)$row['location_id'] : 0;
            $row['id'] = (int)($row['id'] ?? 0);
            $row['location_id'] = $key ?: null;
            $row['rating'] = isset($row['rating']) && $row['rating'] !== null && $row['rating'] !== ''
                ? round((float)$row['rating'], 1) : null;
            $row['review_count'] = (int)($row['review_count'] ?? 0);
            $row['source'] = in_array($row['source'] ?? '', self::SOURCES, true) ? $row['source'] : 'manual';
            $groups[$key][] = $row;
        }
        foreach ($groups as $key => $list) {
            // Oldest first for the arithmetic; id breaks same-second ties.
            usort($list, fn($a, $b) => [(string)$a['captured_at'], $a['id']] <=> [(string)$b['captured_at'], $b['id']]);
            foreach ($list as $i => $row) {
                $prev = $list[$i - 1] ?? null;
                $list[$i]['delta_count'] = $prev ? $row['review_count'] - $prev['review_count'] : null;
                $list[$i]['delta_rating'] = ($prev && $row['rating'] !== null && $prev['rating'] !== null)
                    ? round($row['rating'] - $prev['rating'], 1) : null;
                $list[$i]['previous_captured_at'] = $prev['captured_at'] ?? null;
            }
            $groups[$key] = array_slice(array_reverse($list), 0, max(1, $perListing));
        }
        return $groups;
    }

    /**
     * The newest snapshot per listing, shaped for the API (pure).
     * Input is history()/groupHistory() output; fields are picked by name
     * so created_by and anything else on the row can't ride along.
     */
    public static function latestByListing(array $history): array
    {
        $out = [];
        foreach ($history as $key => $rows) {
            $row = $rows[0] ?? null;
            if (!$row) continue;
            $out[] = [
                'location_id' => $key ?: null,
                'location_name' => $key ? ($row['location_name'] ?? null) : null,
                'rating' => $row['rating'],
                'review_count' => $row['review_count'],
                'source' => $row['source'],
                'captured_at' => $row['captured_at'],
                'change_since_previous' => $row['delta_count'] === null ? null : [
                    'reviews' => $row['delta_count'],
                    'rating' => $row['delta_rating'],
                    'previous_captured_at' => $row['previous_captured_at'],
                ],
            ];
        }
        // Main listing first, then locations in id order, whatever order
        // the groups happened to be built in.
        usort($out, fn($a, $b) => ((int)($a['location_id'] ?? 0)) <=> ((int)($b['location_id'] ?? 0)));
        return $out;
    }

    /** A Place ID we're willing to send to Google, or null (same shape check as the review link). */
    public static function validPlaceId(?string $placeId): ?string
    {
        $placeId = trim((string)$placeId);
        return ReviewService::urlFromPlaceId($placeId) !== null ? $placeId : null;
    }

    // ---------- Configuration ----------

    /**
     * Has the platform configured the Places API? Only a boolean ever leaves
     * this class — callers can't log or render a key they were never given.
     */
    public static function placesConfigured(): bool
    {
        return trim((string)Env::get('GOOGLE_PLACES_API_KEY', '')) !== '';
    }

    // ---------- DB-backed operations ----------

    /** This business's snapshot history, grouped by listing (0 = main). */
    public static function history(int $businessId, int $perListing = 12): array
    {
        try {
            $rows = DB::all(
                'SELECT s.*, l.name AS location_name
                   FROM review_snapshots s
                   LEFT JOIN locations l ON l.id = s.location_id
                  WHERE s.business_id=?
                  ORDER BY s.captured_at DESC, s.id DESC LIMIT 1000',
                [$businessId]
            );
        } catch (\Throwable $e) {
            return []; // pre-migration 012
        }
        return self::groupHistory($rows, $perListing);
    }

    /** When Google last answered for this listing, as a timestamp. */
    public static function lastPlacesAt(int $businessId, ?int $locationId): ?int
    {
        try {
            $value = $locationId
                ? DB::scalar(
                    "SELECT UNIX_TIMESTAMP(MAX(captured_at)) FROM review_snapshots
                      WHERE business_id=? AND location_id=? AND source='places_api'",
                    [$businessId, $locationId])
                : DB::scalar(
                    "SELECT UNIX_TIMESTAMP(MAX(captured_at)) FROM review_snapshots
                      WHERE business_id=? AND location_id IS NULL AND source='places_api'",
                    [$businessId]);
            return $value ? (int)$value : null;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Record numbers the owner typed in. $values comes from validateManual(). */
    public static function recordManual(int $businessId, ?int $locationId, array $values, ?int $userId): int
    {
        $id = DB::insert('review_snapshots', [
            'business_id' => $businessId,
            'location_id' => $locationId,
            'rating' => $values['rating'],
            'review_count' => (int)$values['review_count'],
            'source' => 'manual',
            'captured_at' => $values['captured_at'],
            'created_by' => $userId,
        ]);
        AuditService::log('review_snapshot.manual', $businessId, 'review_snapshot', $id,
            ['location_id' => $locationId, 'review_count' => (int)$values['review_count']], $userId);
        return $id;
    }

    /** Remove one of this business's snapshots (a typo shouldn't haunt the trend). */
    public static function delete(int $businessId, int $snapshotId, ?int $userId = null): bool
    {
        $deleted = DB::query('DELETE FROM review_snapshots WHERE id=? AND business_id=?',
            [$snapshotId, $businessId])->rowCount();
        if ($deleted) {
            AuditService::log('review_snapshot.deleted', $businessId, 'review_snapshot', $snapshotId, [], $userId);
        }
        return $deleted > 0;
    }

    // ---------- Places API ----------

    /**
     * One official Places API (New) call for rating + userRatingCount.
     *
     * GET /v1/places/{placeId} with X-Goog-Api-Key and
     * X-Goog-FieldMask: rating,userRatingCount — the smallest field mask
     * that answers the question, which also keeps the call in the cheapest
     * SKU. The key travels in a header, never the URL.
     *
     * $transport is injectable for tests: fn(string $url, array $headers):
     * [int $httpStatus, string $body], headers as name => value. The real
     * transport is cURL (stream fallback), ten seconds, and nothing about
     * the request is logged on any path.
     */
    public static function fetchPlaces(string $placeId, ?callable $transport = null): array
    {
        $key = trim((string)Env::get('GOOGLE_PLACES_API_KEY', ''));
        if ($key === '') {
            return ['ok' => false, 'status' => 'NOT_CONFIGURED',
                    'error' => 'Automatic fetching isn\'t configured on this platform yet — enter the numbers manually.'];
        }
        if (self::validPlaceId($placeId) === null) {
            return ['ok' => false, 'status' => 'INVALID_REQUEST',
                    'error' => 'That Place ID doesn\'t look like a Google Place ID. Re-copy the ChIJ… ID from the listing.'];
        }
        $url = self::PLACES_DETAILS_URL . rawurlencode($placeId);
        $headers = [
            'X-Goog-Api-Key' => $key,
            'X-Goog-FieldMask' => self::PLACES_FIELD_MASK,
            'Accept' => 'application/json',
        ];
        try {
            [$httpStatus, $body] = $transport ? $transport($url, $headers) : self::httpGet($url, $headers);
        } catch (\Throwable $e) {
            AdminReviewsService::recordApiCall('places', false);
            // The exception can quote request details. It goes nowhere.
            return ['ok' => false, 'status' => 'NETWORK_ERROR',
                    'error' => 'Google couldn\'t be reached just now. Try again later, or enter the numbers manually.'];
        }
        $json = json_decode((string)$body, true);
        if (!is_array($json)) {
            AdminReviewsService::recordApiCall('places', false);
            return self::placesFailure(((int)$httpStatus >= 200 && (int)$httpStatus < 300)
                ? 'BAD_RESPONSE' : 'HTTP_' . (int)$httpStatus);
        }
        $mapped = self::mapPlacesResponse($json, (int)$httpStatus);
        // Counted here because every Places call in the product — alert
        // polling, weekly snapshots and the owner's "fetch now" — comes
        // through this method. Nothing counted them before 20261220e.
        AdminReviewsService::recordApiCall('places', !empty($mapped['ok']));
        return $mapped;
    }

    private static function httpGet(string $url, array $headers = []): array
    {
        $lines = [];
        foreach ($headers as $name => $value) $lines[] = $name . ': ' . $value;
        if (function_exists('curl_init')) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_HTTPHEADER => $lines ?: ['Accept: application/json'],
            ]);
            $body = curl_exec($ch);
            $status = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
            if ($body === false) throw new \RuntimeException('places request failed');
            return [$status, (string)$body];
        }
        $context = stream_context_create(['http' => [
            'method' => 'GET', 'timeout' => 10, 'ignore_errors' => true,
            'header' => implode("\r\n", $lines ?: ['Accept: application/json']) . "\r\n",
        ]]);
        $body = @file_get_contents($url, false, $context);
        if ($body === false) throw new \RuntimeException('places request failed');
        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#\AHTTP/\S+ (\d{3})#', $line, $m)) $status = (int)$m[1];
        }
        return [$status, $body];
    }

    /**
     * Fetch one listing and store the row, or record why Google said no.
     * The failure audit row carries only the status word — it's what the
     * cron backoff reads, and it must be safe to show an admin.
     */
    public static function fetchAndRecord(
        int $businessId, ?int $locationId, string $placeId, ?int $userId = null, ?callable $transport = null
    ): array {
        $result = self::fetchPlaces($placeId, $transport);
        return self::storePlacesResult($businessId, $locationId, $result, $userId);
    }

    private static function storePlacesResult(int $businessId, ?int $locationId, array $result, ?int $userId): array
    {
        if (empty($result['ok'])) {
            AuditService::log('review_snapshot.places_failed', $businessId,
                $locationId ? 'location' : 'business', $locationId ?: $businessId,
                ['status' => $result['status'] ?? 'BAD_RESPONSE'], $userId);
            return $result;
        }
        $id = DB::insert('review_snapshots', [
            'business_id' => $businessId,
            'location_id' => $locationId,
            'rating' => $result['rating'],
            'review_count' => (int)$result['review_count'],
            'source' => 'places_api',
            'captured_at' => date('Y-m-d H:i:s'),
            'created_by' => $userId,
        ]);
        return $result + ['snapshot_id' => $id];
    }

    /**
     * The owner's "Fetch now" button: same fetch, with the guards that make
     * it safe to expose. No key, no Place ID and "Google just answered" are
     * all ordinary answers, not errors to hide.
     */
    public static function fetchNow(
        int $businessId, ?int $locationId, ?string $placeId, ?int $userId = null, ?callable $transport = null
    ): array {
        if (!self::placesConfigured()) {
            return ['ok' => false, 'status' => 'NOT_CONFIGURED',
                    'error' => 'Automatic fetching isn\'t configured on this platform yet — enter the numbers manually.'];
        }
        $valid = self::validPlaceId($placeId);
        if ($valid === null) {
            return ['ok' => false, 'status' => 'NO_PLACE_ID',
                    'error' => 'This listing has no Google Place ID saved, so there\'s nothing to fetch. Add the ChIJ… ID, or enter the numbers manually.'];
        }
        if (!self::fetchNowAllowed(self::lastPlacesAt($businessId, $locationId), time())) {
            return ['ok' => false, 'status' => 'THROTTLED',
                    'error' => 'Google already answered for this listing within the last hour, so the newest snapshot is current.'];
        }
        return self::fetchAndRecord($businessId, $locationId, $valid, $userId, $transport);
    }

    /**
     * Cron job: refresh every listing whose last automatic fetch is at
     * least a week old (or that has never had one).
     *
     * Runs inside the 5-minute cron, so the guard does the scheduling: a
     * listing fetched Monday isn't due again until the next Monday whatever
     * the cron does. Listings Google refused in the last day are skipped
     * rather than retried every five minutes, the run caps its fetches so a
     * backlog drains over a few runs instead of one burst, and the same
     * Place ID saved on both the business and its only location costs one
     * API call, not two.
     *
     * All plans. One call a week per listing is cheap, and the trend is
     * basic honesty about whether reviews are growing — the API and
     * webhooks are where PREMIUM earns its keep.
     */
    public static function refreshDue(int $limit = self::CRON_LIMIT, ?callable $transport = null): array
    {
        $out = ['configured' => self::placesConfigured(), 'checked' => 0, 'fetched' => 0,
                'failed' => 0, 'skipped_backoff' => 0];
        if (!$out['configured']) return $out + ['note' => 'GOOGLE_PLACES_API_KEY not set; snapshots are manual-only'];

        try {
            $targets = self::refreshTargets();
        } catch (\Throwable $e) {
            return $out + ['note' => 'review_snapshots not available yet (migration 012)'];
        }

        $now = time();
        $cache = []; // place_id => mapped result, for this run only
        foreach ($targets as $target) {
            if ($out['checked'] >= max(1, $limit)) break;
            $last = !empty($target['last_places_at']) ? (int)$target['last_places_at'] : null;
            if (!self::isDueForRefresh($last, $now)) continue;
            if (self::inFailureBackoff(self::lastFailureAt((int)$target['business_id'],
                    $target['location_id'] ? (int)$target['location_id'] : null), $now)) {
                $out['skipped_backoff']++;
                continue;
            }
            $out['checked']++;
            $placeId = $target['place_id'];
            try {
                $result = $cache[$placeId] ??= self::fetchPlaces($placeId, $transport);
                $stored = self::storePlacesResult((int)$target['business_id'],
                    $target['location_id'] ? (int)$target['location_id'] : null, $result, null);
                $out[empty($stored['ok']) ? 'failed' : 'fetched']++;
            } catch (\Throwable $e) {
                // One listing's DB hiccup shouldn't stop the rest of the run.
                $out['failed']++;
            }
        }
        return $out;
    }

    /**
     * Every listing that could be fetched: business-level Place IDs plus
     * each active location's own. A location never inherits the business
     * Place ID here — attributing the main listing's totals to a branch
     * would invent a trend that branch never had.
     */
    private static function refreshTargets(): array
    {
        $businesses = DB::all(
            "SELECT b.id AS business_id, NULL AS location_id, b.google_place_id AS place_id,
                    (SELECT UNIX_TIMESTAMP(MAX(s.captured_at)) FROM review_snapshots s
                      WHERE s.business_id=b.id AND s.location_id IS NULL AND s.source='places_api') AS last_places_at
               FROM businesses b
              WHERE b.status='active' AND b.google_place_id IS NOT NULL AND b.google_place_id <> ''"
        );
        $locations = DB::all(
            "SELECT l.business_id, l.id AS location_id, l.google_place_id AS place_id,
                    (SELECT UNIX_TIMESTAMP(MAX(s.captured_at)) FROM review_snapshots s
                      WHERE s.business_id=l.business_id AND s.location_id=l.id AND s.source='places_api') AS last_places_at
               FROM locations l JOIN businesses b ON b.id=l.business_id
              WHERE b.status='active' AND l.is_active=1
                AND l.google_place_id IS NOT NULL AND l.google_place_id <> ''"
        );
        $targets = [];
        foreach (array_merge($businesses, $locations) as $row) {
            $placeId = self::validPlaceId($row['place_id']);
            if ($placeId === null) continue; // a pasted link, not an ID; the owner fixes it in the dashboard
            $row['place_id'] = $placeId;
            $targets[] = $row;
        }
        // Longest-unfetched first, never-fetched ahead of everyone, so the
        // per-run cap can't starve the same listings every time.
        usort($targets, fn($a, $b) => ((int)($a['last_places_at'] ?? 0)) <=> ((int)($b['last_places_at'] ?? 0)));
        return $targets;
    }

    private static function lastFailureAt(int $businessId, ?int $locationId): ?int
    {
        try {
            $value = DB::scalar(
                "SELECT UNIX_TIMESTAMP(MAX(created_at)) FROM audit_logs
                  WHERE action='review_snapshot.places_failed' AND business_id=?
                    AND entity_type=? AND entity_id=?",
                [$businessId, $locationId ? 'location' : 'business', $locationId ?: $businessId]
            );
            return $value ? (int)$value : null;
        } catch (\Throwable $e) {
            return null;
        }
    }
}
