<?php
namespace Tests;

use App\Controllers\ApiController;
use App\Controllers\ReviewAdminController;
use App\Services\ReviewSnapshotService;
use App\Services\WebhookService;
use PHPUnit\Framework\TestCase;

/**
 * Review Phase 4 (build 20261220b): the API ask, webhook allowlist, NFC
 * materials and Google listing snapshots.
 *
 * There's no database and no network in this harness, so the tests cover the
 * pure decisions those features rest on — which identifier a POS sent, what
 * a set of tenant-scoped matches means, why an ask is suppressed, whether an
 * idempotency key is usable, snapshot validation, Places response mapping
 * through a mock transport, the weekly guard — plus file-content guards on
 * the wiring that only a live pass can truly exercise (tenant scope in the
 * SQL, the cron job, the page never claiming we ship tags).
 */
class ReviewPhase4Test extends TestCase
{
    private const NOW = 1_767_000_000; // fixed clock for the guards

    private static function file(string $rel): string
    {
        $path = dirname(__DIR__) . '/' . $rel;
        self::assertFileExists($path, $rel);
        return (string)file_get_contents($path);
    }

    protected function tearDown(): void
    {
        putenv('GOOGLE_PLACES_API_KEY=');
        $_ENV['GOOGLE_PLACES_API_KEY'] = '';
    }

    private static function setPlacesKey(string $key): void
    {
        putenv('GOOGLE_PLACES_API_KEY=' . $key);
        $_ENV['GOOGLE_PLACES_API_KEY'] = $key;
    }

    // ---------- API: customer resolution ----------

    public function testExactlyOneCustomerIdentifier(): void
    {
        $this->assertSame(['ok' => true, 'field' => 'customer_id', 'value' => 42],
            ApiController::reviewCustomerQuery(['customer_id' => 42]));
        $this->assertSame(42, ApiController::reviewCustomerQuery(['customer_id' => '42'])['value']);
        $this->assertSame('alex@example.com',
            ApiController::reviewCustomerQuery(['email' => '  Alex@Example.COM '])['value']);
        // The phone a POS sends and the phone a customer typed at join time
        // have to meet in the middle.
        $this->assertSame('+15550001234',
            ApiController::reviewCustomerQuery(['phone' => '(555) 000-1234'])['value']);
        $this->assertSame('+15550001234',
            ApiController::reviewCustomerQuery(['phone' => '1-555-000-1234'])['value']);

        foreach ([
            [],                                                              // nobody named
            ['customer_id' => 1, 'email' => 'a@example.com'],               // two ideas about who
            ['email' => 'a@example.com', 'phone' => '5550001234'],
            ['customer_id' => 0],
            ['customer_id' => -3],
            ['customer_id' => '12abc'],
            ['customer_id' => true],
            ['email' => 'not-an-email'],
            ['phone' => '123'],
        ] as $data) {
            $this->assertFalse(ApiController::reviewCustomerQuery($data)['ok'], json_encode($data));
        }
        // Empty strings aren't identifiers a form happened to include.
        $this->assertTrue(ApiController::reviewCustomerQuery(
            ['customer_id' => 7, 'email' => '', 'phone' => null])['ok']);
    }

    public function testCustomerDecisionNeverGuesses(): void
    {
        $this->assertSame(['outcome' => 'not_found'], ApiController::reviewCustomerDecision([]));
        $this->assertSame(['outcome' => 'ok', 'customer_id' => 9],
            ApiController::reviewCustomerDecision([['id' => '9', 'phone' => 'x']]));
        // A family sharing one phone number: the caller gets their own ids
        // back and retries with customer_id, rather than us picking one.
        $this->assertSame(['outcome' => 'ambiguous', 'customer_ids' => [9, 11]],
            ApiController::reviewCustomerDecision([['id' => 9], ['id' => 11], ['id' => 9]]));
    }

    // ---------- API: suppression ----------

