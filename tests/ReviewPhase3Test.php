<?php
namespace Tests;

use App\Controllers\McpController;
use App\Services\ReviewAnalyticsService;
use PHPUnit\Framework\TestCase;

/**
 * Review analytics (build 20261220b, Phase 3): the maths, the CSV, the
 * MCP tool, and the wording.
 *
 * The wording tests aren't decoration. Every number in this phase sits one
 * careless label away from claiming Google told us who reviewed, which it
 * doesn't, so the honest phrasing is pinned the same way the arithmetic is.
 *
 * There's no database in this harness, so the queries themselves are
 * covered as contract tests on the code that builds them. The aggregates
 * still need a staging pass against real rows, especially the correlation
 * query and anything migration 012 adds.
 */
class ReviewPhase3Test extends TestCase
{
    private static function file(string $rel): string
    {
        $path = dirname(__DIR__) . '/' . $rel;
        self::assertFileExists($path, $rel);
        return (string)file_get_contents($path);
    }

    /** Every key in a nested array, flattened. */
    private static function allKeys(array $data): array
    {
        $keys = [];
        foreach ($data as $k => $v) {
            if (is_string($k)) $keys[] = $k;
            if (is_array($v)) $keys = array_merge($keys, self::allKeys($v));
        }
        return $keys;
    }

    // ---------- Ranges ----------

    public function testRangeAllowlist(): void
    {
        foreach (['7', '30', '90', 'all'] as $ok) {
            $this->assertSame($ok, ReviewAnalyticsService::normalizeRange($ok));
        }
        $this->assertSame('7', ReviewAnalyticsService::normalizeRange(7));
        $this->assertSame('90', ReviewAnalyticsService::normalizeRange('  90 '));
        $this->assertSame('all', ReviewAnalyticsService::normalizeRange('ALL'));
        // Anything else becomes the default rather than reaching SQL or a
        // label. 365 and 0 are the interesting ones: plausible, but not
        // ranges this page offers.
        foreach (['365', '0', '-30', '', 'forever', '30; DROP TABLE feedback', null, ['7'], true, 1.5] as $junk) {
            $this->assertSame('30', ReviewAnalyticsService::normalizeRange($junk), var_export($junk, true));
        }
        $this->assertSame(7, ReviewAnalyticsService::rangeDays('7'));
        $this->assertNull(ReviewAnalyticsService::rangeDays('all'));
        $this->assertSame('the last 30 days', ReviewAnalyticsService::rangeLabel('nonsense'));
        $this->assertSame('all time', ReviewAnalyticsService::rangeLabel('all'));
    }

    // ---------- Rates and response time ----------

    public function testRateIsNullWhenNobodyWasAsked(): void
    {
        // 0% would read as "everyone ignored you". Nobody was asked.
        $this->assertNull(ReviewAnalyticsService::rate(0, 0));
        $this->assertNull(ReviewAnalyticsService::rate(3, 0));
        $this->assertSame(33.3, ReviewAnalyticsService::rate(1, 3));
        $this->assertSame(50.0, ReviewAnalyticsService::rate(5, 10));
        $this->assertSame(0.0, ReviewAnalyticsService::rate(0, 10));
        // A click count above the ask count means bad data, not 140%.
        $this->assertSame(100.0, ReviewAnalyticsService::rate(14, 10));
        $this->assertSame(0.0, ReviewAnalyticsService::rate(-2, 10));
    }

    public function testMedianAndAverage(): void
    {
        $this->assertSame(3.0, ReviewAnalyticsService::median([5, 1, 3]));
        $this->assertSame(2.5, ReviewAnalyticsService::median([1, 2, 3, 4]));
        $this->assertSame(7.0, ReviewAnalyticsService::median([7]));
        $this->assertNull(ReviewAnalyticsService::median([]));
        $this->assertNull(ReviewAnalyticsService::median([null, '', 'soon']));
        // MySQL hands back numeric strings through PDO.
        $this->assertSame(20.0, ReviewAnalyticsService::median(['10', '20', '30']));
        $this->assertSame(2.0, ReviewAnalyticsService::average([1, 2, 3]));
        $this->assertNull(ReviewAnalyticsService::average([]));
    }

