<?php
namespace Tests;

use App\Core\DB;
use App\Services\CryptoService;
use App\Services\GoogleBusinessService;
use App\Services\PlanService;
use App\Services\ReviewAlertService;
use PHPUnit\Framework\TestCase;

/**
 * Business Profile monitoring (build 20261220d): consent, sync, and the
 * 30-day clock.
 *
 * Four things here are worth pinning harder than the rest, because each one
 * fails quietly in production. Tokens have to be ciphertext that a placeholder
 * APP_KEY can't produce. The first sync has to stay silent, or connecting a
 * shop with 128 reviews buries the owner in 128 alerts about reviews they've
 * already read. Review words have to age out at 30 days while the stars and
 * the "answered" flag survive, since losing that flag would tell owners every
 * old review still needs a reply. And an alert must never carry what a
 * customer wrote, because alerts become emails and lock-screen notifications.
 *
 * Google is a stubbed transport throughout — no test here talks to Google, and
 * none of them can, since the credentials are made up. The database tests run
 * only when STAMPGROWTH_TEST_DB=1 and the database name contains "test", which
 * is a deliberate double lock: these tests insert businesses, and a harness
 * pointed at a real database by accident should skip rather than litter it.
 * During the build they were run against a throwaway MariaDB loaded with
 * schema.sql plus migrations 013 and 014 (twice, to prove idempotency).
 */
class GbpMonitoringTest extends TestCase
{
    private const STRONG_KEY = 'test-only-long-random-key-9f27c1a4b6d84e0f3a5c7b9d1e2f4a6b';
    private array $savedEnv = [];

    private const ENV_KEYS = [
        'APP_KEY', 'APP_URL', 'GOOGLE_GBP_ENABLED', 'GOOGLE_GBP_CLIENT_ID',
        'GOOGLE_GBP_CLIENT_SECRET', 'GOOGLE_CLIENT_ID', 'GOOGLE_CLIENT_SECRET',
        'GOOGLE_PUBSUB_TOPIC', 'GOOGLE_PUBSUB_TOKEN',
    ];

    protected function setUp(): void
    {
        foreach (self::ENV_KEYS as $key) $this->savedEnv[$key] = getenv($key);
        $this->setEnv('APP_KEY', self::STRONG_KEY);
        $this->setEnv('APP_URL', 'https://stampgrowth.example');
        $this->setEnv('GOOGLE_GBP_ENABLED', 'true');
        $this->setEnv('GOOGLE_GBP_CLIENT_ID', 'client-id.apps.googleusercontent.com');
        $this->setEnv('GOOGLE_GBP_CLIENT_SECRET', 'client-secret-for-tests');
        $this->clearEnv('GOOGLE_PUBSUB_TOPIC');
        $this->clearEnv('GOOGLE_PUBSUB_TOKEN');
    }

    protected function tearDown(): void
    {
        foreach ($this->savedEnv as $key => $value) {
            $value === false ? $this->clearEnv($key) : $this->setEnv($key, (string)$value);
        }
    }

    private function setEnv(string $key, string $value): void
    {
        putenv($key . '=' . $value);
        $_ENV[$key] = $value;
    }

    private function clearEnv(string $key): void
    {
        putenv($key);
        unset($_ENV[$key]);
    }

    // ---------- Configuration and OAuth, without a database ----------

    public function testConfiguredNeedsTheFlagAndBothCredentials(): void
    {
        $this->assertTrue(GoogleBusinessService::isConfigured());
        // Credentials without the flag is the normal state while Google's
        // approval is pending, and it must not offer a connection.
        $this->setEnv('GOOGLE_GBP_ENABLED', 'false');
        $this->assertFalse(GoogleBusinessService::isConfigured());
        $this->setEnv('GOOGLE_GBP_ENABLED', '1');
        $this->clearEnv('GOOGLE_GBP_CLIENT_SECRET');
        $this->assertFalse(GoogleBusinessService::isConfigured());
        $config = GoogleBusinessService::configuration();
        $this->assertTrue($config['enabled']);
        $this->assertFalse($config['client_secret_set']);
        // Booleans only; a setup screen shouldn't be able to print a secret.
        $this->assertStringNotContainsString('client-secret', json_encode($config));
    }

    public function testRedirectUriAndAuthUrlCarryExactlyWhatGoogleChecks(): void
    {
        $this->assertSame('https://stampgrowth.example/oauth/google/callback',
            GoogleBusinessService::redirectUri());
        $pair = GoogleBusinessService::pkcePair();
        $this->assertSame($pair['challenge'], GoogleBusinessService::codeChallenge($pair['verifier']));
        $this->assertStringNotContainsString('=', $pair['verifier']);

        $url = GoogleBusinessService::authUrl('state-abc-123', $pair['challenge']);
        parse_str((string)parse_url($url, PHP_URL_QUERY), $query);
        $this->assertStringContainsString('https://accounts.google.com/o/oauth2/v2/auth?', $url);
        $this->assertSame('client-id.apps.googleusercontent.com', $query['client_id']);
        $this->assertSame('https://stampgrowth.example/oauth/google/callback', $query['redirect_uri']);
        $this->assertSame('code', $query['response_type']);
        $this->assertSame('state-abc-123', $query['state']);
        $this->assertSame($pair['challenge'], $query['code_challenge']);
        $this->assertSame('S256', $query['code_challenge_method']);
        $this->assertSame('offline', $query['access_type']);
        // Without prompt=consent a reconnect gets no refresh token and dies in an hour.
        $this->assertSame('consent', $query['prompt']);
        $this->assertStringContainsString('https://www.googleapis.com/auth/business.manage', $query['scope']);
        $this->assertStringContainsString('openid', $query['scope']);
        $this->assertStringContainsString('email', $query['scope']);
        // The verifier and the secret never travel in a URL.
        $this->assertStringNotContainsString($pair['verifier'], $url);
        $this->assertStringNotContainsString('client-secret', $url);
    }