    public function testSuppressionReasonsAndOrder(): void
    {
        $now = self::NOW;
        $recent = $now - 10 * 86400;

        $this->assertNull(ApiController::reviewSuppression(true, true, null, 90, $now));
        $this->assertNull(ApiController::reviewSuppression(true, true, $now - 91 * 86400, 90, $now));
        $this->assertNull(ApiController::reviewSuppression(true, true, $recent, 0, $now),
            'a cooldown of 0 days is the owner turning it off');

        // Order mirrors createIfEligible(): the switch is the reason even
        // when the listing and the cooldown would also have stopped it.
        $this->assertSame('disabled', ApiController::reviewSuppression(false, false, $recent, 90, $now)['reason']);
        $this->assertSame('no_listing', ApiController::reviewSuppression(true, false, $recent, 90, $now)['reason']);

        $cooldown = ApiController::reviewSuppression(true, true, $recent, 90, $now);
        $this->assertSame('cooldown', $cooldown['reason']);
        $this->assertSame($recent + 90 * 86400, strtotime($cooldown['next_eligible_at']));
        $this->assertStringContainsString('90 days', $cooldown['message']);
        // Exactly at the boundary the customer is due again.
        $this->assertNull(ApiController::reviewSuppression(true, true, $now - 90 * 86400, 90, $now));
    }

    // ---------- API: idempotency ----------

    public function testIdempotencyKeyFromHeaderOrBody(): void
    {
        $this->assertSame(['ok' => true, 'key' => null], ApiController::reviewIdempotencyKey(null, null));
        $this->assertSame('order-8412', ApiController::reviewIdempotencyKey('order-8412', null)['key']);
        $this->assertSame('order-8412', ApiController::reviewIdempotencyKey(null, 'order-8412')['key']);
        $this->assertSame('order-8412', ApiController::reviewIdempotencyKey(' order-8412 ', 'order-8412')['key']);
        $this->assertSame('8412', ApiController::reviewIdempotencyKey(null, 8412)['key']);
        $this->assertSame(128, strlen(ApiController::reviewIdempotencyKey(str_repeat('a', 128), null)['key']));

        $this->assertFalse(ApiController::reviewIdempotencyKey('order-1', 'order-2')['ok'],
            'header and body disagreeing is a bug to surface, not a precedence rule');
        $this->assertFalse(ApiController::reviewIdempotencyKey(str_repeat('a', 129), null)['ok']);
        $this->assertFalse(ApiController::reviewIdempotencyKey('has spaces', null)['ok']);
        $this->assertFalse(ApiController::reviewIdempotencyKey("bad\nkey", null)['ok']);
        $this->assertFalse(ApiController::reviewIdempotencyKey(null, ['nested'])['ok']);
    }

    public function testReviewStatsDaysAndPresentation(): void
    {
        $this->assertSame(30, ApiController::reviewStatsDays(null));
        $this->assertSame(30, ApiController::reviewStatsDays(''));
        $this->assertSame(7, ApiController::reviewStatsDays('7'));
        $this->assertSame(365, ApiController::reviewStatsDays('4000'));
        $this->assertSame(1, ApiController::reviewStatsDays('0'));
        $this->assertNull(ApiController::reviewStatsDays('last-month'));
        $this->assertNull(ApiController::reviewStatsDays('30.5'));

        $presented = ApiController::presentReviewRequest([
            'id' => '5', 'customer_id' => '9', 'location_id' => null, 'trigger_type' => 'api',
            'source' => 'api', 'channel' => 'api', 'token' => str_repeat('a', 48),
            'idempotency_key' => 'order-1', 'created_at' => '2026-12-20 10:00:00',
            'email' => 'leak@example.com', 'visitor_hash' => 'secret-ish',
        ]);
        $this->assertStringEndsWith('/r/' . str_repeat('a', 48), $presented['review_url']);
        $this->assertSame('api', $presented['trigger']);
        $this->assertNull($presented['location_id']);
        // Fields are picked by name; extra row keys can't ride along.
        $this->assertArrayNotHasKey('email', $presented);
        $this->assertArrayNotHasKey('visitor_hash', $presented);
        $this->assertArrayNotHasKey('token', $presented);
    }

    // ---------- Webhook allowlist ----------