    public function testResponseTimeLeadsWithTheMedianForAReason(): void
    {
        // Four quick replies and one comment handled three weeks later.
        $stats = ReviewAnalyticsService::responseStats([3600, 7200, 7200, 10800, 21 * 86400]);
        $this->assertSame(5, $stats['count']);
        $this->assertSame(7200, $stats['median_seconds']);
        $this->assertSame('2 hours', $stats['median_label']);
        $this->assertGreaterThan(3 * 86400, $stats['avg_seconds']);
        // A negative interval is a clock problem, not an instant reply.
        $this->assertSame(1, ReviewAnalyticsService::responseStats([-500, null, 600])['count']);
        $empty = ReviewAnalyticsService::responseStats([]);
        $this->assertSame(0, $empty['count']);
        $this->assertNull($empty['median_seconds']);
        $this->assertSame('—', $empty['median_label']);
    }

    public function testFormatDuration(): void
    {
        $this->assertSame('—', ReviewAnalyticsService::formatDuration(null));
        $this->assertSame('under 2 minutes', ReviewAnalyticsService::formatDuration(45.0));
        $this->assertSame('45 minutes', ReviewAnalyticsService::formatDuration(2700.0));
        $this->assertSame('3.2 hours', ReviewAnalyticsService::formatDuration(11520.0));
        $this->assertSame('2.1 days', ReviewAnalyticsService::formatDuration(181440.0));
        $this->assertSame('3 days', ReviewAnalyticsService::formatDuration(259200.0));
    }

    // ---------- Correlation ----------

    public function testCorrelationSuppressesSmallSamplesInTheService(): void
    {
        $big = ['sample' => 50, 'returned' => 25, 'stamps_after' => 80, 'mature' => 50];
        foreach ([
            [['sample' => 9, 'returned' => 9, 'stamps_after' => 20, 'mature' => 9], $big],
            [$big, ['sample' => 9, 'returned' => 0, 'stamps_after' => 0, 'mature' => 9]],
            [['sample' => 0], ['sample' => 0]],
            // Three people all came back. "100% return rate" is exactly the
            // number this suppression exists to prevent.
            [['sample' => 3, 'returned' => 3, 'stamps_after' => 9, 'mature' => 3], $big],
        ] as [$clicked, $not]) {
            $c = ReviewAnalyticsService::correlationSummary($clicked, $not);
            $this->assertTrue($c['suppressed']);
            $this->assertNull($c['clicked']['return_rate']);
            $this->assertNull($c['asked_not_clicked']['return_rate']);
            $this->assertNull($c['clicked']['avg_stamps_after']);
            $this->assertNull($c['difference_points']);
            $this->assertNotNull($c['suppressed_reason']);
            // The samples themselves still show, so the owner can see how
            // close they are.
            $this->assertSame($clicked['sample'], $c['clicked']['sample']);
        }
    }

    public function testCorrelationMathsAtAndAboveTheThreshold(): void
    {
        $c = ReviewAnalyticsService::correlationSummary(
            ['sample' => 10, 'returned' => 8, 'stamps_after' => 25, 'mature' => 10],
            ['sample' => 10, 'returned' => 5, 'stamps_after' => 11, 'mature' => 10]
        );
        $this->assertFalse($c['suppressed'], 'exactly 10 a side is enough');
        $this->assertSame(80.0, $c['clicked']['return_rate']);
        $this->assertSame(50.0, $c['asked_not_clicked']['return_rate']);
        $this->assertSame(30.0, $c['difference_points']);
        $this->assertSame(2.5, $c['clicked']['avg_stamps_after']);
        $this->assertSame(60, $c['window_days']);
        $this->assertFalse($c['window_incomplete']);

        // It can go the other way, and it says so rather than clamping at 0.
        $down = ReviewAnalyticsService::correlationSummary(
            ['sample' => 20, 'returned' => 6, 'stamps_after' => 6, 'mature' => 4],
            ['sample' => 20, 'returned' => 12, 'stamps_after' => 30, 'mature' => 20]
        );
        $this->assertSame(-30.0, $down['difference_points']);
        $this->assertTrue($down['window_incomplete'], 'recent asks have not had their 60 days');
        $this->assertStringContainsString('correlation, not proof', $down['caveat']);
        $this->assertStringContainsString('Google does not tell us who actually wrote a review', $down['caveat']);
    }

