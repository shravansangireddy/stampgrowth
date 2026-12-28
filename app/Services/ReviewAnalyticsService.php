<?php
namespace App\Services;

use App\Core\DB;

/**
 * Review analytics (build 20261220b, Phase 3): what StampGrowth can
 * honestly count, and nothing past that line.
 *
 * We know how often we asked, how often someone opened the Google review
 * link, which QR code or NFC card they came from, and what people told the
 * owner privately. Google does not report back who finished writing a
 * review — not to us, not to anyone — so no number in here is a review
 * count, a reviewer, or a conversion to a review. The copy that presents
 * these numbers says the same thing, and the tests check that it does.
 *
 * Basic asks/clicks/rate belong to every plan. The depth (breakdowns,
 * response time, repeat-visit correlation, review-page joins, CSV) sits
 * behind advanced_stats (GROWTH+), and the gate lives here as well as in
 * the view: when $advanced is false the breakdown queries don't even run,
 * so there's no hidden-but-present data for a view bug to leak.
 *
 * Every section fails soft on its own. Before migration 012 there is no
 * source column, no review_joins and no handled_at, and the dashboard
 * should lose exactly those panels rather than the whole page. Before 011
 * there are no review_requests at all, and the basic numbers read as zero.
 */
class ReviewAnalyticsService
{
    /** Range key => days, null for all time. The only ranges the UI offers. */
    public const RANGES = ['7' => 7, '30' => 30, '90' => 90, 'all' => null];
    public const DEFAULT_RANGE = '30';
    /** A group smaller than this can't support a repeat-visit comparison. */
    public const MIN_CORRELATION_SAMPLE = 10;
    /** How long after an ask a stamp still counts as "came back". */
    public const REPEAT_WINDOW_DAYS = 60;
    /**
     * Stamp sources that mean a person was actually in the shop. The same
     * list LoyaltyService uses for real stamps: welcome, birthday,
     * referral, automation and tier bonuses arrive without a visit, and
     * manual entries are corrections, so none of them prove anyone returned.
     */
    public const VISIT_SOURCES = ['scan', 'search', 'location_qr', 'api'];

    public const TRIGGER_LABELS = [
        'redemption' => 'Reward redeemed',
        'reward_unlocked' => 'Reward unlocked',
        'milestone' => 'Stamp milestone',
        'manual' => 'Asked by you',
        'public_page' => 'Review page (QR / NFC / link)',
        'api' => 'Asked via the API',
    ];

    public const SOURCE_LABELS = [
        'qr' => 'QR code',
        'nfc' => 'NFC tap',
        'kit_nfc' => 'Review kit tap',
        'kit_qr' => 'Review kit QR scan',
        'receipt' => 'Receipt link',
        'wallet' => 'Wallet card',
        'link' => 'Shared link',
        'unknown' => 'Not recorded',
    ];

    public const HONESTY_NOTE = 'Clicks are not reviews. StampGrowth counts the moment someone opens '
        . 'your Google review link, and that is where its knowledge stops — Google does not report '
        . 'who actually finished writing a review. Your Google Business Profile is the only place '
        . 'the real reviews show up.';

    // ---------- Pure helpers (unit-tested, no database) ----------

    /**
     * Allowlist a ?range= value. Anything unrecognised — "365", "0", an
     * injection attempt, an array from ?range[]= — becomes the default,
     * so no caller ever builds SQL or a label from raw input.
     */
    public static function normalizeRange($value): string
    {
        if (is_int($value)) $value = (string)$value;
        if (!is_string($value)) return self::DEFAULT_RANGE;
        $value = strtolower(trim($value));
        return array_key_exists($value, self::RANGES) ? $value : self::DEFAULT_RANGE;
    }

    public static function rangeDays(string $range): ?int
    {
        return self::RANGES[self::normalizeRange($range)];
    }

    public static function rangeLabel(string $range): string
    {
        $days = self::rangeDays($range);
        return $days === null ? 'all time' : 'the last ' . $days . ' days';
    }

    /** Percentage to one decimal, or null when nobody was asked (not 0%). */
    public static function rate(int $part, int $whole): ?float
    {
        if ($whole <= 0) return null;
        return round(100 * max(0, min($part, $whole)) / $whole, 1);
    }

    /** Median of numbers; null for an empty set. Junk and nulls are dropped. */
    public static function median(array $values): ?float
    {
        $clean = self::cleanNumbers($values);
        if (!$clean) return null;
        sort($clean);
        $n = count($clean);
        $mid = intdiv($n, 2);
        return $n % 2 === 1 ? $clean[$mid] : ($clean[$mid - 1] + $clean[$mid]) / 2;
    }

    public static function average(array $values): ?float
    {
        $clean = self::cleanNumbers($values);
        return $clean ? array_sum($clean) / count($clean) : null;
    }