    public function testWebhookEventsAreOneSharedAllowlist(): void
    {
        $this->assertSame(
            ['stamp.created', 'reward.redeemed', 'review.requested', 'review.clicked', 'feedback.submitted'],
            array_keys(WebhookService::EVENTS));

        $this->assertSame(['review.clicked', 'feedback.submitted'],
            WebhookService::normalizeEvents(['feedback.submitted', 'review.clicked']),
            'answers in EVENTS order whatever order they arrived in');
        $this->assertSame(['stamp.created', 'review.requested'],
            WebhookService::normalizeEvents('review.requested, stamp.created'));
        // The old API code let a raw string straight into the column.
        $this->assertSame(WebhookService::DEFAULT_EVENTS, WebhookService::normalizeEvents('*'));
        $this->assertSame(['stamp.created'], WebhookService::normalizeEvents(['*', 'stamp.created', 'admin.deleted']));
        $this->assertSame(WebhookService::DEFAULT_EVENTS, WebhookService::normalizeEvents(null));
        $this->assertSame(WebhookService::DEFAULT_EVENTS, WebhookService::normalizeEvents([]));
        $this->assertSame(['review.clicked'], WebhookService::normalizeEvents(['review.clicked', 'review.clicked', 42, null]));

        // Every surface reads the same list.
        $this->assertStringContainsString('WebhookService::normalizeEvents', self::file('app/Controllers/ApiController.php'));
        $this->assertStringContainsString('WebhookService::normalizeEvents', self::file('app/Controllers/DashboardController.php'));
        $this->assertStringContainsString('WebhookService::EVENTS', self::file('app/Views/dashboard/api_keys.php'));
        $docs = self::file('app/Views/marketing/api_docs.php');
        foreach (array_keys(WebhookService::EVENTS) as $event) {
            $this->assertStringContainsString($event, $docs);
        }
        // The docs promise the conservative payload the dispatchers send.
        $this->assertStringContainsString('never the words someone left the owner privately', $docs);
        $this->assertStringContainsString('A click is not a review', $docs);
    }

    // ---------- Snapshots: manual validation ----------

    public function testManualSnapshotValidation(): void
    {
        $now = strtotime('2026-12-20 15:04:05');

        $ok = ReviewSnapshotService::validateManual('4.7', '128', null, $now);
        $this->assertSame(['ok' => true, 'rating' => 4.7, 'review_count' => 128,
                           'captured_at' => '2026-12-20 15:04:05'], $ok);
        $this->assertSame(1234, ReviewSnapshotService::validateManual('5', '1,234', null, $now)['review_count']);
        $this->assertSame(4.7, ReviewSnapshotService::validateManual('4.73', '128', null, $now)['rating'],
            'Google shows one decimal and the column holds one');
        // A brand-new listing has a count and no rating, and that's a real baseline.
        $new = ReviewSnapshotService::validateManual('', '0', null, $now);
        $this->assertTrue($new['ok']);
        $this->assertNull($new['rating']);
        // Backfill keeps the day and drops the invented time.
        $this->assertSame('2026-11-01 12:00:00',
            ReviewSnapshotService::validateManual('4.5', '87', '2026-11-01', $now)['captured_at']);
        $this->assertSame('2026-12-20 15:04:05',
            ReviewSnapshotService::validateManual('4.5', '87', '2026-12-20', $now)['captured_at']);

        foreach ([
            ['5.0', '0', null],          // no reviews, so no rating exists to record
            ['', '128', null],           // reviews without the rating Google shows
            ['5.5', '128', null],
            ['0.9', '128', null],
            ['5.04', '128', null],       // rounds to 5.0, still isn't a Google rating
            ['four', '128', null],
            ['4.7', '12.5', null],
            ['4.7', '-3', null],
            ['4.7', '', null],
            ['4.7', '5550001234', null], // a phone number pasted into the count
            ['4.7', '128', '2026-12-21'],// tomorrow's numbers don't exist yet
            ['4.7', '128', '2026-02-30'],
            ['4.7', '128', '12/20/2026'],
            ['4.7', '128', '2001-01-01'],
        ] as [$rating, $count, $date]) {
            $result = ReviewSnapshotService::validateManual($rating, $count, $date, $now);
            $this->assertFalse($result['ok'], json_encode([$rating, $count, $date]));
            $this->assertNotEmpty($result['error']);
        }
    }

    // ---------- Snapshots: Places mapping (mock, never live) ----------

