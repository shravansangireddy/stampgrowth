<?php
namespace Tests;

use App\Services\FeedbackService;
use App\Services\FeatureCatalog;
use App\Services\ReviewService;
use PHPUnit\Framework\TestCase;

/**
 * Review collection (build 20261220a): the pure decisions in ReviewService,
 * plus file-content guards that the old rating gating stays gone.
 *
 * There is no database in this harness, so the DB-backed half — eligibility
 * against real review_requests rows, pending wallet prompts, first-click
 * counting, dismissal — is covered here only as contract tests on the code
 * and views that wire it up. Those paths still need a live/staging pass.
 */
class ReviewServiceTest extends TestCase
{
    private static function file(string $rel): string
    {
        $path = dirname(__DIR__) . '/' . $rel;
        self::assertFileExists($path, $rel);
        return (string)file_get_contents($path);
    }

    // ---------- validateReviewUrl ----------

    public function testRealGoogleLinksAreAcceptedUnchanged(): void
    {
        foreach ([
            'https://g.page/r/Cabc123XYZ/review',
            'https://search.google.com/local/writereview?placeid=ChIJabc',
            'https://www.google.com/maps/place/Scoop+%26+Smile',
            'https://maps.app.goo.gl/AbC123xYz',
            'https://goo.gl/maps/AbC123',
            'https://maps.google.com/?q=Scoop',
        ] as $url) {
            $this->assertSame($url, ReviewService::validateReviewUrl($url), $url);
        }
        // Surrounding whitespace from a paste is trimmed, the URL itself isn't
        // "tidied" — g.page links are opaque.
        $this->assertSame('https://g.page/r/abc/review',
            ReviewService::validateReviewUrl("  https://g.page/r/abc/review \n"));
        // Plain http on a Google host is accepted: Google redirects it, and
        // rejecting it would only punish owners who pasted an old link.
        $this->assertSame('http://g.page/r/abc/review',
            ReviewService::validateReviewUrl('http://g.page/r/abc/review'));
        // Host case and a trailing dot are the same host.
        $this->assertNotNull(ReviewService::validateReviewUrl('https://G.PAGE./r/abc/review'));
    }

    public function testDangerousAndForeignUrlsAreRejected(): void
    {
        foreach ([
            'javascript:alert(1)',
            'JavaScript:alert(1)',
            'data:text/html;base64,PHNjcmlwdD5hbGVydCgxKTwvc2NyaXB0Pg==',
            'https://evil.com/review',
            'https://google.com.evil.com/review',       // lookalike suffix
            'https://evilgoogle.com/review',
            'https://g.page.evil.com/r/abc',
            'https://sub.g.page/r/abc',                  // no unlisted subdomains
            '//g.page/r/abc',                            // scheme required
            'g.page/r/abc',
            'ftp://g.page/r/abc',
            'https://user:pass@g.page/r/abc',            // embedded credentials
            "https://g.page/r/abc\r\nX-Injected: 1",    // header splitting
            'https://g.page/r/a b',                      // space inside
            'https://g.page/' . str_repeat('a', 600),    // longer than the column
            '',
            '   ',
            'not a url at all',
        ] as $url) {
            $this->assertNull(ReviewService::validateReviewUrl($url), var_export($url, true));
        }
        $this->assertNull(ReviewService::validateReviewUrl(null));
    }

    // ---------- urlFromPlaceId ----------

    public function testPlaceIdBuildsTheWriteAReviewLink(): void
    {
        $this->assertSame(
            'https://search.google.com/local/writereview?placeid=ChIJN1t_tDeuEmsRUsoyG83frY4',
            ReviewService::urlFromPlaceId('ChIJN1t_tDeuEmsRUsoyG83frY4')
        );
        $this->assertSame(
            'https://search.google.com/local/writereview?placeid=ChIJ-abc_123',
            ReviewService::urlFromPlaceId('  ChIJ-abc_123  ')
        );
        // Whatever it builds must pass our own URL validation.
        $built = ReviewService::urlFromPlaceId('ChIJabc123');
        $this->assertSame($built, ReviewService::validateReviewUrl($built));
    }

