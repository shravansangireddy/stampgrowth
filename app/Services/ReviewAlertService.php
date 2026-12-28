<?php
namespace App\Services;

use App\Core\DB;

/**
 * Interim review alerts (build 20261220c, migration 013): an inbox that
 * tells the owner when their Google listing's public totals move.
 *
 * The honesty line comes first, because everything else hangs off it. Until
 * Business Profile API access lands (Phase C) Google doesn't tell us who
 * reviewed, what they wrote, or how many stars they gave. The official
 * Places API (New) will tell us the listing's rating and review count, so
 * that's what we poll, every six hours, and an alert says exactly that much:
 * "your review count went up by 2, from 128 to 130 — open your listing to
 * read what's new." No scraping, ever, and no copy anywhere in this class
 * claims a review we didn't see. external_review_id and stars already exist
 * on the table so Phase C's real reviews join this same inbox rather than
 * needing a second one.
 *
 * Who gets what:
 *   - Monitoring and the inbox are GROWTH+ (plan feature review_alerts).
 *     Each Places call is billed to the platform, so polling is capped per
 *     cron run, jittered, backed off on failure, and skipped entirely for
 *     read-only subscriptions and listings without their own Place ID. A
 *     location never borrows the business listing — that would alert a
 *     branch about reviews the main shop earned.
 *   - Private 1–3 star feedback is recorded for every plan. The owner
 *     already gets that email today, and a LITE shop that upgrades should
 *     find its history waiting instead of an empty inbox.
 *   - Without GOOGLE_PLACES_API_KEY nothing polls and pollDue() says so.
 *     Manual snapshots and private feedback keep working; the dashboard
 *     must not promise monitoring that isn't configured.
 *
 * The baseline rule is the subtle part. review_monitoring_state.last_count
 * is the total we last alerted on, and a poll that doesn't cross the owner's
 * threshold leaves it alone. Advancing it every poll would mean +1, +1, +1
 * never reaches a threshold of 3, which is precisely the shop that asked for
 * fewer, bigger alerts getting none at all. observed_count always holds what
 * the last poll saw, so the dashboard never shows a held baseline as the
 * current total. One trade-off falls out of detect()'s contract: a rating
 * change only alerts when the count is unchanged, so while the count sits
 * off-baseline below the threshold a rating move rides along silently until
 * the count crosses. At the default threshold of 1 that window doesn't exist.
 *
 * Delivery is deliberately unhurried. An alert becomes an in-app
 * notification the moment it's detected, then email and push follow the
 * owner's settings: straight away, held for quiet hours, or folded into a
 * morning digest. Handling an alert in the inbox cancels its pending email,
 * and snoozing defers it until the snooze expires — the inbox is the source
 * of truth, not a copy of the mailbox. Owner push only reaches a device that
 * has actually subscribed as that user; until the dashboard offers that,
 * email plus in-app is the honest description.
 *
 * Reads are fail-soft before migration 013 (empty inbox, default settings),
 * matching ReviewService. Saving settings is not: a form the owner just
 * submitted should either land or fail where they can see it.
 */
class ReviewAlertService
{
    public const FEATURE = 'review_alerts';

    /** Six hours between polls of one listing, plus a fixed per-listing jitter. */
    public const POLL_SECONDS = 21600;
    /** Most listings one 5-minute cron run will poll; a backlog drains over a few runs. */
    public const CRON_LIMIT = 25;
    /** Local hour the daily digest and the Monday report become due. */
    public const MORNING_HOUR = 8;
    /** Where every email and push points. The dashboard route must match this. */
    public const DASHBOARD_PATH = '/dashboard/review-alerts';

    public const TYPES = ['count_increase', 'count_decrease', 'rating_change', 'private_feedback', 'new_review'];
    public const STATUSES = ['new', 'snoozed', 'handled'];
    public const DELIVERIES = ['instant', 'daily_digest'];

    private const FALLBACK_TIMEZONE = 'America/New_York';
    /** A listing Google keeps refusing rests longer each time, up to a day. */
    private const MAX_BACKOFF_SECONDS = 86400;

    // ---------- Settings ----------

    /**
     * Settings for a business that has never saved any. These match the
     * column defaults in migration 013, so a missing row and an untouched
     * row mean the same thing and cron never has to create rows just to read
     * them. Booleans are 1/0 ints, the way the columns and forms carry them.
     */
    public static function defaults(): array
    {
        return [
            'email_enabled' => 1,
            'push_enabled' => 1,
            'delivery' => 'instant',
            'quiet_hours_enabled' => 0,
            'quiet_start' => '22:00',
            'quiet_end' => '08:00',
            'weekly_report_enabled' => 1,
            'min_count_change' => 1,
            'timezone' => self::FALLBACK_TIMEZONE,
            'last_digest_at' => null,
            'last_weekly_report_at' => null,
        ];
    }

    /**
     * One business's settings, defaults filled in and the shop's timezone
     * attached. The timezone lives on businesses, not here — quiet hours and
     * an 8am digest have to follow the same clock as the rest of the shop,
     * and two editable copies would eventually disagree.
     */
    public static function preferences(int $bid): array
    {
        $prefs = self::defaults();
        try {
            $row = DB::one('SELECT * FROM review_alert_preferences WHERE business_id=?', [$bid]);
            if ($row) $prefs = self::normalizePreferences($row + $prefs);
        } catch (\Throwable $e) { /* pre-migration 013: defaults are the truth */ }
        try {
            $timezone = DB::scalar('SELECT timezone FROM businesses WHERE id=?', [$bid]);
            if ($timezone) $prefs['timezone'] = self::validTimezone((string)$timezone);
        } catch (\Throwable $e) { /* keep the fallback */ }
        $prefs['business_id'] = $bid;
        return $prefs;
    }

    /**
     * Save settings and return what actually stuck.
     *
     * Only keys present in $input change, so a partial update can't silently
     * switch things off. That does put one duty on the controller: an
     * unchecked checkbox has to arrive as an explicit 0, because a missing
     * key here means "leave it alone". Anything invalid — a delivery mode we
     * don't offer, "25:99", a threshold of zero — keeps the current value or
     * clamps into range rather than being stored and puzzled over by cron at
     * 3am. The timezone isn't savable here; businesses.timezone owns it.
     */
    public static function savePreferences(int $bid, array $input): array
    {
        $prefs = self::preferences($bid);
        foreach (['email_enabled', 'push_enabled', 'quiet_hours_enabled', 'weekly_report_enabled'] as $key) {
            if (array_key_exists($key, $input)) $prefs[$key] = self::toFlag($input[$key]);
        }
        if (array_key_exists('delivery', $input)
            && in_array($input['delivery'], self::DELIVERIES, true)) {
            $prefs['delivery'] = $input['delivery'];
        }
        foreach (['quiet_start', 'quiet_end'] as $key) {
            if (array_key_exists($key, $input)) {
                $time = self::normalizeTime($input[$key]);
                if ($time !== null) $prefs[$key] = $time;
            }
        }
        if (array_key_exists('min_count_change', $input) && is_numeric($input['min_count_change'])) {
            // Past 100 the threshold stops being a preference and starts
            // being a way to switch monitoring off by accident.
            $prefs['min_count_change'] = max(1, min(100, (int)$input['min_count_change']));
        }

        DB::query(
            'INSERT INTO review_alert_preferences
                (business_id, email_enabled, push_enabled, delivery, quiet_hours_enabled,
                 quiet_start, quiet_end, weekly_report_enabled, min_count_change)
             VALUES (?,?,?,?,?,?,?,?,?)
             ON DUPLICATE KEY UPDATE
                email_enabled=VALUES(email_enabled), push_enabled=VALUES(push_enabled),
                delivery=VALUES(delivery), quiet_hours_enabled=VALUES(quiet_hours_enabled),
                quiet_start=VALUES(quiet_start), quiet_end=VALUES(quiet_end),
                weekly_report_enabled=VALUES(weekly_report_enabled),
                min_count_change=VALUES(min_count_change)',
            [$bid, $prefs['email_enabled'], $prefs['push_enabled'], $prefs['delivery'],
             $prefs['quiet_hours_enabled'], $prefs['quiet_start'], $prefs['quiet_end'],
             $prefs['weekly_report_enabled'], $prefs['min_count_change']]
        );
        return self::preferences($bid);
    }

    // ---------- Pure logic (no DB) ----------