    public function testExchangeCodeReturnsTokensAndTheAccountEmail(): void
    {
        $idToken = $this->jwt(['email' => 'owner@example.com', 'sub' => '123']);
        $seen = null;
        $transport = function ($method, $url, $headers, $body) use (&$seen, $idToken) {
            $seen = [$method, $url, $headers, $body];
            return [200, json_encode([
                'access_token' => 'access-1', 'refresh_token' => 'refresh-1',
                'expires_in' => 3599, 'scope' => GoogleBusinessService::SCOPE,
                'token_type' => 'Bearer', 'id_token' => $idToken,
            ])];
        };
        $result = GoogleBusinessService::exchangeCode('the-code', 'the-verifier', $transport);
        $this->assertTrue($result['ok']);
        $this->assertSame('refresh-1', $result['refresh_token']);
        $this->assertSame('owner@example.com', $result['google_email']);
        $this->assertSame('POST', $seen[0]);
        $this->assertSame('https://oauth2.googleapis.com/token', $seen[1]);
        parse_str($seen[3], $form);
        $this->assertSame('authorization_code', $form['grant_type']);
        $this->assertSame('the-verifier', $form['code_verifier']);
        $this->assertSame('https://stampgrowth.example/oauth/google/callback', $form['redirect_uri']);
    }

    public function testExchangeRefusalKeepsGooglesMessageOutOfIt(): void
    {
        $transport = fn() => [400, json_encode([
            'error' => 'invalid_grant',
            'error_description' => 'Bad Request: code=secret-code-value client_secret=leaked',
        ])];
        $result = GoogleBusinessService::exchangeCode('x', 'y', $transport);
        $this->assertFalse($result['ok']);
        $this->assertSame('invalid_grant', $result['status']);
        $this->assertStringNotContainsString('leaked', json_encode($result));
        $this->assertStringNotContainsString('secret-code', json_encode($result));

        $this->setEnv('GOOGLE_GBP_ENABLED', 'false');
        $off = GoogleBusinessService::exchangeCode('x', 'y', fn() => [200, '{}']);
        $this->assertSame('NOT_CONFIGURED', $off['status']);
    }

    private function jwt(array $claims): string
    {
        $part = fn(array $data) => rtrim(strtr(base64_encode(json_encode($data)), '+/', '-_'), '=');
        return $part(['alg' => 'RS256']) . '.' . $part($claims) . '.signature';
    }

    // ---------- CryptoService ----------

    public function testCryptoRoundTripAndTampering(): void
    {
        $stored = CryptoService::encrypt('ya29.a-real-looking-refresh-token');
        $this->assertNotNull($stored);
        $this->assertStringContainsString('v1.', $stored);
        $this->assertStringNotContainsString('refresh-token', $stored);
        $this->assertSame('ya29.a-real-looking-refresh-token', CryptoService::decrypt($stored));
        // A fresh IV every time, so identical tokens don't look identical.
        $this->assertNotSame($stored, CryptoService::encrypt('ya29.a-real-looking-refresh-token'));
        // One flipped character anywhere and GCM refuses the whole thing.
        $tampered = substr($stored, 0, -2) . (substr($stored, -2, 1) === 'A' ? 'B' : 'A') . substr($stored, -1);
        $this->assertNull(CryptoService::decrypt($tampered));
        $this->assertNull(CryptoService::decrypt('not-ciphertext'));
        $this->assertNull(CryptoService::decrypt(null));
        $this->assertNull(CryptoService::decrypt('v2.' . substr($stored, 3)));
        // A different APP_KEY can't open it, which is why rotating one means reconnects.
        $this->setEnv('APP_KEY', 'a-completely-different-long-random-key-0123456789abcdef');
        $this->assertNull(CryptoService::decrypt($stored));
    }

    public function testCryptoRefusesKeysThatArePublicKnowledge(): void
    {
        foreach (['', 'short', 'change-me-to-a-long-random-string', 'change-me-please-123456',
                  'test-signing-key', 'aaaaaaaaaaaaaaaaaaaaaaaa', 'CHANGE-ME-TO-A-LONG-RANDOM-STRING'] as $key) {
            $key === '' ? $this->clearEnv('APP_KEY') : $this->setEnv('APP_KEY', $key);
            $this->assertFalse(CryptoService::keyConfigured(), $key);
            $this->assertNull(CryptoService::encrypt('token'), $key);
        }
        $this->setEnv('APP_KEY', self::STRONG_KEY);
        $this->assertTrue(CryptoService::keyConfigured());
    }

    // ---------- Mapping and Pub/Sub parsing ----------

    public function testMapReviewHandlesGooglesShapes(): void
    {
        $mapped = GoogleBusinessService::mapReview($this->googleReview('r1', 'FIVE', 'Lovely staff'));
        $this->assertSame(5, $mapped['stars']);
        $this->assertSame('r1', $mapped['external_review_id']);
        $this->assertSame('Sam Reviewer', $mapped['reviewer_name']);
        $this->assertNull($mapped['reply_state']);

        // No reviewId: the resource name still carries one.
        $raw = $this->googleReview('r2', 'ONE', null);
        unset($raw['reviewId']);
        $this->assertSame('r2', GoogleBusinessService::mapReview($raw)['external_review_id']);

        // Anonymous reviewers and unspecified stars stay null rather than
        // becoming a name or a number we made up.
        $raw = $this->googleReview('r3', 'STAR_RATING_UNSPECIFIED', 'Hmm');
        $raw['reviewer'] = ['displayName' => 'A Google user', 'isAnonymous' => true];
        $mapped = GoogleBusinessService::mapReview($raw);
        $this->assertNull($mapped['stars']);
        $this->assertNull($mapped['reviewer_name']);

        $raw = $this->googleReview('r4', 'THREE', 'Slow');
        $raw['reviewReply'] = ['comment' => 'Sorry about the wait.', 'updateTime' => '2026-12-20T12:00:00Z'];
        $mapped = GoogleBusinessService::mapReview($raw);
        $this->assertSame('replied', $mapped['reply_state']);
        $this->assertSame('Sorry about the wait.', $mapped['reply_comment']);

        $this->assertNull(GoogleBusinessService::mapReview(['starRating' => 'FIVE']));
    }

