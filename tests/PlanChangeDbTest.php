<?php
/**
 * Plan changes against a real database (20261220j).
 *   DB_HOST=127.0.0.1 DB_PORT=33099 DB_DATABASE=ls_test DB_USERNAME=root \
 *     php tests/PlanChangeDbTest.php
 * Throwaway database with schema.sql loaded. Fake Stripe only.
 */
require __DIR__ . '/bootstrap.php';

use App\Core\DB;
use App\Services\PlanChangeService;

$passed = 0; $failed = 0;
function check(string $name, bool $c): void {
    global $passed, $failed;
    if ($c) { $passed++; echo "  PASS  $name\n"; } else { $failed++; echo "  FAIL  $name\n"; }
}
if (!getenv('DB_DATABASE')) { echo "Set DB_DATABASE to a throwaway database first.\n"; exit(2); }

// Migration 018 twice: idempotent.
$migration = file_get_contents(__DIR__ . '/../database/migrations/018_plan_changes.sql');
DB::pdo()->exec($migration);
DB::pdo()->exec($migration);
check('migration 018 reruns cleanly, pending columns + duplicate table exist',
    (int)DB::scalar("SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME LIKE 'pending_%'") === 3
    && (int)DB::scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='stripe_duplicate_subscriptions'") === 1);

DB::query("INSERT IGNORE INTO roles (name, slug) VALUES ('Owner','owner')");
$roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='owner'");
$planIds = [];
foreach ([['LITE','lite',9.99,1],['GROWTH','growth',29.99,2],['REVIEWS','reviews',24.99,4]] as [$n,$s,$m,$sort]) {
    DB::query('INSERT IGNORE INTO plans (name,slug,description,price_monthly,price_quarterly,price_yearly,max_locations,max_sellers,sort_order,is_active,stripe_price_monthly) VALUES (?,?,?,?,?,?,?,?,?,1,?)',
        [$n,$s,$n,$m,$m*3,$m*10,1,3,$sort,'price_'.$s.'_m']);
    $planIds[$s] = (int)DB::scalar('SELECT id FROM plans WHERE slug=?', [$s]);
}
DB::query("INSERT INTO users (role_id,name,email,password_hash) VALUES (?,?,?,?)",
    [$roleId,'Demo Owner','planchange-demo@example.test','x']);
$userId = (int)DB::pdo()->lastInsertId();
DB::query("INSERT INTO businesses (owner_id,name,slug,business_code) VALUES (?,?,?,?)",
    [$userId,'Plan Change Demo','plan-change-demo','PCDEMO']);
$bizId = (int)DB::pdo()->lastInsertId();
$periodEnd = time() + 20 * 86400;
DB::query("INSERT INTO subscriptions (business_id,plan_id,status,billing_interval,payment_provider,stripe_subscription_id,stripe_customer_id,current_period_start,current_period_end)
    VALUES (?,?, 'active','monthly','stripe','sub_testlive1','cus_testlive1',?,?)",
    [$bizId, $planIds['growth'], date('Y-m-d H:i:s', time() - 10 * 86400), date('Y-m-d H:i:s', $periodEnd)]);
$subId = (int)DB::pdo()->lastInsertId();
$biz = DB::one('SELECT * FROM businesses WHERE id=?', [$bizId]);
$sub = DB::one('SELECT * FROM subscriptions WHERE id=?', [$subId]);
$reviews = DB::one('SELECT * FROM plans WHERE id=?', [$planIds['reviews']]);
$growth = DB::one('SELECT * FROM plans WHERE id=?', [$planIds['growth']]);

$remote = ['id' => 'sub_testlive1', 'status' => 'active',
    'current_period_start' => time() - 10 * 86400, 'current_period_end' => $periodEnd,
    'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_growth_m']]]]];
$api = function (string $m, string $p, array $params = []) use ($remote) {
    return $remote;
};

// Downgrade schedules locally, features stay on GROWTH.
$r = PlanChangeService::changePlan($biz, $sub, $reviews, 'monthly', $api, true);
$row = DB::one('SELECT * FROM subscriptions WHERE id=?', [$subId]);
check('downgrade pending locally, current plan unchanged until period end',
    $r['type'] === 'downgrade' && (int)$row['plan_id'] === $planIds['growth']
    && (int)$row['pending_plan_id'] === $planIds['reviews']
    && strtotime($row['pending_effective_at']) === $periodEnd);
check('pending not flipped before effective date',
    PlanChangeService::applyDuePending($bizId) === 0
    && (int)DB::scalar('SELECT plan_id FROM subscriptions WHERE id=?', [$subId]) === $planIds['growth']);

// Time passes: flip applies REVIEWS (loyalty locks now, not at click).
DB::query('UPDATE subscriptions SET pending_effective_at=DATE_SUB(NOW(), INTERVAL 1 MINUTE) WHERE id=?', [$subId]);
check('due pending downgrade flips to REVIEWS and clears pending',
    PlanChangeService::applyDuePending($bizId) === 1
    && (int)DB::scalar('SELECT plan_id FROM subscriptions WHERE id=?', [$subId]) === $planIds['reviews']
    && DB::scalar('SELECT pending_plan_id FROM subscriptions WHERE id=?', [$subId]) === null);
check('flip is idempotent', PlanChangeService::applyDuePending($bizId) === 0);

// Upgrade back syncs immediately.
$sub = DB::one('SELECT * FROM subscriptions WHERE id=?', [$subId]);
$r = PlanChangeService::changePlan($biz, $sub, $growth, 'monthly', $api, true);
check('upgrade back to GROWTH syncs local plan immediately',
    $r['type'] === 'upgrade'
    && (int)DB::scalar('SELECT plan_id FROM subscriptions WHERE id=?', [$subId]) === $planIds['growth']);

// Duplicate safety net.
check('second different Stripe subscription flagged, local row untouched',
    PlanChangeService::recordDuplicateIfAny($bizId, 'sub_intruder', 'test') === true
    && DB::scalar('SELECT stripe_subscription_id FROM subscriptions WHERE id=?', [$subId]) === 'sub_testlive1'
    && (int)DB::scalar('SELECT COUNT(*) FROM stripe_duplicate_subscriptions WHERE business_id=?', [$bizId]) === 1);
check('same subscription id is not a duplicate',
    PlanChangeService::recordDuplicateIfAny($bizId, 'sub_testlive1', 'test') === false);

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