    public function testPlacesResponseMapping(): void
    {
        // Places API (New) success is flat; no reviews omits both fields.
        $this->assertSame(['ok' => true, 'rating' => 4.7, 'review_count' => 128],
            ReviewSnapshotService::mapPlacesResponse(['rating' => 4.7, 'userRatingCount' => 128]));
        $this->assertSame(['ok' => true, 'rating' => null, 'review_count' => 0],
            ReviewSnapshotService::mapPlacesResponse([]));
        $this->assertSame(['ok' => true, 'rating' => null, 'review_count' => 0],
            ReviewSnapshotService::mapPlacesResponse(['rating' => 5.0, 'userRatingCount' => 0]));

        $err = fn($code, $status) => ['error' => ['code' => $code, 'message' => 'details', 'status' => $status]];
        foreach ([
            [$err(404, 'NOT_FOUND'), 404, 'NOT_FOUND'],
            [$err(403, 'PERMISSION_DENIED'), 403, 'PERMISSION_DENIED'],
            [$err(401, 'UNAUTHENTICATED'), 401, 'UNAUTHENTICATED'],
            [$err(429, 'RESOURCE_EXHAUSTED'), 429, 'RESOURCE_EXHAUSTED'],
            [$err(400, 'INVALID_ARGUMENT'), 400, 'INVALID_ARGUMENT'],
            [[], 500, 'HTTP_500'],
            [['rating' => 9.9, 'userRatingCount' => 5], 200, 'BAD_RESPONSE'],
            [['userRatingCount' => -1], 200, 'BAD_RESPONSE'],
            [['userRatingCount' => 1.5], 200, 'BAD_RESPONSE'],
            // Legacy shape on a 200 is refused, not guessed at.
            [['status' => 'OK', 'result' => ['rating' => 4.7]], 200, 'BAD_RESPONSE'],
        ] as [$json, $http, $status]) {
            $result = ReviewSnapshotService::mapPlacesResponse($json, $http);
            $this->assertFalse($result['ok'], json_encode($json));
            $this->assertSame($status, $result['status']);
            $this->assertNotEmpty($result['error']);
        }

        // Google's own error message can echo the request, so it never passes through.
        $denied = ReviewSnapshotService::mapPlacesResponse(
            ['error' => ['code' => 403, 'status' => 'PERMISSION_DENIED',
                         'message' => 'API key invalid: SECRET-KEY-VALUE']], 403);
        $this->assertStringNotContainsString('SECRET-KEY-VALUE', json_encode($denied));
    }

    public function testPlacesFetchUsesOfficialEndpointAndNeverLeaksTheKey(): void
    {
        // No key: no call at all, and a plain explanation.
        $called = false;
        $result = ReviewSnapshotService::fetchPlaces('ChIJabc123',
            function () use (&$called) { $called = true; return [200, '{}']; });
        $this->assertFalse($called);
        $this->assertSame('NOT_CONFIGURED', $result['status']);
        $this->assertFalse(ReviewSnapshotService::placesConfigured());

        self::setPlacesKey('test-places-key-123');
        $this->assertTrue(ReviewSnapshotService::placesConfigured());

        $url = null; $headers = null;
        $result = ReviewSnapshotService::fetchPlaces('ChIJabc123',
            function ($u, $h = []) use (&$url, &$headers) {
                $url = $u; $headers = $h;
                return [200, json_encode(['rating' => 4.8, 'userRatingCount' => 201])];
            });
        $this->assertSame(['ok' => true, 'rating' => 4.8, 'review_count' => 201], $result);
        $this->assertSame('https://places.googleapis.com/v1/places/ChIJabc123', $url);
        $this->assertStringNotContainsString('test-places-key-123', $url,
            'the New API key goes in a header, never the URL');
        $this->assertSame('test-places-key-123', $headers['X-Goog-Api-Key'] ?? null);
        $this->assertSame('rating,userRatingCount', $headers['X-Goog-FieldMask'] ?? null);
        $this->assertStringNotContainsString('test-places-key-123', json_encode($result));

        // A transport exception often quotes the whole URL. It goes nowhere.
        $result = ReviewSnapshotService::fetchPlaces('ChIJabc123', function ($u) {
            throw new \RuntimeException('curl failed for ' . $u);
        });
        $this->assertSame('NETWORK_ERROR', $result['status']);
        $this->assertStringNotContainsString('test-places-key-123', json_encode($result));

        // A pasted link where a Place ID belongs never reaches Google.
        $called = false;
        $result = ReviewSnapshotService::fetchPlaces('https://g.page/r/abc/review',
            function () use (&$called) { $called = true; return [200, '{}']; });
        $this->assertFalse($called);
        $this->assertFalse($result['ok']);
    }