    /** @return float[] */
    private static function cleanNumbers(array $values): array
    {
        $out = [];
        foreach ($values as $v) {
            if ($v === null || $v === '' || !is_numeric($v)) continue;
            $out[] = (float)$v;
        }
        return $out;
    }

    /**
     * Owner response time from seconds between a comment arriving and the
     * owner marking it handled. Negative values mean a clock or data
     * problem, so they're left out rather than averaged in as instant.
     * Both average and median come back because one comment handled three
     * weeks later makes an average lie about a typical day.
     */
    public static function responseStats(array $seconds): array
    {
        $clean = array_values(array_filter(
            self::cleanNumbers($seconds),
            fn($s) => $s >= 0
        ));
        $avg = self::average($clean);
        $median = self::median($clean);
        return [
            'count' => count($clean),
            'avg_seconds' => $avg === null ? null : (int)round($avg),
            'median_seconds' => $median === null ? null : (int)round($median),
            'avg_label' => self::formatDuration($avg),
            'median_label' => self::formatDuration($median),
        ];
    }

    /** "45 minutes", "3.2 hours", "2.1 days"; an em dash when unknown. */
    public static function formatDuration(?float $seconds): string
    {
        if ($seconds === null || $seconds < 0) return '—';
        if ($seconds < 90) return 'under 2 minutes';
        if ($seconds < 5400) {
            $m = (int)round($seconds / 60);
            return $m . ' minute' . ($m === 1 ? '' : 's');
        }
        if ($seconds < 172800) {
            $h = round($seconds / 3600, 1);
            return rtrim(rtrim(number_format($h, 1, '.', ''), '0'), '.') . ' hours';
        }
        $d = round($seconds / 86400, 1);
        return rtrim(rtrim(number_format($d, 1, '.', ''), '0'), '.') . ' days';
    }

    /**
     * Did people who opened the Google link come back more often than
     * people who were asked and didn't? A correlation, presented as one:
     * happy regulars both click and return, so the click can't take credit.
     *
     * Each group is ['sample', 'returned', 'stamps_after', 'mature'], where
     * mature counts asks old enough to have had the full window. When
     * either sample is under MIN_CORRELATION_SAMPLE the rates are
     * suppressed here, in the service, so no view or API caller can print a
     * "100% came back!" that rests on three people.
     */
    public static function correlationSummary(array $clicked, array $notClicked): array
    {
        $group = function (array $g): array {
            $sample = max(0, (int)($g['sample'] ?? 0));
            $returned = max(0, min($sample, (int)($g['returned'] ?? 0)));
            return [
                'sample' => $sample,
                'returned' => $returned,
                'stamps_after' => max(0, (int)($g['stamps_after'] ?? 0)),
                'mature' => max(0, min($sample, (int)($g['mature'] ?? 0))),
                'return_rate' => null,
                'avg_stamps_after' => null,
            ];
        };
        $a = $group($clicked);
        $b = $group($notClicked);
        $suppressed = $a['sample'] < self::MIN_CORRELATION_SAMPLE
            || $b['sample'] < self::MIN_CORRELATION_SAMPLE;
        if (!$suppressed) {
            foreach ([&$a, &$b] as &$g) {
                $g['return_rate'] = self::rate($g['returned'], $g['sample']);
                $g['avg_stamps_after'] = $g['sample'] > 0
                    ? round($g['stamps_after'] / $g['sample'], 2) : null;
            }
            unset($g);
        }
        return [
            'window_days' => self::REPEAT_WINDOW_DAYS,
            'min_sample' => self::MIN_CORRELATION_SAMPLE,
            'suppressed' => $suppressed,
            'suppressed_reason' => $suppressed
                ? 'Not enough asks yet to compare fairly: this needs at least '
                    . self::MIN_CORRELATION_SAMPLE . ' customers who opened the Google link and '
                    . self::MIN_CORRELATION_SAMPLE . ' who were asked and did not. '
                    . 'A percentage built on a handful of people would look precise and mean nothing.'
                : null,
            'clicked' => $a,
            'asked_not_clicked' => $b,
            'difference_points' => $suppressed ? null
                : round((float)$a['return_rate'] - (float)$b['return_rate'], 1),
            // Recent asks haven't had their full window, so a short range
            // understates both groups. Say so instead of hiding it.
            'window_incomplete' => ($a['mature'] + $b['mature']) < ($a['sample'] + $b['sample']),
            'caveat' => 'This is a correlation, not proof that opening the review link brings anyone '
                . 'back. Your happiest regulars are the people most likely to do both. And a click is '
                . 'still only a click — Google does not tell us who actually wrote a review.',
        ];
    }