    public function testCorrelationQueryCountsCustomersAndRealVisitsOnly(): void
    {
        $svc = self::file('app/Services/ReviewAnalyticsService.php');
        // Anonymous review-page visits can't be followed, so they aren't.
        $this->assertStringContainsString('rr.customer_id IS NOT NULL', $svc);
        // One row per customer: the earliest ask in the window.
        $this->assertStringContainsString('NOT EXISTS', $svc);
        $this->assertSame(['scan', 'search', 'location_qr', 'api'],
            ReviewAnalyticsService::VISIT_SOURCES);
        $this->assertStringContainsString('s.is_undone=0', $svc);
        $this->assertStringContainsString('s.business_id=rr.business_id', $svc);
        $this->assertStringContainsString('s.created_at > rr.created_at', $svc);
    }

    // ---------- CSV ----------

    public function testCsvCellsCannotBecomeSpreadsheetFormulas(): void
    {
        foreach ([
            '=HYPERLINK("https://example.test","free stamps")',
            '+2+2', '-2+2', '@SUM(1+1)', '|calc', '%0A=1+1',
            '  =1+1', "\t=1+1", "\r=1+1",
        ] as $hostile) {
            $this->assertSame("'" . $hostile, ReviewAnalyticsService::csvCell($hostile), $hostile);
        }
        // The price of the rule, and it also stops Excel eating the plus.
        $this->assertSame("'+17045550123", ReviewAnalyticsService::csvCell('+17045550123'));
        foreach (['Sarah Kim', 'sarah@example.test', 'Reward redeemed', '', '2026-12-20 09:00:00',
                  'Anne-Marie', 'a=b'] as $fine) {
            $this->assertSame($fine, ReviewAnalyticsService::csvCell($fine), $fine);
        }
        $this->assertSame('', ReviewAnalyticsService::csvCell(null));
    }

    public function testCsvLineQuotesProperly(): void
    {
        $this->assertSame("\"Kim, Sarah\",\"she said \"\"great\"\"\",plain\n",
            ReviewAnalyticsService::csvLine(['Kim, Sarah', 'she said "great"', 'plain']));
        // A newline inside a name stays inside its quoted cell.
        $line = ReviewAnalyticsService::csvLine(["Two\nLines", 'x']);
        $this->assertStringContainsString("\"Two\nLines\",x", $line);
        // Round-trip through PHP's own reader, hostile cell included.
        $cells = ['=1+1', 'Kim, Sarah', "Two\nLines", ''];
        $out = fopen('php://temp', 'r+');
        fwrite($out, ReviewAnalyticsService::csvLine($cells));
        rewind($out);
        $this->assertSame(["'=1+1", 'Kim, Sarah', "Two\nLines", ''], fgetcsv($out, null, ',', '"', ''));
        fclose($out);
    }

    public function testCsvHeadersDoNotClaimAnyoneReviewed(): void
    {
        $headers = ReviewAnalyticsService::csvHeaders();
        $this->assertSame(['Customer name', 'Email', 'Phone', 'Ask trigger', 'Source',
                           'Location', 'Asked at', 'Google link clicked at'], $headers);
        $joined = strtolower(implode(' ', $headers));
        foreach (['reviewer', 'reviewed', 'review date', 'stars'] as $claim) {
            $this->assertStringNotContainsString($claim, $joined);
        }
        $cells = ReviewAnalyticsService::exportCells([[
            'customer_name' => '=1+1', 'email' => 'a@b.test', 'phone' => '+1704',
            'trigger_type' => 'public_page', 'source' => 'nfc', 'location_name' => 'Charlotte',
            'asked_at' => '2026-12-01 10:00:00', 'clicked_at' => null,
        ]]);
        $this->assertSame($headers, $cells[0]);
        $this->assertSame('Review page (QR / NFC / link)', $cells[1][3]);
        $this->assertSame('NFC tap', $cells[1][4]);
        $this->assertSame('', $cells[1][7], 'no click is blank, not a guess');
    }

