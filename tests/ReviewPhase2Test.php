<?php
namespace Tests;

use App\Services\PdfService;
use App\Services\ReviewService;
use App\Services\WalletPassService;
use PHPUnit\Framework\TestCase;

/**
 * Phase 2 review collection (build 20261220b): the public review page's
 * decisions, plus file-content guards on the promises the page makes.
 *
 * There's no database in this harness, so the row-level half — reuse against
 * real review_requests, the INSERT IGNORE behind review_joins, webhook
 * delivery — is covered here through the pure functions those paths delegate
 * to and through contracts on the code that wires them up. Those paths still
 * need a live pass after migration 012.
 */
class ReviewPhase2Test extends TestCase
{
    private static function file(string $rel): string
    {
        $path = dirname(__DIR__) . '/' . $rel;
        self::assertFileExists($path, $rel);
        return (string)file_get_contents($path);
    }

    private static function loc(int $id, string $name, ?string $place = null, int $active = 1): array
    {
        return ['id' => $id, 'name' => $name, 'google_place_id' => $place,
                'google_review_url' => null, 'is_active' => $active,
                'address' => null, 'city' => null, 'state' => null];
    }

    // ---------- Source allowlist ----------

    public function testSourceAllowlistDefaultsToLink(): void
    {
        foreach (['qr', 'nfc', 'receipt', 'wallet', 'link'] as $src) {
            $this->assertSame($src, ReviewService::normalizeSource($src));
        }
        $this->assertSame('qr', ReviewService::normalizeSource(' QR '));
        $this->assertSame('nfc', ReviewService::normalizeSource('NFC'));
        foreach ([null, '', '  ', 'instagram', 'qr2', "qr' OR 1=1", str_repeat('a', 100), 'qr/nfc'] as $bad) {
            $this->assertSame('link', ReviewService::normalizeSource($bad), var_export($bad, true));
        }
        // The column is VARCHAR(20); nothing allowed through can overflow it.
        foreach (ReviewService::SOURCES as $src) $this->assertLessThanOrEqual(20, strlen($src));
    }

    public function testPublicUrlsCarryTheSourceAndLocation(): void
    {
        $this->assertStringEndsWith('/review/scoop-smile/7?src=qr',
            ReviewService::publicUrl('scoop-smile', 7, 'qr'));
        $this->assertStringEndsWith('/review/scoop-smile?src=nfc',
            ReviewService::publicUrl('scoop-smile', null, 'nfc'));
        // An unrecognised source can't ride into a printed QR either.
        $this->assertStringEndsWith('?src=link', ReviewService::publicUrl('scoop-smile', 7, 'evil'));
    }

    // ---------- Visitor hash ----------

    public function testVisitorHashNeverContainsTheIpOrAgent(): void
    {
        $hash = ReviewService::visitorHash('203.0.113.77', 'Mozilla/5.0 (iPhone; CPU iPhone OS 17_0)', 'salt-a');
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/', $hash); // fits CHAR(64)
        $this->assertStringNotContainsString('203.0.113.77', $hash);
        $this->assertStringNotContainsString('Mozilla', $hash);
        // Not a bare hash of the IP, which anyone could reverse by trying
        // every address.
        $this->assertNotSame(hash('sha256', '203.0.113.77'), $hash);
    }

    public function testVisitorHashIsStableCoarseAndSalted(): void
    {
        $a = ReviewService::visitorHash('203.0.113.77', 'Phone A', 'salt-a');
        $this->assertSame($a, ReviewService::visitorHash('203.0.113.77', 'Phone A', 'salt-a'));
        $this->assertSame($a, ReviewService::visitorHash(' 203.0.113.77 ', ' Phone A ', 'salt-a'));
        // Shop wifi puts everyone behind one IP; the agent tells phones apart.
        $this->assertNotSame($a, ReviewService::visitorHash('203.0.113.77', 'Phone B', 'salt-a'));
        $this->assertNotSame($a, ReviewService::visitorHash('203.0.113.78', 'Phone A', 'salt-a'));
        // Rotating APP_KEY re-pseudonymises everyone rather than leaking.
        $this->assertNotSame($a, ReviewService::visitorHash('203.0.113.77', 'Phone A', 'salt-b'));
        // The configured-secret path works too (bootstrap sets APP_KEY).
        $this->assertMatchesRegularExpression('/\A[a-f0-9]{64}\z/',
            ReviewService::visitorHash('203.0.113.77', 'Phone A'));
    }