    /**
     * Did the listing move enough to bother the owner (pure)?
     *
     * $prev is the alert baseline and $current what this poll saw, both
     * ['review_count' => int, 'rating' => ?float]. A null $prev is the first
     * poll, which only ever sets the baseline — alerting on it would tell
     * every shop that just connected a listing that they gained 128 reviews.
     *
     * The count wins when both numbers move, since one alert carrying both
     * totals says everything two alerts would. A rating change on its own
     * needs the count to be identical and the rating to move a full tenth,
     * which is Google's own display precision; anything smaller isn't a
     * number the listing ever showed. That case is real, by the way — someone
     * edits an old review, or Google recalculates — so it gets an alert that
     * says the rating moved while the count didn't, and nothing more.
     */
    public static function detect(?array $prev, array $current, int $threshold = 1): ?array
    {
        if ($prev === null || !isset($prev['review_count'])) return null;
        $threshold = max(1, $threshold);
        $previousCount = (int)$prev['review_count'];
        $currentCount = (int)($current['review_count'] ?? 0);
        $previousRating = self::normalizeRating($prev['rating'] ?? null);
        $currentRating = self::normalizeRating($current['rating'] ?? null);
        $countDelta = $currentCount - $previousCount;
        $ratingDelta = ($previousRating !== null && $currentRating !== null)
            ? round($currentRating - $previousRating, 1) : null;

        if ($countDelta >= $threshold) $type = 'count_increase';
        elseif ($countDelta <= -$threshold) $type = 'count_decrease';
        elseif ($countDelta === 0 && $ratingDelta !== null && abs($ratingDelta) >= 0.1) $type = 'rating_change';
        else return null;

        return [
            'alert_type' => $type,
            'previous_count' => $previousCount,
            'current_count' => $currentCount,
            'count_delta' => $countDelta,
            'previous_rating' => $previousRating,
            'current_rating' => $currentRating,
            'rating_delta' => $ratingDelta,
        ];
    }

    /**
     * Is the shop asleep right now (pure)?
     *
     * Times are 'H:i' in the shop's timezone and overnight windows are the
     * normal case, so 22:00–08:00 covers late evening and early morning
     * rather than nothing at all. The start minute counts as quiet and the
     * end minute doesn't, which means an 8am digest and quiet hours ending
     * at 08:00 don't fight. Start equal to end means no quiet hours — the
     * other reading, quiet all day, would silently swallow every alert.
     */
    public static function inQuietHours(array $prefs, int $now): bool
    {
        if (empty($prefs['quiet_hours_enabled'])) return false;
        $start = self::normalizeTime($prefs['quiet_start'] ?? null);
        $end = self::normalizeTime($prefs['quiet_end'] ?? null);
        if ($start === null || $end === null || $start === $end) return false;
        $local = self::localTime($now, $prefs['timezone'] ?? null);
        $minutes = (int)$local->format('G') * 60 + (int)$local->format('i');
        [$startMinutes, $endMinutes] = [self::minutesOf($start), self::minutesOf($end)];
        return $startMinutes < $endMinutes
            ? $minutes >= $startMinutes && $minutes < $endMinutes
            : $minutes >= $startMinutes || $minutes < $endMinutes;
    }

    /**
     * Has this shop's daily digest come due (pure)?
     *
     * Once a day from 8am shop time. Cron stamps last_digest_at even when a
     * cycle had nothing in it, so an alert landing at 3pm waits for tomorrow
     * morning instead of dragging today's digest out late — the owner picked
     * a morning summary, not "whenever the first thing happens".
     */
    public static function digestDue(array $prefs, int $now): bool
    {
        if (($prefs['delivery'] ?? 'instant') !== 'daily_digest') return false;
        $morning = self::localMorning($now, $prefs['timezone'] ?? null);
        if ($now < $morning) return false;
        $last = !empty($prefs['last_digest_at']) ? strtotime((string)$prefs['last_digest_at']) : null;
        return $last === null || $last === false || $last < $morning;
    }

    /**
     * Has the Monday report come due (pure)? Mondays from 8am shop time, once.
     * A Monday the cron misses entirely is skipped rather than caught up on
     * Wednesday, because a "your week" email midweek reads as a bug.
     */
    public static function weeklyDue(array $prefs, int $now): bool
    {
        if (empty($prefs['weekly_report_enabled'])) return false;
        if ((int)self::localTime($now, $prefs['timezone'] ?? null)->format('N') !== 1) return false;
        $morning = self::localMorning($now, $prefs['timezone'] ?? null);
        if ($now < $morning) return false;
        $last = !empty($prefs['last_weekly_report_at'])
            ? strtotime((string)$prefs['last_weekly_report_at']) : null;
        return $last === null || $last === false || $last < $morning;
    }

    /** Group alert rows by business, keeping the order they arrived in (pure). */
    public static function groupForDigest(array $alerts): array
    {
        $groups = [];
        foreach ($alerts as $alert) {
            if (empty($alert['business_id'])) continue;
            $groups[(int)$alert['business_id']][] = $alert;
        }
        return $groups;
    }

    /**
     * A fixed 0–30 minute offset per listing (pure).
     *
     * Without it, every listing connected on the same afternoon would stay
     * due in the same cron run forever, and the per-run cap would keep
     * starving whichever ones sorted last. Hashing the listing rather than
     * rolling dice means the spread is stable and a retry doesn't shuffle it.
     */
    public static function jitterSeconds(int $bid, int $locationKey, string $placeId): int
    {
        return (int)(crc32($bid . ':' . $locationKey . ':' . $placeId) % 1801);
    }

    /**
     * Google's own page for a listing, or null for an ID we wouldn't send
     * Google. This is the listing, not the write-a-review dialog
     * ReviewService builds for customers — the owner wants to read what's
     * new, not review themselves.
     */
    public static function listingUrl(?string $placeId): ?string
    {
        $valid = ReviewSnapshotService::validPlaceId($placeId);
        return $valid === null ? null
            : 'https://www.google.com/maps/place/?q=place_id:' . rawurlencode($valid);
    }

    /**
     * The words for one alert, shared by the inbox, the notification, the
     * email and the push so they can't drift apart (pure).
     *
     * Every Places alert says plainly that Google shares totals and nothing
     * else. Repeating that in each message might look cautious, but "your
     * review count went up by 2" invites exactly one question — who, and what
     * did they say? — and the answer belongs in the same breath, along with
     * where to look. Rows may carry location_name and business_name (inbox()
     * joins them); without them the wording stays correct, just less specific.
     *
     * @return array{title: string, body: string}
     */
    public static function alertText(array $alert): array
    {
        $where = trim((string)($alert['location_name'] ?? ''))
            ?: trim((string)($alert['business_name'] ?? ''));
        $listing = $where !== '' ? $where . ' on Google' : 'Your Google listing';
        $totalsOnly = 'Google only shares the public totals with us — it doesn\'t tell us '
            . 'who reviewed or what they wrote, so open your listing to see what changed.';
        $previous = isset($alert['previous_count']) && $alert['previous_count'] !== null
            ? (int)$alert['previous_count'] : null;
        $current = isset($alert['current_count']) && $alert['current_count'] !== null
            ? (int)$alert['current_count'] : null;
        $delta = isset($alert['count_delta']) && $alert['count_delta'] !== null
            ? (int)$alert['count_delta']
            : (($previous !== null && $current !== null) ? $current - $previous : null);
        $rating = self::ratingPhrase($alert);

        switch ($alert['alert_type'] ?? '') {
            case 'count_increase':
                $by = $delta !== null && $delta > 0 ? $delta : null;
                return [
                    'title' => 'Review count up' . ($by ? ' by ' . $by : '')
                        . ($where !== '' ? ' at ' . $where : ''),
                    'body' => $listing . ' went from ' . self::reviews($previous) . ' to '
                        . self::reviews($current) . $rating . '. ' . $totalsOnly,
                ];
            case 'count_decrease':
                $by = $delta !== null && $delta < 0 ? abs($delta) : null;
                return [
                    'title' => 'Review count down' . ($by ? ' by ' . $by : '')
                        . ($where !== '' ? ' at ' . $where : ''),
                    'body' => $listing . ' went from ' . self::reviews($previous) . ' to '
                        . self::reviews($current) . $rating . '. Counts fall when a reviewer '
                        . 'deletes their review or Google removes one that breaks its policies; '
                        . 'either way ' . lcfirst($totalsOnly),
                ];
            case 'rating_change':
                $from = self::normalizeRating($alert['previous_rating'] ?? null);
                $to = self::normalizeRating($alert['current_rating'] ?? null);
                return [
                    'title' => 'Google rating now ' . ($to !== null ? number_format($to, 1) : 'changed')
                        . ($where !== '' ? ' at ' . $where : ''),
                    'body' => $listing . ' still shows ' . self::reviews($current) . ', but the rating moved'
                        . ($from !== null && $to !== null
                            ? ' from ' . number_format($from, 1) . ' to ' . number_format($to, 1) : '')
                        . '. That usually means someone edited an existing review, or Google '
                        . 'recalculated. ' . $totalsOnly,
                ];
            case 'private_feedback':
                $stars = isset($alert['stars']) && $alert['stars'] !== null ? (int)$alert['stars'] : null;
                $comment = trim((string)($alert['feedback_comment'] ?? ''));
                return [
                    'title' => 'New ' . ($stars ? $stars . '-star ' : '') . 'private feedback'
                        . ($where !== '' ? ' at ' . $where : ''),
                    'body' => ($comment !== ''
                            ? '“' . self::excerpt($comment, 220) . '” '
                            : 'A customer left a low rating without a comment. ')
                        . 'This came to you privately, though the customer saw the Google '
                        . 'option on the same screen and may still post there.',
                ];
            case 'new_review':
                // Phase C, and the one alert where we really have seen the
                // review: the owner connected their own Business Profile, so
                // the stars are Google's, not a guess. The words still don't
                // travel. An email or a push notification would put a
                // customer's comment in a mailbox and on a lock screen, and
                // it would outlive the 30 days Google lets us store the
                // content for. The dashboard is where the review lives, so
                // the alert says how many stars and points there.
                $stars = isset($alert['stars']) && $alert['stars'] !== null ? (int)$alert['stars'] : null;
                $stars = $stars !== null && $stars >= 1 && $stars <= 5 ? $stars : null;
                $urgent = $stars !== null && $stars <= 3;
                return [
                    'title' => 'New ' . ($stars ? $stars . '-star ' : '') . 'Google review'
                        . ($where !== '' ? ' at ' . $where : ''),
                    'body' => $listing . ' has a new '
                        . ($stars ? $stars . '-star ' : '') . 'review. '
                        . ($urgent
                            ? 'Low ratings are worth answering while the visit is still fresh, '
                                . 'and a calm reply is mostly written for the next person reading.'
                            : 'A short thank you keeps the listing looking looked after.')
                        . ' Open your review alerts to read it and reply from the dashboard.',
                ];
            default:
                return [
                    'title' => 'Review update' . ($where !== '' ? ' at ' . $where : ''),
                    'body' => $listing . ' changed. ' . $totalsOnly,
                ];
        }
    }