    public function testExportIsGatedScopedAndAudited(): void
    {
        $ctl = self::file('app/Controllers/GrowthController.php');
        $start = strpos($ctl, 'function feedbackExportCsv');
        $export = substr($ctl, $start, strpos($ctl, "\n    }", $start) - $start);
        $this->assertStringContainsString("guardFeature((int)\$biz['id'], 'advanced_stats'", $export);
        $this->assertStringContainsString('normalizeRange', $export);
        $this->assertStringContainsString('review.exported', $export);
        $this->assertStringContainsString('private, no-store', $export);

        $svc = self::file('app/Services/ReviewAnalyticsService.php');
        $this->assertStringContainsString('WHERE rr.business_id=? AND rr.customer_id IS NOT NULL', $svc);
        // A location id can't pull another shop's name into either query.
        $this->assertSame(2, substr_count($svc, 'l.id=rr.location_id AND l.business_id=rr.business_id'));
    }

    // ---------- Plan gating ----------

    public function testBasicNumbersForEveryoneDepthForGrowthUp(): void
    {
        $seed = self::file('database/seed.sql');
        $this->assertStringContainsString("(1,'advanced_stats','0'", $seed);
        $this->assertStringContainsString("(2,'advanced_stats','1'", $seed);
        $this->assertStringContainsString("(3,'advanced_stats','1'", $seed);

        $ctl = self::file('app/Controllers/GrowthController.php');
        $this->assertStringContainsString("PlanService::hasFeature(\$bid, 'advanced_stats')", $ctl);
        // The dashboard itself isn't gated; only the depth inside it is.
        $start = strpos($ctl, 'public function feedback(): void');
        $feedback = substr($ctl, $start, strpos($ctl, 'public function feedbackHandled') - $start);
        $this->assertStringNotContainsString('guardFeature', $feedback);

        $svc = self::file('app/Services/ReviewAnalyticsService.php');
        // The service returns before the breakdown queries, so there's no
        // hidden-but-present data for a view bug to leak.
        $this->assertLessThan(strpos($svc, "\$out['by_trigger']"),
            strpos($svc, 'if (!$advanced) return $out;'));
        $view = self::file('app/Views/dashboard/feedback.php');
        $this->assertStringContainsString('/dashboard/upgrade?feature=advanced_stats', $view);
        $this->assertStringContainsString('stays yours on every plan', $view);
        // No fake urgency, no blurred numbers.
        foreach (['filter: blur', 'limited time', 'unlock now', "you're missing out"] as $dark) {
            $this->assertStringNotContainsString($dark, strtolower($view));
        }
    }

    public function testMarkHandledIsIdempotentScopedAndUngated(): void
    {
        $svc = self::file('app/Services/ReviewAnalyticsService.php');
        $this->assertStringContainsString('handled_at=COALESCE(handled_at, NOW())', $svc);
        $this->assertStringContainsString('handled_by=COALESCE(handled_by, ?)', $svc);
        $this->assertStringContainsString("WHERE id=? AND business_id=? AND status='submitted'", $svc);
        $this->assertStringContainsString("'unavailable'", $svc, 'pre-012 fails soft');

        $ctl = self::file('app/Controllers/GrowthController.php');
        $start = strpos($ctl, 'function feedbackHandled');
        $action = substr($ctl, $start, strpos($ctl, 'function feedbackExportCsv') - $start);
        $this->assertStringContainsString('Csrf::guard()', $action);
        $this->assertStringContainsString('$this->writable($biz)', $action);
        // Replying to an unhappy customer isn't an analytics feature.
        $this->assertStringNotContainsString('guardFeature', $action);
        $this->assertStringContainsString('csrf_field()',
            self::file('app/Views/dashboard/feedback.php'));
    }