    public static function triggerLabel(?string $trigger): string
    {
        $t = trim((string)$trigger);
        return self::TRIGGER_LABELS[$t] ?? ($t !== '' ? ucfirst(str_replace('_', ' ', $t)) : 'Not recorded');
    }

    public static function sourceLabel(?string $source): string
    {
        $s = strtolower(trim((string)$source));
        if ($s === '') $s = 'unknown';
        return self::SOURCE_LABELS[$s] ?? ucfirst(str_replace('_', ' ', $s));
    }

    public static function channelLabel(?string $channel): string
    {
        $c = strtolower(trim((string)$channel));
        return [
            'wallet' => 'Wallet card', 'email' => 'Email', 'sms' => 'Text message',
            'push' => 'Push notification', 'public_page' => 'Public review page',
            'web' => 'Web', 'api' => 'API', 'manual' => 'Asked by you', '' => 'Not recorded',
        ][$c] ?? ucfirst(str_replace('_', ' ', $c));
    }

    /** Add a click rate to a breakdown row, casting the counts as we go. */
    public static function withRate(array $row): array
    {
        $row['asks'] = (int)($row['asks'] ?? 0);
        $row['clicks'] = (int)($row['clicks'] ?? 0);
        if (array_key_exists('dismissed', $row)) $row['dismissed'] = (int)$row['dismissed'];
        $row['click_rate'] = self::rate($row['clicks'], $row['asks']);
        return $row;
    }

    // ---------- CSV (pure parts) ----------

    /**
     * Headers for the export. "Google link clicked at" is as far as the
     * truth goes; nothing here calls anyone a reviewer.
     */
    public static function csvHeaders(): array
    {
        return ['Customer name', 'Email', 'Phone', 'Ask trigger', 'Source',
                'Location', 'Asked at', 'Google link clicked at'];
    }

    /**
     * Make one cell safe to open in a spreadsheet.
     *
     * A customer can name themselves "=HYPERLINK(...)" or "+2+2", and Excel
     * and Sheets will happily run it when the owner opens the export. A
     * leading apostrophe turns the cell back into text; the spreadsheet
     * hides the apostrophe itself. Leading spaces, tabs and carriage
     * returns don't stop a formula either, so they're looked past. Phone
     * numbers starting "+1" get the apostrophe too — that's the price of
     * the rule, and it also stops Excel eating the plus sign.
     */
    public static function csvCell($value): string
    {
        $s = (string)($value ?? '');
        if (preg_match('/\A[\t\r]/', $s) || preg_match('/\A\s*[=+\-@|%]/', $s)) {
            return "'" . $s;
        }
        return $s;
    }

    /** One RFC 4180 CSV line: quoted where needed, inner quotes doubled. */
    public static function csvLine(array $cells): string
    {
        $out = fopen('php://temp', 'r+');
        fputcsv($out, array_map(fn($c) => self::csvCell($c), $cells), ',', '"', '');
        rewind($out);
        $line = (string)stream_get_contents($out);
        fclose($out);
        return $line;
    }

    /**
     * The feedback.submitted webhook payload, deliberately thin.
     *
     * A webhook URL is somewhere the owner pasted once and may not control
     * closely, so it gets enough to trigger a workflow and no more: no
     * comment text (that's a customer's private words to the owner), no
     * name, email or phone, and no feedback token, which is a live link.
     * Fields are picked by name, so extra keys on $feedback can't ride along.
     */
    public static function feedbackSubmittedPayload(
        array $feedback, int $rating, bool $hasComment, string $submittedAt
    ): array {
        return [
            'feedback_id' => (int)($feedback['id'] ?? 0),
            'business_id' => (int)($feedback['business_id'] ?? 0),
            'location_id' => !empty($feedback['location_id']) ? (int)$feedback['location_id'] : null,
            'rating' => max(1, min(5, $rating)),
            'has_comment' => $hasComment,
            'status' => 'submitted',
            'created_at' => $feedback['created_at'] ?? null,
            'submitted_at' => $submittedAt,
            // Whoever receives this shouldn't have to guess what it isn't.
            'note' => 'Private feedback to the owner. This does not say whether the customer '
                . 'left a Google review; Google does not report that.',
        ];
    }

    // ---------- Database ----------

    /** " AND col >= ?" plus its parameter, or nothing for all time. */
    private static function since(string $column, ?int $days): array
    {
        if ($days === null) return ['', []];
        // Cutoff computed in PHP rather than INTERVAL ? DAY, which native
        // PDO prepares don't accept everywhere. DB::pdo() already aligns
        // MySQL's timezone with PHP's, so the two clocks agree.
        return [' AND ' . $column . ' >= ?', [date('Y-m-d H:i:s', time() - $days * 86400)]];
    }