    public function testPubSubParsingAcceptsEverySpellingGoogleHasUsed(): void
    {
        $name = 'accounts/111/locations/222/reviews/r9';
        // What live messages have been observed carrying.
        $envelope = ['message' => ['data' => base64_encode(json_encode([
            'type' => 'NEW_REVIEW', 'location' => 'accounts/111/locations/222', 'review' => $name,
        ])), 'messageId' => '1'], 'subscription' => 'projects/p/subscriptions/s'];
        $parsed = GoogleBusinessService::parsePubSub($envelope);
        $this->assertSame('NEW_REVIEW', $parsed['type']);
        $this->assertSame('accounts/111', $parsed['google_account_name']);
        $this->assertSame('locations/222', $parsed['google_location_name']);

        // What the v1 and v4 prose imply, plus a nested review object.
        foreach ([
            ['notificationType' => 'UPDATED_REVIEW', 'reviewName' => $name, 'locationName' => 'accounts/111/locations/222'],
            ['notification_type' => 'UPDATED_REVIEW', 'review_name' => $name],
            ['type' => 'UPDATED_REVIEW', 'review' => ['reviewName' => $name]],
        ] as $body) {
            $parsed = GoogleBusinessService::parsePubSub($body);
            $this->assertSame('UPDATED_REVIEW', $parsed['type']);
            $this->assertSame('locations/222', $parsed['google_location_name']);
        }
        $this->assertNull(GoogleBusinessService::parsePubSub(['message' => ['data' => '!!!']])['type']);
    }

    public function testPubSubTokenFailsClosed(): void
    {
        // No token configured means the webhook accepts nothing, not everything.
        $this->assertFalse(GoogleBusinessService::verifyPubSub('anything'));
        $this->assertFalse(GoogleBusinessService::verifyPubSub(null));
        $this->setEnv('GOOGLE_PUBSUB_TOKEN', 'a-long-random-shared-token');
        $this->assertTrue(GoogleBusinessService::verifyPubSub('a-long-random-shared-token'));
        $this->assertFalse(GoogleBusinessService::verifyPubSub('a-long-random-shared-tokem'));
        $this->assertFalse(GoogleBusinessService::verifyPubSub(''));
        $this->assertFalse(GoogleBusinessService::verifyPubSub(null));
    }

    public function testStatusWordNeverCarriesAMessage(): void
    {
        $this->assertSame('PERMISSION_DENIED', GoogleBusinessService::statusWord(
            ['error' => ['status' => 'PERMISSION_DENIED', 'message' => 'token ya29.secret denied']], 403));
        $this->assertSame('invalid_grant',
            GoogleBusinessService::statusWord(['error' => 'invalid_grant'], 400));
        // A sentence where a word should be doesn't get stored.
        $this->assertSame('HTTP_500', GoogleBusinessService::statusWord(
            ['error' => ['status' => 'Something went wrong with token abc']], 500));
    }

    public function testNewReviewAlertTextSaysStarsAndNothingTheCustomerWrote(): void
    {
        $text = ReviewAlertService::alertText([
            'alert_type' => 'new_review', 'stars' => 2, 'location_name' => 'Charlotte',
            'comment' => 'The queue was awful and my name is Sam',
            'feedback_comment' => 'also not this',
        ]);
        $this->assertStringContainsString('2-star', $text['title']);
        $this->assertStringContainsString('Charlotte', $text['title']);
        $this->assertStringNotContainsString('awful', $text['title'] . $text['body']);
        $this->assertStringNotContainsString('Sam', $text['body']);
        $this->assertStringContainsString('review alerts', $text['body']);
        // And it doesn't repeat the Places disclaimer, which would be untrue
        // for a shop that connected its profile.
        $this->assertStringNotContainsString('only shares the public totals', $text['body']);
    }

    public function testReplyLimitIsBytesNotCharacters(): void
    {
        // 1,500 emoji is a short reply by characters and 6,000 bytes to Google.
        $result = GoogleBusinessService::postReply(1, 1, str_repeat('🍦', 1500));
        $this->assertFalse($result['ok']);
        $this->assertSame('REPLY_TOO_LONG', $result['status']);
        $this->assertSame(6000, $result['bytes']);
        $this->assertSame('EMPTY_REPLY', GoogleBusinessService::postReply(1, 1, '  ')['status']);
    }

    public function testMigrationSeedsThePlanGates(): void
    {
        $sql = (string)file_get_contents(dirname(__DIR__) . '/database/migrations/014_gbp_monitoring.sql');
        foreach (['gbp_connections', 'gbp_locations', 'google_reviews', 'review_ai_settings',
                  'ai_draft_usage', 'CREATE TABLE IF NOT EXISTS', 'ON DUPLICATE KEY UPDATE',
                  "WHEN 'growth' THEN '50'", "WHEN 'premium' THEN '300'",
                  'uq_greview_external', 'content_fetched_at'] as $needle) {
            $this->assertStringContainsString($needle, $sql, $needle);
        }
        $schema = (string)file_get_contents(dirname(__DIR__) . '/database/schema.sql');
        foreach (['gbp_connections', 'google_reviews', 'ai_draft_usage'] as $table) {
            $this->assertStringContainsString('CREATE TABLE IF NOT EXISTS ' . $table, $schema);
        }
    }

