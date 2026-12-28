<?php
/**
 * REVIEWS plan checks (20261220e), included by tests/run.php.
 * Pure logic, rendering and source contracts — no database, no network.
 * The MariaDB suite in tests/ReviewsPlanDbTest.php covers the live queries.
 */
use App\Services\AdminReviewsService;
use App\Services\CardDesignService;
use App\Services\ComparisonData;
use App\Services\FeatureCatalog;
use App\Services\PlanAccessService;
use App\Services\PlanService;
use App\Services\ReviewAnalyticsService;
use App\Services\ReviewsPlanContent;
use App\Services\StripeService;
use App\Services\TrialBillingService;
use App\Services\UpgradePromptService;

echo "REVIEWS plan matrix (20261220e)\n";
$matrix = PlanService::FEATURE_MATRIX;
$reviews = $matrix['reviews'];
check('REVIEWS has the review depth', $reviews['review_collection'] === '1'
    && $reviews['review_analytics'] === '1' && $reviews['review_alerts'] === '1'
    && $reviews['review_monitoring'] === '1' && $reviews['google_maps'] === '1'
    && $reviews['ai_reply_drafts'] === '50');
check('REVIEWS has none of the loyalty product',
    array_sum(array_map(fn($k) => (int)$reviews[$k], ['loyalty_program','unlimited_stamps','basic_stats',
        'notifications','program_changes','role_control','advanced_stats','email_campaigns','geofence',
        'priority_support','api_access','custom_branding','automations','retention_dashboard'])) === 0);
check('advanced_stats stays off so review depth cannot hand over customer CSVs',
    $reviews['advanced_stats'] === '0' && $reviews['review_analytics'] === '1');
check('loyalty plans keep the card and their old review split',
    $matrix['lite']['loyalty_program'] === '1' && $matrix['growth']['loyalty_program'] === '1'
    && $matrix['premium']['loyalty_program'] === '1'
    && $matrix['lite']['review_analytics'] === '0' && $matrix['growth']['review_analytics'] === '1'
    && $matrix['premium']['review_analytics'] === '1'
    && $matrix['lite']['review_alerts'] === '0' && $matrix['premium']['ai_reply_drafts'] === '300');
check('every plan carries the same feature keys',
    count(array_unique(array_map(fn($p) => implode(',', array_keys($p)), $matrix))) === 1);
check('prices follow the existing pattern',
    PlanService::REVIEWS_PRICES === ['monthly' => 24.99, 'quarterly' => 67.99, 'yearly' => 249.90]
    && abs(CardDesignService::quarterlyPrice(24.99) - 67.99) < 0.001
    && abs(CardDesignService::quarterlyPrice(29.99) - 80.99) < 0.001);
check('fail-soft defaults keep existing shops unlocked before migration 015',
    PlanService::defaultFeature('lite', 'loyalty_program') === '1'
    && PlanService::defaultFeature('growth', 'review_analytics') === '1'
    && PlanService::defaultFeature('reviews', 'api_access') === '0'
    && PlanService::defaultFeature('lite', 'api_access') === null);

$mig = file_get_contents(__DIR__ . '/../database/migrations/015_reviews_plan.sql');
$seed = file_get_contents(__DIR__ . '/../database/seed.sql');
$schema = file_get_contents(__DIR__ . '/../database/schema.sql');
$migOk = true;
foreach ($reviews as $key => $value) {
    // customer_export (019) and site_audit (021) arrived after 015.
    if (!in_array($key, ['customer_export', 'site_audit'], true) && !preg_match("/'" . $key . "', '" . $value . "'/", $mig)) $migOk = false;
    if (!preg_match("/'" . $key . "', '" . $value . "'/", $seed)) $migOk = false;
}
check('migration 015 and seed agree with the code matrix, zeros included', $migOk);
check('migration 015 is idempotent and keyed by slug',
    substr_count($mig, 'INSERT IGNORE') >= 5 && !preg_match('/INSERT INTO plans\b(?!_)/', $mig)
    && str_contains($mig, "WHERE p.slug='reviews'") && str_contains($mig, '24.99, 67.99, 249.90, 1, 0, 4, 1')
    && str_contains($mig, 'CREATE TABLE IF NOT EXISTS subscription_plan_changes')
    && str_contains($mig, 'CREATE TABLE IF NOT EXISTS review_api_usage'));