    public function testPlaceIdRejectsPastedUrlsAndJunk(): void
    {
        foreach ([
            'https://g.page/r/abc/review',
            'ChIJ abc',
            'ChIJ.abc',
            'ChIJ/abc',
            'ChIJ?placeid=x',
            '../etc/passwd',
            '',
            str_repeat('a', 256),
        ] as $id) {
            $this->assertNull(ReviewService::urlFromPlaceId($id), var_export($id, true));
        }
        $this->assertNull(ReviewService::urlFromPlaceId(null));
    }

    // ---------- resolveUrl ----------

    public function testResolveUrlPrecedence(): void
    {
        $biz = ['google_place_id' => 'ChIJBIZPLACE', 'google_review_url' => 'https://g.page/r/business/review'];
        $loc = ['google_place_id' => 'ChIJLOCPLACE', 'google_review_url' => 'https://g.page/r/location/review'];

        // 1. location Place ID beats everything
        $this->assertSame('https://search.google.com/local/writereview?placeid=ChIJLOCPLACE',
            ReviewService::resolveUrl($biz, $loc));
        // 2. location URL beats both business values
        $this->assertSame('https://g.page/r/location/review',
            ReviewService::resolveUrl($biz, ['google_place_id' => null] + $loc));
        // 3. business Place ID beats the business URL
        $this->assertSame('https://search.google.com/local/writereview?placeid=ChIJBIZPLACE',
            ReviewService::resolveUrl($biz, null));
        $this->assertSame('https://search.google.com/local/writereview?placeid=ChIJBIZPLACE',
            ReviewService::resolveUrl($biz));
        // 4. business URL last
        $this->assertSame('https://g.page/r/business/review',
            ReviewService::resolveUrl(['google_place_id' => null] + $biz, null));
    }

    public function testResolveUrlFallsThroughInvalidValues(): void
    {
        // A bad Place ID or a non-Google URL shouldn't end the search, and
        // shouldn't ever come back out as something we'd redirect to.
        $this->assertSame('https://g.page/r/business/review', ReviewService::resolveUrl(
            ['google_place_id' => 'not a place id', 'google_review_url' => 'https://g.page/r/business/review'],
            ['google_place_id' => 'https://evil.com/x', 'google_review_url' => 'javascript:alert(1)']
        ));
        $this->assertNull(ReviewService::resolveUrl(
            ['google_place_id' => null, 'google_review_url' => 'https://evil.com/review'],
            ['google_place_id' => null, 'google_review_url' => null]
        ));
        $this->assertNull(ReviewService::resolveUrl([], []));
        $this->assertNull(ReviewService::resolveUrl([]));
    }

    public function testLocationWithoutALinkNeverBorrowsAnotherLocations(): void
    {
        // The bug this replaces: the old fallback took the first location
        // that had any URL, so a Charlotte customer could be asked to review
        // the Atlanta shop. resolveUrl() is pure and only ever sees the one
        // location it's handed, so the other location's link can't leak in
        // even when it exists.
        $atlanta = ['id' => 1, 'google_place_id' => 'ChIJATLANTA',
                    'google_review_url' => 'https://g.page/r/atlanta/review'];
        $charlotte = ['id' => 2, 'google_place_id' => null, 'google_review_url' => null];
        $biz = ['google_place_id' => null, 'google_review_url' => 'https://g.page/r/business/review'];

        $this->assertSame('https://g.page/r/business/review', ReviewService::resolveUrl($biz, $charlotte));
        $this->assertSame('https://search.google.com/local/writereview?placeid=ChIJATLANTA',
            ReviewService::resolveUrl($biz, $atlanta));

        // With no business link either, the honest answer is "no listing",
        // not somebody else's shop.
        $this->assertNull(ReviewService::resolveUrl(
            ['google_place_id' => null, 'google_review_url' => null], $charlotte));

        // And no query anywhere in the service reaches for a first/any
        // location with a URL.
        $svc = self::file('app/Services/ReviewService.php');
        $this->assertStringNotContainsString("ORDER BY id LIMIT 1", $svc);
        $this->assertStringContainsString('WHERE id=? AND business_id=?', $svc);
    }

    // ---------- cooldownEligible ----------

