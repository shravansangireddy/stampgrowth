<?php
/**
 * The starter kit against a real database (20261220f).
 *
 * Needs a throwaway MariaDB/MySQL with database/schema.sql loaded:
 *   DB_HOST=127.0.0.1 DB_PORT=33099 DB_DATABASE=ls_test DB_USERNAME=root \
 *     php tests/StarterKitDbTest.php
 * It makes its own demo shops, drops and recreates the 016 table through
 * the migration twice, and queues mail without sending any. Never point
 * this at a database with real shops in it.
 */
require __DIR__ . '/bootstrap.php';

use App\Core\DB;
use App\Services\AdminReviewsService;
use App\Services\OnboardingService;
use App\Services\PlanService;
use App\Services\ReviewAlertService;
use App\Services\ReviewsStarterKitService;

$passed = 0; $failed = 0;
function check(string $name, bool $c): void {
    global $passed, $failed;
    if ($c) { $passed++; echo "  PASS  $name\n"; } else { $failed++; echo "  FAIL  $name\n"; }
}
if (!getenv('DB_DATABASE')) { echo "Set DB_DATABASE to a throwaway database first.\n"; exit(2); }

// Prove the migration itself, not schema.sql's copy of it.
DB::query('DROP TABLE IF EXISTS onboarding_step_completions');
$migration = file_get_contents(__DIR__ . '/../database/migrations/016_reviews_starter_kit.sql');
DB::pdo()->exec($migration);
DB::pdo()->exec($migration);
check('migration 016 ran twice and made one table',
    (int)DB::scalar("SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='onboarding_step_completions'") === 1);

DB::query("INSERT IGNORE INTO roles (name, slug) VALUES ('Owner','owner')");
$roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='owner'");
$planIds = [];
foreach ([['LITE','lite',9.99,1], ['GROWTH','growth',29.99,2], ['REVIEWS','reviews',24.99,4]] as [$n,$s,$m,$sort]) {
    DB::query('INSERT IGNORE INTO plans (name,slug,description,price_monthly,price_quarterly,price_yearly,max_locations,max_sellers,sort_order,is_active) VALUES (?,?,?,?,?,?,?,?,?,1)',
        [$n,$s,$n,$m,$m*3,$m*10, $s==='growth'?3:1, $s==='reviews'?0:3, $sort]);
    $planIds[$s] = (int)DB::scalar('SELECT id FROM plans WHERE slug=?', [$s]);
    foreach (PlanService::FEATURE_MATRIX[$s] as $key => $value) {
        DB::query('INSERT INTO plan_features (plan_id,feature_key,feature_value,label) VALUES (?,?,?,?)
                   ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value)',
            [$planIds[$s], $key, $value, $key]);
    }
}
$make = function (string $slug, ?string $plan) use ($roleId, $planIds) {
    DB::query('DELETE FROM businesses WHERE slug=?', [$slug]);
    DB::query('DELETE FROM users WHERE email=?', ["$slug@example.com"]);
    $uid = DB::insert('users', ['role_id' => $roleId, 'name' => 'Sam Demo', 'email' => "$slug@example.com"]);
    $bid = DB::insert('businesses', ['owner_id' => $uid, 'name' => ucfirst(str_replace('-',' ',$slug)) . ' Demo',
        'slug' => $slug, 'business_code' => 'KIT' . $uid]);
    DB::insert('locations', ['business_id' => $bid, 'name' => 'Main Street', 'is_active' => 1]);
    OnboardingService::ensureChecklist($bid);
    if ($plan) {
        DB::insert('subscriptions', ['business_id' => $bid, 'plan_id' => $planIds[$plan], 'status' => 'trialing',
            'billing_interval' => 'monthly', 'trial_ends_at' => date('Y-m-d H:i:s', time() + 14*86400),
            'payment_provider' => 'stripe', 'stripe_subscription_id' => 'sub_kit_' . $bid]);
    }
    return $bid;
};
$biz = fn(int $id) => DB::one('SELECT * FROM businesses WHERE id=?', [$id]);