check('schema carries the tracking tables', str_contains($schema, 'subscription_plan_changes')
    && str_contains($schema, 'review_api_usage'));

echo "REVIEWS route gating\n";
$routesPhp2 = file_get_contents(__DIR__ . '/../config/routes.php');
preg_match_all("/\\\$router->(?:get|post|put|delete|patch)\\('([^']+)'/", $routesPhp2, $rm);
$patterns = array_unique($rm[1]);
$missing = array_diff(array_keys(PlanAccessService::ROUTES), $patterns);
check('every gated pattern is a real route (' . implode(',', $missing) . ')', $missing === []);
$refused = true;
foreach (array_keys(PlanAccessService::ROUTES) as $pattern) {
    // Site Audit (20261227a) is included on REVIEWS like every plan;
    // its lock is subscription status, not plan.
    if (str_starts_with($pattern, '/dashboard/site-audit')) continue;
    if (PlanAccessService::allowed($reviews, $pattern)) { $refused = false; echo "    open: $pattern\n"; }
}
check('REVIEWS is refused every restricted route (' . count(PlanAccessService::ROUTES) . ')', $refused);
$included = ['/dashboard', '/dashboard/feedback', '/dashboard/feedback/export.csv',
    '/dashboard/review-materials', '/dashboard/review-poster', '/dashboard/review-poster.pdf',
    '/dashboard/review-nfc', '/dashboard/review-alerts', '/dashboard/review-monitoring',
    '/dashboard/google-reviews', '/dashboard/locations', '/dashboard/branding',
    '/dashboard/billing', '/dashboard/checklist', '/dashboard/support', '/dashboard/settings',
    '/review/{slug}', '/google-reviews', '/pricing'];
$openOk = true;
foreach ($included as $pattern) if (!PlanAccessService::allowed($reviews, $pattern)) $openOk = false;
check('review, billing and marketing routes stay open', $openOk);
check('GROWTH and PREMIUM lose nothing they had',
    PlanAccessService::allowed($matrix['growth'], '/dashboard/customers')
    && PlanAccessService::allowed($matrix['growth'], '/dashboard/campaigns')
    && PlanAccessService::allowed($matrix['growth'], '/staff/stamp')
    && !PlanAccessService::allowed($matrix['growth'], '/dashboard/api-keys')
    && PlanAccessService::allowed($matrix['premium'], '/dashboard/api-keys')
    && PlanAccessService::allowed($matrix['premium'], '/dashboard/geofence'));
check('LITE keeps the card and still meets the same locks',
    PlanAccessService::allowed($matrix['lite'], '/dashboard/programs')
    && PlanAccessService::allowed($matrix['lite'], '/staff')
    && !PlanAccessService::allowed($matrix['lite'], '/dashboard/campaigns')
    && !PlanAccessService::allowed($matrix['lite'], '/dashboard/stats'));
check('router asks before the handler runs',
    str_contains(file_get_contents(__DIR__ . '/../app/Core/Router.php'), 'PlanAccessService::guardRoute'));
$access = file_get_contents(__DIR__ . '/../app/Services/PlanAccessService.php');
check('strangers and database hiccups do not get locked out',
    str_contains($access, "if (!\$user") && str_contains($access, 'catch (\\Throwable $e)')
    && str_contains($access, 'plan_locked'));
$loyaltySvc = file_get_contents(__DIR__ . '/../app/Services/LoyaltyService.php');
check('LoyaltyService is the last line behind stale QR codes',
    substr_count($loyaltySvc, 'assertLoyaltyPlan') >= 4);
foreach ([
    'WebhookService' => 'api_access', 'CampaignService' => 'email_campaigns',
] as $svc => $key) {
    check("$svc rechecks the plan at send time",
        str_contains(file_get_contents(__DIR__ . "/../app/Services/$svc.php"), $key));
}
$cron = '';
foreach (glob(__DIR__ . '/../cron/*.php') ?: [] as $f) $cron .= file_get_contents($f);
foreach (glob(__DIR__ . '/../app/Services/*Cron*.php') ?: [] as $f) $cron .= file_get_contents($f);
check('review CSV for REVIEWS never joins customers', (function () {
    $s = file_get_contents(__DIR__ . '/../app/Services/ReviewAnalyticsService.php');
    $start = strpos($s, ': fn(string $source)');
    return $start !== false && !str_contains(substr($s, $start, 700), 'JOIN customers');
})());
$cells = ReviewAnalyticsService::exportCells([['trigger_type' => 'manual', 'source' => 'poster',
    'location_name' => 'Main', 'asked_at' => '2026-12-20 10:00:00', 'clicked_at' => null,
    'dismissed_at' => null, 'private_feedback' => 1]], false);
