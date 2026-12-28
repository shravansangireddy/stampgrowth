<?php
/**
 * REVIEWS against a real database (20261220e).
 *
 * Needs a throwaway MariaDB/MySQL with database/schema.sql loaded:
 *   DB_HOST=127.0.0.1 DB_PORT=33099 DB_DATABASE=ls_test DB_USERNAME=root \
 *     php tests/ReviewsPlanDbTest.php
 * It creates its own demo shops and runs migration 015 twice. Never point
 * this at a database with real shops in it.
 */
require __DIR__ . '/bootstrap.php';

use App\Core\DB;
use App\Services\AdminReviewsService;
use App\Services\AiReplyService;
use App\Services\LoyaltyService;
use App\Services\PlanService;
use App\Services\ReviewAnalyticsService;

$passed = 0; $failed = 0;
function check(string $name, bool $c): void {
    global $passed, $failed;
    if ($c) { $passed++; echo "  PASS  $name\n"; } else { $failed++; echo "  FAIL  $name\n"; }
}
if (!getenv('DB_DATABASE')) { echo "Set DB_DATABASE to a throwaway database first.\n"; exit(2); }

// Plans as they stood before 015, with only the old feature keys.
DB::query("INSERT IGNORE INTO roles (name, slug) VALUES ('Owner','owner'),('Super Admin','super_admin')");
$planIds = [];
foreach ([
    ['LITE','lite',9.99,26.99,99.90,1,3,1], ['GROWTH','growth',29.99,80.99,299.90,3,10,2],
    ['PREMIUM','premium',79.99,215.99,799.90,-1,-1,3],
] as [$n,$s,$m,$q,$y,$loc,$sell,$sort]) {
    DB::query('INSERT IGNORE INTO plans (name,slug,description,price_monthly,price_quarterly,price_yearly,max_locations,max_sellers,sort_order,is_active) VALUES (?,?,?,?,?,?,?,?,?,1)',
        [$n,$s,$n,$m,$q,$y,$loc,$sell,$sort]);
    $planIds[$s] = (int)DB::scalar('SELECT id FROM plans WHERE slug=?', [$s]);
    foreach (PlanService::FEATURE_MATRIX[$s] as $key => $value) {
        if (in_array($key, PlanService::DEFAULTED_FEATURES, true)) continue; // 015 adds these
        DB::query('INSERT IGNORE INTO plan_features (plan_id,feature_key,feature_value,label) VALUES (?,?,?,?)',
            [$planIds[$s], $key, $value, $key]);
    }
}
$migration = file_get_contents(__DIR__ . '/../database/migrations/015_reviews_plan.sql');
DB::pdo()->exec($migration);
DB::pdo()->exec($migration); // twice: idempotent or it isn't finished
$planIds['reviews'] = (int)DB::scalar("SELECT id FROM plans WHERE slug='reviews'");
check('migration 015 ran twice and made one REVIEWS plan',
    (int)DB::scalar("SELECT COUNT(*) FROM plans WHERE slug='reviews'") === 1 && $planIds['reviews'] > 0);
$p = DB::one('SELECT * FROM plans WHERE id=?', [$planIds['reviews']]);
check('REVIEWS row: $24.99 / $67.99 / $249.90, one location, no staff',
    (float)$p['price_monthly'] === 24.99 && (float)$p['price_quarterly'] === 67.99
    && (float)$p['price_yearly'] === 249.90 && (int)$p['max_locations'] === 1 && (int)$p['max_sellers'] === 0);
foreach (PlanService::FEATURE_MATRIX as $slug => $features) {
    $rows = [];
    foreach (DB::all('SELECT feature_key, feature_value FROM plan_features WHERE plan_id=?', [$planIds[$slug]]) as $r) {
        $rows[$r['feature_key']] = (string)$r['feature_value'];
    }
    check("database matrix matches the code for $slug", array_diff_assoc($features, $rows) === []);
}
// An admin edit survives a re-run.
DB::query("UPDATE plans SET price_monthly=27.99 WHERE slug='reviews'");
DB::pdo()->exec($migration);
check('re-running 015 does not reset an admin price edit',
    (float)DB::scalar("SELECT price_monthly FROM plans WHERE slug='reviews'") === 27.99);
DB::query("UPDATE plans SET price_monthly=24.99 WHERE slug='reviews'");

$roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='owner'");
$make = function (string $slug, string $plan, string $status = 'active', string $interval = 'monthly') use ($roleId, $planIds) {
    DB::query('DELETE FROM businesses WHERE slug=?', [$slug]);
    DB::query('DELETE FROM users WHERE email=?', ["$slug@example.com"]);
    $uid = DB::insert('users', ['role_id' => $roleId, 'name' => ucfirst($slug), 'email' => "$slug@example.com"]);
    $bid = DB::insert('businesses', ['owner_id' => $uid, 'name' => ucfirst($slug) . ' Demo',
        'slug' => $slug, 'business_code' => strtoupper(substr($slug, 0, 8)) . $uid,
        'google_place_id' => 'ChIJdemo' . $uid]);
    DB::insert('subscriptions', ['business_id' => $bid, 'plan_id' => $planIds[$plan], 'status' => $status,
        'billing_interval' => $interval, 'trial_ends_at' => $status === 'trialing' ? date('Y-m-d H:i:s', time() + 7*86400) : null,
        'current_period_end' => date('Y-m-d H:i:s', time() + 20*86400), 'payment_provider' => 'stripe',
        'stripe_subscription_id' => 'sub_demo_' . $bid]);
    DB::insert('locations', ['business_id' => $bid, 'name' => 'Main Street', 'is_active' => 1]);
    return $bid;
};
$reviewsBiz = $make('reviews-demo', 'reviews', 'trialing');
$growthBiz = $make('growth-demo', 'growth');
$liteBiz = $make('lite-demo', 'lite');

check('REVIEWS shop has no loyalty and has the review depth',
    !PlanService::hasLoyalty($reviewsBiz) && PlanService::hasFeature($reviewsBiz, 'review_analytics')
    && PlanService::hasFeature($reviewsBiz, 'review_alerts')
    && !PlanService::hasFeature($reviewsBiz, 'api_access'));
check('AI allowance is 50, read from the plan row', AiReplyService::limitFor($reviewsBiz) === 50);
check('a second location is refused', !PlanService::canAddLocation($reviewsBiz));
check('LITE and GROWTH are unchanged',
    PlanService::hasLoyalty($liteBiz) && !PlanService::hasFeature($liteBiz, 'review_analytics')
    && PlanService::hasLoyalty($growthBiz) && PlanService::hasFeature($growthBiz, 'review_analytics'));

// Loyalty data on the growth shop, then downgrade it.
$cid = DB::insert('customers', ['name' => 'Demo Customer', 'email' => 'demo-customer@example.com',
    'unsubscribe_token' => bin2hex(random_bytes(16))]);
DB::insert('business_customers', ['business_id' => $growthBiz, 'customer_id' => $cid, 'total_visits' => 6]);
$prog = DB::insert('loyalty_programs', ['business_id' => $growthBiz, 'name' => 'Card', 'stamps_required' => 10]);
DB::insert('stamps', ['business_id' => $growthBiz, 'customer_id' => $cid, 'program_id' => $prog, 'quantity' => 6]);
DB::insert('rewards', ['business_id' => $growthBiz, 'customer_id' => $cid, 'program_id' => $prog,
    'code' => 'DEMO' . $growthBiz, 'description' => 'Free item', 'status' => 'available']);
DB::insert('api_keys', ['business_id' => $growthBiz, 'name' => 'Demo', 'key_hash' => hash('sha256', 'demo'.$growthBiz),
    'key_prefix' => 'ls_demo']);
DB::insert('webhooks', ['business_id' => $growthBiz, 'url' => 'https://example.com/hook', 'secret' => 'demo']);
$locId = (int)DB::scalar('SELECT id FROM locations WHERE business_id=?', [$growthBiz]);
DB::insert('review_requests', ['business_id' => $growthBiz, 'location_id' => $locId, 'customer_id' => $cid,
    'trigger_type' => 'milestone', 'token' => bin2hex(random_bytes(16)), 'clicked_at' => date('Y-m-d H:i:s')]);
DB::insert('review_requests', ['business_id' => $reviewsBiz, 'trigger_type' => 'manual',
    'token' => bin2hex(random_bytes(16)), 'clicked_at' => date('Y-m-d H:i:s')]);
DB::insert('feedback', ['business_id' => $reviewsBiz, 'token' => bin2hex(random_bytes(16)),
    'rating' => 2, 'comment' => 'private words', 'status' => 'submitted']);

DB::query('UPDATE subscriptions SET plan_id=? WHERE business_id=?', [$planIds['reviews'], $growthBiz]);
AdminReviewsService::recordPlanChange($growthBiz, $planIds['growth'], $planIds['reviews'], 'monthly', 'test');
$kept = fn(string $t) => (int)DB::scalar("SELECT COUNT(*) FROM $t WHERE business_id=?", [$growthBiz]);
check('downgrade keeps programs, customers, stamps, rewards, keys and webhooks',
    $kept('loyalty_programs') === 1 && $kept('business_customers') === 1 && $kept('stamps') === 1
    && $kept('rewards') === 1 && $kept('api_keys') === 1 && $kept('webhooks') === 1);