    // ---------- Snapshots: guards and trend ----------

    public function testWeeklyGuardAndFriends(): void
    {
        $now = self::NOW;
        $week = 7 * 86400;
        $this->assertTrue(ReviewSnapshotService::isDueForRefresh(null, $now), 'never fetched is due');
        $this->assertFalse(ReviewSnapshotService::isDueForRefresh($now - $week + 1, $now));
        $this->assertTrue(ReviewSnapshotService::isDueForRefresh($now - $week, $now),
            'exactly a week later is the weekly fetch, not a second one');
        $this->assertFalse(ReviewSnapshotService::isDueForRefresh($now + 3600, $now),
            'a fetch in the future means a clock problem; spending calls is the worse failure');

        $this->assertTrue(ReviewSnapshotService::fetchNowAllowed(null, $now));
        $this->assertFalse(ReviewSnapshotService::fetchNowAllowed($now - 3599, $now));
        $this->assertTrue(ReviewSnapshotService::fetchNowAllowed($now - 3600, $now));

        $this->assertFalse(ReviewSnapshotService::inFailureBackoff(null, $now));
        $this->assertTrue(ReviewSnapshotService::inFailureBackoff($now - 3600, $now),
            'cron runs every five minutes; a refused listing rests for a day');
        $this->assertFalse(ReviewSnapshotService::inFailureBackoff($now - 86400, $now));
    }

    public function testHistoryGroupsAndDeltas(): void
    {
        $rows = [
            ['id' => 3, 'location_id' => null, 'rating' => '4.8', 'review_count' => 140,
             'source' => 'places_api', 'captured_at' => '2026-12-20 09:00:00'],
            ['id' => 1, 'location_id' => null, 'rating' => '4.6', 'review_count' => 120,
             'source' => 'manual', 'captured_at' => '2026-11-01 12:00:00'],
            ['id' => 2, 'location_id' => null, 'rating' => '4.7', 'review_count' => 128,
             'source' => 'manual', 'captured_at' => '2026-12-01 12:00:00'],
            ['id' => 4, 'location_id' => 3, 'location_name' => 'Uptown', 'rating' => null,
             'review_count' => 0, 'source' => 'manual', 'captured_at' => '2026-12-01 12:00:00'],
            ['id' => 5, 'location_id' => 3, 'location_name' => 'Uptown', 'rating' => '5.0',
             'review_count' => 4, 'source' => 'places_api', 'captured_at' => '2026-12-20 09:00:00'],
        ];
        $history = ReviewSnapshotService::groupHistory($rows);
        $this->assertSame([0, 3], array_keys($history));
        $this->assertSame([3, 2, 1], array_column($history[0], 'id'), 'newest first whatever order they arrived in');
        $this->assertSame(12, $history[0][0]['delta_count']);
        $this->assertSame(0.1, $history[0][0]['delta_rating']);
        $this->assertNull($history[0][2]['delta_count'], 'the baseline compares with nothing');
        // Going from no rating to a rating isn't a rating change.
        $this->assertSame(4, $history[3][0]['delta_count']);
        $this->assertNull($history[3][0]['delta_rating']);

        // Trimming keeps the delta of the oldest row still shown.
        $trimmed = ReviewSnapshotService::groupHistory($rows, 2);
        $this->assertCount(2, $trimmed[0]);
        $this->assertSame(8, $trimmed[0][1]['delta_count']);

        $latest = ReviewSnapshotService::latestByListing($history);
        $this->assertSame([null, 3], array_column($latest, 'location_id'));
        $this->assertSame('Uptown', $latest[1]['location_name']);
        $this->assertSame(12, $latest[0]['change_since_previous']['reviews']);
    }

    // ---------- NFC materials ----------