check('anonymous CSV has no name, email or phone column',
    !preg_match('/name|email|phone/i', implode(' ', $cells[0])) && $cells[1][6] === 'yes');

echo "REVIEWS upgrade suggestions and billing label\n";
$plans4 = [
    ['id' => 1, 'slug' => 'lite', 'name' => 'LITE', 'sort_order' => 1, 'price_monthly' => 9.99],
    ['id' => 2, 'slug' => 'growth', 'name' => 'GROWTH', 'sort_order' => 2, 'price_monthly' => 29.99],
    ['id' => 3, 'slug' => 'premium', 'name' => 'PREMIUM', 'sort_order' => 3, 'price_monthly' => 79.99],
    ['id' => 4, 'slug' => 'reviews', 'name' => 'REVIEWS', 'sort_order' => 4, 'price_monthly' => 24.99],
];
check('REVIEWS gets GROWTH for the card, not LITE and not "already at the top"',
    (UpgradePromptService::suggestedPlan($plans4, 'stamp_cards', 4)['slug'] ?? '') === 'growth'
    && (UpgradePromptService::suggestedPlan($plans4, 'customers', 4)['slug'] ?? '') === 'growth'
    && (UpgradePromptService::suggestedPlan($plans4, 'locations', 4)['slug'] ?? '') === 'growth');
check('REVIEWS gets PREMIUM for the API',
    (UpgradePromptService::suggestedPlan($plans4, 'api_access', 4)['slug'] ?? '') === 'premium');
check('a loyalty shop is never offered REVIEWS as an upgrade',
    (UpgradePromptService::suggestedPlan($plans4, 'locations', 2)['slug'] ?? '') === 'premium'
    && UpgradePromptService::suggestedPlan($plans4, 'locations', 3) === null
    && (UpgradePromptService::suggestedPlan($plans4, 'review_analytics', 1)['slug'] ?? '') === 'growth');
check('billing provider needs a real subscription, not the paypal default',
    TrialBillingService::connectedProvider(['payment_provider' => 'paypal', 'paypal_subscription_id' => null]) === null
    && TrialBillingService::manageBillingProvider(['payment_provider' => 'paypal'], true, false) === null
    && TrialBillingService::connectedProvider(['payment_provider' => 'stripe', 'stripe_subscription_id' => 'sub_1']) === 'stripe');
check('one location, and reactivation counts too',
    PlanService::withinLimit(1, 1) === false && PlanService::withinLimit(0, 1) === true
    && str_contains(file_get_contents(__DIR__ . '/../app/Controllers/DashboardController.php'), 'Reactivation counts'));

echo "REVIEWS Stripe price provisioning (fake API)\n";
$calls = [];
$state = ['products' => [], 'prices' => []];
$fake = function (string $m, string $p, array $params = []) use (&$calls, &$state) {
    $calls[] = "$m $p";
    if ($m === 'GET' && $p === '/v1/prices') {
        $key = $params['lookup_keys'][0] ?? '';
        return ['data' => isset($state['prices'][$key]) ? [['id' => $state['prices'][$key]]] : []];
    }
    if ($m === 'GET' && str_starts_with($p, '/v1/products/')) {
        $id = urldecode(substr($p, 14));
        if (!isset($state['products'][$id])) throw new RuntimeException('no such product');
        return ['id' => $id];
    }
    if ($m === 'POST' && $p === '/v1/products') { $state['products'][$params['id']] = $params; return ['id' => $params['id']]; }
    if ($m === 'POST' && $p === '/v1/prices') {
        if (isset($state['prices'][$params['lookup_key']])) throw new RuntimeException('lookup_key in use');
        $state['prices'][$params['lookup_key']] = 'price_' . count($state['prices']);
        $state['last_price'] = $params;
        return ['id' => $state['prices'][$params['lookup_key']]];
    }
    throw new RuntimeException("unexpected $m $p");
};
$planRow = ['id' => 4, 'slug' => 'reviews', 'name' => 'REVIEWS', 'description' => 'Reviews only',
    'price_monthly' => 24.99, 'price_quarterly' => 67.99, 'price_yearly' => 249.90];