// A REVIEWS shop walks the whole kit.
$bid = $make('kit-reviews', 'reviews');
$kit = ReviewsStarterKitService::forBusiness($biz($bid));
check('new REVIEWS shop starts at zero, stuck on Google',
    $kit['done'] === 0 && $kit['next']['key'] === 'google_link');
check('REVIEWS checklist is the kit, not a second list',
    array_column(OnboardingService::checklist($biz($bid))['items'], 'key')
        === array_column(ReviewsStarterKitService::STEPS, 'key'));

DB::update('businesses', ['google_place_id' => 'ChIJdemoKit123'], 'id=?', [$bid]);
check('Place ID ticks step one by itself',
    ReviewsStarterKitService::forBusiness($biz($bid))['steps'][0]['done_via'] === 'auto');
ReviewAlertService::savePreferences($bid, ['email_enabled' => 1, 'delivery' => 'instant',
    'quiet_hours_enabled' => 0, 'weekly_report_enabled' => 1, 'min_count_change' => 1, 'push_enabled' => 1]);
check('saved alert preferences tick step two',
    ReviewsStarterKitService::forBusiness($biz($bid))['done'] === 2);
ReviewsStarterKitService::recordDownload($bid);
ReviewsStarterKitService::recordDownload($bid);
check('download ticks step three once and sets the older poster flag too',
    ReviewsStarterKitService::forBusiness($biz($bid))['done'] === 3
    && (int)DB::scalar("SELECT COUNT(*) FROM onboarding_step_completions WHERE business_id=? AND step_key='materials_downloaded'", [$bid]) === 1
    && DB::scalar('SELECT poster_downloaded_at FROM businesses WHERE id=?', [$bid]) !== null);

check('auto steps refuse a hand tick in the database too',
    !ReviewsStarterKitService::setManual($bid, 'google_link', true)
    && (int)DB::scalar("SELECT COUNT(*) FROM onboarding_step_completions WHERE business_id=? AND step_key='google_link'", [$bid]) === 0);
ReviewsStarterKitService::setManual($bid, 'counter_placed', true);
ReviewsStarterKitService::setManual($bid, 'staff_briefed', true);
ReviewsStarterKitService::setManual($bid, 'counter_placed', true); // again: no duplicate
check('manual ticks save once each',
    ReviewsStarterKitService::forBusiness($biz($bid))['done'] === 5
    && (int)DB::scalar("SELECT COUNT(*) FROM onboarding_step_completions WHERE business_id=? AND source='manual'", [$bid]) === 2);
ReviewsStarterKitService::setManual($bid, 'test_scan', true);
$kit = ReviewsStarterKitService::forBusiness($biz($bid));
check('setup completes with no customer, milestone still open',
    $kit['complete'] && !$kit['milestone']['done']);
OnboardingService::checklist($biz($bid));
check('checklist completed_at follows', DB::scalar(
    'SELECT completed_at FROM onboarding_checklist WHERE business_id=?', [$bid]) !== null);
ReviewsStarterKitService::setManual($bid, 'staff_briefed', false);
OnboardingService::checklist($biz($bid));
check('unticking un-completes the checklist and keeps the download',
    DB::scalar('SELECT completed_at FROM onboarding_checklist WHERE business_id=?', [$bid]) === null
    && ReviewsStarterKitService::forBusiness($biz($bid))['steps'][2]['done']);
ReviewsStarterKitService::setManual($bid, 'staff_briefed', true);

// A real ask and click move the milestone.
DB::insert('review_requests', ['business_id' => $bid, 'trigger_type' => 'public_page',
    'token' => bin2hex(random_bytes(24)), 'source' => 'qr', 'clicked_at' => date('Y-m-d H:i:s')]);