    public function testCooldownIsNinetyDaysByDefaultAndBoundaryExact(): void
    {
        $now = strtotime('2026-12-20 12:00:00');
        $this->assertSame(90, ReviewService::DEFAULT_COOLDOWN_DAYS);
        $this->assertTrue(ReviewService::cooldownEligible(null, 90, $now));            // never asked
        $this->assertFalse(ReviewService::cooldownEligible($now, 90, $now));           // asked today
        $this->assertFalse(ReviewService::cooldownEligible($now - 89 * 86400, 90, $now));
        $this->assertFalse(ReviewService::cooldownEligible($now - 90 * 86400 + 1, 90, $now)); // a second early
        $this->assertTrue(ReviewService::cooldownEligible($now - 90 * 86400, 90, $now));      // exactly due
        $this->assertTrue(ReviewService::cooldownEligible($now - 91 * 86400, 90, $now));
        $this->assertTrue(ReviewService::cooldownEligible($now - 400 * 86400, 90, $now));
    }

    public function testCooldownOffAndClockProblems(): void
    {
        $now = strtotime('2026-12-20 12:00:00');
        $this->assertTrue(ReviewService::cooldownEligible($now, 0, $now));     // 0 days = no cooldown
        $this->assertTrue(ReviewService::cooldownEligible($now, -5, $now));
        $this->assertTrue(ReviewService::cooldownEligible(null, 0, $now));
        // A last ask in the future means a clock problem; not asking is the
        // safer failure.
        $this->assertFalse(ReviewService::cooldownEligible($now + 86400, 90, $now));
        // A shorter owner setting is honoured as given.
        $this->assertFalse(ReviewService::cooldownEligible($now - 29 * 86400, 30, $now));
        $this->assertTrue(ReviewService::cooldownEligible($now - 30 * 86400, 30, $now));
    }

    // ---------- milestoneReached ----------

    public function testMilestoneFiresAtEveryMultipleNotJustTheFirst(): void
    {
        $this->assertSame(5, ReviewService::DEFAULT_MILESTONE_STAMPS);
        foreach ([[4, 1], [9, 1], [14, 1], [99, 1], [0, 5], [5, 5]] as [$before, $added]) {
            $this->assertTrue(ReviewService::milestoneReached($before, $added, 5), "$before+$added");
        }
        foreach ([[0, 1], [3, 1], [5, 1], [5, 4], [10, 4], [11, 3]] as [$before, $added]) {
            $this->assertFalse(ReviewService::milestoneReached($before, $added, 5), "$before+$added");
        }
    }

    public function testMilestoneCrossingBeatsLandingExactly(): void
    {
        // Double-stamp days and multi-stamp adds jump over the number.
        $this->assertTrue(ReviewService::milestoneReached(4, 2, 5));
        $this->assertTrue(ReviewService::milestoneReached(4, 6, 5));   // crosses 5 and 10
        $this->assertTrue(ReviewService::milestoneReached(8, 3, 5));
        // One add is one ask however many multiples it crossed: the return is
        // a bool, and createIfEligible() records a single row, so 4+6 can't
        // queue two prompts. The shared cooldown then holds the next one off.
        $this->assertIsBool(ReviewService::milestoneReached(4, 6, 5));
        $this->assertSame(1, substr_count(self::file('app/Services/ReviewService.php'),
            "DB::insert('review_requests'"));
    }

    public function testMilestoneOffAndDegenerateAdds(): void
    {
        $this->assertFalse(ReviewService::milestoneReached(4, 1, 0));    // owner turned it off
        $this->assertFalse(ReviewService::milestoneReached(4, 1, -5));
        $this->assertFalse(ReviewService::milestoneReached(4, 0, 5));    // nothing added
        $this->assertFalse(ReviewService::milestoneReached(5, -1, 5));   // undo isn't a visit
        $this->assertTrue(ReviewService::milestoneReached(-3, 5, 5));    // negative history clamps to 0
        $this->assertTrue(ReviewService::milestoneReached(9, 1, 10));
        $this->assertFalse(ReviewService::milestoneReached(9, 1, 11));
    }

    // ---------- The gating is gone, in code and in copy ----------