$first = StripeService::ensurePrice($planRow, 'monthly', $fake, false);
$postsAfterFirst = count(array_filter($calls, fn($c) => str_starts_with($c, 'POST')));
$second = StripeService::ensurePrice($planRow, 'monthly', $fake, false);
check('first signup creates the product and price, second creates nothing',
    $first === $second && $first !== null
    && count(array_filter($calls, fn($c) => str_starts_with($c, 'POST'))) === $postsAfterFirst
    && $postsAfterFirst === 2);
check('monthly price is 2499 cents, recurring monthly',
    $state['last_price']['unit_amount'] === 2499
    && $state['last_price']['recurring'] === ['interval' => 'month', 'interval_count' => 1]);
StripeService::ensurePrice($planRow, 'quarterly', $fake, false);
check('quarterly is its own price: 6799 every three months, same product',
    $state['last_price']['unit_amount'] === 6799
    && $state['last_price']['recurring'] === ['interval' => 'month', 'interval_count' => 3]
    && count($state['products']) === 1);
StripeService::ensurePrice($planRow, 'yearly', $fake, false);
check('yearly is 24990 a year', $state['last_price']['unit_amount'] === 24990
    && $state['last_price']['recurring'] === ['interval' => 'year', 'interval_count' => 1]);
// Race: lookup misses, then Stripe refuses the duplicate lookup_key.
$raceCalls = 0;
$race = function (string $m, string $p, array $params = []) use (&$raceCalls) {
    if ($m === 'GET' && $p === '/v1/prices') return ['data' => ++$raceCalls > 1 ? [['id' => 'price_winner']] : []];
    if ($m === 'GET') return ['id' => 'prod_x'];
    throw new RuntimeException('lookup_key already in use');
};
check('a concurrent signup race reads the winning price',
    StripeService::ensurePrice($planRow, 'monthly', $race, false) === 'price_winner');
check('a changed price gets a new lookup key rather than reusing the old amount',
    StripeService::priceLookupKey($planRow, 'monthly')
    !== StripeService::priceLookupKey(['id' => 4, 'slug' => 'reviews', 'price_monthly' => 29.99], 'monthly'));
check('checkout falls back to inline price_data if the key cannot write prices',
    str_contains(file_get_contents(__DIR__ . '/../app/Services/StripeService.php'), 'price_data'));

$paypal = \App\Services\PayPalService::planPayload($planRow, 'quarterly', null, 'PROD-DEMO', 14);
check('PayPal provisions REVIEWS generically: $0 trial, then $67.99 a quarter',
    $paypal['billing_cycles'][0]['tenure_type'] === 'TRIAL'
    && (float)$paypal['billing_cycles'][0]['pricing_scheme']['fixed_price']['value'] === 0.0
    && (float)$paypal['billing_cycles'][1]['pricing_scheme']['fixed_price']['value'] === 67.99);

echo "REVIEWS marketing\n";
\App\Core\View::$base = __DIR__ . '/../app/Views';
$render = function (string $view, array $vars = []) {
    extract($vars, EXTR_SKIP);
    ob_start();
    require __DIR__ . '/../app/Views/' . $view . '.php';
    return ob_get_clean();
};
$landing = $render('marketing/google_reviews', ['reviewsPlan' => $planRow + ['max_locations' => 1]]);
check('landing page leads with the price, one location and the trial',
    str_contains($landing, '$24.99') && str_contains($landing, 'one location')
    && str_contains($landing, '14-day') && str_contains($landing, '/signup?plan=reviews')
    && str_contains($landing, '67.99') && str_contains($landing, '249.90'));
check('landing page separates today from Google approval, with no date promised',
    str_contains($landing, 'Works today') && str_contains($landing, 'Switches on with Google')
    && str_contains($landing, "aren't live today") && !preg_match('/monitoring is live|live monitoring/i', $landing));
check('landing page makes no ranking, free-forever or clicks-are-reviews claim',
    !preg_match('/guarantee[ds]? (you|your|a)? ?(top|#1|ranking|more reviews)/i', $landing)
    && !str_contains(strtolower($landing), 'no monthly fees')
    && str_contains($landing, "Clicks aren't reviews"));