$kit = ReviewsStarterKitService::forBusiness($biz($bid));
check('a Google-link click lands the milestone',
    $kit['milestone']['done'] && $kit['milestone']['clicks'] === 1 && $kit['milestone']['asks'] === 1);

// Location-level listing counts, and an ask alone covers the test scan.
$bid2 = $make('kit-location', 'reviews');
DB::query("UPDATE locations SET google_place_id='ChIJdemoLoc456' WHERE business_id=?", [$bid2]);
DB::insert('review_requests', ['business_id' => $bid2, 'trigger_type' => 'public_page',
    'token' => bin2hex(random_bytes(24)), 'source' => 'qr']);
$kit2 = ReviewsStarterKitService::forBusiness($biz($bid2));
check('location Place ID connects the listing; an ask covers the scan',
    $kit2['steps'][0]['done'] && $kit2['steps'][5]['done_via'] === 'auto' && !$kit2['milestone']['done']);

// Loyalty shops keep their own checklist.
$bid3 = $make('kit-growth', 'growth');
check('GROWTH checklist still asks for a program and customers',
    array_column(OnboardingService::checklist($biz($bid3))['items'], 'key')
        === ['payment','logo','location','program','website','location_details','google_place','poster','customers']);

// Welcome email: nothing before checkout, the right email after it.
$bid4 = $make('kit-welcome', null);
OnboardingService::scheduleDrip($bid4);
DB::query('DELETE FROM email_queue WHERE to_email=?', ['kit-welcome@example.com']);
OnboardingService::processDrip();
check('no drip email while checkout is unfinished',
    (int)DB::scalar('SELECT COUNT(*) FROM email_queue WHERE to_email=?', ['kit-welcome@example.com']) === 0
    && (int)DB::scalar("SELECT COUNT(*) FROM drip_emails WHERE business_id=? AND status='scheduled'", [$bid4]) === 6);
DB::insert('subscriptions', ['business_id' => $bid4, 'plan_id' => $planIds['reviews'], 'status' => 'trialing',
    'billing_interval' => 'monthly', 'trial_ends_at' => date('Y-m-d H:i:s', time() + 14*86400),
    'payment_provider' => 'stripe', 'stripe_subscription_id' => 'sub_kit_' . $bid4]);
OnboardingService::processDrip();
$mail = DB::one('SELECT * FROM email_queue WHERE to_email=? ORDER BY id DESC LIMIT 1', ['kit-welcome@example.com']);
check('welcome queues once the REVIEWS subscription exists',
    $mail !== null && str_contains($mail['subject'], 'starter kit is ready')
    && str_contains($mail['body_html'], '/review/kit-welcome?src=link')
    && str_contains($mail['body_html'], 'Connect your Google listing')
    && !preg_match('/stamp card|loyalty program/i', $mail['body_html']));
OnboardingService::processDrip();
check('welcome does not queue twice',
    (int)DB::scalar('SELECT COUNT(*) FROM email_queue WHERE to_email=?', ['kit-welcome@example.com']) === 1);

// Admin sees who's stuck.
$rows = AdminReviewsService::businesses('reviews');
$bySlug = [];
foreach ($rows as $r) $bySlug[$r['slug']] = $r;
check('admin list carries kit progress and the next step',
    isset($bySlug['kit-reviews'], $bySlug['kit-welcome'])
    && $bySlug['kit-reviews']['starter_kit']['complete']
    && $bySlug['kit-welcome']['starter_kit']['next']['key'] === 'google_link'
    && $bySlug['kit-reviews']['starter_kit']['milestone']['done']);

// Deleting a shop takes its ticks with it.
DB::query('DELETE FROM businesses WHERE id=?', [$bid2]);
check('ticks cascade away with the shop',
    (int)DB::scalar('SELECT COUNT(*) FROM onboarding_step_completions WHERE business_id=?', [$bid2]) === 0);

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
