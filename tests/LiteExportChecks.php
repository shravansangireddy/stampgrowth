<?php
/**
 * LITE CSV export + live-vs-setup block (build 20261224h): customer-list
 * export split out of advanced_stats into customer_export (every
 * stamp-card plan, REVIEWS still locked out), and the honest
 * live-vs-setup disclosure shared by /, /features and /pricing.
 */
echo "LITE export + live-vs-setup (20261224h)\n";

$read = static fn(string $rel): string => file_get_contents(__DIR__ . '/../' . $rel);
$matrix = \App\Services\PlanService::FEATURE_MATRIX;

// --- Plan matrix: export on stamp-card plans, off on REVIEWS. ---
check('export: LITE/GROWTH/PREMIUM include customer_export, REVIEWS does not',
    ($matrix['lite']['customer_export'] ?? null) === '1'
    && ($matrix['growth']['customer_export'] ?? null) === '1'
    && ($matrix['premium']['customer_export'] ?? null) === '1'
    && ($matrix['reviews']['customer_export'] ?? null) === '0');
check('export: advanced_stats unchanged (LITE 0, GROWTH/PREMIUM 1, REVIEWS 0)',
    ($matrix['lite']['advanced_stats'] ?? null) === '0'
    && ($matrix['growth']['advanced_stats'] ?? null) === '1'
    && ($matrix['premium']['advanced_stats'] ?? null) === '1'
    && ($matrix['reviews']['advanced_stats'] ?? null) === '0');
check('export: missing plan_features row defaults from matrix (pre-migration safe)',
    \App\Services\PlanService::defaultFeature('lite', 'customer_export') === '1'
    && \App\Services\PlanService::defaultFeature('growth', 'customer_export') === '1'
    && \App\Services\PlanService::defaultFeature('reviews', 'customer_export') === '0'
    && in_array('customer_export', \App\Services\PlanService::DEFAULTED_FEATURES, true));

// --- Controller: gated on customer_export, scoped to own business. ---
$dash = $read('app/Controllers/DashboardController.php');
$start = strpos($dash, 'function exportCustomersCsv');
$export = substr($dash, $start, strpos($dash, "\n    }", $start) - $start);
check('export: controller guards customer_export, not advanced_stats',
    str_contains($export, "guardFeature((int)\$biz['id'], 'customer_export', 'CSV export')")
    && !str_contains($export, 'advanced_stats'));
check('export: rows scoped to the signed-in business only',
    str_contains($export, 'WHERE bc.business_id=?')
    && str_contains($export, "[(int)\$biz['id']]"));
check('export: REVIEWS refused at route map (loyalty first)',
    (\App\Services\PlanAccessService::ROUTES['/dashboard/customers/export.csv'] ?? null) === ['loyalty_program', 'customers']);
check('export: download button on Customers page (reachable without stats)',
    str_contains($read('app/Views/dashboard/customers.php'), 'href="/dashboard/customers/export.csv"'));

// --- Pricing/seed/migration agree. ---
check('export: pricing lists customer_export even before migration 019',
    str_contains($read('app/Controllers/HomeController.php'), "'customer_export'")
    && str_contains($read('app/Controllers/HomeController.php'), 'FEATURE_MATRIX[$slug]'));
check('export: seed + migration 019 carry customer_export rows',
    substr_count($read('database/seed.sql'), "'customer_export'") >= 4
    && str_contains($read('database/migrations/019_customer_export.sql'), "'customer_export'"));
check('export: feature catalog no longer tags CSV export GROWTH+',
    str_contains($read('app/Services/FeatureCatalog.php'), "'Customer CSV export'")
    && !str_contains($read('app/Services/FeatureCatalog.php'), "email tools.', 'GROWTH+'"));

// --- Copy: no page says LITE cannot export. ---
$copy = $read('app/Views/marketing/faq.php') . $read('app/Views/marketing/terms.php')
    . $read('app/Views/marketing/privacy.php') . $read('app/Views/marketing/features.php')
    . $read('app/Views/auth/signup.php');
check('copy: export included on every stamp-card plan, no LITE exclusion left',
    str_contains($copy, 'every stamp-card plan')
    && !str_contains($copy, 'LITE does not include')
    && !str_contains($copy, 'CSV export on GROWTH+')
    && !str_contains($copy, 'export is included on GROWTH and PREMIUM'));

// --- Live-vs-setup block: shared partial on the three pages, honest. ---
foreach (['home', 'features', 'pricing'] as $page) {
    check("live-vs-setup: partial included on /$page",
        str_contains($read("app/Views/marketing/$page.php"), "partial('partials/live_vs_setup')"));
}
$block = $read('app/Views/partials/live_vs_setup.php');
check('live-vs-setup: both headings + list markup, aria-labelledby',
    str_contains($block, 'Live on day one') && str_contains($block, 'In setup — not live yet')
    && str_contains($block, 'aria-labelledby="live-vs-setup-heading"')
    && substr_count($block, '<li>') >= 10);
check('live-vs-setup: honest limits (wallet demo, SMS trial, Google pending, no POS)',
    str_contains($block, 'demo mode') && str_contains($block, 'verified numbers')
    && str_contains($block, 'switched off until Google approves')
    && str_contains($block, 'POS sync: not supported'));
check('live-vs-setup: no lock-screen or wallet-live overpromise',
    !str_contains($block, 'lock screen') && !str_contains($block, 'Add to Apple Wallet')
    && str_contains($block, 'web push for customers who opt in'));