    private static function safeOne(string $sql, array $params): ?array
    {
        try { return DB::one($sql, $params); } catch (\Throwable $e) { return null; }
    }

    private static function safeAll(string $sql, array $params): array
    {
        try { return DB::all($sql, $params); } catch (\Throwable $e) { return []; }
    }

    /**
     * Everything the dashboard shows for one range.
     *
     * Asks are dated by when we asked, so a click on an older ask doesn't
     * wander into this week's numbers and the rate stays a rate for one
     * cohort. Private feedback is dated by when it was submitted, joins by
     * when the customer joined.
     */
    public static function summary(int $businessId, ?int $days, bool $advanced, bool $loyalty = true): array
    {
        $days = $days === null ? null : max(1, min(3650, $days));
        $out = [
            'days' => $days,
            'advanced' => $advanced,
            'asks' => 0, 'clicks' => 0, 'dismissed' => 0, 'shown' => 0,
            'click_rate' => null,
            'feedback' => ['submitted' => 0, 'with_comment' => 0, 'avg_rating' => null,
                           'handled' => null, 'unhandled' => null, 'response' => null],
            'by_trigger' => null, 'by_source' => null, 'by_channel' => null,
            'by_location' => null, 'joins' => null, 'correlation' => null,
            'honesty_note' => self::HONESTY_NOTE,
        ];

        [$since, $p] = self::since('created_at', $days);
        $totals = self::safeOne(
            'SELECT COUNT(*) AS asks,
                    COALESCE(SUM(clicked_at IS NOT NULL),0) AS clicks,
                    COALESCE(SUM(dismissed_at IS NOT NULL),0) AS dismissed,
                    COALESCE(SUM(shown_at IS NOT NULL),0) AS shown
               FROM review_requests WHERE business_id=?' . $since,
            array_merge([$businessId], $p)
        );
        if ($totals) {
            $out['asks'] = (int)$totals['asks'];
            $out['clicks'] = (int)$totals['clicks'];
            $out['dismissed'] = (int)$totals['dismissed'];
            $out['shown'] = (int)$totals['shown'];
            $out['click_rate'] = self::rate($out['clicks'], $out['asks']);
        }

        $out['feedback'] = self::feedbackStats($businessId, $days, $advanced);
        if (!$advanced) return $out;

        $out['by_trigger'] = self::byTrigger($businessId, $days);
        $out['by_source'] = self::bySource($businessId, $days);
        $out['by_channel'] = self::byChannel($businessId, $days);
        $out['by_location'] = self::byLocation($businessId, $days);
        // Joins and the repeat-visit correlation are loyalty questions.
        // A REVIEWS shop has no members and no visits, so those queries
        // don't run at all rather than returning zeros that look like a
        // failing stamp card (20261220e).
        if ($loyalty) {
            $out['joins'] = self::joins($businessId, $days);
            $out['correlation'] = self::correlation($businessId, $days);
        }
        return $out;
    }

    /** Dashboard entry point: an allowlisted range key in, a summary out. */
    public static function dashboard(int $businessId, string $range, bool $advanced, bool $loyalty = true): array
    {
        $range = self::normalizeRange($range);
        return ['range' => $range, 'range_label' => self::rangeLabel($range)]
            + self::summary($businessId, self::rangeDays($range), $advanced, $loyalty);
    }

    private static function feedbackStats(int $businessId, ?int $days, bool $advanced): array
    {
        $stats = ['submitted' => 0, 'with_comment' => 0, 'avg_rating' => null,
                  'handled' => null, 'unhandled' => null, 'response' => null];
        [$since, $p] = self::since('submitted_at', $days);
        $row = self::safeOne(
            "SELECT COUNT(*) AS submitted,
                    COALESCE(SUM(comment IS NOT NULL AND TRIM(comment) <> ''),0) AS with_comment,
                    AVG(rating) AS avg_rating
               FROM feedback
              WHERE business_id=? AND status='submitted' AND submitted_at IS NOT NULL" . $since,
            array_merge([$businessId], $p)
        );
        if (!$row) return $stats;
        $stats['submitted'] = (int)$row['submitted'];
        $stats['with_comment'] = (int)$row['with_comment'];
        $stats['avg_rating'] = $row['avg_rating'] === null ? null : round((float)$row['avg_rating'], 2);
        if (!$advanced) return $stats;

        // handled_at arrives with migration 012. Until then handled,
        // unhandled and response stay null, which the view reads as "not
        // available yet" rather than as a flattering zero.
        try {
            $rows = DB::all(
                "SELECT handled_at,
                        TIMESTAMPDIFF(SECOND, submitted_at, handled_at) AS response_seconds
                   FROM feedback
                  WHERE business_id=? AND status='submitted' AND submitted_at IS NOT NULL" . $since,
                array_merge([$businessId], $p)
            );
        } catch (\Throwable $e) {
            return $stats;
        }
        $seconds = [];
        $handled = 0;
        foreach ($rows as $r) {
            if (empty($r['handled_at'])) continue;
            $handled++;
            $seconds[] = $r['response_seconds'];
        }
        $stats['handled'] = $handled;
        $stats['unhandled'] = max(0, $stats['submitted'] - $handled);
        $stats['response'] = self::responseStats($seconds);
        return $stats;
    }

