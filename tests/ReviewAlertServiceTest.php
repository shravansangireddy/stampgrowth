<?php
namespace Tests;

use App\Services\ReviewAlertService;
use PHPUnit\Framework\TestCase;

/**
 * Interim review alerts (build 20261220c): detection, scheduling, and the
 * wording.
 *
 * Two things here are worth pinning harder than the rest. The first is the
 * threshold arithmetic, because a baseline that advanced on every poll would
 * quietly turn "only tell me about moves of 3 or more" into "never tell me
 * anything". The second is the copy: Google shares a rating and a count and
 * nothing else, so every alert has to say that much and stop, and it's much
 * easier to catch a careless "you got 2 new reviews!" in a test than in a
 * support email.
 *
 * There's no database in this harness, so the queries are covered as contract
 * tests on the code that builds them. The polling and delivery passes were
 * also run end to end against a throwaway MariaDB with a stubbed Places
 * transport during the build — baselines, accumulation, backoff, quiet
 * hours, digest timing in another timezone, the Monday report — but that
 * harness isn't part of the repo, and staging should still see it once with
 * real rows.
 */
class ReviewAlertServiceTest extends TestCase
{
    private static function file(string $rel): string
    {
        $path = dirname(__DIR__) . '/' . $rel;
        self::assertFileExists($path, $rel);
        return (string)file_get_contents($path);
    }

    private static function at(string $local, string $timezone = 'America/New_York'): int
    {
        return (new \DateTimeImmutable($local, new \DateTimeZone($timezone)))->getTimestamp();
    }

    // ---------- Detection ----------

    public function testFirstPollOnlySetsTheBaseline(): void
    {
        // Otherwise connecting a listing announces 128 reviews that were
        // there all along.
        $this->assertNull(ReviewAlertService::detect(null, ['review_count' => 128, 'rating' => 4.7]));
        $this->assertNull(ReviewAlertService::detect([], ['review_count' => 128, 'rating' => 4.7]));
    }

    public function testCountMovesBothWays(): void
    {
        $up = ReviewAlertService::detect(
            ['review_count' => 128, 'rating' => 4.7], ['review_count' => 130, 'rating' => 4.8]);
        $this->assertSame('count_increase', $up['alert_type']);
        $this->assertSame([128, 130, 2], [$up['previous_count'], $up['current_count'], $up['count_delta']]);
        $this->assertSame([4.7, 4.8, 0.1], [$up['previous_rating'], $up['current_rating'], $up['rating_delta']]);

        $down = ReviewAlertService::detect(
            ['review_count' => 130, 'rating' => 4.8], ['review_count' => 129, 'rating' => 4.8]);
        $this->assertSame('count_decrease', $down['alert_type']);
        $this->assertSame(-1, $down['count_delta']);

        $this->assertNull(ReviewAlertService::detect(
            ['review_count' => 130, 'rating' => 4.8], ['review_count' => 130, 'rating' => 4.8]));
    }

    public function testThresholdLetsSmallMovesAccumulate(): void
    {
        // The caller holds the baseline still while detect() returns null,
        // which is what makes this sequence end in an alert. Advancing the
        // baseline on each poll would make every step a +1 against 3.
        $baseline = ['review_count' => 130, 'rating' => 4.7];
        $this->assertNull(ReviewAlertService::detect($baseline, ['review_count' => 131, 'rating' => 4.7], 3));
        $this->assertNull(ReviewAlertService::detect($baseline, ['review_count' => 132, 'rating' => 4.7], 3));
        $alert = ReviewAlertService::detect($baseline, ['review_count' => 133, 'rating' => 4.7], 3);
        $this->assertSame('count_increase', $alert['alert_type']);
        $this->assertSame(3, $alert['count_delta']);
        // Same in the other direction, and a threshold of 0 or less can't
        // turn every poll into an alert.
        $this->assertNull(ReviewAlertService::detect($baseline, ['review_count' => 128, 'rating' => 4.7], 3));
        $this->assertSame('count_decrease',
            ReviewAlertService::detect($baseline, ['review_count' => 127, 'rating' => 4.7], 3)['alert_type']);
        $this->assertNull(ReviewAlertService::detect($baseline, $baseline, 0));
    }