    public function testListingTargetsUseExactPublicUrls(): void
    {
        $business = ['id' => 1, 'slug' => 'scoop-smile', 'google_place_id' => 'ChIJmain',
                     'google_review_url' => null];
        $locations = [
            ['id' => 3, 'name' => 'Uptown', 'google_place_id' => 'ChIJuptown', 'google_review_url' => null],
            ['id' => 4, 'name' => 'Airport', 'google_place_id' => null, 'google_review_url' => null],
        ];
        [$main, $uptown, $airport] = ReviewAdminController::listingTargets($business, $locations);

        $this->assertStringEndsWith('/review/scoop-smile?src=nfc', $main['nfc_url']);
        $this->assertStringEndsWith('/review/scoop-smile/3?src=nfc', $uptown['nfc_url']);
        $this->assertStringEndsWith('/review/scoop-smile/4?src=nfc', $airport['nfc_url']);
        $this->assertSame('ChIJmain', $main['place_id']);
        $this->assertSame('ChIJuptown', $uptown['place_id']);
        // The tag still works through the main listing, but the branch never
        // inherits the main Place ID — its trend would be someone else's numbers.
        $this->assertTrue($airport['has_listing']);
        $this->assertNull($airport['place_id']);
        $this->assertStringContainsString('main listing', $airport['listing_note']);

        $bare = ReviewAdminController::listingTargets(
            ['id' => 1, 'slug' => 'new-shop', 'google_place_id' => null, 'google_review_url' => null],
            [['id' => 9, 'name' => 'Only shop', 'google_place_id' => 'https://g.page/r/abc', 'google_review_url' => null]]);
        $this->assertFalse($bare[0]['has_listing']);
        $this->assertFalse($bare[1]['has_listing']);
        $this->assertNull($bare[1]['place_id'], 'a pasted link is not a Place ID');
    }

    // ---------- Wiring guards (the parts only a live pass can run) ----------

    public function testApiAskStaysTenantScopedAndSharesTheCooldown(): void
    {
        $api = self::file('app/Controllers/ApiController.php');
        // Premium comes from the shared authenticator; the write needs staff.
        $this->assertStringContainsString("function createReviewRequest(): void\n    {\n        \$this->authenticate(['staff']);", $api);
        $this->assertStringContainsString("authenticate(['marketing', 'staff', 'analytics'])", $api);
        // Every identifier lookup goes through the membership table.
        $this->assertStringContainsString(
            'FROM business_customers bc JOIN customers c ON c.id=bc.customer_id', $api);
        $this->assertStringContainsString('WHERE bc.business_id=?', $api);
        // One eligibility path, trigger 'api', then source and key stamped on.
        $this->assertStringContainsString("'api', null, 'api', null, true", $api);
        $this->assertStringContainsString('UPDATE review_requests SET source=?, idempotency_key=?', $api);
        $this->assertStringContainsString('WHERE business_id=? AND idempotency_key=?', $api);
        // The unique index settles a race; the loser removes its duplicate.
        $this->assertStringContainsString("'23000'", $api);
        $this->assertStringContainsString('DELETE FROM review_requests WHERE id=? AND business_id=?', $api);
        // Stats reuse the MCP payload so two surfaces can't disagree.
        $this->assertStringContainsString('ReviewAnalyticsService::mcpStats', $api);
    }

    public function testCronSnapshotPageAndEnvWiring(): void
    {
        $cron = self::file('cron/cron.php');
        $this->assertStringContainsString("run('review_snapshots'", $cron);
        $this->assertStringContainsString('ReviewSnapshotService::refreshDue()', $cron);

        $service = self::file('app/Services/ReviewSnapshotService.php');
        $this->assertStringContainsString("source='places_api'", $service,
            'manual rows must not reset the weekly guard');
        $this->assertStringNotContainsString("['message']", $service);
        $this->assertStringNotContainsString('error_log($url', $service);

        $view = self::file('app/Views/dashboard/review_nfc.php');
        $this->assertStringContainsString("You don't need our hardware", $view);
        $this->assertStringContainsString('NTAG215 or NTAG216', $view);
        $this->assertStringContainsString('snapshots are manual only', $view);
        $this->assertStringContainsString("Google doesn't report", $view);
        // No plan gate on materials or basic snapshots.
        $controller = self::file('app/Controllers/ReviewAdminController.php');
        $this->assertStringNotContainsString('guardFeature', $controller);
        $this->assertStringContainsString('Csrf::guard()', $controller);

        $env = self::file('.env.example');
        $this->assertStringContainsString('GOOGLE_PLACES_API_KEY=', $env);
        $this->assertStringContainsString('manual-only', $env);
    }
}