    private static function breakdown(string $sql, array $params, callable $present): array
    {
        return array_map(fn($r) => self::withRate($present($r)), self::safeAll($sql, $params));
    }

    private static function byTrigger(int $businessId, ?int $days): array
    {
        [$since, $p] = self::since('created_at', $days);
        return self::breakdown(
            'SELECT trigger_type, COUNT(*) AS asks,
                    COALESCE(SUM(clicked_at IS NOT NULL),0) AS clicks,
                    COALESCE(SUM(dismissed_at IS NOT NULL),0) AS dismissed
               FROM review_requests WHERE business_id=?' . $since . '
              GROUP BY trigger_type ORDER BY asks DESC',
            array_merge([$businessId], $p),
            fn($r) => ['trigger' => $r['trigger_type'],
                        'label' => self::triggerLabel($r['trigger_type'])] + $r
        );
    }

    /**
     * QR and NFC scans: public review-page visits grouped by where the
     * visitor came from. These rows usually have no customer attached,
     * because scanning a counter card doesn't say who you are.
     */
    private static function bySource(int $businessId, ?int $days): array
    {
        [$since, $p] = self::since('created_at', $days);
        return self::breakdown(
            "SELECT COALESCE(NULLIF(TRIM(source),''),'unknown') AS source, COUNT(*) AS asks,
                    COALESCE(SUM(clicked_at IS NOT NULL),0) AS clicks
               FROM review_requests
              WHERE business_id=? AND trigger_type='public_page'" . $since . "
              GROUP BY COALESCE(NULLIF(TRIM(source),''),'unknown') ORDER BY asks DESC",
            array_merge([$businessId], $p),
            fn($r) => ['label' => self::sourceLabel($r['source'])] + $r
        );
    }

    private static function byChannel(int $businessId, ?int $days): array
    {
        [$since, $p] = self::since('created_at', $days);
        return self::breakdown(
            "SELECT COALESCE(NULLIF(TRIM(channel),''),'') AS channel, COUNT(*) AS asks,
                    COALESCE(SUM(clicked_at IS NOT NULL),0) AS clicks
               FROM review_requests WHERE business_id=?" . $since . "
              GROUP BY COALESCE(NULLIF(TRIM(channel),''),'') ORDER BY asks DESC",
            array_merge([$businessId], $p),
            fn($r) => ['label' => self::channelLabel($r['channel'])] + $r
        );
    }

    private static function byLocation(int $businessId, ?int $days): array
    {
        [$since, $p] = self::since('rr.created_at', $days);
        return self::breakdown(
            'SELECT rr.location_id, l.name AS location_name, COUNT(*) AS asks,
                    COALESCE(SUM(rr.clicked_at IS NOT NULL),0) AS clicks
               FROM review_requests rr
               -- The business_id in the join is not decoration: a location
               -- id should never be able to pull another shop\'s name in.
               LEFT JOIN locations l ON l.id=rr.location_id AND l.business_id=rr.business_id
              WHERE rr.business_id=?' . $since . '
              GROUP BY rr.location_id, l.name ORDER BY asks DESC',
            array_merge([$businessId], $p),
            fn($r) => [
                'location_id' => $r['location_id'] === null ? null : (int)$r['location_id'],
                // No location means the business-level listing, or a
                // location that has since been deleted (the foreign key
                // sets it null rather than deleting the history).
                'label' => $r['location_name'] ?: 'No location recorded',
            ] + $r
        );
    }

    /**
     * Customers who joined the stamp card after visiting the review page.
     * That's the whole claim: we don't know, and don't say, that they left
     * a review on the way.
     */
    private static function joins(int $businessId, ?int $days): array
    {
        [$since, $p] = self::since('created_at', $days);
        $rows = self::safeAll(
            "SELECT COALESCE(NULLIF(TRIM(source),''),'unknown') AS source, COUNT(*) AS joins
               FROM review_joins WHERE business_id=?" . $since . "
              GROUP BY COALESCE(NULLIF(TRIM(source),''),'unknown') ORDER BY joins DESC",
            array_merge([$businessId], $p)
        );
        $bySource = [];
        $total = 0;
        foreach ($rows as $r) {
            $total += (int)$r['joins'];
            $bySource[] = ['source' => $r['source'], 'label' => self::sourceLabel($r['source']),
                           'joins' => (int)$r['joins']];
        }
        return ['total' => $total, 'by_source' => $bySource];
    }