    public function testFeedbackServiceNoLongerRoutesByRating(): void
    {
        $this->assertFalse(method_exists(FeedbackService::class, 'routeForRating'));
        $svc = self::file('app/Services/FeedbackService.php');
        $this->assertStringNotContainsString('function routeForRating', $svc);
        // No first-location fallback query left behind here either.
        $this->assertStringNotContainsString('ORDER BY id LIMIT 1', $svc);
        $this->assertStringContainsString('ReviewService::reviewUrl', $svc);
    }

    public function testGoogleButtonIsNeverGuardedByTheRating(): void
    {
        foreach (['app/Views/customer/feedback_thanks.php', 'app/Views/customer/feedback.php'] as $view) {
            $php = self::file($view);
            $this->assertStringContainsString('Leave a Google review', $php, $view);
            // The only condition on the Google option is that a listing exists.
            $this->assertMatchesRegularExpression('/if \(!empty\(\$googleUrl\)\)/', $php, $view);
            // No rating threshold anywhere in the view. (A === 1 plural check
            // on "1 star" is fine; >= 4 / <= 3 / < 4 style gates are not.)
            $this->assertDoesNotMatchRegularExpression(
                '/\$rating\s*(>=|<=|>|<)\s*[1-5]/', $php, $view);
            $this->assertDoesNotMatchRegularExpression(
                '/[1-5]\s*(>=|<=|>|<)\s*\(?int\)?\s*\$rating/', $php, $view);
        }

        // Both choices on one screen, before any rating exists.
        $feedback = self::file('app/Views/customer/feedback.php');
        $this->assertStringContainsString('Send private feedback', $feedback);
        $this->assertStringContainsString('Leave a Google review', $feedback);

        // The controller still alerts the owner about a low private rating,
        // but that branch doesn't decide what the customer is offered.
        $ctl = self::file('app/Controllers/GrowthController.php');
        $this->assertStringNotContainsString('routeForRating', $ctl);
        $this->assertStringContainsString('FeedbackService::alertOwner', $ctl);
    }

    /** Phrases that describe filtering customers by how happy they sounded. */
    private const GATING_CLAIMS = [
        'never sent to Google',
        'Happy customers routed',
        'Happy customers go to Google',
        'routes happy',
        'unhappy ones to you privately',
        'Unhappy feedback stays private',
        '4–5★ customers',
        '4–5 stars are invited',
        '4–5★ routed',
        '1–3★ stays private',
        '1–3★ private',
        'turn happy regulars into Google',
        'happy customers are sent',
        'sent to Google',
        'Google review routing',
        'review routing',
    ];

    public function testMarketingCopyMakesNoGatingClaims(): void
    {
        $files = array_map(
            fn($p) => 'app/Views/marketing/' . basename($p),
            glob(dirname(__DIR__) . '/app/Views/marketing/*.php') ?: []
        );
        $this->assertNotEmpty($files);
        $files = array_merge($files, [
            'app/Controllers/HomeController.php',
            'app/Services/FeatureCatalog.php',
            // Comparison rows and SEO structured data are marketing copy too,
            // even though they don't live under Views/marketing.
            'app/Services/ComparisonData.php',
            'app/Views/partials/seo.php',
            'database/seed.sql',
            'database/migrations/002_seed_demo.sql',
        ]);
        foreach ($files as $rel) {
            $body = self::file($rel);
            foreach (self::GATING_CLAIMS as $claim) {
                $this->assertStringNotContainsString($claim, $body, "$rel still says: $claim");
            }
        }
    }

    public function testGoogleMapsPageDescribesTheEngineHonestly(): void
    {
        $page = self::file('app/Views/marketing/google_maps.php');
        foreach ([
            'every customer the same way',
            'side by side',
            '90 days',
            'every 5 stamps',
            'redemption',
            'Per-location review links',
            'no incentives for reviews',
            'no guaranteed Maps ranking',
            'Google does not tell us who finished a review',
        ] as $needed) {
            $this->assertStringContainsString($needed, $page, "google_maps.php is missing: $needed");
        }
        // 20261220b built Phases 2-4, so the old "Not yet" line had to go;
        // what stays is the honest limit on native wallet passes.
        foreach (['Counter QR poster', 'Public review page', 'NFC tag instructions',
                  "order requests while supply is being set up", 'Listing snapshots', 'Still not live',
                  'native Apple or Google Wallet pass', 'demo signing'] as $needed) {
            $this->assertStringContainsString($needed, $page, "google_maps.php is missing: $needed");
        }
        $this->assertStringNotContainsString('Not yet', $page);
    }