    private static function reviews(?int $count): string
    {
        if ($count === null) return 'its previous total';
        return number_format($count) . ($count === 1 ? ' review' : ' reviews');
    }

    /** " (4.7 stars, was 4.6)", " (4.7 stars)", or nothing when there's no rating yet. */
    private static function ratingPhrase(array $alert): string
    {
        $from = self::normalizeRating($alert['previous_rating'] ?? null);
        $to = self::normalizeRating($alert['current_rating'] ?? null);
        if ($to === null) return '';
        $phrase = ' (' . number_format($to, 1) . ' stars';
        if ($from !== null && $from !== $to) $phrase .= ', was ' . number_format($from, 1);
        return $phrase . ')';
    }

    /**
     * Cut to a character limit without assuming mbstring. Production has it,
     * but a missing extension shouldn't be the reason a notification quietly
     * fails inside a try/catch — and substr() alone can split a UTF-8
     * character in a customer's comment into mojibake.
     */
    private static function clip(string $text, int $max): string
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text) <= $max ? $text : mb_substr($text, 0, $max);
        }
        $chars = preg_split('//u', $text, -1, PREG_SPLIT_NO_EMPTY);
        if ($chars === false) return substr($text, 0, $max);
        return count($chars) <= $max ? $text : implode('', array_slice($chars, 0, $max));
    }

    private static function excerpt(string $text, int $max): string
    {
        $text = trim((string)preg_replace('/\s+/u', ' ', $text));
        $clipped = self::clip($text, $max);
        return $clipped === $text ? $text : rtrim(self::clip($text, $max - 1)) . '…';
    }

    // ---------- The inbox ----------

    /**
     * One business's alerts, newest first, optionally one tab's worth.
     *
     * Expired snoozes are woken here rather than papered over in the query.
     * Persisting the change means the inbox, the badge count, the summary and
     * cron's delivery pass all read the same status, instead of each of them
     * needing its own idea of what "snoozed but past due" means. It's a small
     * indexed update on a page the owner opened anyway.
     *
     * The private comment comes from feedback by join, never a copy on the
     * alert: the feedback row owns those words, and duplicating a customer's
     * comment into payload_json would leave a second copy behind if the
     * original is ever deleted.
     */
    public static function inbox(int $bid, ?string $status = null): array
    {
        try {
            self::unsnoozeExpired($bid);
            $where = 'a.business_id=?';
            $params = [$bid];
            if ($status !== null && in_array($status, self::STATUSES, true)) {
                $where .= ' AND a.status=?';
                $params[] = $status;
            }
            $rows = DB::all(
                "SELECT a.*, l.name AS location_name, b.name AS business_name,
                        f.comment AS feedback_comment, f.submitted_at AS feedback_submitted_at
                   FROM review_alerts a
                   JOIN businesses b ON b.id=a.business_id
                   LEFT JOIN locations l ON l.id=a.location_id
                   LEFT JOIN feedback f ON f.id=a.feedback_id
                  WHERE $where
                  ORDER BY a.created_at DESC, a.id DESC
                  LIMIT 500",
                $params
            );
        } catch (\Throwable $e) {
            return []; // pre-migration 013
        }
        return array_map(fn(array $row) => self::normalizeAlert($row), $rows);
    }

    /**
     * Put an alert away for a while. Snoozing also holds its pending email:
     * the owner has plainly seen the thing, and mailing it anyway at 8am
     * would make the button feel decorative. A handled alert can't be
     * snoozed, since handled is the end of the line.
     */
    public static function snooze(int $bid, int $id, int $hours): bool
    {
        $hours = max(1, min(24 * 30, $hours));
        try {
            DB::query(
                "UPDATE review_alerts SET status='snoozed', snooze_until=?
                  WHERE id=? AND business_id=? AND status IN ('new','snoozed')",
                [self::dt(time() + $hours * 3600), $id, $bid]
            );
            // Ask the row, not rowCount(): MySQL reports changed rows, so
            // snoozing twice for the same stretch would look like a failure.
            return DB::one("SELECT id FROM review_alerts WHERE id=? AND business_id=? AND status='snoozed'",
                [$id, $bid]) !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Mark an alert dealt with. Safe to call twice — a double-click keeps the
     * original handled_at rather than rewriting when the work happened, and
     * the caller still hears "yes, it's handled".
     */
    public static function markHandled(int $bid, int $id, ?int $userId = null): bool
    {
        try {
            DB::query(
                "UPDATE review_alerts
                    SET status='handled', snooze_until=NULL,
                        handled_at=COALESCE(handled_at, ?),
                        handled_by=COALESCE(handled_by, ?)
                  WHERE id=? AND business_id=?",
                [self::dt(time()), $userId, $id, $bid]
            );
            return DB::one("SELECT id FROM review_alerts WHERE id=? AND business_id=? AND status='handled'",
                [$id, $bid]) !== null;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * The numbers above the inbox.
     *
     * total, the three statuses, by_type and net_count_change all describe the
     * same window, so they add up in front of the owner. The badge needs
     * something else — what's still open right now, including a snooze from
     * six weeks ago — so that rides along separately as open_new and
     * open_snoozed rather than quietly redefining "new".
     *
     * net_count_change sums the deltas we alerted on. Because the baseline
     * holds still between alerts those deltas telescope into the real move
     * across the window, apart from a listing whose Place ID changed and
     * reset, and moves still sitting below the threshold. Copy should call it
     * the change we detected, not the change Google certified.
     */
    public static function summary(int $bid, int $days = 30): array
    {
        $days = max(1, min(365, $days));
        $out = [
            'days' => $days,
            'total' => 0,
            'new' => 0,
            'snoozed' => 0,
            'handled' => 0,
            'by_type' => array_fill_keys(self::TYPES, 0),
            'net_count_change' => 0,
            'open_new' => 0,
            'open_snoozed' => 0,
        ];
        try {
            self::unsnoozeExpired($bid);
            $rows = DB::all(
                'SELECT status, alert_type, COUNT(*) AS n, COALESCE(SUM(count_delta),0) AS delta
                   FROM review_alerts
                  WHERE business_id=? AND created_at >= ?
                  GROUP BY status, alert_type',
                [$bid, self::dt(time() - $days * 86400)]
            );
            foreach ($rows as $row) {
                $n = (int)$row['n'];
                $out['total'] += $n;
                if (in_array($row['status'], self::STATUSES, true)) $out[$row['status']] += $n;
                // An unknown type still counts towards the total; it just
                // doesn't get to invent a column in the dashboard.
                if (isset($out['by_type'][$row['alert_type']])) $out['by_type'][$row['alert_type']] += $n;
                $out['net_count_change'] += (int)$row['delta'];
            }
            foreach (DB::all(
                "SELECT status, COUNT(*) AS n FROM review_alerts
                  WHERE business_id=? AND status IN ('new','snoozed') GROUP BY status", [$bid]
            ) as $row) {
                $out['open_' . $row['status']] = (int)$row['n'];
            }
        } catch (\Throwable $e) {
            // Pre-migration 013. Zeros are the honest answer here.
        }
        return $out;
    }

    /**
     * Put a 1–3 star private note in the inbox, whatever the plan.
     *
     * FeedbackService::alertOwner() already emails the owner and drops the
     * in-app notification, and that immediate email stays exactly as it was —
     * a bad visit shouldn't wait for a morning digest because we built an
     * inbox. So this row arrives with its delivery fields stamped: the alert
     * exists to be triaged, not to be mailed a second time. The unique key on
     * feedback_id makes a repeated hook return the row that's already there.
     *
     * Fail-soft by design, since it runs inside a customer's feedback
     * submission. Before migration 013 it returns null and the email still
     * goes out.
     */
    public static function recordPrivateFeedback(array $feedback, array $business): ?int
    {
        $rating = isset($feedback['rating']) && $feedback['rating'] !== null ? (int)$feedback['rating'] : 0;
        $feedbackId = (int)($feedback['id'] ?? 0);
        $bid = (int)($business['id'] ?? 0);
        // 4-5 stars stay out of the alerts inbox. Good news belongs in the
        // feedback list; this inbox is for things that want attention, and
        // filling it with praise would bury the one note that matters.
        if (!$bid || !$feedbackId || $rating < 1 || $rating > 3) return null;
        try {
            $existing = DB::one('SELECT id FROM review_alerts WHERE feedback_id=?', [$feedbackId]);
            if ($existing) return (int)$existing['id'];
            $locationId = !empty($feedback['location_id']) ? (int)$feedback['location_id'] : null;
            if ($locationId && !DB::one('SELECT id FROM locations WHERE id=? AND business_id=?',
                    [$locationId, $bid])) {
                $locationId = null; // stale or cross-tenant id; the alert matters more than the pointer
            }
            $now = self::dt(time());
            return DB::insert('review_alerts', [
                'business_id' => $bid,
                'location_id' => $locationId,
                'alert_type' => 'private_feedback',
                'source' => 'private_feedback',
                'feedback_id' => $feedbackId,
                'stars' => $rating,
                // Ids only. The comment stays on the feedback row.
                'payload_json' => json_encode(['feedback_id' => $feedbackId, 'rating' => $rating]),
                'status' => 'new',
                'emailed_at' => $now,
                'digest_sent_at' => $now,
                'instant_processed_at' => $now,
            ]);
        } catch (\Throwable $e) {
            // Two submissions racing past the check above land here on the
            // unique key; hand back the winner rather than calling it a loss.
            try {
                $existing = DB::one('SELECT id FROM review_alerts WHERE feedback_id=?', [$feedbackId]);
                return $existing ? (int)$existing['id'] : null;
            } catch (\Throwable $e2) {
                return null;
            }
        }
    }

    /**
     * Put a synced Google review in the inbox (Phase C).
     *
     * GoogleBusinessService calls this only for reviews that appeared after
     * a listing's first sync, because the first sync is a baseline: the 128
     * reviews that were there all along aren't news, and announcing them
     * would bury the one that arrives tomorrow. The unique key on
     * (business_id, external_review_id) makes a repeated call return the row
     * that's already there, which matters because Pub/Sub delivers at least
     * once and cron will happily see the same review again.
     *
     * Nothing the customer wrote goes on the alert — no comment, no name, not
     * even in payload_json. google_reviews owns those words under a 30-day
     * clock, and a copy here would quietly outlive it and survive a
     * disconnect. Stars and ids are enough for the inbox, the email and the
     * push, all of which point back to the dashboard anyway.
     *
     * $review is a google_reviews row and $listing its gbp_locations row.
     * Fail-soft like recordPrivateFeedback(): a sync that stored the review
     * shouldn't report failure because the inbox wasn't migrated yet.
     */
    public static function recordNewReview(array $review, array $listing, ?int $now = null): ?int
    {
        $now = $now ?? time();
        $bid = (int)($review['business_id'] ?? $listing['business_id'] ?? 0);
        $external = trim((string)($review['external_review_id'] ?? ''));
        if (!$bid || $external === '') return null;
        $stars = isset($review['stars']) && $review['stars'] !== null ? (int)$review['stars'] : null;
        $stars = $stars !== null && $stars >= 1 && $stars <= 5 ? $stars : null;
        try {
            $existing = DB::one(
                'SELECT id FROM review_alerts WHERE business_id=? AND external_review_id=?',
                [$bid, $external]);
            if ($existing) return (int)$existing['id'];
            $locationId = !empty($review['location_id']) ? (int)$review['location_id']
                : (!empty($listing['location_id']) ? (int)$listing['location_id'] : null);
            if ($locationId && !DB::one('SELECT id FROM locations WHERE id=? AND business_id=?',
                    [$locationId, $bid])) {
                $locationId = null; // stale mapping; the alert matters more than the pointer
            }
            $alert = [
                'business_id' => $bid,
                'location_id' => $locationId,
                'alert_type' => 'new_review',
                'source' => 'gbp',
                'external_review_id' => $external,
                'stars' => $stars,
                'listing_url' => self::listingUrl($listing['place_id'] ?? null),
                // Ids only. The comment stays on google_reviews, on its clock.
                'payload_json' => json_encode([
                    'google_review_id' => isset($review['id']) ? (int)$review['id'] : null,
                    'gbp_location_id' => isset($listing['id']) ? (int)$listing['id'] : null,
                    'stars' => $stars,
                ]),
                'status' => 'new',
                'created_at' => self::dt($now),
            ];
            $alertId = DB::insert('review_alerts', $alert);
            $business = DB::one('SELECT name, owner_id FROM businesses WHERE id=?', [$bid]);
            self::notifyInApp($alert + ['id' => $alertId,
                'location_name' => $listing['title'] ?? null,
                'business_name' => $business['name'] ?? null],
                (int)($business['owner_id'] ?? 0), $now);
            return $alertId;
        } catch (\Throwable $e) {
            // A Pub/Sub push and a cron sync racing past the check above land
            // here on the unique key; hand back the winner.
            try {
                $existing = DB::one(
                    'SELECT id FROM review_alerts WHERE business_id=? AND external_review_id=?',
                    [$bid, $external]);
                return $existing ? (int)$existing['id'] : null;
            } catch (\Throwable $e2) {
                return null;
            }
        }
    }

    /**
     * What the dashboard shows about monitoring itself, one row per listing
     * that has a Place ID of its own or has been polled before.
     *
     * Listings without a Place ID aren't here — an empty result is the signal
     * to show the "add your Place ID" setup step, and inventing rows for
     * shops that never connected anything would make monitoring look broken
     * rather than unstarted. An ID that's really a pasted link does appear,
     * flagged place_id_valid=false, because that's a fix the owner can make.
     */
    public static function monitoringState(int $bid): array
    {
        try {
            $business = DB::one(
                'SELECT id, name, google_place_id FROM businesses WHERE id=?', [$bid]);
            if (!$business) return [];
            $locations = DB::all(
                'SELECT id, name, google_place_id FROM locations
                  WHERE business_id=? AND is_active=1 ORDER BY id', [$bid]);
        } catch (\Throwable $e) {
            return [];
        }
        $states = [];
        try {
            foreach (DB::all('SELECT * FROM review_monitoring_state WHERE business_id=?', [$bid]) as $row) {
                $states[(int)$row['location_id']] = $row;
            }
        } catch (\Throwable $e) { /* pre-migration 013: listings, but no polling yet */ }

        $listings = [[0, null, $business['google_place_id'] ?? null]];
        foreach ($locations as $location) {
            $listings[] = [(int)$location['id'], $location['name'], $location['google_place_id'] ?? null];
        }
        $out = [];
        foreach ($listings as [$key, $name, $placeId]) {
            $state = $states[$key] ?? null;
            $placeId = trim((string)($placeId ?? '')) ?: null;
            if ($placeId === null && !$state) continue;
            $out[] = [
                'location_id' => $key ?: null,
                'location_key' => $key,
                'location_name' => $name,
                'business_name' => $business['name'],
                'is_main' => $key === 0,
                'place_id' => $placeId,
                'place_id_valid' => ReviewSnapshotService::validPlaceId($placeId) !== null,
                'listing_url' => self::listingUrl($placeId),
                // last_* is the alert baseline; observed_* is what Google
                // showed most recently. Show observed, explain last only if
                // the owner raised their threshold.
                'last_count' => isset($state['last_count']) && $state['last_count'] !== null
                    ? (int)$state['last_count'] : null,
                'last_rating' => self::normalizeRating($state['last_rating'] ?? null),
                'baseline_count' => isset($state['last_count']) && $state['last_count'] !== null
                    ? (int)$state['last_count'] : null,
                'baseline_rating' => self::normalizeRating($state['last_rating'] ?? null),
                'observed_count' => isset($state['observed_count']) && $state['observed_count'] !== null
                    ? (int)$state['observed_count'] : null,
                'observed_rating' => self::normalizeRating($state['observed_rating'] ?? null),
                'baseline_established' => $state !== null && ($state['last_count'] ?? null) !== null,
                'last_polled_at' => $state['last_polled_at'] ?? null,
                'next_poll_at' => $state['next_poll_at'] ?? null,
                'last_error' => $state['last_error'] ?? null,
                'consecutive_failures' => (int)($state['consecutive_failures'] ?? 0),
            ];
        }
        return $out;
    }

    // ---------- Polling Google's totals ----------

    /**
     * Poll every listing that's due, up to $limit of them.
     *
     * One official Places API (New) call per Place ID through
     * ReviewSnapshotService::fetchPlaces(), which already asks for the
     * cheapest field mask that answers the question (rating,userRatingCount)
     * and keeps the key in a header. The same ID saved on both the business
     * and its only location costs one call in a run, not two.
     *
     * A first poll, and a poll after the owner changes the Place ID, only
     * sets the baseline. Comparing a new listing against the old one's totals
     * would produce a dramatic alert about nothing that happened. When a real
     * change fires we also write a review_snapshots row, so the trend chart
     * moves the same day the owner hears about it instead of at the weekly
     * refresh; unchanged polls don't get one, or the history would fill with
     * four identical rows a day.
     *
     * Alerts are recorded here and delivered by deliverPending() or
     * sendDigests(), which runCron() calls straight after. Keeping the split
     * means quiet hours, digests and a cron run that dies halfway all get the
     * same answer: the row is pending until something deals with it.
     *
     * $transport and $now are injectable for tests, exactly as in
     * ReviewSnapshotService.
     */
    public static function pollDue(int $limit = self::CRON_LIMIT, ?callable $transport = null, ?int $now = null): array
    {
        $now = $now ?? time();
        $out = ['configured' => ReviewSnapshotService::placesConfigured(), 'checked' => 0,
                'api_calls' => 0, 'baselines' => 0, 'alerts' => 0, 'unchanged' => 0,
                'failed' => 0, 'not_due' => 0, 'alert_ids' => []];
        if (!$out['configured']) {
            return $out + ['note' => 'GOOGLE_PLACES_API_KEY not set; listings are not being monitored'];
        }
        try {
            $targets = self::pollTargets();
        } catch (\Throwable $e) {
            return $out + ['note' => 'review monitoring tables not available yet (migration 013)'];
        }

        $cache = [];       // place_id => mapped Places result, this run only
        $preferences = []; // business_id => settings, this run only
        foreach ($targets as $target) {
            $nextPoll = !empty($target['next_poll_at']) ? strtotime((string)$target['next_poll_at']) : null;
            if ($nextPoll !== null && $nextPoll !== false && $nextPoll > $now) {
                $out['not_due']++;
                continue;
            }
            if ($out['checked'] >= max(1, $limit)) break;
            $out['checked']++;
            $bid = (int)$target['business_id'];
            try {
                if (!isset($cache[$target['place_id']])) {
                    $out['api_calls']++;
                    $cache[$target['place_id']] = ReviewSnapshotService::fetchPlaces($target['place_id'], $transport);
                }
                $prefs = $preferences[$bid] ??= self::preferences($bid);
                $outcome = self::applyPoll($target, $cache[$target['place_id']],
                    (int)$prefs['min_count_change'], $now);
                $out[$outcome['result']]++;
                if (!empty($outcome['alert_id'])) $out['alert_ids'][] = (int)$outcome['alert_id'];
            } catch (\Throwable $e) {
                // One listing's database hiccup shouldn't stop the rest of the
                // run, and the exception may quote request details, so it
                // doesn't get logged with them.
                $out['failed']++;
                error_log('review alert poll failed for business ' . $bid);
            }
        }
        return $out;
    }

    /**
     * Every listing we're allowed to spend a Places call on: active shops on a
     * plan with review_alerts, the business listing when it has its own Place
     * ID, and each active location that has one of its own.
     *
     * The plan join mirrors PlanService — the newest subscription decides, and
     * a shop with no subscription at all reads as LITE — because a SQL shortcut
     * that disagreed with the dashboard's gate would either poll shops that
     * didn't pay or skip shops that did. Read-only subscriptions are left out:
     * the trial or the grace period ended, and billing the platform four times
     * a day for a shop that can't open the inbox helps nobody. A cancelled
     * subscription inside its paid period still polls, since they paid for it.
     */
    private static function pollTargets(): array
    {
        $state = 's.id AS state_id, s.place_id AS state_place_id, s.last_count, s.last_rating,
                  s.next_poll_at, s.consecutive_failures';
        $businesses = DB::all(
            "SELECT b.id AS business_id, 0 AS location_key, NULL AS location_name,
                    b.name AS business_name, b.owner_id, b.google_place_id AS place_id, $state
               FROM businesses b " . self::featureJoin() . "
               LEFT JOIN review_monitoring_state s ON s.business_id=b.id AND s.location_id=0
              WHERE b.status='active' AND (sub.id IS NULL OR sub.status<>'read_only')
                AND b.google_place_id IS NOT NULL AND b.google_place_id <> ''"
        );
        $locations = DB::all(
            "SELECT l.business_id, l.id AS location_key, l.name AS location_name,
                    b.name AS business_name, b.owner_id, l.google_place_id AS place_id, $state
               FROM locations l
               JOIN businesses b ON b.id=l.business_id " . self::featureJoin() . "
               LEFT JOIN review_monitoring_state s ON s.business_id=l.business_id AND s.location_id=l.id
              WHERE b.status='active' AND l.is_active=1
                AND (sub.id IS NULL OR sub.status<>'read_only')
                AND l.google_place_id IS NOT NULL AND l.google_place_id <> ''"
        );
        $targets = [];
        foreach (array_merge($businesses, $locations) as $row) {
            $placeId = ReviewSnapshotService::validPlaceId($row['place_id']);
            if ($placeId === null) continue; // a pasted link; the dashboard flags it for the owner
            $row['place_id'] = $placeId;
            $targets[] = $row;
        }
        // Never-polled first, then longest overdue, so the per-run cap can't
        // keep starving the same listings. Sorting in PHP because the two
        // queries above can't order against each other.
        usort($targets, fn($a, $b) => [(string)($a['next_poll_at'] ?? ''), (int)$a['business_id'], (int)$a['location_key']]
            <=> [(string)($b['next_poll_at'] ?? ''), (int)$b['business_id'], (int)$b['location_key']]);
        return $targets;
    }

    /** The plan-feature gate, written once so polling and the weekly report agree. */
    private static function featureJoin(): string
    {
        return "LEFT JOIN subscriptions sub ON sub.id=(SELECT MAX(id) FROM subscriptions WHERE business_id=b.id)
                JOIN plans p ON p.id=COALESCE(sub.plan_id, (SELECT id FROM plans WHERE slug='lite'))
                JOIN plan_features pf ON pf.plan_id=p.id AND pf.feature_key='" . self::FEATURE . "'
                     AND pf.feature_value NOT IN ('0','')";
    }

    /** Fold one Places answer into the listing's state, alerting if it earned one. */
    private static function applyPoll(array $target, array $result, int $threshold, int $now): array
    {
        $bid = (int)$target['business_id'];
        $key = (int)$target['location_key'];
        $placeId = (string)$target['place_id'];
        $jitter = self::jitterSeconds($bid, $key, $placeId);

        if (empty($result['ok'])) {
            $failures = (int)($target['consecutive_failures'] ?? 0) + 1;
            $backoff = min(self::MAX_BACKOFF_SECONDS, self::POLL_SECONDS * (2 ** min(3, $failures - 1)));
            // The baseline and the last totals we saw stay exactly as they
            // were. Google refusing to answer isn't evidence the listing
            // changed, so it never produces an alert.
            self::saveState($bid, $key, $placeId, [
                'last_polled_at' => self::dt($now),
                'next_poll_at' => self::dt($now + $backoff + $jitter),
                'last_error' => (string)($result['status'] ?? 'BAD_RESPONSE'),
                'consecutive_failures' => $failures,
            ]);
            AuditService::log('review_alert.places_failed', $bid,
                $key ? 'location' : 'business', $key ?: $bid,
                ['status' => (string)($result['status'] ?? 'BAD_RESPONSE')]);
            return ['result' => 'failed'];
        }

        $current = ['review_count' => (int)$result['review_count'],
                    'rating' => self::normalizeRating($result['rating'] ?? null)];
        $common = [
            'observed_count' => $current['review_count'],
            'observed_rating' => $current['rating'],
            'last_polled_at' => self::dt($now),
            'next_poll_at' => self::dt($now + self::POLL_SECONDS + $jitter),
            'last_error' => null,
            'consecutive_failures' => 0,
        ];
        $sameListing = !empty($target['state_id'])
            && (string)($target['state_place_id'] ?? '') === $placeId
            && ($target['last_count'] ?? null) !== null;

        if (!$sameListing) {
            self::saveState($bid, $key, $placeId, $common + [
                'last_count' => $current['review_count'],
                'last_rating' => $current['rating'],
            ]);
            return ['result' => 'baselines'];
        }

        $change = self::detect(
            ['review_count' => (int)$target['last_count'],
             'rating' => self::normalizeRating($target['last_rating'] ?? null)],
            $current, $threshold
        );
        if ($change === null) {
            // Below the threshold, or nothing moved. The baseline holds so
            // small moves can add up; only the bookkeeping advances.
            self::saveState($bid, $key, $placeId, $common);
            return ['result' => 'unchanged'];
        }

        $alert = [
            'business_id' => $bid,
            'location_id' => $key ?: null,
            'alert_type' => $change['alert_type'],
            'source' => 'places_api',
            'previous_count' => $change['previous_count'],
            'current_count' => $change['current_count'],
            'count_delta' => $change['count_delta'],
            'previous_rating' => $change['previous_rating'],
            'current_rating' => $change['current_rating'],
            'listing_url' => self::listingUrl($placeId),
            'payload_json' => json_encode(['place_id' => $placeId, 'threshold' => max(1, $threshold),
                                           'rating_delta' => $change['rating_delta']]),
            'status' => 'new',
            'created_at' => self::dt($now),
        ];
        $alertId = DB::insert('review_alerts', $alert);
        // The baseline moves only now, to the totals the owner was just told
        // about, so the next alert measures from there.
        self::saveState($bid, $key, $placeId, $common + [
            'last_count' => $current['review_count'],
            'last_rating' => $current['rating'],
        ]);
        try {
            DB::insert('review_snapshots', [
                'business_id' => $bid,
                'location_id' => $key ?: null,
                'rating' => $current['rating'],
                'review_count' => $current['review_count'],
                'source' => 'places_api',
                'captured_at' => self::dt($now),
                'created_by' => null,
            ]);
        } catch (\Throwable $e) { /* the trend can wait for the weekly refresh; the alert can't */ }
        self::notifyInApp($alert + ['id' => $alertId,
            'location_name' => $target['location_name'] ?? null,
            'business_name' => $target['business_name'] ?? null],
            (int)($target['owner_id'] ?? 0), $now);
        return ['result' => 'alerts', 'alert_id' => $alertId];
    }

    /** Upsert the columns this poll touched, leaving the rest of the state alone. */
    private static function saveState(int $bid, int $key, string $placeId, array $fields): void
    {
        $columns = array_merge(['business_id' => $bid, 'location_id' => $key, 'place_id' => $placeId], $fields);
        $names = array_keys($columns);
        $updates = [];
        foreach ($names as $name) {
            if (in_array($name, ['business_id', 'location_id'], true)) continue;
            $updates[] = "$name=VALUES($name)";
        }
        DB::query(
            'INSERT INTO review_monitoring_state (' . implode(',', $names) . ') VALUES ('
            . implode(',', array_fill(0, count($names), '?')) . ') ON DUPLICATE KEY UPDATE '
            . implode(',', $updates),
            array_values($columns)
        );
    }

    /**
     * The bell entry, written the moment an alert is detected. Quiet hours
     * govern the channels that can wake someone up; a row waiting in the
     * dashboard isn't one of them.
     */
    private static function notifyInApp(array $alert, int $ownerId, int $now): void
    {
        if (!$ownerId) return;
        $text = self::alertText($alert);
        try {
            DB::insert('notifications', [
                'business_id' => (int)$alert['business_id'],
                'user_id' => $ownerId,
                'type' => 'review_alert',
                'title' => self::clip($text['title'], 160),
                'body' => self::clip($text['body'], 500),
                'created_at' => self::dt($now),
            ]);
        } catch (\Throwable $e) { /* the inbox row is the record; the bell is a courtesy */ }
    }

    // ---------- Delivery ----------

    /**
     * Send what's pending for shops that want alerts straight away.
     *
     * Quiet hours simply leave the rows pending, and the first cron run after
     * they end sends the lot as one email. Grouping by business matters beyond
     * that: five locations moving in the same run is one message about a good
     * day, not five messages competing in an inbox.
     *
     * Only alerts still sitting as 'new' get mailed. Handled ones are closed
     * out here without a message, and snoozed ones wait for their snooze to
     * run out, at which point the email becomes the reminder the owner asked
     * for. Shops on the daily digest are skipped entirely; sendDigests() owns
     * them. A shop that switched from digest to instant gets its backlog on
     * the next run, which is what switching ought to mean.
     *
     * emailed_at and push_sent_at only claim a channel that really went out.
     * instant_processed_at is stamped either way, because "both channels are
     * off" and "no device is subscribed" aren't conditions a retry in five
     * minutes will fix. The email queue retries its own failures.
     */
    public static function deliverPending(?int $now = null): array
    {
        $now = $now ?? time();
        $out = ['businesses' => 0, 'alerts' => 0, 'emails' => 0, 'pushes' => 0,
                'deferred_quiet' => 0, 'handled_first' => 0];
        try {
            self::unsnoozeExpired(null, $now);
            $out['handled_first'] = DB::query(
                "UPDATE review_alerts SET instant_processed_at=?
                  WHERE status='handled' AND instant_processed_at IS NULL AND digest_sent_at IS NULL",
                [self::dt($now)]
            )->rowCount();
            $pending = self::pendingAlerts(null, $now, 500);
        } catch (\Throwable $e) {
            return $out + ['note' => 'review alerts not available yet (migration 013)'];
        }

        foreach (self::groupForDigest($pending) as $bid => $alerts) {
            $prefs = self::preferences($bid);
            if ($prefs['delivery'] !== 'instant') continue;
            if (self::inQuietHours($prefs, $now)) {
                $out['deferred_quiet'] += count($alerts);
                continue;
            }
            $business = self::businessWithOwner($bid);
            if (!$business) continue;
            $single = count($alerts) === 1;
            $subject = $single
                ? self::alertText($alerts[0])['title']
                : count($alerts) . ' review updates at ' . $business['name'];
            $sent = self::sendAlertEmail($business, $prefs, $alerts, $subject,
                $single ? null : 'Here\'s everything that changed on Google since we last checked.',
                'review_alert', $now);
            $pushed = self::sendAlertPush($business, $prefs, $alerts, $subject);
            self::stampAlerts($alerts, [
                'instant_processed_at' => self::dt($now),
                'emailed_at' => $sent ? self::dt($now) : null,
                'push_sent_at' => $pushed ? self::dt($now) : null,
            ]);
            $out['businesses']++;
            $out['alerts'] += count($alerts);
            $out['emails'] += $sent ? 1 : 0;
            $out['pushes'] += $pushed ? 1 : 0;
        }
        return $out;
    }

    /**
     * The morning summary for shops that asked for one.
     *
     * Businesses are enumerated from their settings rather than from pending
     * alerts, because a digest cycle with nothing in it still has to be
     * stamped — otherwise the first alert of the afternoon would drag the
     * morning digest out behind it. Quiet hours that run past 8am hold the
     * digest until they end, since a summary that arrives during the hours
     * the owner marked as quiet has missed the point of both settings.
     *
     * One push accompanies the digest when push is on and a device exists. It
     * says how many updates are waiting; the detail lives in the email and
     * the inbox.
     */
    public static function sendDigests(?int $now = null): array
    {
        $now = $now ?? time();
        $out = ['businesses' => 0, 'alerts' => 0, 'emails' => 0, 'pushes' => 0,
                'empty' => 0, 'deferred_quiet' => 0];
        try {
            self::unsnoozeExpired(null, $now);
            $rows = DB::all(
                "SELECT pr.business_id FROM review_alert_preferences pr
                   JOIN businesses b ON b.id=pr.business_id
                  WHERE pr.delivery='daily_digest' AND b.status='active'"
            );
        } catch (\Throwable $e) {
            return $out + ['note' => 'review alerts not available yet (migration 013)'];
        }

        foreach ($rows as $row) {
            $bid = (int)$row['business_id'];
            $prefs = self::preferences($bid);
            if (!self::digestDue($prefs, $now)) continue;
            if (self::inQuietHours($prefs, $now)) {
                $out['deferred_quiet']++;
                continue; // unstamped on purpose: the run after quiet hours still owes this digest
            }
            $alerts = self::pendingAlerts($bid, $now, 500);
            self::touchCycle($bid, 'last_digest_at', $now);
            if (!$alerts) {
                $out['empty']++;
                continue;
            }
            $business = self::businessWithOwner($bid);
            if (!$business) continue;
            $subject = 'Your review digest: ' . count($alerts)
                . (count($alerts) === 1 ? ' update' : ' updates') . ' at ' . $business['name'];
            $sent = self::sendAlertEmail($business, $prefs, $alerts, $subject,
                'Everything that changed on Google since your last digest.', 'review_digest', $now);
            $pushed = self::sendAlertPush($business, $prefs, $alerts, $subject);
            self::stampAlerts($alerts, [
                'digest_sent_at' => self::dt($now),
                'emailed_at' => $sent ? self::dt($now) : null,
                'push_sent_at' => $pushed ? self::dt($now) : null,
            ]);
            $out['businesses']++;
            $out['alerts'] += count($alerts);
            $out['emails'] += $sent ? 1 : 0;
            $out['pushes'] += $pushed ? 1 : 0;
        }
        return $out;
    }

    /**
     * Monday's week in review, for shops on a monitoring plan.
     *
     * It covers the alerts we detected, the private notes that came in, and
     * where each listing's totals stand now. Asks and clicks aren't repeated
     * here — the analytics page owns those, and mixing "we asked 40 people"
     * into the same email as "your count went up by 6" invites a causal claim
     * Google never gave us the data to make.
     *
     * A quiet week gets no email. "Nothing changed" every Monday trains the
     * owner to ignore the one that matters, so the cycle is stamped and the
     * shop hears from us when there's something to say. Unlike the digest,
     * this does re-check the plan, because there's no pending row a downgraded
     * shop is owed.
     */
    public static function sendWeeklyReports(?int $now = null): array
    {
        $now = $now ?? time();
        $out = ['businesses' => 0, 'emails' => 0, 'skipped_empty' => 0, 'deferred_quiet' => 0];
        try {
            $rows = DB::all(
                'SELECT b.id AS business_id FROM businesses b ' . self::featureJoin() . "
                  WHERE b.status='active' AND (sub.id IS NULL OR sub.status<>'read_only')"
            );
        } catch (\Throwable $e) {
            return $out + ['note' => 'review alerts not available yet (migration 013)'];
        }

        foreach ($rows as $row) {
            $bid = (int)$row['business_id'];
            $prefs = self::preferences($bid);
            if (!self::weeklyDue($prefs, $now)) continue;
            if (self::inQuietHours($prefs, $now)) {
                $out['deferred_quiet']++;
                continue;
            }
            self::touchCycle($bid, 'last_weekly_report_at', $now);
            try {
                $alerts = array_map(fn(array $a) => self::normalizeAlert($a), DB::all(
                    "SELECT a.*, l.name AS location_name, b.name AS business_name,
                            f.comment AS feedback_comment
                       FROM review_alerts a
                       JOIN businesses b ON b.id=a.business_id
                       LEFT JOIN locations l ON l.id=a.location_id
                       LEFT JOIN feedback f ON f.id=a.feedback_id
                      WHERE a.business_id=? AND a.created_at > ? AND a.created_at <= ?
                      ORDER BY a.created_at DESC, a.id DESC LIMIT 200",
                    [$bid, self::dt($now - 7 * 86400), self::dt($now)]
                ));
            } catch (\Throwable $e) {
                continue;
            }
            if (!$alerts) {
                $out['skipped_empty']++;
                continue;
            }
            $business = self::businessWithOwner($bid);
            if (!$business || empty($prefs['email_enabled'])) continue;
            $out['businesses']++;
            if (self::queueOwnerEmail($business,
                    'Your reviews this week at ' . $business['name'],
                    self::weeklyHtml($business, $alerts, self::monitoringState($bid)),
                    'review_weekly', $now)) {
                $out['emails']++;
            }
        }
        return $out;
    }

    /**
     * The cron job: poll, then deliver, then the scheduled summaries.
     *
     * Polling first means a change Google shows at 7:58am makes the 8am
     * digest instead of waiting a day. Emails go into the queue, which the
     * master cron drains earlier in its run, so an alert email leaves on the
     * next run — within five minutes, against a six-hour polling interval.
     */
    public static function runCron(?int $now = null, ?callable $transport = null): array
    {
        $now = $now ?? time();
        return [
            'poll' => self::pollDue(self::CRON_LIMIT, $transport, $now),
            'instant' => self::deliverPending($now),
            'digests' => self::sendDigests($now),
            'weekly' => self::sendWeeklyReports($now),
        ];
    }

    /** Alerts no delivery path has dealt with yet, and that the owner hasn't. */
    private static function pendingAlerts(?int $bid, int $now, int $limit): array
    {
        $where = "a.status='new' AND a.instant_processed_at IS NULL
                  AND a.digest_sent_at IS NULL AND a.created_at <= ? AND b.status='active'";
        $params = [self::dt($now)];
        if ($bid !== null) {
            $where .= ' AND a.business_id=?';
            $params[] = $bid;
        }
        $rows = DB::all(
            "SELECT a.*, l.name AS location_name, b.name AS business_name,
                    f.comment AS feedback_comment
               FROM review_alerts a
               JOIN businesses b ON b.id=a.business_id
               LEFT JOIN locations l ON l.id=a.location_id
               LEFT JOIN feedback f ON f.id=a.feedback_id
              WHERE $where
              ORDER BY a.created_at, a.id LIMIT " . max(1, $limit),
            $params
        );
        return array_map(fn(array $row) => self::normalizeAlert($row), $rows);
    }

    /** Stamp delivery fields, leaving a field alone when this pass has nothing to say about it. */
    private static function stampAlerts(array $alerts, array $fields): void
    {
        $fields = array_filter($fields, fn($value) => $value !== null);
        if (!$alerts || !$fields) return;
        $ids = array_map(fn(array $a) => (int)$a['id'], $alerts);
        $sets = implode(',', array_map(fn(string $name) => "$name=?", array_keys($fields)));
        DB::query(
            "UPDATE review_alerts SET $sets WHERE id IN ("
            . implode(',', array_fill(0, count($ids), '?')) . ')',
            array_merge(array_values($fields), $ids)
        );
    }

    /** Record that a digest or weekly cycle ran, creating the settings row if needed. */
    private static function touchCycle(int $bid, string $field, int $now): void
    {
        if (!in_array($field, ['last_digest_at', 'last_weekly_report_at'], true)) return;
        DB::query(
            "INSERT INTO review_alert_preferences (business_id, $field) VALUES (?,?)
             ON DUPLICATE KEY UPDATE $field=VALUES($field)",
            [$bid, self::dt($now)]
        );
    }

    private static function unsnoozeExpired(?int $bid, ?int $now = null): void
    {
        $sql = "UPDATE review_alerts SET status='new', snooze_until=NULL
                 WHERE status='snoozed' AND snooze_until IS NOT NULL AND snooze_until <= ?";
        $params = [self::dt($now ?? time())];
        if ($bid !== null) {
            $sql .= ' AND business_id=?';
            $params[] = $bid;
        }
        DB::query($sql, $params);
    }

    private static function businessWithOwner(int $bid): ?array
    {
        return DB::one(
            'SELECT b.id, b.name, b.owner_id, b.timezone, u.name AS owner_name, u.email AS owner_email
               FROM businesses b JOIN users u ON u.id=b.owner_id WHERE b.id=?',
            [$bid]
        );
    }

    // ---------- Messages ----------

    private static function sendAlertEmail(
        array $business, array $prefs, array $alerts, string $subject,
        ?string $intro, string $relatedType, int $now
    ): bool {
        if (empty($prefs['email_enabled'])) return false;
        return self::queueOwnerEmail($business, $subject,
            self::alertsHtml($business, $alerts, $intro), $relatedType, $now);
    }

    /**
     * One push per business per pass, and only if a device really took it.
     * PushService::sendToUser() returns the endpoints that accepted, so a
     * shop with no subscribed device reports zero rather than a cheerful lie.
     */
    private static function sendAlertPush(array $business, array $prefs, array $alerts, string $subject): bool
    {
        if (empty($prefs['push_enabled']) || !$alerts) return false;
        $body = count($alerts) === 1
            ? self::excerpt(self::alertText($alerts[0])['body'], 180)
            : 'Open your review alerts to see what changed on Google.';
        try {
            return PushService::sendToUser((int)$business['owner_id'],
                self::clip($subject, 120), $body, self::DASHBOARD_PATH,
                'review-alert-' . (int)$business['id']) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    private static function queueOwnerEmail(
        array $business, string $subject, string $inner, string $relatedType, int $now
    ): bool {
        $email = trim((string)($business['owner_email'] ?? ''));
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) return false;
        MailService::queue($email, $subject, MailService::wrap($inner),
            (string)($business['owner_name'] ?? ''), $relatedType, (int)$business['id'],
            self::dt($now));
        return true;
    }

    /** Escaped alert list with the two links that matter: the listing, and the inbox. */
    private static function alertsHtml(array $business, array $alerts, ?string $intro): string
    {
        $html = '<p>Hi ' . e(self::firstName($business['owner_name'] ?? '')) . ',</p>';
        if ($intro !== null) $html .= '<p>' . e($intro) . '</p>';
        foreach ($alerts as $alert) {
            $text = self::alertText($alert);
            $html .= '<div style="border:1px solid #eee;border-radius:12px;padding:16px;margin:12px 0">'
                . '<strong>' . e($text['title']) . '</strong>'
                . '<p style="margin:8px 0 0">' . e($text['body']) . '</p>';
            $listing = (string)($alert['listing_url'] ?? '');
            if (str_starts_with($listing, 'https://')) {
                $html .= '<p style="margin:10px 0 0"><a href="' . e($listing) . '">Open your Google listing</a></p>';
            }
            $html .= '</div>';
        }
        return $html . self::emailFooter($alerts);
    }

    private static function weeklyHtml(array $business, array $alerts, array $monitoring): string
    {
        // Real reviews and moving totals are different kinds of news, and a
        // connected shop can have both. Folding new_review rows into "changes
        // in your Google totals" would also drag the net towards zero, since
        // they don't carry a count_delta.
        $newReviews = array_values(array_filter($alerts,
            fn(array $a) => $a['alert_type'] === 'new_review'));
        $detected = array_values(array_filter($alerts,
            fn(array $a) => !in_array($a['alert_type'], ['private_feedback', 'new_review'], true)));
        $private = count($alerts) - count($detected) - count($newReviews);
        $net = 0;
        foreach ($detected as $alert) $net += (int)($alert['count_delta'] ?? 0);

        $html = '<p>Hi ' . e(self::firstName($business['owner_name'] ?? '')) . ',</p>'
            . '<p>Here\'s what changed for <strong>' . e($business['name']) . '</strong> in the last seven days.</p><ul>';
        if ($newReviews) {
            $low = count(array_filter($newReviews,
                fn(array $a) => $a['stars'] !== null && (int)$a['stars'] <= 3));
            $html .= '<li>' . count($newReviews) . ' new Google '
                . (count($newReviews) === 1 ? 'review' : 'reviews')
                . ($low ? ', ' . $low . ' of them ' . ($low === 1 ? 'was' : 'were') . ' 3 stars or fewer' : '')
                . '.</li>';
        }
        if ($detected) {
            $html .= '<li>' . count($detected) . (count($detected) === 1 ? ' change' : ' changes')
                . ' in your Google totals, for a net of '
                . ($net > 0 ? '+' : '') . $net . ($net === 1 || $net === -1 ? ' review' : ' reviews') . '.</li>';
        }
        if ($private) {
            $html .= '<li>' . $private . ' private low-rating '
                . ($private === 1 ? 'note' : 'notes') . ' from customers.</li>';
        }
        $open = count(array_filter($alerts, fn(array $a) => $a['status'] === 'new'));
        $html .= '<li>' . ($open
                ? $open . ($open === 1 ? ' alert is' : ' alerts are') . ' still waiting in your inbox.'
                : 'You\'ve dealt with everything that came in.') . '</li></ul>';

        $polled = array_values(array_filter($monitoring,
            fn(array $m) => $m['observed_count'] !== null));
        if ($polled) {
            $html .= '<p><strong>Where your listings stand</strong></p><ul>';
            foreach ($polled as $listing) {
                $name = $listing['location_name'] ?: $business['name'];
                $html .= '<li>' . e($name) . ': ' . self::reviews($listing['observed_count'])
                    . ($listing['observed_rating'] !== null
                        ? ', ' . number_format($listing['observed_rating'], 1) . ' stars' : '')
                    . ($listing['listing_url']
                        ? ' — <a href="' . e($listing['listing_url']) . '">view on Google</a>' : '')
                    . '</li>';
            }
            $html .= '</ul>';
        } elseif ($monitoring) {
            $html .= '<p>We haven\'t polled your listing yet, so there are no totals to show this week.</p>';
        } else {
            $html .= '<p>No Google listing is connected for monitoring yet. Add a Place ID in '
                . 'your dashboard and we\'ll start watching the totals for you.</p>';
        }
        return $html . self::emailFooter($alerts);
    }

    /**
     * The same closing note on every message. It repeats on purpose: an owner
     * who only ever reads the digest should still know where the edge of our
     * knowledge is, and where to change how often they hear from us.
     */
    private static function emailFooter(array $alerts = []): string
    {
        // Telling a shop that connected its Business Profile that Google
        // doesn't share what anyone wrote would be its own kind of untrue,
        // so the note follows the alerts actually in this message.
        $connected = (bool)array_filter($alerts,
            fn(array $a) => ($a['source'] ?? '') === 'gbp' || ($a['alert_type'] ?? '') === 'new_review');
        $note = $connected
            ? 'These came from the Google Business Profile you connected, through Google\'s '
                . 'official API. We don\'t put what a customer wrote in email — the review '
                . 'itself is in your dashboard, where you can reply to it. Disconnecting '
                . 'Google deletes the synced reviews.'
            : 'We check the public rating and review count on '
                . 'your listing through Google\'s official Places API. Google doesn\'t share who '
                . 'reviewed or what they wrote, so we\'ll never pretend to know — the listing itself '
                . 'is where the reviews live.';
        return '<p><a href="' . e(app_url(ltrim(self::DASHBOARD_PATH, '/'))) . '">Open your review alerts</a> '
            . 'to snooze, mark things handled, or change how often we email you.</p>'
            . '<p style="color:#666;font-size:13px">' . $note . '</p>';
    }

    private static function firstName($name): string
    {
        $name = trim((string)$name);
        return $name === '' ? 'there' : explode(' ', $name)[0];
    }

    // ---------- Small shared pieces ----------

    private static function normalizePreferences(array $row): array
    {
        $prefs = self::defaults();
        foreach (['email_enabled', 'push_enabled', 'quiet_hours_enabled', 'weekly_report_enabled'] as $key) {
            if (isset($row[$key])) $prefs[$key] = self::toFlag($row[$key]);
        }
        if (in_array($row['delivery'] ?? '', self::DELIVERIES, true)) $prefs['delivery'] = $row['delivery'];
        foreach (['quiet_start', 'quiet_end'] as $key) {
            $time = self::normalizeTime($row[$key] ?? null);
            if ($time !== null) $prefs[$key] = $time;
        }
        if (isset($row['min_count_change']) && is_numeric($row['min_count_change'])) {
            $prefs['min_count_change'] = max(1, min(100, (int)$row['min_count_change']));
        }
        $prefs['last_digest_at'] = $row['last_digest_at'] ?? null;
        $prefs['last_weekly_report_at'] = $row['last_weekly_report_at'] ?? null;
        return $prefs;
    }

    /** DB strings become the ints and floats callers reasonably expect. */
    private static function normalizeAlert(array $row): array
    {
        foreach (['id', 'business_id'] as $key) {
            if (isset($row[$key])) $row[$key] = (int)$row[$key];
        }
        foreach (['location_id', 'feedback_id', 'stars', 'previous_count', 'current_count',
                  'count_delta', 'handled_by'] as $key) {
            $row[$key] = isset($row[$key]) && $row[$key] !== null ? (int)$row[$key] : null;
        }
        $row['previous_rating'] = self::normalizeRating($row['previous_rating'] ?? null);
        $row['current_rating'] = self::normalizeRating($row['current_rating'] ?? null);
        $payload = isset($row['payload_json']) ? json_decode((string)$row['payload_json'], true) : null;
        $row['payload'] = is_array($payload) ? $payload : null;
        return $row;
    }

    private static function normalizeRating($rating): ?float
    {
        if ($rating === null || $rating === '' || !is_numeric($rating)) return null;
        $value = round((float)$rating, 1);
        return $value >= 1.0 && $value <= 5.0 ? $value : null;
    }

    private static function toFlag($value): int
    {
        if (is_bool($value)) return $value ? 1 : 0;
        if (is_numeric($value)) return (int)$value !== 0 ? 1 : 0;
        return in_array(strtolower(trim((string)$value)), ['on', 'yes', 'true'], true) ? 1 : 0;
    }

    /** '22:00', '8:05' and a TIME column's '22:00:00' all become 'H:i'; junk becomes null. */
    private static function normalizeTime($value): ?string
    {
        if (!is_string($value) && !is_numeric($value)) return null;
        if (!preg_match('/\A(\d{1,2}):(\d{2})(?::\d{2})?\z/', trim((string)$value), $m)) return null;
        [$hour, $minute] = [(int)$m[1], (int)$m[2]];
        if ($hour > 23 || $minute > 59) return null;
        return sprintf('%02d:%02d', $hour, $minute);
    }

    private static function minutesOf(string $time): int
    {
        [$hour, $minute] = array_map('intval', explode(':', $time));
        return $hour * 60 + $minute;
    }

    private static function validTimezone(?string $timezone): string
    {
        $timezone = trim((string)$timezone);
        if ($timezone === '') return self::FALLBACK_TIMEZONE;
        try {
            new \DateTimeZone($timezone);
            return $timezone;
        } catch (\Throwable $e) {
            return self::FALLBACK_TIMEZONE;
        }
    }

    private static function localTime(int $now, ?string $timezone): \DateTimeImmutable
    {
        return (new \DateTimeImmutable('@' . $now))
            ->setTimezone(new \DateTimeZone(self::validTimezone($timezone)));
    }

    /**
     * 8am today in the shop's timezone, as a timestamp. Building it in local
     * time rather than adding seconds to midnight keeps it at 8am on the two
     * days a year the clocks move.
     */
    private static function localMorning(int $now, ?string $timezone): int
    {
        return self::localTime($now, $timezone)
            ->setTime(self::MORNING_HOUR, 0)->getTimestamp();
    }

    /**
     * A database datetime in the app timezone. DB::pdo() aligns MySQL's
     * session to PHP's timezone, so these strings compare cleanly against
     * NOW() and CURRENT_TIMESTAMP elsewhere.
     */
    private static function dt(int $timestamp): string
    {
        return date('Y-m-d H:i:s', $timestamp);
    }
}