    // ---------- Database tests ----------

    public function testConnectionStorageEncryptsAndNeverHandsTokensBack(): void
    {
        $bid = $this->business('growth');
        // No refresh token: better to say so now than to stop syncing in an hour.
        $this->assertFalse(GoogleBusinessService::storeConnection($bid,
            ['access_token' => 'a1', 'expires_in' => 3600], null));
        $this->assertNull(GoogleBusinessService::connection($bid));

        $this->assertTrue(GoogleBusinessService::storeConnection($bid, [
            'access_token' => 'access-secret-1', 'refresh_token' => 'refresh-secret-1',
            'expires_in' => 3600, 'scope' => GoogleBusinessService::SCOPE,
            'google_email' => 'owner@example.com',
        ], null));
        $row = DB::one('SELECT * FROM gbp_connections WHERE business_id=?', [$bid]);
        $this->assertStringNotContainsString('access-secret', json_encode($row));
        $this->assertStringNotContainsString('refresh-secret', json_encode($row));
        $this->assertSame('refresh-secret-1', CryptoService::decrypt($row['refresh_token_enc']));

        $connection = GoogleBusinessService::connection($bid);
        $this->assertTrue($connection['connected']);
        $this->assertSame('owner@example.com', $connection['google_email']);
        $this->assertArrayNotHasKey('access_token_enc', $connection);
        $this->assertArrayNotHasKey('refresh_token_enc', $connection);
        // A token that hasn't expired costs no network call.
        $this->assertSame('access-secret-1', GoogleBusinessService::accessToken($bid,
            function () { throw new \RuntimeException('should not be called'); }));

        // A placeholder APP_KEY means no connection gets saved at all.
        $other = $this->business('growth');
        $this->setEnv('APP_KEY', 'change-me-to-a-long-random-string');
        $this->assertFalse(GoogleBusinessService::storeConnection($other,
            ['access_token' => 'a', 'refresh_token' => 'r'], null));
    }

    public function testTokenRefreshRevocationAndBlips(): void
    {
        $bid = $this->connectedBusiness();
        DB::query('UPDATE gbp_connections SET token_expires_at=? WHERE business_id=?',
            [date('Y-m-d H:i:s', time() - 60), $bid]);
        $token = GoogleBusinessService::accessToken($bid, function ($method, $url, $headers, $body) {
            parse_str($body, $form);
            TestCase::assertSame('refresh_token', $form['grant_type']);
            return [200, json_encode(['access_token' => 'access-2', 'expires_in' => 3600])];
        });
        $this->assertSame('access-2', $token);
        $row = DB::one('SELECT * FROM gbp_connections WHERE business_id=?', [$bid]);
        $this->assertSame('access-2', CryptoService::decrypt($row['access_token_enc']));
        $this->assertGreaterThan(time(), strtotime($row['token_expires_at']));

        // A bad minute at Google isn't a revoked connection.
        DB::query('UPDATE gbp_connections SET token_expires_at=? WHERE business_id=?',
            [date('Y-m-d H:i:s', time() - 60), $bid]);
        $this->assertNull(GoogleBusinessService::accessToken($bid,
            fn() => [500, json_encode(['error' => ['status' => 'INTERNAL']])]));
        $this->assertSame('connected', GoogleBusinessService::connection($bid)['status']);
        $this->assertSame('INTERNAL', GoogleBusinessService::connection($bid)['last_error']);

        // invalid_grant is: the owner removed our access.
        $this->assertNull(GoogleBusinessService::accessToken($bid,
            fn() => [400, json_encode(['error' => 'invalid_grant'])]));
        $connection = GoogleBusinessService::connection($bid);
        $this->assertSame('revoked', $connection['status']);
        $this->assertTrue($connection['needs_reconnect']);
    }

    public function testDiscoveryMapsByPlaceIdAndKeepsTheOwnersChoices(): void
    {
        $bid = $this->connectedBusiness();
        $branch = DB::insert('locations', ['business_id' => $bid, 'name' => 'Charlotte',
            'google_place_id' => 'ChIJcharlotte123', 'is_active' => 1]);
        $transport = $this->discoveryTransport('Scoop Charlotte');
        $result = GoogleBusinessService::discoverLocations($bid, $transport);
        $this->assertTrue($result['ok']);
        $this->assertSame(2, $result['discovered']);
        $listings = GoogleBusinessService::locations($bid);
        $this->assertCount(2, $listings);
        $byName = [];
        foreach ($listings as $listing) $byName[$listing['google_location_name']] = $listing;
        // The Place ID the owner already saved identifies the branch.
        $this->assertSame($branch, $byName['locations/222']['location_id']);
        $this->assertNull($byName['locations/333']['location_id']);
        // Nothing syncs until the owner says so.
        $this->assertSame(0, $byName['locations/222']['sync_enabled']);
        $this->assertStringContainsString('Charlotte', $byName['locations/222']['address']);

        // The owner maps and switches one on; rediscovery must not undo that
        // just because Google renamed the listing.
        $this->assertTrue(GoogleBusinessService::mapLocation($bid, $byName['locations/333']['id'], null, true));
        GoogleBusinessService::discoverLocations($bid, $this->discoveryTransport('Scoop Charlotte Renamed'));
        $listings = GoogleBusinessService::locations($bid);
        $this->assertCount(2, $listings);
        foreach ($listings as $listing) $byName[$listing['google_location_name']] = $listing;
        $this->assertSame('Scoop Charlotte Renamed', $byName['locations/222']['title']);
        $this->assertSame(1, $byName['locations/333']['sync_enabled']);

        // Another shop's branch isn't a mapping target.
        $other = $this->business('growth');
        $foreign = DB::insert('locations', ['business_id' => $other, 'name' => 'Not yours']);
        $this->assertFalse(GoogleBusinessService::mapLocation($bid, $byName['locations/222']['id'], $foreign, true));
    }