    // ---------- Reuse and the daily cap ----------

    private static function ask(int $id, int $createdTs, ?string $clicked = null): array
    {
        return ['id' => $id, 'created_ts' => $createdTs, 'clicked_at' => $clicked, 'token' => str_repeat((string)($id % 10), 48)];
    }

    public function testRefreshInsideTheHourReusesTheSameAsk(): void
    {
        $now = strtotime('2026-12-20 12:00:00');
        $decision = ReviewService::publicRequestDecision([self::ask(1, $now - 600)], $now);
        $this->assertSame('reuse', $decision['action']);
        $this->assertSame(1, $decision['request']['id']);
        // Boundary: an hour old is a new visit, a second younger isn't.
        $this->assertSame('create',
            ReviewService::publicRequestDecision([self::ask(1, $now - 3600)], $now)['action']);
        $this->assertSame('reuse',
            ReviewService::publicRequestDecision([self::ask(1, $now - 3599)], $now)['action']);
        $this->assertSame('create', ReviewService::publicRequestDecision([], $now)['action']);
    }

    public function testAClickedAskIsNotRecycledAsAFreshOne(): void
    {
        $now = strtotime('2026-12-20 12:00:00');
        // They went to Google and came back: that's a new look, honestly
        // recorded, not the old token pretending to be unclicked.
        $this->assertSame('create', ReviewService::publicRequestDecision(
            [self::ask(1, $now - 600, '2026-12-20 11:55:00')], $now)['action']);
        // The newest unclicked ask wins when several are in the window.
        $decision = ReviewService::publicRequestDecision(
            [self::ask(1, $now - 3000), self::ask(2, $now - 60), self::ask(3, $now - 30, 'x')], $now);
        $this->assertSame('reuse', $decision['action']);
        $this->assertSame(2, $decision['request']['id']);
    }

    public function testDailyCapReusesTheLatestInsteadOfLockingAnyoneOut(): void
    {
        $now = strtotime('2026-12-20 12:00:00');
        $rows = [];
        for ($i = 1; $i <= ReviewService::PUBLIC_DAILY_CAP; $i++) {
            // All clicked and older than the reuse hour, so only the cap can
            // stop a new token.
            $rows[] = self::ask($i, $now - 3600 * $i - 3600, 'clicked');
        }
        $decision = ReviewService::publicRequestDecision($rows, $now);
        $this->assertSame('reuse_capped', $decision['action']);
        $this->assertSame(1, $decision['request']['id'], 'latest token, page still works');

        // One short of the cap still mints; yesterday's rows don't count.
        $this->assertSame('create',
            ReviewService::publicRequestDecision(array_slice($rows, 0, -1), $now)['action']);
        $old = array_map(fn($r) => self::ask($r['id'], $now - 90000, 'clicked'), $rows);
        $this->assertSame('create', ReviewService::publicRequestDecision($old, $now)['action']);
        $this->assertGreaterThanOrEqual(3, ReviewService::PUBLIC_DAILY_CAP);
        $this->assertLessThanOrEqual(20, ReviewService::PUBLIC_DAILY_CAP);
    }

    // ---------- Which listing the page offers ----------

    public function testSeveralShopsMeanAPickerNotAGuess(): void
    {
        $biz = ['google_place_id' => null, 'google_review_url' => null];
        $locations = [self::loc(1, 'Atlanta', 'ChIJATL'), self::loc(2, 'Charlotte', 'ChIJCLT')];
        $state = ReviewService::publicPageState($biz, $locations);
        $this->assertSame('picker', $state['mode']);
        $this->assertNull($state['google_url'], 'no button until they say which shop');
        $this->assertCount(2, $state['picker_locations']);

        // A business-level listing doesn't remove the question: the shops
        // have their own listings and the review should land on one of them.
        $withBiz = ['google_place_id' => 'ChIJBIZ', 'google_review_url' => null];
        $this->assertSame('picker', ReviewService::publicPageState($withBiz, $locations)['mode']);

        // Even one listed shop among several asks, because auto-picking it
        // would send Charlotte customers to Atlanta.
        $mixed = [self::loc(1, 'Atlanta', 'ChIJATL'), self::loc(2, 'Charlotte')];
        $state = ReviewService::publicPageState($biz, $mixed);
        $this->assertSame('picker', $state['mode']);
        $this->assertCount(2, $state['picker_locations'], 'unlisted shop still offered, honestly');

        // No shop has its own, so the business listing needs no question.
        $none = [self::loc(1, 'Atlanta'), self::loc(2, 'Charlotte')];
        $state = ReviewService::publicPageState($withBiz, $none);
        $this->assertSame('business', $state['mode']);
        $this->assertStringContainsString('ChIJBIZ', $state['google_url']);
        $this->assertSame('none', ReviewService::publicPageState($biz, $none)['mode']);
    }