    /**
     * One row per customer: their earliest ask in the window, whether they
     * opened the Google link within the repeat window, and how many real
     * visit stamps followed in that same window.
     *
     * Earliest rather than latest, because it gives every customer the
     * longest chance to come back, and one row each, because a regular
     * asked three times shouldn't count as three people. Anonymous
     * review-page visits are excluded outright — there's no customer to
     * follow, and pretending otherwise would invent the result.
     */
    private static function correlation(int $businessId, ?int $days): array
    {
        [$since, $p] = self::since('rr.created_at', $days);
        [$since2, $p2] = self::since('earlier.created_at', $days);
        $window = self::REPEAT_WINDOW_DAYS;
        $sources = "'" . implode("','", self::VISIT_SOURCES) . "'";
        $rows = self::safeAll(
            "SELECT rr.clicked_at IS NOT NULL
                      AND rr.clicked_at <= DATE_ADD(rr.created_at, INTERVAL $window DAY) AS clicked,
                    rr.created_at <= DATE_SUB(NOW(), INTERVAL $window DAY) AS mature,
                    (SELECT COUNT(*) FROM stamps s
                      WHERE s.business_id=rr.business_id AND s.customer_id=rr.customer_id
                        AND s.is_undone=0 AND s.source IN ($sources)
                        AND s.created_at > rr.created_at
                        AND s.created_at <= DATE_ADD(rr.created_at, INTERVAL $window DAY)
                    ) AS stamps_after
               FROM review_requests rr
              WHERE rr.business_id=? AND rr.customer_id IS NOT NULL" . $since . "
                AND NOT EXISTS (
                      SELECT 1 FROM review_requests earlier
                       WHERE earlier.business_id=rr.business_id
                         AND earlier.customer_id=rr.customer_id" . $since2 . "
                         AND (earlier.created_at < rr.created_at
                              OR (earlier.created_at = rr.created_at AND earlier.id < rr.id)))",
            array_merge([$businessId], $p, $p2)
        );
        $groups = ['clicked' => ['sample' => 0, 'returned' => 0, 'stamps_after' => 0, 'mature' => 0],
                   'not' => ['sample' => 0, 'returned' => 0, 'stamps_after' => 0, 'mature' => 0]];
        foreach ($rows as $r) {
            $g = !empty($r['clicked']) ? 'clicked' : 'not';
            $groups[$g]['sample']++;
            $groups[$g]['stamps_after'] += (int)$r['stamps_after'];
            if ((int)$r['stamps_after'] > 0) $groups[$g]['returned']++;
            if (!empty($r['mature'])) $groups[$g]['mature']++;
        }
        return self::correlationSummary($groups['clicked'], $groups['not']);
    }

    /**
     * Mark private feedback handled. Returns 'handled', 'already',
     * 'not_found' or 'unavailable' (pre-012).
     *
     * COALESCE makes it idempotent in the way that matters: the first
     * person to deal with a comment keeps the timestamp, so a double click
     * or a second manager tidying up can't make the response time look
     * worse than it was. Tenant-scoped in both statements — an id from
     * another shop reads as not found, not as forbidden.
     */
    public static function markHandled(int $businessId, int $feedbackId, ?int $userId): string
    {
        try {
            $row = DB::one(
                "SELECT id, handled_at FROM feedback
                  WHERE id=? AND business_id=? AND status='submitted'",
                [$feedbackId, $businessId]
            );
        } catch (\Throwable $e) {
            return 'unavailable';
        }
        if (!$row) return 'not_found';
        if (!empty($row['handled_at'])) return 'already';
        try {
            DB::query(
                'UPDATE feedback
                    SET handled_at=COALESCE(handled_at, NOW()),
                        handled_by=COALESCE(handled_by, ?)
                  WHERE id=? AND business_id=?',
                [$userId, $feedbackId, $businessId]
            );
        } catch (\Throwable $e) {
            return 'unavailable';
        }
        return 'handled';
    }