    public function testNotificationRegistrationIsOptIn(): void
    {
        $bid = $this->connectedBusiness();
        GoogleBusinessService::discoverLocations($bid, $this->discoveryTransport('Scoop'));
        $off = GoogleBusinessService::registerNotifications($bid,
            function () { throw new \RuntimeException('should not be called'); });
        $this->assertSame('NOT_CONFIGURED', $off['status']);

        $this->setEnv('GOOGLE_PUBSUB_TOPIC', 'projects/stampgrowth/topics/gbp-notifications');
        $seen = [];
        $result = GoogleBusinessService::registerNotifications($bid,
            function ($method, $url, $headers, $body) use (&$seen) {
                $seen[] = [$method, $url, json_decode($body, true)];
                return [200, '{}'];
            });
        $this->assertTrue($result['ok']);
        $this->assertSame(1, $result['registered']);
        $this->assertSame('PATCH', $seen[0][0]);
        $this->assertStringContainsString('mybusinessnotifications.googleapis.com/v1/accounts/111/notificationSetting', $seen[0][1]);
        $this->assertSame('projects/stampgrowth/topics/gbp-notifications', $seen[0][2]['pubsubTopic']);
        $this->assertSame(['NEW_REVIEW', 'UPDATED_REVIEW'], $seen[0][2]['notificationTypes']);
    }

    public function testBaselineStaysSilentThenNewReviewsAlertOnce(): void
    {
        $bid = $this->connectedBusiness();
        $listing = $this->listing($bid);
        $now = time();

        $first = GoogleBusinessService::syncLocation($listing, $this->reviewsTransport([
            $this->googleReview('r1', 'FIVE', 'Great', $now - 86400 * 20),
            $this->googleReview('r2', 'TWO', 'Slow queue', $now - 86400 * 10),
        ]), $now);
        $this->assertTrue($first['ok']);
        $this->assertTrue($first['baseline']);
        $this->assertSame(2, $first['created']);
        $this->assertSame(0, $first['alerts']);
        $this->assertSame(0, (int)DB::scalar(
            'SELECT COUNT(*) FROM review_alerts WHERE business_id=?', [$bid]));

        // Same reviews again: nothing new, nothing alerted, clock refreshed.
        $listing = GoogleBusinessService::locations($bid)[0];
        $again = GoogleBusinessService::syncLocation($listing, $this->reviewsTransport([
            $this->googleReview('r1', 'FIVE', 'Great', $now - 86400 * 20),
            $this->googleReview('r2', 'TWO', 'Slow queue', $now - 86400 * 10),
        ]), $now + 3600);
        $this->assertFalse($again['baseline']);
        $this->assertSame(0, $again['created']);
        $this->assertSame(2, $again['unchanged']);
        $this->assertSame(0, $again['alerts']);

        // One edited, one genuinely new.
        $listing = GoogleBusinessService::locations($bid)[0];
        $third = GoogleBusinessService::syncLocation($listing, $this->reviewsTransport([
            $this->googleReview('r3', 'ONE', 'Waited twenty minutes', $now + 7200),
            $this->googleReview('r2', 'THREE', 'Slow queue, but they apologised', $now - 86400 * 10, $now + 7000),
            $this->googleReview('r1', 'FIVE', 'Great', $now - 86400 * 20),
        ]), $now + 7200);
        $this->assertSame(1, $third['created']);
        $this->assertSame(1, $third['updated']);
        $this->assertSame(1, $third['alerts']);
        $alert = DB::one('SELECT * FROM review_alerts WHERE business_id=?', [$bid]);
        $this->assertSame('new_review', $alert['alert_type']);
        $this->assertSame('gbp', $alert['source']);
        $this->assertSame(1, (int)$alert['stars']);
        $this->assertSame('r3', $alert['external_review_id']);
        // The words stay on google_reviews, under their 30-day clock.
        $this->assertStringNotContainsString('twenty minutes', json_encode($alert));
        $this->assertStringNotContainsString('Sam', json_encode($alert));

        // A redelivery or a repeat sync can't alert twice for one review.
        $listing = GoogleBusinessService::locations($bid)[0];
        GoogleBusinessService::syncLocation($listing, $this->reviewsTransport([
            $this->googleReview('r3', 'ONE', 'Waited twenty minutes', $now + 7200),
        ]), $now + 9000);
        $this->assertSame(1, (int)DB::scalar(
            'SELECT COUNT(*) FROM review_alerts WHERE business_id=?', [$bid]));
        $review = DB::one("SELECT * FROM google_reviews WHERE business_id=? AND external_review_id='r2'", [$bid]);
        $this->assertSame(3, (int)$review['stars']);
    }

    public function testSyncPaginatesAndReportsGooglesOwnTotal(): void
    {
        $bid = $this->connectedBusiness();
        $listing = $this->listing($bid);
        $now = time();
        $pages = 0;
        $transport = function ($method, $url) use (&$pages, $now) {
            $pages++;
            $reviews = [$this->googleReview('p' . $pages, 'FOUR', 'Page ' . $pages, $now - $pages * 3600)];
            $body = ['reviews' => $reviews, 'totalReviewCount' => 2000, 'averageRating' => 4.4];
            if ($pages < 3) $body['nextPageToken'] = 'token-' . $pages;
            return [200, json_encode($body)];
        };
        $result = GoogleBusinessService::syncLocation($listing, $transport, $now);
        $this->assertSame(3, $result['pages']);
        $this->assertSame(3, $result['created']);
        $this->assertSame(2000, $result['total_review_count']);
        $this->assertFalse($result['truncated']);
    }