    // ---------- Webhook ----------

    public function testFeedbackWebhookCarriesNoCommentAndNoCustomer(): void
    {
        $payload = ReviewAnalyticsService::feedbackSubmittedPayload([
            'id' => 41, 'business_id' => 7, 'location_id' => 3, 'customer_id' => 99,
            'token' => 'live-feedback-link', 'comment' => 'The queue was awful',
            'email' => 'sarah@example.test', 'phone' => '+17045550123',
            'customer_name' => 'Sarah Kim', 'created_at' => '2026-12-20 09:00:00',
        ], 2, true, '2026-12-20 09:05:00');

        $this->assertSame(['feedback_id', 'business_id', 'location_id', 'rating', 'has_comment',
                           'status', 'created_at', 'submitted_at', 'note'], array_keys($payload));
        $this->assertTrue($payload['has_comment']);
        $this->assertSame(2, $payload['rating']);
        $json = json_encode($payload);
        foreach (['queue was awful', 'sarah@example.test', '7045550123', 'Sarah',
                  'live-feedback-link', '99'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, $secret);
        }
        $this->assertSame(5, ReviewAnalyticsService::feedbackSubmittedPayload([], 9, false, 'x')['rating']);
        $this->assertNull(ReviewAnalyticsService::feedbackSubmittedPayload([], 1, false, 'x')['location_id']);

        $ctl = self::file('app/Controllers/GrowthController.php');
        $this->assertStringContainsString("'feedback.submitted'", $ctl);
        // Fires on the first submission only: the already-submitted branch
        // returns well before it, and a failing receiver can't cost the
        // customer their thank-you page.
        $submit = substr($ctl, strpos($ctl, 'function feedbackSubmit'));
        $this->assertLessThan(strpos($submit, 'feedback.submitted'),
            strpos($submit, "=== 'submitted'"));
        $this->assertStringContainsString('catch (\\Throwable $e)', $submit);
    }

    // ---------- MCP ----------

    public function testReviewStatsToolExistsAndStaysReadOnly(): void
    {
        $tools = McpController::tools();
        $names = array_column($tools, 'name');
        $this->assertContains('get_review_stats', $names);
        $this->assertSame(8, count($tools));
        $this->assertSame($names, array_unique($names));
        foreach ($tools as $tool) {
            $this->assertTrue($tool['annotations']['readOnlyHint'], $tool['name']);
            $this->assertFalse($tool['annotations']['destructiveHint'], $tool['name']);
            $this->assertFalse($tool['inputSchema']['additionalProperties'], $tool['name']);
        }
        $this->assertDoesNotMatchRegularExpression('/stamp|redeem|send|create|update|delete/i',
            implode(' ', $names));

        $review = $tools[array_search('get_review_stats', $names, true)];
        $this->assertSame(['days'], array_keys((array)$review['inputSchema']['properties']));
        $this->assertSame(1, $review['inputSchema']['properties']['days']['minimum']);
        $this->assertSame(365, $review['inputSchema']['properties']['days']['maximum']);
        $this->assertStringContainsString('Clicks are not reviews', $review['description']);
        $this->assertStringContainsString('Aggregates only', $review['description']);

        $ctl = self::file('app/Controllers/McpController.php');
        $this->assertStringContainsString("case 'get_review_stats':", $ctl);
        // customers_pii doesn't widen it: the flag isn't even passed in.
        $this->assertStringContainsString("mcpStats(\$bid, \$int('days', 30, 1, 365))", $ctl);
    }