    public function testRatingOnlyChangeNeedsASameCountAndAFullTenth(): void
    {
        $alert = ReviewAlertService::detect(
            ['review_count' => 50, 'rating' => 4.5], ['review_count' => 50, 'rating' => 4.4]);
        $this->assertSame('rating_change', $alert['alert_type']);
        $this->assertSame([0, -0.1], [$alert['count_delta'], $alert['rating_delta']]);

        // When the count moved too, one alert carries both totals.
        $both = ReviewAlertService::detect(
            ['review_count' => 50, 'rating' => 4.5], ['review_count' => 51, 'rating' => 4.3]);
        $this->assertSame('count_increase', $both['alert_type']);
        $this->assertSame(-0.2, $both['rating_delta']);

        // Documented trade-off: while the count sits below a raised threshold
        // a rating move rides along silently, because the count isn't the
        // baseline count any more. At the default threshold of 1 the count
        // move alerts and carries the rating with it.
        $this->assertNull(ReviewAlertService::detect(
            ['review_count' => 50, 'rating' => 4.5], ['review_count' => 51, 'rating' => 4.2], 3));
    }

    public function testListingsWithNoReviewsYet(): void
    {
        // Google omits the rating entirely at zero reviews, so the first
        // review has a rating on one side only and no rating delta to claim.
        $alert = ReviewAlertService::detect(
            ['review_count' => 0, 'rating' => null], ['review_count' => 1, 'rating' => 5.0]);
        $this->assertSame('count_increase', $alert['alert_type']);
        $this->assertNull($alert['previous_rating']);
        $this->assertNull($alert['rating_delta']);
        $this->assertNull(ReviewAlertService::detect(
            ['review_count' => 0, 'rating' => null], ['review_count' => 0, 'rating' => null]));
        // Database strings and out-of-range junk don't become ratings.
        $this->assertSame(4.7, ReviewAlertService::detect(
            ['review_count' => '128', 'rating' => '4.7'], ['review_count' => 129, 'rating' => '4.7'])['current_rating']);
        $this->assertNull(ReviewAlertService::detect(
            ['review_count' => 1, 'rating' => 9.9], ['review_count' => 2, 'rating' => 9.9])['current_rating']);
    }

    // ---------- Scheduling ----------

    public function testQuietHoursCoverTheNight(): void
    {
        $prefs = ['quiet_hours_enabled' => 1, 'quiet_start' => '22:00', 'quiet_end' => '08:00',
                  'timezone' => 'America/New_York'];
        foreach (['2026-12-21 22:00', '2026-12-21 23:30', '2026-12-22 03:00', '2026-12-22 07:59'] as $quiet) {
            $this->assertTrue(ReviewAlertService::inQuietHours($prefs, self::at($quiet)), $quiet);
        }
        // 8am sharp isn't quiet, so the digest and quiet hours ending at
        // 08:00 don't fight each other.
        foreach (['2026-12-22 08:00', '2026-12-22 12:00', '2026-12-22 21:59'] as $awake) {
            $this->assertFalse(ReviewAlertService::inQuietHours($prefs, self::at($awake)), $awake);
        }
    }

    public function testQuietHoursFollowTheShopClock(): void
    {
        $base = ['quiet_hours_enabled' => 1, 'quiet_start' => '22:00', 'quiet_end' => '08:00'];
        $now = self::at('2026-12-21 23:30', 'America/New_York'); // 20:30 in Los Angeles
        $this->assertTrue(ReviewAlertService::inQuietHours($base + ['timezone' => 'America/New_York'], $now));
        $this->assertFalse(ReviewAlertService::inQuietHours($base + ['timezone' => 'America/Los_Angeles'], $now));
        // A broken stored timezone falls back instead of throwing in cron.
        $this->assertTrue(ReviewAlertService::inQuietHours($base + ['timezone' => 'Mars/Olympus'], $now));
    }