    public function testSyncFailureBacksOffWithoutTouchingTheBaseline(): void
    {
        $bid = $this->connectedBusiness();
        $listing = $this->listing($bid);
        $result = GoogleBusinessService::syncLocation($listing,
            fn() => [403, json_encode(['error' => ['status' => 'PERMISSION_DENIED',
                'message' => 'token ya29.secret']])], time());
        $this->assertFalse($result['ok']);
        $this->assertSame('PERMISSION_DENIED', $result['status']);
        $this->assertStringNotContainsString('ya29', $result['error']);
        $row = GoogleBusinessService::locations($bid)[0];
        $this->assertNull($row['last_synced_at']);   // still a baseline next time
        $this->assertSame(1, $row['consecutive_failures']);
        $this->assertGreaterThan(time(), strtotime($row['next_sync_at']));
    }

    public function testThirtyDayPurgeKeepsStarsAndTheAnsweredFlag(): void
    {
        $bid = $this->connectedBusiness();
        $listing = $this->listing($bid);
        $now = time();
        $replied = $this->googleReview('old', 'TWO', 'Cold fries', $now - 86400 * 40);
        $replied['reviewReply'] = ['comment' => 'Sorry about that.', 'updateTime' => gmdate('Y-m-d\TH:i:s\Z', $now - 86400 * 39)];
        GoogleBusinessService::syncLocation($listing, $this->reviewsTransport([
            $replied, $this->googleReview('fresh', 'FIVE', 'Lovely', $now - 3600),
        ]), $now);
        // The old one hasn't been returned by Google in 31 days.
        DB::query("UPDATE google_reviews SET content_fetched_at=? WHERE business_id=? AND external_review_id='old'",
            [date('Y-m-d H:i:s', $now - 86400 * 31), $bid]);
        $this->assertSame(1, GoogleBusinessService::purgeExpiredContent($now));

        $old = DB::one("SELECT * FROM google_reviews WHERE business_id=? AND external_review_id='old'", [$bid]);
        $this->assertNull($old['comment']);
        $this->assertNull($old['reviewer_name']);
        $this->assertNull($old['reply_comment']);
        $this->assertNotNull($old['content_purged_at']);
        $this->assertSame(2, (int)$old['stars']);
        $this->assertSame('replied', $old['reply_state']);
        $this->assertNotNull($old['reply_updated_at']);
        // So the owner isn't told an answered review still needs an answer.
        $stats = GoogleBusinessService::stats($bid);
        $this->assertSame(1, $stats['responded']);
        $this->assertSame(1, $stats['needs_response']);
        // Running it again does nothing, and a fresh review keeps its words.
        $this->assertSame(0, GoogleBusinessService::purgeExpiredContent($now));
        $this->assertSame('Lovely', DB::scalar(
            "SELECT comment FROM google_reviews WHERE business_id=? AND external_review_id='fresh'", [$bid]));
    }

    public function testPubSubHintSyncsTheListingAndAlerts(): void
    {
        $bid = $this->connectedBusiness();
        // A listing name of its own: handlePubSub() matches across every shop
        // on purpose, so a shared fixture name would sync other tests' shops
        // too, and more of them on every rerun against the same database.
        $name = 'locations/' . random_int(100000, 999999999);
        $listing = $this->listing($bid, true, $name);
        $now = time();
        GoogleBusinessService::syncLocation($listing,
            $this->reviewsTransport([$this->googleReview('r1', 'FIVE', 'Great', $now - 86400)]), $now);

        $envelope = ['message' => ['data' => base64_encode(json_encode([
            'type' => 'NEW_REVIEW', 'location' => 'accounts/111/' . $name,
            'review' => 'accounts/111/' . $name . '/reviews/r2',
        ]))]];
        $result = GoogleBusinessService::handlePubSub($envelope, $this->reviewsTransport([
            $this->googleReview('r2', 'ONE', 'Never again', $now),
            $this->googleReview('r1', 'FIVE', 'Great', $now - 86400),
        ]));
        $this->assertTrue($result['handled']);
        $this->assertSame(1, $result['alerts']);

        // Anything uninteresting is a success, or Pub/Sub would retry it forever.
        $unknown = GoogleBusinessService::handlePubSub(
            ['type' => 'NEW_REVIEW', 'location' => 'accounts/999/locations/888']);
        $this->assertTrue($unknown['ok']);
        $this->assertFalse($unknown['handled']);
        $this->assertFalse(GoogleBusinessService::handlePubSub(
            ['type' => 'GOOGLE_UPDATE', 'location' => 'accounts/111/' . $name])['handled']);

        // A listing the owner switched off stays off, hint or no hint.
        DB::query('UPDATE gbp_locations SET sync_enabled=0 WHERE business_id=?', [$bid]);
        $this->assertSame(0, GoogleBusinessService::handlePubSub($envelope,
            function () { throw new \RuntimeException('should not sync'); })['matched']);
    }