    public function testReviewStatsPayloadHasNoPiiFieldsAtAll(): void
    {
        $poison = ['email' => 'sarah@example.test', 'phone' => '+17045550123',
                   'customer_name' => 'Sarah Kim', 'customer_id' => 99,
                   'comment' => 'The queue was awful', 'token' => 'secret-token'];
        $payload = ReviewAnalyticsService::mcpPayload([
            'asks' => 40, 'clicks' => 12, 'dismissed' => 3, 'click_rate' => 30.0,
            'by_trigger' => [['trigger' => 'milestone', 'label' => 'Stamp milestone',
                               'asks' => 40, 'clicks' => 12, 'dismissed' => 3,
                               'click_rate' => 30.0] + $poison],
            'by_source' => [['source' => 'qr', 'label' => 'QR code', 'asks' => 9,
                             'clicks' => 4, 'click_rate' => 44.4] + $poison],
            'by_channel' => [], 'by_location' => [['label' => 'Charlotte', 'location_id' => 3,
                                                    'asks' => 40, 'clicks' => 12,
                                                    'click_rate' => 30.0] + $poison],
            'feedback' => ['submitted' => 6, 'with_comment' => 4, 'avg_rating' => 4.2,
                           'handled' => 5, 'unhandled' => 1,
                           'response' => ReviewAnalyticsService::responseStats([3600, 7200]) + $poison] + $poison,
            'joins' => ['total' => 2, 'by_source' => [['source' => 'nfc', 'label' => 'NFC tap',
                                                        'joins' => 2] + $poison]],
            'correlation' => ReviewAnalyticsService::correlationSummary(
                ['sample' => 12, 'returned' => 9, 'stamps_after' => 20, 'mature' => 12],
                ['sample' => 14, 'returned' => 7, 'stamps_after' => 15, 'mature' => 14]
            ) + $poison,
        ] + $poison, 30);

        $keys = self::allKeys($payload);
        foreach (['email', 'phone', 'customer_name', 'customer_id', 'comment', 'token',
                  'name', 'location_id', 'feedback_id', 'visitor_hash'] as $banned) {
            $this->assertNotContains($banned, $keys, $banned);
        }
        $json = json_encode($payload);
        foreach (['sarah@example.test', '7045550123', 'Sarah', 'queue was awful', 'secret-token'] as $secret) {
            $this->assertStringNotContainsString($secret, $json, $secret);
        }
        $this->assertSame(30, $payload['window_days']);
        $this->assertSame(12, $payload['google_link_clicks']);
        $this->assertSame('Charlotte', $payload['by_location'][0]['label'],
            'the owner\'s own shop names are fine');
        $this->assertStringContainsString('never report these as reviews or reviewers',
            $payload['definitions']['google_link_clicks']);
        $this->assertStringContainsString('does not say they left a review',
            $payload['joined_after_review_page']['note']);
    }

    /**
     * The 5-versus-7 discrepancy reported from a browser on 2026-12-18.
     * Both endpoints read the same tools() with no filtering in between, so
     * the code couldn't have disagreed with itself; what this test can do
     * is make sure it never starts to, and that /mcp-docs keeps up.
     */
    public function testHealthToolsListAndDocsAllDescribeTheSameTools(): void
    {
        $ctl = self::file('app/Controllers/McpController.php');
        $this->assertStringContainsString("'tools' => array_column(self::tools(), 'name')", $ctl,
            'health reads tools()');
        $this->assertStringContainsString("case 'tools/list':", $ctl);
        $list = substr($ctl, strpos($ctl, "case 'tools/list':"), 200);
        $this->assertStringContainsString("['tools' => self::tools()]", $list);
        // No scope or plan filtering on either path, and exactly one place
        // where the list is defined.
        $this->assertSame(1, substr_count($ctl, 'public static function tools(): array'));
        $health = substr($ctl, strpos($ctl, 'function health'), 600);
        $this->assertStringNotContainsString('array_filter', $health);
        $this->assertStringNotContainsString('array_filter', $list);
        // The unknown-tool error offers the same list again.
        $this->assertSame(2, substr_count($ctl, "array_column(self::tools(), 'name')"));

        $names = array_column(McpController::tools(), 'name');
        $docs = self::file('app/Views/marketing/mcp_docs.php');
        preg_match_all('/<tr><td><code>([a-z_]+)<\/code>/', $docs, $m);
        $this->assertSame($names, $m[1], 'the docs table lists every tool, in order, and no others');
        $words = [7 => 'seven', 8 => 'eight', 9 => 'nine', 10 => 'ten'];
        $this->assertStringContainsString('The ' . $words[count($names)] . ' tools', $docs);
        // Every tool the docs promise is actually dispatchable.
        foreach ($names as $name) {
            $this->assertStringContainsString("case '$name':", $ctl, $name);
        }
    }