    public function testQuietHoursEdgeCases(): void
    {
        $noon = self::at('2026-12-21 12:00');
        $daytime = ['quiet_hours_enabled' => 1, 'quiet_start' => '11:00', 'quiet_end' => '14:00',
                    'timezone' => 'America/New_York'];
        $this->assertTrue(ReviewAlertService::inQuietHours($daytime, $noon));
        $this->assertFalse(ReviewAlertService::inQuietHours($daytime, self::at('2026-12-21 14:00')));
        // Start equal to end means no quiet hours. The other reading would
        // swallow every alert the shop ever gets.
        $this->assertFalse(ReviewAlertService::inQuietHours(
            ['quiet_hours_enabled' => 1, 'quiet_start' => '08:00', 'quiet_end' => '08:00'], $noon));
        $this->assertFalse(ReviewAlertService::inQuietHours(
            ['quiet_hours_enabled' => 0, 'quiet_start' => '00:00', 'quiet_end' => '23:59'], $noon));
        $this->assertFalse(ReviewAlertService::inQuietHours(
            ['quiet_hours_enabled' => 1, 'quiet_start' => '25:99', 'quiet_end' => '08:00'], $noon));
    }

    public function testDigestIsOnceEachMorning(): void
    {
        $prefs = ['delivery' => 'daily_digest', 'timezone' => 'America/Chicago', 'last_digest_at' => null];
        $this->assertFalse(ReviewAlertService::digestDue($prefs, self::at('2026-12-22 07:59', 'America/Chicago')));
        $this->assertTrue(ReviewAlertService::digestDue($prefs, self::at('2026-12-22 08:00', 'America/Chicago')));
        // Stamped this morning (app timezone strings, the way the DB holds
        // them), so an afternoon alert waits for tomorrow.
        $prefs['last_digest_at'] = date('Y-m-d H:i:s', self::at('2026-12-22 08:05', 'America/Chicago'));
        $this->assertFalse(ReviewAlertService::digestDue($prefs, self::at('2026-12-22 16:00', 'America/Chicago')));
        $this->assertTrue(ReviewAlertService::digestDue($prefs, self::at('2026-12-23 08:05', 'America/Chicago')));
        // Instant shops never get a digest.
        $this->assertFalse(ReviewAlertService::digestDue(
            ['delivery' => 'instant', 'last_digest_at' => null], self::at('2026-12-22 09:00')));
    }

    public function testWeeklyReportIsMondayMorningOnly(): void
    {
        $prefs = ['weekly_report_enabled' => 1, 'timezone' => 'America/New_York', 'last_weekly_report_at' => null];
        $this->assertFalse(ReviewAlertService::weeklyDue($prefs, self::at('2026-12-21 07:59'))); // Monday, early
        $this->assertTrue(ReviewAlertService::weeklyDue($prefs, self::at('2026-12-21 08:00')));
        $this->assertFalse(ReviewAlertService::weeklyDue($prefs, self::at('2026-12-22 09:00'))); // Tuesday
        $this->assertFalse(ReviewAlertService::weeklyDue($prefs, self::at('2026-12-20 09:00'))); // Sunday
        $prefs['last_weekly_report_at'] = date('Y-m-d H:i:s', self::at('2026-12-21 08:05'));
        $this->assertFalse(ReviewAlertService::weeklyDue($prefs, self::at('2026-12-21 15:00')));
        $this->assertTrue(ReviewAlertService::weeklyDue($prefs, self::at('2026-12-28 08:05')));
        $this->assertFalse(ReviewAlertService::weeklyDue(
            ['weekly_report_enabled' => 0, 'last_weekly_report_at' => null], self::at('2026-12-21 09:00')));
    }

    public function testMorningSurvivesTheClockChange(): void
    {
        // 2027-03-14 is the US spring-forward Sunday; 8am local is still 8am
        // local, which adding seconds to midnight wouldn't manage.
        $prefs = ['delivery' => 'daily_digest', 'timezone' => 'America/New_York', 'last_digest_at' => null];
        $this->assertFalse(ReviewAlertService::digestDue($prefs, self::at('2027-03-14 07:59')));
        $this->assertTrue(ReviewAlertService::digestDue($prefs, self::at('2027-03-14 08:00')));
    }