    public function testReplyOnlyLandsLocallyOnceGoogleAcceptsIt(): void
    {
        $bid = $this->connectedBusiness();
        $listing = $this->listing($bid);
        $now = time();
        GoogleBusinessService::syncLocation($listing,
            $this->reviewsTransport([$this->googleReview('r1', 'TWO', 'Slow', $now - 3600)]), $now);
        $review = GoogleBusinessService::reviews($bid)[0];

        $refused = GoogleBusinessService::postReply($bid, $review['id'], 'Sorry about the wait.',
            fn() => [403, json_encode(['error' => ['status' => 'PERMISSION_DENIED',
                'message' => 'token ya29.secret']])]);
        $this->assertFalse($refused['ok']);
        $this->assertSame('PERMISSION_DENIED', $refused['status']);
        $this->assertStringNotContainsString('ya29', $refused['error']);
        // The dashboard must not show a reply that isn't on the listing.
        $this->assertTrue(GoogleBusinessService::review($bid, $review['id'])['needs_response']);

        $seen = null;
        $posted = GoogleBusinessService::postReply($bid, $review['id'], 'Sorry about the wait.',
            function ($method, $url, $headers, $body) use (&$seen) {
                $seen = [$method, $url, json_decode($body, true)];
                return [200, json_encode(['comment' => 'Sorry about the wait.',
                    'updateTime' => gmdate('Y-m-d\TH:i:s\Z')])];
            });
        $this->assertTrue($posted['ok']);
        $this->assertSame('PUT', $seen[0]);
        $this->assertSame('https://mybusiness.googleapis.com/v4/accounts/111/locations/222/reviews/r1/reply', $seen[1]);
        $this->assertSame(['comment' => 'Sorry about the wait.'], $seen[2]);
        $after = GoogleBusinessService::review($bid, $review['id']);
        $this->assertSame('replied', $after['reply_state']);
        $this->assertFalse($after['needs_response']);

        // Another shop can't reply to this review, whatever id it guesses.
        $other = $this->connectedBusiness();
        $this->assertSame('NOT_FOUND',
            GoogleBusinessService::postReply($other, $review['id'], 'Hi', fn() => [200, '{}'])['status']);
    }

    public function testStatsReconcileAndFiltersFilter(): void
    {
        $bid = $this->connectedBusiness();
        $listing = $this->listing($bid);
        $second = $this->listing($bid, false, 'locations/333', 'Greenville');
        $now = time();
        $replied = $this->googleReview('a', 'FIVE', 'Great', $now - 86400 * 2);
        $replied['reviewReply'] = ['comment' => 'Thank you!', 'updateTime' => gmdate('Y-m-d\TH:i:s\Z', $now - 86400)];
        GoogleBusinessService::syncLocation($listing, $this->reviewsTransport([
            $replied,
            $this->googleReview('b', 'ONE', 'Awful queue', $now - 86400 * 5),
            $this->googleReview('c', 'THREE', 'Fine', $now - 86400 * 45),
        ]), $now);
        GoogleBusinessService::syncLocation($second, $this->reviewsTransport([
            $this->googleReview('d', 'FOUR', 'Good', $now - 86400 * 3),
        ]), $now);

        $stats = GoogleBusinessService::stats($bid);
        $this->assertSame(4, $stats['total']);
        $this->assertSame($stats['total'], $stats['responded'] + $stats['needs_response']);
        $this->assertSame($stats['total'], array_sum($stats['by_stars']) + $stats['unrated']);
        $this->assertSame($stats['total'],
            array_sum(array_column($stats['per_location'], 'total')));
        $this->assertSame(3.25, $stats['average_rating']);
        $this->assertSame(25.0, $stats['response_rate']);
        $this->assertSame(3, $stats['velocity_30d']);
        $this->assertSame(1, $stats['previous_30d']);

        $this->assertCount(3, GoogleBusinessService::reviews($bid, ['needs_response' => true]));
        $this->assertCount(1, GoogleBusinessService::reviews($bid, ['needs_response' => false]));
        $this->assertCount(2, GoogleBusinessService::reviews($bid, ['min_stars' => 4]));
        $this->assertCount(1, GoogleBusinessService::reviews($bid, ['stars' => 1]));
        $this->assertCount(1, GoogleBusinessService::reviews($bid, ['search' => 'queue']));
        $this->assertCount(1, GoogleBusinessService::reviews($bid,
            ['gbp_location_id' => $second['id']]));
        // Newest first.
        $this->assertSame('a', GoogleBusinessService::reviews($bid)[0]['external_review_id']);
    }

    public function testSyncDueRespectsThePlanAndTheSchedule(): void
    {
        $lite = $this->connectedBusiness('lite');
        $this->listing($lite, true);
        $this->assertFalse(PlanService::hasFeature($lite, GoogleBusinessService::FEATURE));
        $listing = GoogleBusinessService::locations($lite)[0];
        $this->assertSame('PLAN_REQUIRED', GoogleBusinessService::syncLocation($listing,
            function () { throw new \RuntimeException('should not call Google'); })['status']);

        $growth = $this->connectedBusiness('growth');
        $mine = $this->listing($growth, true);
        $now = time();
        $result = GoogleBusinessService::syncDue(50,
            $this->reviewsTransport([$this->googleReview('z1', 'FIVE', 'Hi', $now - 3600)]), $now);
        $synced = array_column($result['results'], 'gbp_location_id');
        $this->assertContains($mine['id'], $synced);
        $this->assertNotContains($listing['id'], $synced);
        // Not due again straight away.
        $again = GoogleBusinessService::syncDue(50,
            $this->reviewsTransport([]), $now + 300);
        $this->assertNotContains($mine['id'], array_column($again['results'], 'gbp_location_id'));
    }

    public function testDisconnectDeletesGooglesDataAndKeepsTheInbox(): void
    {
        $bid = $this->connectedBusiness();
        $listing = $this->listing($bid, true);
        $now = time();
        GoogleBusinessService::syncLocation($listing,
            $this->reviewsTransport([$this->googleReview('r1', 'FIVE', 'Great', $now - 86400)]), $now);
        $listing = GoogleBusinessService::locations($bid)[0];
        GoogleBusinessService::syncLocation($listing, $this->reviewsTransport([
            $this->googleReview('r2', 'ONE', 'Bad', $now),
            $this->googleReview('r1', 'FIVE', 'Great', $now - 86400),
        ]), $now + 60);
        $this->assertSame(1, (int)DB::scalar('SELECT COUNT(*) FROM review_alerts WHERE business_id=?', [$bid]));

        $calls = [];
        $this->assertTrue(GoogleBusinessService::disconnect($bid,
            function ($method, $url) use (&$calls) { $calls[] = $url; return [200, '{}']; }));
        $this->assertContains('https://oauth2.googleapis.com/revoke', $calls);
        foreach (['google_reviews', 'gbp_locations', 'gbp_connections'] as $table) {
            $this->assertSame(0, (int)DB::scalar("SELECT COUNT(*) FROM $table WHERE business_id=?", [$bid]), $table);
        }
        // Stars and ids, no words: the shop's own record survives, and a
        // reconnect won't re-announce a review they already handled.
        $this->assertSame(1, (int)DB::scalar('SELECT COUNT(*) FROM review_alerts WHERE business_id=?', [$bid]));
        $this->assertFalse(GoogleBusinessService::disconnect($bid));
    }