    // ---------- Wording ----------

    public function testNoGatingOrReviewClaimCopyCreptBackIn(): void
    {
        $surfaces = [
            'app/Views/dashboard/feedback.php',
            'app/Views/marketing/mcp_docs.php',
            'app/Services/ReviewAnalyticsService.php',
            'app/Controllers/McpController.php',
        ];
        foreach ($surfaces as $rel) {
            $text = strtolower(self::file($rel));
            foreach ([
                // Rating gating, in any of its usual costumes.
                'never sent to google', 'routes happy', 'happy customers to google',
                'only happy', 'unhappy customers are kept', 'we screen out unhappy',
                '4–5★ see', '4-5 stars see', 'promoters to google',
                // Clicks dressed up as reviews.
                'reviews collected', 'reviews generated', 'review conversion',
                'conversion rate', '% reviewed', 'new reviewers', 'reviews earned',
                // Paying for reviews.
                'bonus stamp for your review', 'reward for leaving a review',
                'stamps for a review',
            ] as $banned) {
                $this->assertStringNotContainsString($banned, $text, "$rel: $banned");
            }
        }
        $view = self::file('app/Views/dashboard/feedback.php');
        $this->assertStringContainsString('Clicks are not reviews', $view);
        $this->assertStringContainsString('everyone the same way, whatever rating', $view);
        $this->assertStringContainsString('Correlation, not causation', $view);
        $this->assertStringContainsString('Joined after visiting the review page', $view);
        $this->assertStringContainsString('Google does not tell StampGrowth', $view);
        // The dashboard links both new pages rather than leaving them orphaned.
        $this->assertStringContainsString('/dashboard/review-materials', $view);
        $this->assertStringContainsString('/dashboard/review-nfc', $view);
    }

    public function testAnalyticsFailSoftBeforeMigration012(): void
    {
        $svc = self::file('app/Services/ReviewAnalyticsService.php');
        // Each panel catches its own failure: no source column shouldn't
        // take the trigger breakdown down with it.
        $this->assertGreaterThanOrEqual(4, substr_count($svc, 'catch (\\Throwable $e)'));
        $this->assertStringContainsString("return self::safeAll(\$sql('NULL')", $svc,
            'the export still works without a source column');
        $this->assertStringContainsString("'handled' => null", $svc,
            'unavailable is null, not a flattering zero');
        // Queries are parameterised; the only interpolated values are an
        // integer constant and a fixed source list.
        $this->assertDoesNotMatchRegularExpression('/business_id=\$/', $svc);
        $this->assertStringNotContainsString('$_GET', $svc);
        $this->assertStringNotContainsString('$_POST', $svc);
    }

    public function testLabelsCoverTheContractValues(): void
    {
        foreach (['redemption', 'reward_unlocked', 'milestone', 'manual', 'public_page', 'api'] as $t) {
            $this->assertArrayHasKey($t, ReviewAnalyticsService::TRIGGER_LABELS, $t);
        }
        foreach (['qr', 'nfc', 'receipt', 'wallet', 'link'] as $s) {
            $this->assertArrayHasKey($s, ReviewAnalyticsService::SOURCE_LABELS, $s);
        }
        $this->assertSame('QR code', ReviewAnalyticsService::sourceLabel('QR'));
        $this->assertSame('Not recorded', ReviewAnalyticsService::sourceLabel(null));
        $this->assertSame('Not recorded', ReviewAnalyticsService::sourceLabel(''));
        // A source a later phase invents still reads sensibly.
        $this->assertSame('Table tent', ReviewAnalyticsService::sourceLabel('table_tent'));
        $this->assertSame('Wallet card', ReviewAnalyticsService::channelLabel('wallet'));
    }
}