    /**
     * Rows for the CSV export, newest first.
     *
     * A loyalty shop gets the customers we asked, as it always did. A
     * REVIEWS shop gets every ask with nobody attached (20261220e): its
     * review page is anonymous by design, and a shop that downgraded must
     * not be able to pull its old customer list out through the review
     * export after the customers area locked. So the no-loyalty query never
     * joins customers at all — the names aren't blanked in PHP, they are
     * never read. Capped so one click can't try to stream a decade.
     */
    public static function exportRows(int $businessId, ?int $days, int $limit = 10000, bool $loyalty = true): array
    {
        [$since, $p] = self::since('rr.created_at', $days);
        $limit = max(1, min(50000, $limit));
        $sql = $loyalty
            ? fn(string $source) =>
                "SELECT c.name AS customer_name, c.email, c.phone, rr.trigger_type,
                        $source AS source, l.name AS location_name,
                        rr.created_at AS asked_at, rr.clicked_at, rr.dismissed_at
                   FROM review_requests rr
                   JOIN customers c ON c.id=rr.customer_id
                   LEFT JOIN locations l ON l.id=rr.location_id AND l.business_id=rr.business_id
                  WHERE rr.business_id=? AND rr.customer_id IS NOT NULL" . $since . "
                  ORDER BY rr.created_at DESC, rr.id DESC LIMIT $limit"
            : fn(string $source) =>
                "SELECT NULL AS customer_name, NULL AS email, NULL AS phone, rr.trigger_type,
                        $source AS source, l.name AS location_name,
                        rr.created_at AS asked_at, rr.clicked_at, rr.dismissed_at,
                        CASE WHEN f.id IS NULL THEN 0 ELSE 1 END AS private_feedback
                   FROM review_requests rr
                   LEFT JOIN locations l ON l.id=rr.location_id AND l.business_id=rr.business_id
                   LEFT JOIN feedback f ON f.id=rr.feedback_id
                  WHERE rr.business_id=?" . $since . "
                  ORDER BY rr.created_at DESC, rr.id DESC LIMIT $limit";
        try {
            return DB::all($sql('rr.source'), array_merge([$businessId], $p));
        } catch (\Throwable $e) {
            // Pre-012: the export still works, the source column is empty.
            return self::safeAll($sql('NULL'), array_merge([$businessId], $p));
        }
    }

    /** Headers for the anonymous (reviews-only) export. */
    public static function anonymousCsvHeaders(): array
    {
        return ['Ask trigger', 'Source', 'Location', 'Asked at',
                'Google link clicked at', 'Dismissed at', 'Private feedback left'];
    }

    /** Export rows as CSV-ready cell arrays, header first. */
    public static function exportCells(array $rows, bool $loyalty = true): array
    {
        if (!$loyalty) {
            $cells = [self::anonymousCsvHeaders()];
            foreach ($rows as $r) {
                $cells[] = [
                    self::triggerLabel($r['trigger_type'] ?? null),
                    ($r['source'] ?? null) ? self::sourceLabel($r['source']) : '',
                    $r['location_name'] ?? '', $r['asked_at'] ?? '',
                    $r['clicked_at'] ?? '', $r['dismissed_at'] ?? '',
                    !empty($r['private_feedback']) ? 'yes' : 'no',
                ];
            }
            return $cells;
        }
        $cells = [self::csvHeaders()];
        foreach ($rows as $r) {
            $cells[] = [
                $r['customer_name'] ?? '', $r['email'] ?? '', $r['phone'] ?? '',
                self::triggerLabel($r['trigger_type'] ?? null),
                ($r['source'] ?? null) ? self::sourceLabel($r['source']) : '',
                $r['location_name'] ?? '', $r['asked_at'] ?? '', $r['clicked_at'] ?? '',
            ];
        }
        return $cells;
    }

    // ---------- MCP ----------