    public function testAChosenShopNeverBorrowsAnothersListing(): void
    {
        $locations = [self::loc(1, 'Atlanta', 'ChIJATL'), self::loc(2, 'Charlotte')];
        $biz = ['google_place_id' => null, 'google_review_url' => null];

        $atlanta = ReviewService::publicPageState($biz, $locations, 1);
        $this->assertSame('location', $atlanta['mode']);
        $this->assertStringContainsString('ChIJATL', $atlanta['google_url']);

        // The bug Phase 1 killed, in public-page form: Charlotte has no
        // listing, so there's no Google URL at all here — certainly not
        // Atlanta's. The picker and private feedback are the honest offer.
        $charlotte = ReviewService::publicPageState($biz, $locations, 2);
        $this->assertSame('picker', $charlotte['mode']);
        $this->assertNull($charlotte['google_url']);
        $this->assertTrue($charlotte['location_without_listing']);
        $this->assertSame(2, $charlotte['location']['id'], 'feedback still belongs to Charlotte');

        // With a business listing, that — and only that — is the fallback.
        $withBiz = ['google_place_id' => 'ChIJBIZ', 'google_review_url' => null];
        $fallback = ReviewService::publicPageState($withBiz, $locations, 2);
        $this->assertSame('business', $fallback['mode']);
        $this->assertStringContainsString('ChIJBIZ', $fallback['google_url']);
        $this->assertStringNotContainsString('ChIJATL', $fallback['google_url']);
        $this->assertTrue($fallback['location_without_listing'], 'the page must admit the fallback');
    }

    public function testSingleShopAndOddCasesResolveWithoutAQuestion(): void
    {
        $biz = ['google_place_id' => 'ChIJBIZ', 'google_review_url' => null];
        $state = ReviewService::publicPageState($biz, [self::loc(5, 'Only shop', 'ChIJONLY')]);
        $this->assertSame('location', $state['mode']);
        $this->assertSame(5, $state['location']['id'], 'the visit is attributed to the one shop there is');

        $state = ReviewService::publicPageState($biz, [self::loc(5, 'Only shop')]);
        $this->assertSame('business', $state['mode']);
        $this->assertSame(5, $state['location']['id']);

        $this->assertSame('business', ReviewService::publicPageState($biz, [])['mode']);
        $this->assertSame('none', ReviewService::publicPageState([], [])['mode']);
        $this->assertSame('not_found', ReviewService::publicPageState($biz, [self::loc(5, 'Only')], 99)['mode']);

        // A poster printed for a since-deactivated shop still resolves to
        // that shop, while the picker won't offer it to anyone else.
        $locations = [self::loc(1, 'Open', 'ChIJOPEN'), self::loc(2, 'Closed', 'ChIJCLOSED', 0)];
        $this->assertSame('location', ReviewService::publicPageState($biz, $locations, 2)['mode']);
        $general = ReviewService::publicPageState($biz, $locations);
        $this->assertSame('location', $general['mode'], 'one active shop needs no picker');
        $this->assertSame(1, $general['location']['id']);
    }

    // ---------- Join attribution ----------

    public function testAttributionNeedsTheSameShopAndARecentVisit(): void
    {
        $now = strtotime('2026-12-20 12:00:00');
        $visit = ['business_id' => 3, 'visited_at' => $now - 300, 'source' => 'qr'];
        $this->assertTrue(ReviewService::attributionEligible($visit, 3, $now));
        $this->assertFalse(ReviewService::attributionEligible($visit, 4, $now), 'another shop\'s scan');
        $this->assertFalse(ReviewService::attributionEligible(null, 3, $now));
        $this->assertFalse(ReviewService::attributionEligible([], 3, $now));
        $this->assertFalse(ReviewService::attributionEligible(
            ['business_id' => 3, 'visited_at' => $now - 90000], 3, $now), 'a scan from last week');
        $this->assertTrue(ReviewService::attributionEligible(
            ['business_id' => 3, 'visited_at' => $now - ReviewService::ATTRIBUTION_SECONDS], 3, $now));
        $this->assertFalse(ReviewService::attributionEligible(
            ['business_id' => 3, 'visited_at' => $now + 600], 3, $now), 'future visit = clock trouble');
    }