preg_match_all('/<script type="application\/ld\+json">(.*?)<\/script>/s', $landing, $ld);
$schemaOk = count($ld[1]) === 2;
$types = [];
foreach ($ld[1] as $json) {
    $d = json_decode($json, true);
    if (!is_array($d)) { $schemaOk = false; continue; }
    $types[] = $d['@type'] ?? '';
    if (isset($d['aggregateRating']) || isset($d['review'])) $schemaOk = false;
    if (($d['@type'] ?? '') === 'Product') {
        $schemaOk = $schemaOk && $d['offers'][0]['price'] === '24.99' && count($d['offers']) === 3;
    }
    if (($d['@type'] ?? '') === 'FAQPage') {
        foreach ($d['mainEntity'] as $q) {
            // Schema text has to be the visible text.
            if (!str_contains($landing, htmlspecialchars($q['name'], ENT_QUOTES, 'UTF-8'))
                && !str_contains($landing, $q['name'])) $schemaOk = false;
        }
    }
}
check('Product/Offer and FAQ schema parse, match the page, invent no rating',
    $schemaOk && $types === ['Product', 'FAQPage']);
check('FAQ covers hardware, gating, monitoring timing and upgrading',
    count(ReviewsPlanContent::faqs()) >= 7
    && str_contains($landing, 'Do I need to buy any hardware')
    && str_contains($landing, 'Is this review gating?')
    && str_contains($landing, 'When does Google monitoring start?')
    && str_contains($landing, 'keep my data'));
$tap = ComparisonData::get('tapfive');
check('TapFive comparison is dated and uses only the logged-in check',
    str_contains($tap['checked_note'], 'December 20, 2026')
    && str_contains(json_encode($tap), '$47') && str_contains(json_encode($tap), '$19.95')
    && str_contains(json_encode($tap), '100 SMS') && str_contains(json_encode($tap), '100 AI drafts')
    && !preg_match('/100 (SMS owner alerts|AI drafts) (a|per) month/', json_encode($tap)));
check('TapFive gets credit for hardware, SMS and live monitoring',
    str_contains(implode(' ', $tap['they_win']), 'hardware is real')
    && str_contains(implode(' ', $tap['they_win']), 'SMS owner alerts')
    && str_contains(implode(' ', $tap['they_win']), 'monitoring works today'));
$compare = $render('marketing/compare', ['c' => $tap, 'others' => []]);
check('TapFive page does not borrow stamp-balance switching copy',
    !str_contains($compare, 'Stamp balances do not transfer')
    && str_contains($compare, 'December 20, 2026') && str_contains($compare, 'plan=reviews'));
check('merchant feature count is 86 (internal tools excluded)', FeatureCatalog::merchantCount() === 86);
$home = file_get_contents(__DIR__ . '/../app/Controllers/HomeController.php');
check('sitemap carries the landing page and the comparison',
    str_contains($home, "'google-reviews'") && str_contains($home, "ComparisonData::all()"));
$seo = file_get_contents(__DIR__ . '/../app/Views/partials/seo.php');
check('aggregate offer counts four plans', str_contains($seo, "'offerCount' => 4"));
$pricingView = file_get_contents(__DIR__ . '/../app/Views/marketing/pricing.php');
check('pricing keeps three loyalty cards and excludes REVIEWS from the ROI calculator',
    str_contains($pricingView, '$loyaltyPlans') && substr_count($pricingView, 'foreach ($loyaltyPlans') === 2
    && str_contains($pricingView, 'reviews_plan_card'));
foreach (['marketing/home' => '/google-reviews', 'marketing/features' => '/google-reviews',
          'marketing/google_maps' => '/google-reviews', 'layouts/main' => '/google-reviews'] as $view => $link) {
    check("$view links to REVIEWS", str_contains(file_get_contents(__DIR__ . "/../app/Views/$view.php"), $link));
}
// Internal links on the new page resolve to registered routes.
preg_match_all('/href="(\/[a-z0-9\-\/]*)[?"]/', $landing, $links);
$dead = [];
foreach (array_unique($links[1]) as $link) {
    $ok = in_array($link, $patterns, true);
    if (!$ok) foreach ($patterns as $p) {
        if (preg_match('#^' . preg_replace('/\{[^}]+\}/', '[^/]+', $p) . '$#', $link)) { $ok = true; break; }
    }
    if (!$ok) $dead[] = $link;
}
check('every internal link on /google-reviews resolves (' . implode(',', $dead) . ')', $dead === []);