    public function testGroupingAndJitter(): void
    {
        $groups = ReviewAlertService::groupForDigest([
            ['id' => 1, 'business_id' => '7'], ['id' => 2, 'business_id' => 9],
            ['id' => 3, 'business_id' => 7], ['id' => 4],
        ]);
        $this->assertSame([7, 9], array_keys($groups));
        $this->assertSame([1, 3], array_column($groups[7], 'id'));

        $jitter = ReviewAlertService::jitterSeconds(1, 0, 'ChIJexample123');
        $this->assertSame($jitter, ReviewAlertService::jitterSeconds(1, 0, 'ChIJexample123'));
        $this->assertGreaterThanOrEqual(0, $jitter);
        $this->assertLessThanOrEqual(1800, $jitter);
        $this->assertNotSame($jitter, ReviewAlertService::jitterSeconds(1, 5, 'ChIJother456'));
    }

    // ---------- Wording ----------

    public function testAlertTextClaimsTotalsAndNothingMore(): void
    {
        $cases = [
            ['alert_type' => 'count_increase', 'previous_count' => 128, 'current_count' => 130,
             'count_delta' => 2, 'previous_rating' => 4.7, 'current_rating' => 4.8,
             'location_name' => 'Downtown'],
            ['alert_type' => 'count_decrease', 'previous_count' => 130, 'current_count' => 129,
             'count_delta' => -1, 'current_rating' => 4.8, 'business_name' => 'Scoop Co'],
            ['alert_type' => 'rating_change', 'previous_count' => 50, 'current_count' => 50,
             'count_delta' => 0, 'previous_rating' => 4.5, 'current_rating' => 4.4],
        ];
        foreach ($cases as $alert) {
            $text = ReviewAlertService::alertText($alert);
            $all = $text['title'] . ' ' . $text['body'];
            // The limit of our knowledge rides along in every message.
            $this->assertStringContainsString('only shares the public totals', $text['body'], $alert['alert_type']);
            $this->assertStringContainsString("doesn't tell us who reviewed", $text['body']);
            // And nothing invents the review behind the number.
            $this->assertDoesNotMatchRegularExpression(
                '/you (got|received|have) \d+ new|new \d-star|someone left you|happy customer|unhappy customer/i',
                $all, $alert['alert_type']);
            $this->assertLessThanOrEqual(500, strlen($text['body']));
        }
        $up = ReviewAlertService::alertText($cases[0]);
        $this->assertSame('Review count up by 2 at Downtown', $up['title']);
        $this->assertStringContainsString('from 128 reviews to 130 reviews (4.8 stars, was 4.7)', $up['body']);
        $this->assertStringContainsString('Google removes one', ReviewAlertService::alertText($cases[1])['body']);
        $this->assertStringContainsString('still shows 50 reviews, but the rating moved from 4.5 to 4.4',
            ReviewAlertService::alertText($cases[2])['body']);
    }

    public function testPrivateFeedbackTextKeepsTheGoogleChoiceVisible(): void
    {
        $text = ReviewAlertService::alertText(['alert_type' => 'private_feedback', 'stars' => 2,
            'feedback_comment' => 'Cold fries', 'location_name' => 'Downtown']);
        $this->assertSame('New 2-star private feedback at Downtown', $text['title']);
        $this->assertStringContainsString('Cold fries', $text['body']);
        // Private describes the note, never a promise about Google.
        $this->assertStringContainsString('saw the Google option on the same screen', $text['body']);
        $this->assertDoesNotMatchRegularExpression('/never (sent|posted) to Google|kept off Google/i', $text['body']);

        $bare = ReviewAlertService::alertText(['alert_type' => 'private_feedback', 'stars' => 1]);
        $this->assertStringContainsString('without a comment', $bare['body']);
        $long = ReviewAlertService::alertText(['alert_type' => 'private_feedback', 'stars' => 3,
            'feedback_comment' => str_repeat('very long story ', 60)]);
        $this->assertLessThan(400, strlen($long['body']));
    }

    public function testListingUrlIsTheListingNotTheReviewForm(): void
    {
        $this->assertSame('https://www.google.com/maps/place/?q=place_id:ChIJexample123',
            ReviewAlertService::listingUrl('ChIJexample123'));
        $this->assertNull(ReviewAlertService::listingUrl('https://g.page/xyz'));
        $this->assertNull(ReviewAlertService::listingUrl(null));
    }

    // ---------- Contracts the harness can't run ----------