    public function testAnExistingRegularIsNotANewJoin(): void
    {
        $visited = strtotime('2026-12-20 12:00:00');
        $this->assertTrue(ReviewService::joinedAfterVisit($visited + 120, $visited));
        $this->assertTrue(ReviewService::joinedAfterVisit($visited, $visited));
        $this->assertTrue(ReviewService::joinedAfterVisit($visited - 60, $visited), 'clock slack');
        $this->assertFalse(ReviewService::joinedAfterVisit($visited - 86400 * 90, $visited));
        $this->assertFalse(ReviewService::joinedAfterVisit(null, $visited));
    }

    // ---------- Webhooks ----------

    public function testRequestedSkipsAnonymousScansButClickedCoversEveryone(): void
    {
        $this->assertTrue(ReviewService::shouldDispatchRequested(
            ['customer_id' => 9, 'trigger_type' => 'milestone']));
        $this->assertTrue(ReviewService::shouldDispatchRequested(
            ['customer_id' => null, 'trigger_type' => 'api']));
        $this->assertFalse(ReviewService::shouldDispatchRequested(
            ['customer_id' => null, 'trigger_type' => 'public_page']), 'counter scans would flood an endpoint');
        $this->assertFalse(ReviewService::shouldDispatchRequested(
            ['customer_id' => null, 'trigger_type' => 'manual']));

        $svc = self::file('app/Services/ReviewService.php');
        $this->assertStringContainsString("'review.requested'", $svc);
        $this->assertStringContainsString("'review.clicked'", $svc);
        // First click only, and atomically so: the UPDATE that claims the
        // click is the same one that decides whether to dispatch.
        $this->assertStringContainsString('AND clicked_at IS NULL', $svc);
        $this->assertStringContainsString('if ($firstClick && $fresh)', $svc);
    }

    public function testWebhookPayloadCarriesNoPersonAndNoComment(): void
    {
        $payload = ReviewService::webhookPayload([
            'id' => 41, 'business_id' => 3, 'customer_id' => 9, 'location_id' => 7,
            'trigger_type' => 'public_page', 'source' => 'qr', 'channel' => 'public_page',
            'created_at' => '2026-12-20 11:00:00', 'shown_at' => '2026-12-20 11:00:00',
            'clicked_at' => '2026-12-20 11:02:00',
            // Fields a careless payload builder might have passed through.
            'name' => 'A Customer', 'email' => 'a@example.com', 'phone' => '+15550001111',
            'comment' => 'private words', 'token' => str_repeat('a', 48), 'visitor_hash' => str_repeat('b', 64),
        ]);
        $this->assertSame(
            ['review_request_id', 'business_id', 'customer_id', 'location_id', 'trigger',
             'source', 'channel', 'created_at', 'shown_at', 'clicked_at'],
            array_keys($payload)
        );
        $json = json_encode($payload);
        foreach (['A Customer', 'a@example.com', '+15550001111', 'private words',
                  str_repeat('a', 48), str_repeat('b', 64)] as $secret) {
            $this->assertStringNotContainsString($secret, $json);
        }
        $anonymous = ReviewService::webhookPayload(['id' => 1, 'business_id' => 3, 'customer_id' => null,
            'location_id' => null, 'trigger_type' => 'public_page', 'channel' => 'public_page']);
        $this->assertNull($anonymous['customer_id']);
    }

    // ---------- The page itself: no gating, no incentive ----------