    /**
     * Aggregates for the get_review_stats tool, picked field by field.
     *
     * No customer names, emails, phones, ids or comment text, whatever
     * scope the API key holds — customers_pii doesn't widen this tool,
     * because "how are review asks doing?" never needs a person attached.
     * Location names stay, since they're the owner's own shops.
     */
    public static function mcpPayload(array $summary, int $days): array
    {
        $rows = function ($list, array $keys): array {
            $out = [];
            foreach ((array)$list as $r) {
                $row = [];
                foreach ($keys as $k) $row[$k] = $r[$k] ?? null;
                $out[] = $row;
            }
            return $out;
        };
        $f = $summary['feedback'] ?? [];
        $c = $summary['correlation'] ?? null;
        // Correlation and response time are rebuilt too, rather than passed
        // through. They're clean today; picking fields by name is what
        // keeps them clean after somebody adds a debug key upstream.
        $group = fn($g) => is_array($g) ? [
            'sample' => (int)($g['sample'] ?? 0), 'returned' => (int)($g['returned'] ?? 0),
            'stamps_after' => (int)($g['stamps_after'] ?? 0), 'mature' => (int)($g['mature'] ?? 0),
            'return_rate' => $g['return_rate'] ?? null,
            'avg_stamps_after' => $g['avg_stamps_after'] ?? null,
        ] : null;
        $correlation = is_array($c) ? [
            'window_days' => (int)($c['window_days'] ?? self::REPEAT_WINDOW_DAYS),
            'min_sample' => (int)($c['min_sample'] ?? self::MIN_CORRELATION_SAMPLE),
            'suppressed' => !empty($c['suppressed']),
            'suppressed_reason' => $c['suppressed_reason'] ?? null,
            'clicked' => $group($c['clicked'] ?? null),
            'asked_not_clicked' => $group($c['asked_not_clicked'] ?? null),
            'difference_points' => $c['difference_points'] ?? null,
            'window_incomplete' => !empty($c['window_incomplete']),
            'caveat' => $c['caveat'] ?? null,
        ] : null;
        $r = $f['response'] ?? null;
        $response = is_array($r) ? [
            'count' => (int)($r['count'] ?? 0),
            'avg_seconds' => $r['avg_seconds'] ?? null,
            'median_seconds' => $r['median_seconds'] ?? null,
            'avg_label' => $r['avg_label'] ?? null,
            'median_label' => $r['median_label'] ?? null,
        ] : null;
        return [
            'window_days' => $days,
            'asks' => (int)($summary['asks'] ?? 0),
            'google_link_clicks' => (int)($summary['clicks'] ?? 0),
            'click_rate_percent' => $summary['click_rate'] ?? null,
            'dismissed' => (int)($summary['dismissed'] ?? 0),
            'by_trigger' => $rows($summary['by_trigger'] ?? [],
                ['trigger', 'label', 'asks', 'clicks', 'dismissed', 'click_rate']),
            'review_page_visits_by_source' => $rows($summary['by_source'] ?? [],
                ['source', 'label', 'asks', 'clicks', 'click_rate']),
            'by_channel' => $rows($summary['by_channel'] ?? [],
                ['channel', 'label', 'asks', 'clicks', 'click_rate']),
            'by_location' => $rows($summary['by_location'] ?? [],
                ['label', 'asks', 'clicks', 'click_rate']),
            'private_feedback' => [
                'submitted' => (int)($f['submitted'] ?? 0),
                'with_comment' => (int)($f['with_comment'] ?? 0),
                'average_rating' => $f['avg_rating'] ?? null,
                'handled' => $f['handled'] ?? null,
                'waiting' => $f['unhandled'] ?? null,
                'response_time' => $response,
            ],
            'joined_after_review_page' => [
                'total' => (int)($summary['joins']['total'] ?? 0),
                'by_source' => $rows($summary['joins']['by_source'] ?? [], ['source', 'label', 'joins']),
                'note' => 'Customers who joined the stamp card after visiting the review page. '
                    . 'This does not say they left a review.',
            ],
            'repeat_visit_correlation' => $correlation,
            'definitions' => [
                'asks' => 'Review asks recorded in the window, including public review-page visits. '
                    . 'Everyone is asked the same way whatever rating they left privately.',
                'google_link_clicks' => 'Asks where someone opened the Google review link. '
                    . 'A click is not a review: Google does not report who finished writing one, '
                    . 'so never report these as reviews or reviewers.',
                'private_feedback' => 'Ratings and comments left for the owner alone. The comment '
                    . 'is private at every rating and never took the Google option away.',
                'repeat_visit_correlation' => 'Correlation only, suppressed when either group is '
                    . 'under ' . self::MIN_CORRELATION_SAMPLE . ' customers. Do not present it as '
                    . 'proof that review asks cause repeat visits.',
            ],
            'honesty_note' => self::HONESTY_NOTE,
        ];
    }

    public static function mcpStats(int $businessId, int $days = 30): array
    {
        $days = max(1, min(365, $days));
        // MCP keys are PREMIUM-only, which includes advanced_stats, so the
        // tool returns the full depth without a second plan check here.
        $payload = self::mcpPayload(self::summary($businessId, $days, true), $days);
        // Interim alerts (20261220c): aggregates picked by name, like the
        // rest of this tool. Count alerts come from Google listing totals,
        // so they say the public count moved — never who reviewed or what
        // they wrote, and the definition below travels with the numbers.
        $a = ReviewAlertService::summary($businessId, $days);
        $payload['review_alerts'] = [
            'total' => (int)($a['total'] ?? 0),
            'new' => (int)($a['new'] ?? 0),
            'snoozed' => (int)($a['snoozed'] ?? 0),
            'handled' => (int)($a['handled'] ?? 0),
            'open_new' => (int)($a['open_new'] ?? 0),
            'by_type' => array_map('intval', (array)($a['by_type'] ?? [])),
            'net_public_review_count_change' => (int)($a['net_count_change'] ?? 0),
        ];
        $payload['definitions']['review_alerts'] = 'Alerts from checking the Google listing totals every few hours, plus low private feedback. '
            . 'A count alert means the public review count moved; Google does not tell us who reviewed, what stars they left, or what they wrote, '
            . 'so never describe these as individual reviews we have seen.';
        return $payload;
    }
}