    public function testDefaultsMatchTheMigration(): void
    {
        $sql = self::file('database/migrations/013_review_alerts.sql');
        $defaults = ReviewAlertService::defaults();
        // A missing settings row and an untouched one have to mean the same.
        $this->assertStringContainsString("delivery ENUM('instant','daily_digest') NOT NULL DEFAULT 'instant'", $sql);
        $this->assertStringContainsString("quiet_start VARCHAR(5) NOT NULL DEFAULT '" . $defaults['quiet_start'] . "'", $sql);
        $this->assertStringContainsString("quiet_end VARCHAR(5) NOT NULL DEFAULT '" . $defaults['quiet_end'] . "'", $sql);
        $this->assertStringContainsString('min_count_change INT NOT NULL DEFAULT 1', $sql);
        $this->assertSame([21600, 25, 'review_alerts'],
            [ReviewAlertService::POLL_SECONDS, ReviewAlertService::CRON_LIMIT, ReviewAlertService::FEATURE]);
    }

    public function testMigrationIsIdempotentAndPlanGatedBySlug(): void
    {
        foreach (['database/migrations/013_review_alerts.sql', 'database/schema.sql'] as $rel) {
            $sql = self::file($rel);
            foreach (['review_alerts', 'review_alert_preferences', 'review_monitoring_state'] as $table) {
                $this->assertStringContainsString("CREATE TABLE IF NOT EXISTS $table", $sql, "$rel $table");
            }
            // Phase C joins this inbox rather than needing a second one.
            $this->assertStringContainsString('external_review_id VARCHAR(255) NULL', $sql, $rel);
            $this->assertStringContainsString('UNIQUE KEY uq_ralert_feedback (feedback_id)', $sql, $rel);
            // 0 is the main listing, because NULL can't sit in a unique key.
            $this->assertStringContainsString('location_id INT UNSIGNED NOT NULL DEFAULT 0', $sql, $rel);
            $this->assertStringContainsString('UNIQUE KEY uq_rmonitor_listing (business_id, location_id)', $sql, $rel);
        }
        foreach (['database/migrations/013_review_alerts.sql', 'database/seed.sql'] as $rel) {
            $sql = self::file($rel);
            $this->assertStringContainsString(
                "CASE p.slug WHEN 'lite' THEN '0' WHEN 'growth' THEN '1' WHEN 'premium' THEN '1' END", $sql, $rel);
            $this->assertStringContainsString('ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value)', $sql, $rel);
        }
    }

    public function testPollingNeverBorrowsOrScrapes(): void
    {
        $code = self::file('app/Services/ReviewAlertService.php');
        // One official call, through the snapshot service's cheap field mask.
        $this->assertStringContainsString('ReviewSnapshotService::fetchPlaces', $code);
        $this->assertStringNotContainsString('file_get_contents', $code);
        $this->assertStringNotContainsString('curl_init', $code);
        $this->assertStringNotContainsString('GOOGLE_PLACES_API_KEY\')', $code); // never touches the key
        // Locations are polled on their own ID, and the plan gate is the
        // newest subscription, the way PlanService reads it.
        $this->assertStringContainsString('l.google_place_id AS place_id', $code);
        $this->assertStringContainsString('SELECT MAX(id) FROM subscriptions WHERE business_id=b.id', $code);
        $this->assertStringContainsString("sub.status<>'read_only'", $code);
        // The baseline holds below the threshold: only the alerting and
        // baseline branches write last_count.
        $this->assertSame(2, substr_count($code, "'last_count' => \$current['review_count']"));
    }

    public function testCronAndFeedbackHooksAreWired(): void
    {
        $cron = self::file('cron/cron.php');
        $this->assertStringContainsString("run('review_alerts'", $cron);
        $this->assertGreaterThan(strpos($cron, "run('review_snapshots'"), strpos($cron, "run('review_alerts'"));
        $feedback = self::file('app/Services/FeedbackService.php');
        $this->assertStringContainsString('ReviewAlertService::recordPrivateFeedback', $feedback);
        // The immediate owner email stays; a bad visit shouldn't wait for a digest.
        $this->assertStringContainsString("StripeService::emailOwner((int)\$business['id'], 'feedback_low'", $feedback);
    }
}