    // ---------- Fixtures ----------

    private function googleReview(string $id, string $stars, ?string $comment,
                                  ?int $created = null, ?int $updated = null): array
    {
        $created = $created ?? (time() - 86400);
        $review = [
            'name' => 'accounts/111/locations/222/reviews/' . $id,
            'reviewId' => $id,
            'reviewer' => ['displayName' => 'Sam Reviewer'],
            'starRating' => $stars,
            'createTime' => gmdate('Y-m-d\TH:i:s\Z', $created),
            'updateTime' => gmdate('Y-m-d\TH:i:s\Z', $updated ?? $created),
        ];
        if ($comment !== null) $review['comment'] = $comment;
        return $review;
    }

    private function reviewsTransport(array $reviews): callable
    {
        return fn() => [200, json_encode([
            'reviews' => $reviews, 'totalReviewCount' => count($reviews), 'averageRating' => 4.0,
        ])];
    }

    private function discoveryTransport(string $title): callable
    {
        return function ($method, $url) use ($title) {
            if (str_contains($url, 'mybusinessaccountmanagement')) {
                return [200, json_encode(['accounts' => [['name' => 'accounts/111',
                    'accountName' => 'Scoop']]])];
            }
            return [200, json_encode(['locations' => [
                ['name' => 'locations/222', 'title' => $title,
                 'storefrontAddress' => ['addressLines' => ['1 Main St'], 'locality' => 'Charlotte',
                     'administrativeArea' => 'NC', 'postalCode' => '28202', 'regionCode' => 'US'],
                 'metadata' => ['placeId' => 'ChIJcharlotte123']],
                ['name' => 'locations/333', 'title' => 'Scoop Greenville',
                 'metadata' => ['placeId' => 'ChIJgreenville456']],
            ]])];
        };
    }

    private function listing(int $bid, bool $sync = false,
                             string $name = 'locations/222', string $title = 'Scoop Charlotte'): array
    {
        $id = DB::insert('gbp_locations', [
            'business_id' => $bid, 'google_account_name' => 'accounts/111',
            'google_location_name' => $name, 'title' => $title,
            'place_id' => 'ChIJcharlotte123', 'sync_enabled' => $sync ? 1 : 0,
        ]);
        return DB::one('SELECT * FROM gbp_locations WHERE id=?', [$id]);
    }

    private function connectedBusiness(string $plan = 'growth'): int
    {
        $bid = $this->business($plan);
        // A week, not Google's hour: several tests move the clock forward to
        // prove scheduling, and a token expiring mid-test would send the
        // refresh call to a stub that only knows how to answer with reviews.
        GoogleBusinessService::storeConnection($bid, [
            'access_token' => 'access-1', 'refresh_token' => 'refresh-1',
            'expires_in' => 604800, 'google_email' => 'owner@example.com',
        ], null);
        return $bid;
    }

    private function business(string $plan): int
    {
        $this->requireTestDb();
        $this->ensurePlans();
        $unique = bin2hex(random_bytes(6));
        $role = DB::one("SELECT id FROM roles WHERE slug='owner'")
            ?: ['id' => DB::insert('roles', ['name' => 'Owner', 'slug' => 'owner'])];
        $user = DB::insert('users', ['role_id' => (int)$role['id'], 'name' => 'Test Owner',
            'email' => 'gbp-' . $unique . '@example.com']);
        $bid = DB::insert('businesses', ['owner_id' => $user, 'name' => 'Scoop ' . $unique,
            'slug' => 'scoop-' . $unique, 'business_code' => 'GBP' . strtoupper($unique),
            'status' => 'active']);
        $planRow = DB::one('SELECT id FROM plans WHERE slug=?', [$plan]);
        DB::insert('subscriptions', ['business_id' => $bid, 'plan_id' => (int)$planRow['id'],
            'status' => 'active']);
        return $bid;
    }

    private function ensurePlans(): void
    {
        $features = [
            'lite' => ['review_monitoring' => '0', 'review_alerts' => '0', 'ai_reply_drafts' => '0'],
            'growth' => ['review_monitoring' => '1', 'review_alerts' => '1', 'ai_reply_drafts' => '50'],
            'premium' => ['review_monitoring' => '1', 'review_alerts' => '1', 'ai_reply_drafts' => '300'],
        ];
        foreach ($features as $slug => $rows) {
            $plan = DB::one('SELECT id FROM plans WHERE slug=?', [$slug]);
            $id = $plan ? (int)$plan['id'] : DB::insert('plans', [
                'name' => strtoupper($slug), 'slug' => $slug,
                'price_monthly' => 9.99, 'price_yearly' => 99.90]);
            foreach ($rows as $key => $value) {
                DB::query('INSERT INTO plan_features (plan_id, feature_key, feature_value, label)
                           VALUES (?,?,?,?) ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value)',
                    [$id, $key, $value, $key]);
            }
        }
    }

    private function requireTestDb(): void
    {
        $name = (string)(getenv('DB_DATABASE') ?: '');
        if (getenv('STAMPGROWTH_TEST_DB') !== '1' || !str_contains($name, 'test')) {
            $this->markTestSkipped('Database tests need STAMPGROWTH_TEST_DB=1 and a database '
                . 'whose name contains "test"; they insert businesses and won\'t risk a real one.');
        }
    }
}