    public function testFeatureCountDidNotMove(): void
    {
        // The review engine updated the existing feedback/review features
        // rather than adding one, so the merchant feature count stays true.
        $this->assertSame(86, FeatureCatalog::merchantCount());
        $titles = [];
        foreach (FeatureCatalog::categories() as $cat) {
            foreach ($cat['features'] as $f) $titles[] = $f['title'];
        }
        $this->assertContains('Google review requests', $titles);
        $this->assertContains('Feedback dashboard', $titles);
        $this->assertNotContains('Google review routing', $titles);
    }

    // ---------- Wallet prompt / click / dismiss contracts (no DB here) ----------

    public function testWalletPromptIsTrackedDismissibleAndUnincentivised(): void
    {
        $wallet = self::file('app/Views/customer/wallet.php');
        // The card links to our tracked redirect, never straight at Google,
        // which is what makes the click countable.
        $this->assertStringContainsString('href="/r/<?= e($prompt[\'token\']) ?>"', $wallet);
        $this->assertStringContainsString('/wallet/review-dismiss', $wallet);
        $this->assertStringContainsString('feedback_token', $wallet);
        $this->assertStringNotContainsString('g.page', $wallet);

        $ctl = self::file('app/Controllers/CustomerController.php');
        $this->assertStringContainsString('ReviewService::pendingForCustomer', $ctl);
        $this->assertStringContainsString('ReviewService::markShown', $ctl);
        $this->assertStringContainsString('ReviewService::dismiss', $ctl);

        $routes = self::file('config/routes.php');
        $this->assertStringContainsString("'/wallet/review-dismiss'", $routes);
        $this->assertStringContainsString("'/r/{code}'", $routes);
    }

    public function testReviewServiceDbContracts(): void
    {
        $svc = self::file('app/Services/ReviewService.php');
        // One shared table, so a redemption ask holds off a milestone ask.
        $this->assertStringContainsString(
            'MAX(created_at)) FROM review_requests WHERE business_id=? AND customer_id=?', $svc);
        $this->assertStringContainsString('self::cooldownEligible(', $svc);
        // Pending means unanswered and recent.
        $this->assertStringContainsString('rr.clicked_at IS NULL AND rr.dismissed_at IS NULL', $svc);
        // First click and first dismissal win; repeats don't move the clock.
        $this->assertStringContainsString('clicked_at=COALESCE(clicked_at, NOW())', $svc);
        $this->assertStringContainsString('dismissed_at=COALESCE(dismissed_at, NOW())', $svc);
        // Dismissal is scoped to the customer who was asked.
        $this->assertStringContainsString('WHERE token=? AND customer_id=?', $svc);
        // redirected_to_google is set on the click now, not on a URL existing.
        $this->assertStringContainsString('UPDATE feedback SET redirected_to_google=1', $svc);
        // Nothing in here reads a rating, which is the point.
        $this->assertDoesNotMatchRegularExpression('/\$rating|rating\s*(>=|<=)/', $svc);
        $this->assertSame(['redemption', 'reward_unlocked', 'milestone', 'manual'], ReviewService::TRIGGERS);
    }

    public function testMigrationDefaultsMatchTheCopy(): void
    {
        $sql = self::file('database/migrations/011_review_collection.sql');
        $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS review_requests', $sql);
        $this->assertStringContainsString('review_cooldown_days INT NOT NULL DEFAULT 90', $sql);
        $this->assertStringContainsString('review_milestone_stamps INT NOT NULL DEFAULT 5', $sql);
        // The live owner-alert template loses the sentence that stopped
        // being true; seed.sql alone wouldn't reach an existing install.
        $this->assertStringContainsString('Low ratings are never sent to Google.', $sql);
        $this->assertStringContainsString("WHERE slug = 'feedback_low'", $sql);
    }
}