    public function testGoogleComesFirstAndNothingAsksARatingBeforeIt(): void
    {
        $view = self::file('app/Views/customer/review_public.php');
        foreach (['Leave a Google review', 'Send private feedback', 'Join the stamp card'] as $needed) {
            $this->assertStringContainsString($needed, $view, "public page is missing: $needed");
        }
        // Order on the page: Google, then private, then the card. A rating
        // question in front of the Google button is screening however it's
        // dressed up, so the stars live inside the private form below it.
        $this->assertLessThan(strpos($view, 'Send private feedback'), strpos($view, 'Leave a Google review'));
        $this->assertLessThan(strpos($view, 'review-star'), strpos($view, 'Leave a Google review'));
        $this->assertLessThan(strpos($view, 'Join the stamp card'), strpos($view, 'Send private feedback'));
        // No rating variable reaches this view at all, let alone a threshold.
        $this->assertDoesNotMatchRegularExpression('/\$rating/', $view);
        $this->assertStringContainsString('Everyone gets the same choice', $view);
        $this->assertStringContainsString('Rating optional', $view);

        // The controller's page handler never reads a rating either; only
        // the feedback submission does, and only to store and alert.
        $ctl = self::file('app/Controllers/ReviewController.php');
        $page = substr($ctl, strpos($ctl, 'function publicPage'), strpos($ctl, 'function feedback') - strpos($ctl, 'function publicPage'));
        $this->assertStringNotContainsString('rating', $page);
    }

    public function testNoIncentiveCopyAnywhereCustomersCanSeeIt(): void
    {
        foreach ([
            'app/Views/customer/review_public.php',
            'app/Views/dashboard/review_poster.php',
            'app/Views/customer/join_done.php',
        ] as $rel) {
            $body = self::file($rel);
            foreach ([
                'bonus stamp', 'free stamp', 'extra stamp', 'welcome stamp',
                '5 stars', 'five stars', '5-star', 'five-star',
                'discount for', '% off', 'reward for your review',
                'review us and get', 'leave a review and', 'earn stamps for',
            ] as $bribe) {
                $this->assertStringNotContainsString($bribe, strtolower($body), "$rel says: $bribe");
            }
        }
        // Joining is stated to be separate, in as many words, because the
        // card sitting under a review button could otherwise imply a trade.
        $view = self::file('app/Views/customer/review_public.php');
        $this->assertStringContainsString("Joining doesn't depend on reviewing", $view);
        $this->assertStringContainsString("reviewing doesn't earn stamps", $view);

        $pdf = self::file('app/Services/PdfService.php');
        $poster = substr($pdf, strpos($pdf, 'function reviewPosterPdf'));
        foreach (['5 stars', 'five stars', 'bonus', 'discount'] as $bribe) {
            $this->assertStringNotContainsString($bribe, strtolower($poster), "poster PDF says: $bribe");
        }
    }

    public function testAnonymousFeedbackIsReallyAnonymousAndRateLimited(): void
    {
        $ctl = self::file('app/Controllers/ReviewController.php');
        $this->assertStringContainsString("'customer_id' => null", $ctl);
        $this->assertStringContainsString('Csrf::guard()', $ctl);
        $this->assertStringContainsString("input('website')", $ctl, 'honeypot');
        $this->assertStringContainsString('FEEDBACK_PER_HOUR', $ctl);
        $this->assertStringContainsString('review_feedback_at', $ctl);
        // No IP address is stored in this flow; the visitor hash is the
        // only thing derived from one.
        $this->assertStringNotContainsString("'ip'", $ctl);
        $this->assertStringContainsString('ReviewService::visitorHash(client_ip(), user_agent())', $ctl);
        // A low private rating alerts the owner, exactly as Phase 0 does,
        // without changing what the visitor was offered.
        $this->assertStringContainsString('FeedbackService::alertOwner', $ctl);
    }

    // ---------- Wiring contracts (no DB here) ----------

    public function testServiceDbContractsForPhase2(): void
    {
        $svc = self::file('app/Services/ReviewService.php');
        // Still one insert for every ask, public or known.
        $this->assertSame(1, substr_count($svc, "DB::insert('review_requests'"));
        $this->assertStringContainsString("'trigger_type' => 'public_page'", $svc);
        $this->assertStringContainsString("'channel' => 'public_page'", $svc);
        $this->assertStringContainsString("'customer_id' => null", $svc);
        // Reuse is scoped to this visitor at this shop and location, and
        // NULL locations compare properly rather than never matching.
        $this->assertStringContainsString('business_id=? AND visitor_hash=?', $svc);
        $this->assertStringContainsString('location_id <=> ?', $svc);
        // Attribution leans on the unique key and verifies session ids.
        $this->assertStringContainsString('INSERT IGNORE INTO review_joins', $svc);
        $this->assertStringContainsString('joinedAfterVisit(', $svc);
        // Phase 1's guarantees didn't move while we were in here.
        $this->assertSame(['redemption', 'reward_unlocked', 'milestone', 'manual'], ReviewService::TRIGGERS);
        $this->assertDoesNotMatchRegularExpression('/\$rating|rating\s*(>=|<=)/', $svc);
        $this->assertStringNotContainsString('ORDER BY id LIMIT 1', $svc);

        // The email join is hooked; the SMS join lives in GrowthController,
        // which this phase doesn't own.
        $customer = self::file('app/Controllers/CustomerController.php');
        $this->assertStringContainsString('ReviewService::attributeJoin(', $customer);
    }