echo "REVIEWS signup and onboarding\n";
$signup = $render('auth/signup');
$_GET = ['plan' => 'reviews', 'interval' => 'yearly'];
$signupReviews = $render('auth/signup');
$_GET = [];
check('signup carries the plan and the interval, and says what REVIEWS is',
    str_contains($signupReviews, 'value="reviews"') && str_contains($signupReviews, 'value="yearly"')
    && str_contains($signupReviews, 'REVIEWS plan — $249.90/year') && !str_contains($signup, 'REVIEWS plan —'));
$auth = file_get_contents(__DIR__ . '/../app/Controllers/AuthController.php');
check('signup validates the plan against active plans, not a hard-coded three',
    str_contains($auth, "is_active=1', [\$wanted]") && !str_contains($auth, "['lite', 'growth', 'premium']"));
$ob = file_get_contents(__DIR__ . '/../app/Controllers/OnboardingController.php');
check('onboarding sends each plan through the setup it needs, either way round',
    str_contains($ob, 'function review()') && str_contains($ob, "'review_done'")
    && str_contains($ob, "'setup'] = 'reviews'") && str_contains($ob, "'setup'] = 'program'")
    && str_contains($ob, 'validateReviewUrl') && str_contains($ob, "input('skip')"));
check('review setup route registered', str_contains($routesPhp2, "'/onboarding/review'"));

echo "REVIEWS admin tracking\n";
check('plan moves classify REVIEWS by what it is, not by price',
    AdminReviewsService::classify('reviews', 'growth') === 'reviews_upgrade'
    && AdminReviewsService::classify('growth', 'reviews') === 'into_reviews'
    && AdminReviewsService::classify('reviews', 'lite') === 'reviews_to_lite'
    && AdminReviewsService::classify(null, 'reviews') === 'new'
    && AdminReviewsService::classify('lite', 'premium') === 'upgrade'
    && AdminReviewsService::classify('premium', 'lite') === 'downgrade');
$admin = file_get_contents(__DIR__ . '/../app/Controllers/AdminController.php');
check('admin reviews pages sit behind the super-admin guard',
    preg_match('/function reviews\(\): void\s*\{\s*\$this->guard\(\);/', $admin) === 1
    && preg_match('/function reviewsCsv\(\): void\s*\{\s*\$this->guard\(\);/', $admin) === 1
    && str_contains($admin, "requireRole(['super_admin'])"));
$svc = file_get_contents(__DIR__ . '/../app/Services/AdminReviewsService.php');
check('admin queries never read customers, feedback text or review text',
    !preg_match('/JOIN customers|FROM customers|f\.comment|comment,|reviewer_name/', $svc)
    && str_contains($svc, 'owner_email'));
check('sort options are a whitelist, not request text in ORDER BY',
    str_contains($svc, 'self::SORTS[$sort] ??') && str_contains($admin, 'isset(AdminReviewsService::SORTS[$sort])'));
foreach (['StripeService', 'PayPalService', 'TrialBillingService'] as $s) {
    check("$s records the plan change it just made",
        str_contains(file_get_contents(__DIR__ . "/../app/Services/$s.php"), 'recordPlanChange'));
}
check('Places calls are counted where every call goes through',
    substr_count(file_get_contents(__DIR__ . '/../app/Services/ReviewSnapshotService.php'), "recordApiCall('places'") === 3);
$csv = AdminReviewsService::csvCells([['name' => 'Demo', 'slug' => 'demo', 'owner_email' => 'o@example.com',
    'plan_name' => 'REVIEWS', 'sub_status' => 'trialing', 'billing_interval' => 'monthly',
    'trial_ends_at' => '2027-01-03', 'locations' => 1, 'place_id_set' => 1, 'review_link_set' => 0,
    'asks_30' => 4, 'clicks_30' => 1, 'click_rate_30' => 25.0, 'feedback_30' => 2, 'alerts_open' => 1,
    'alerts_on' => true, 'google_status' => null, 'ai_used' => 0, 'ai_limit' => 50,
    'customers_kept' => 0, 'last_activity' => null]]);
check('admin CSV labels clicks as clicks and carries the AI allowance',
    str_contains(implode(' ', $csv[0]), 'Google link clicks') && $csv[1][18] === 50);
$adminView = file_get_contents(__DIR__ . '/../app/Views/admin/reviews.php');
check('admin page is honest about when tracking started',
    str_contains($adminView, 'not tracked yet') && str_contains($adminView, "Clicks are Google-link clicks"));