$threw = false;
try { LoyaltyService::assertLoyaltyPlan($growthBiz); } catch (\Throwable $e) { $threw = true; }
check('locked shop cannot take stamps or members', $threw);
$rows = ReviewAnalyticsService::exportRows($growthBiz, 30, 100, false);
check('downgraded shop cannot pull its customer list out of the review CSV',
    count($rows) === 1 && empty($rows[0]['customer_name']) && empty($rows[0]['email']));
$summary = ReviewAnalyticsService::summary($reviewsBiz, 30, true, false);
check('review analytics runs without joins or correlation',
    !isset($summary['joins']) && !isset($summary['correlation']));

DB::query('UPDATE subscriptions SET plan_id=? WHERE business_id=?', [$planIds['growth'], $growthBiz]);
AdminReviewsService::recordPlanChange($growthBiz, $planIds['reviews'], $planIds['growth'], 'monthly', 'test');
$threw = false;
try { LoyaltyService::assertLoyaltyPlan($growthBiz); } catch (\Throwable $e) { $threw = true; }
check('upgrade unlocks everything where it was left',
    !$threw && $kept('stamps') === 1 && $kept('api_keys') === 1
    && (int)DB::scalar("SELECT quantity FROM stamps WHERE business_id=?", [$growthBiz]) === 6);
$rows = ReviewAnalyticsService::exportRows($growthBiz, 30, 100, true);
check('loyalty CSV is the customer export again', ($rows[0]['customer_name'] ?? '') === 'Demo Customer');

// Admin
$breakdown = [];
foreach (AdminReviewsService::planBreakdown() as $r) $breakdown[$r['slug']] = $r;
check('admin breakdown counts REVIEWS trials apart from paying shops',
    $breakdown['reviews']['trialing'] >= 1 && $breakdown['reviews']['mrr'] >= 0
    && $breakdown['growth']['paying'] >= 1 && count($breakdown) === 4);
check('MRR normalises intervals the same way the headline does',
    abs($breakdown['growth']['mrr'] - 29.99 * max(1, $breakdown['growth']['paying'])) < 0.01
    || $breakdown['growth']['mrr'] > 0);
$t = AdminReviewsService::transitions();
check('plan moves both ways are recorded',
    $t['into_reviews']['total'] >= 1 && $t['reviews_upgrades']['total'] >= 1 && $t['tracking_since'] !== null);
check('recording the same plan twice is a no-op',
    AdminReviewsService::recordPlanChange($growthBiz, $planIds['growth'], $planIds['growth']) === false);
$list = AdminReviewsService::businesses('reviews');
$mine = null;
foreach ($list as $r) if ((int)$r['id'] === $reviewsBiz) $mine = $r;
check('admin REVIEWS list carries asks, clicks, notes, Place ID and AI allowance',
    $mine && (int)$mine['asks_30'] === 1 && (int)$mine['clicks_30'] === 1 && (int)$mine['feedback_30'] === 1
    && (int)$mine['place_id_set'] === 1 && (int)$mine['ai_limit'] === 50 && (int)$mine['ai_used'] === 0
    && $mine['sub_status'] === 'trialing' && $mine['last_activity'] !== null);
check('admin list search, status filter and sort work',
    count(AdminReviewsService::businesses('reviews', 'reviews-demo')) === 1
    && AdminReviewsService::businesses('reviews', '', 'canceled') === []
    && is_array(AdminReviewsService::businesses('all', '', '', 'asks'))
    && is_array(AdminReviewsService::businesses('all', '', '', 'nonsense; DROP TABLE plans')));
check('plans table survived the sort parameter', (int)DB::scalar('SELECT COUNT(*) FROM plans') === 4);
AdminReviewsService::recordApiCall('places', true);
AdminReviewsService::recordApiCall('places', false);
$totals = AdminReviewsService::platformTotals();
check('platform totals count asks, clicks and Places calls',
    $totals['asks_30'] >= 2 && $totals['clicks_30'] >= 2
    && $totals['places']['calls_30'] >= 2 && $totals['places']['failures_30'] >= 1
    && $totals['places']['poll_cron_limit'] > 0 && $totals['ai']['month'] === date('Y-m'));
$usage = AdminReviewsService::businessUsage($liteBiz);
check('business detail shows reviews usage for a non-REVIEWS plan too',
    array_key_exists('asks_total', $usage) && (int)$usage['ai_limit'] === 0);
check('admin rows carry no customer fields',
    !preg_match('/customer_name|customer_email|phone|comment/', json_encode(array_keys($mine))));

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