    public function testWalletAndJoinDoneCarryTheQuietLink(): void
    {
        $wallet = self::file('app/Views/customer/wallet.php');
        // Permanent per-card link, distinct from the dismissible prompt,
        // which is still there and still dismissible.
        $this->assertStringContainsString("card['review_url']", $wallet);
        $this->assertStringContainsString('Leave a Google review', $wallet);
        $this->assertStringContainsString('/wallet/review-dismiss', $wallet);

        $ctl = self::file('app/Controllers/CustomerController.php');
        $this->assertStringContainsString("'?src=wallet'", $ctl);
        $this->assertStringContainsString('ReviewService::hasListing(', $ctl);

        $done = self::file('app/Views/customer/join_done.php');
        $this->assertStringContainsString('/review/', $done);
        $this->assertStringContainsString("doesn't change your card either way", $done);
    }

    public function testMaterialsOfferEveryChannelAndLinkTheNfcPage(): void
    {
        $view = self::file('app/Views/dashboard/review_materials.php');
        foreach (['/dashboard/review-nfc', '/dashboard/review-poster', 'review-poster.pdf',
                  'data-copy', 'Receipt text', 'NFC tag'] as $needed) {
            $this->assertStringContainsString($needed, $view, "materials missing: $needed");
        }
        // Owners are told what a scan and a click do and don't mean.
        $this->assertStringContainsString('Google never tells us who finished a review', $view);
        $this->assertStringContainsString('never an IP address', $view);

        $ctl = self::file('app/Controllers/ReviewController.php');
        foreach (["'qr'", "'nfc'", "'receipt'", "'link'"] as $src) {
            $this->assertStringContainsString($src, $ctl);
        }
        // All plans: the owner pages require an owner and nothing else.
        $this->assertStringNotContainsString('guardFeature', $ctl);
        $this->assertStringNotContainsString('PlanService', $ctl);
    }

    public function testReviewPosterPdfIsARealPdfWithTheNeutralAsk(): void
    {
        $pdf = PdfService::reviewPosterPdf(
            ['id' => 3, 'name' => 'Scoop & Smile', 'slug' => 'scoop-smile', 'logo_path' => null],
            ['id' => 7, 'name' => 'Charlotte', 'address' => '1 Main St', 'city' => 'Charlotte'],
            'https://stampgrowth.com/review/scoop-smile/7?src=qr'
        );
        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('How did we do?', $pdf);
        $this->assertStringContainsString('tell the owner privately', $pdf);
        $this->assertStringContainsString('review/scoop-smile/7?src=qr', $pdf);
    }

    public function testNativePassesCarryTheReviewLinkReadyForSigning(): void
    {
        $business = ['id' => 3, 'name' => 'Scoop & Smile', 'slug' => 'scoop-smile',
                     'logo_path' => null, 'google_review_url' => 'https://g.page/r/scoop/review',
                     'google_place_id' => null];
        $card = ['id' => 11, 'stamps_count' => 2, 'stamps_required' => 8,
                 'reward_description' => 'Free scoop', 'program_name' => 'Scoops'];
        $customer = ['id' => 9, 'name' => 'A Customer'];
        $service = new WalletPassService();

        $apple = $service->applePass($card, $business, $customer);
        $back = array_column($apple['storeCard']['backFields'], 'value', 'key');
        $this->assertArrayHasKey('review', $back);
        $this->assertStringContainsString('/review/scoop-smile?src=wallet', $back['review']);
        // Demo-mode is still labelled demo-mode: ready isn't live.
        $this->assertTrue($apple['_demo_mode'] ?? false);

        $google = $service->googlePass($card, $business, $customer);
        $uris = $google['payload']['loyaltyObjects'][0]['linksModuleData']['uris'];
        $this->assertSame('Leave a Google review', $uris[0]['description']);
        $this->assertStringContainsString('/review/scoop-smile?src=wallet', $uris[0]['uri']);
        $this->assertTrue($google['_demo_mode'] ?? false);
    }
}
