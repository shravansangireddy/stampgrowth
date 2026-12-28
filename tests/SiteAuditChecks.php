<?php
/**
 * Website Site Audit (build 20261227a): subscribed-members-only gate,
 * SSRF protection, crawl checks + weighted score, tenant isolation and
 * honest marketing. Adapted from the Next.js sprint spec to PHP/MySQL.
 */
echo "Site Audit (20261227a)\n";

use App\Services\SiteAuditService as SA;

$read = static fn(string $rel): string => file_get_contents(__DIR__ . '/../' . $rel);
$now = strtotime('2026-12-27 12:00:00');

// --- Subscription gate: trialing/active on any paid plan only. ---
foreach (['reviews', 'lite', 'growth', 'premium'] as $slug) {
    check("gate: active $slug member allowed",
        SA::subscriptionAllowsAudit(['plan_slug' => $slug, 'status' => 'active'], $now));
    check("gate: trialing $slug member allowed (14-day card-upfront trial counts)",
        SA::subscriptionAllowsAudit(['plan_slug' => $slug, 'status' => 'trialing',
            'trial_ends_at' => '2027-01-05 00:00:00'], $now));
}
foreach (['past_due', 'canceled', 'read_only', 'incomplete', ''] as $status) {
    check("gate: status '$status' locked",
        !SA::subscriptionAllowsAudit(['plan_slug' => 'growth', 'status' => $status], $now));
}
check('gate: no subscription locked', !SA::subscriptionAllowsAudit(null, $now));
check('gate: expired trial locked even before status flips',
    !SA::subscriptionAllowsAudit(['plan_slug' => 'lite', 'status' => 'trialing',
        'trial_ends_at' => '2026-12-20 00:00:00'], $now));
check('gate: unknown plan locked',
    !SA::subscriptionAllowsAudit(['plan_slug' => 'free', 'status' => 'active'], $now));

// --- Plan matrix: feature on all four plans, code-defaulted. ---
$matrix = \App\Services\PlanService::FEATURE_MATRIX;
check('matrix: site_audit = 1 on REVIEWS/LITE/GROWTH/PREMIUM',
    ($matrix['reviews']['site_audit'] ?? null) === '1'
    && ($matrix['lite']['site_audit'] ?? null) === '1'
    && ($matrix['growth']['site_audit'] ?? null) === '1'
    && ($matrix['premium']['site_audit'] ?? null) === '1');
check('matrix: missing row defaults from code (pre-migration pricing/gate)',
    \App\Services\PlanService::defaultFeature('lite', 'site_audit') === '1'
    && \App\Services\PlanService::defaultFeature('reviews', 'site_audit') === '1'
    && in_array('site_audit', \App\Services\PlanService::DEFAULTED_FEATURES, true));
check('routes: dashboard site-audit patterns gated on site_audit',
    (\App\Services\PlanAccessService::ROUTES['/dashboard/site-audit'] ?? null) === ['site_audit', 'site_audit']
    && (\App\Services\PlanAccessService::ROUTES['/dashboard/site-audit/sites/{id}/run'] ?? null) === ['site_audit', 'site_audit']);
$controller = $read('app/Controllers/SiteAuditController.php');
$service = $read('app/Services/SiteAuditService.php');
check('gate: controller locked page + service re-checks access before crawling',
    str_contains($controller, "'locked' => true")
    && str_contains($read('app/Views/dashboard/site_audit.php'), 'Site Audit is for subscribed members')
    && str_contains($service, 'self::accessForBusiness($businessId)'));
check('gate: admin read-only view, no run/add for admin',
    str_contains($controller, "'adminView' => true") && str_contains($controller, 'read-only'));

// --- SSRF: schemes, hosts, IPs, DNS answers. ---
check('ssrf: normalize adds https, strips fragment/default port',
    SA::normalizeUrl('Example.COM/path#frag') === 'https://example.com/path'
    && SA::normalizeUrl('https://example.com:443/') === 'https://example.com/');
check('ssrf: non-http schemes and credential URLs refused',
    SA::normalizeUrl('file:///etc/passwd') === null
    && SA::normalizeUrl('gopher://example.com/') === null
    && SA::normalizeUrl('https://user:pass@example.com/') === null);
check('ssrf: odd ports refused', SA::normalizeUrl('https://example.com:22/') === null);
foreach (['localhost', 'foo.localhost', 'printer.local', 'db.internal', 'metadata.google.internal', 'intranet'] as $host) {
    check("ssrf: host $host blocked", SA::hostBlocked($host));
}
foreach (['127.0.0.1', '10.0.0.5', '192.168.1.1', '172.16.0.1', '169.254.169.254', '::1', '0.0.0.0'] as $ip) {
    check("ssrf: IP $ip not public", !SA::isPublicIp($ip));
}
check('ssrf: public IP allowed', SA::isPublicIp('93.184.216.34'));
check('ssrf: literal private IP URL refused',
    SA::fetchableIp('http://169.254.169.254/latest/meta-data/') === null
    && SA::fetchableIp('http://127.0.0.1/admin') === null);
check('ssrf: DNS answer with any private address refused (rebinding)',
    SA::resolvePublicIp('example.com', fn() => ['93.184.216.34', '10.0.0.1']) === null);
check('ssrf: DNS public answer pinned',
    SA::resolvePublicIp('example.com', fn() => ['93.184.216.34']) === '93.184.216.34');
check('ssrf: unresolvable host refused', SA::resolvePublicIp('example.com', fn() => []) === null);
check('ssrf: fetch pins DNS and revalidates redirects',
    str_contains($service, 'CURLOPT_RESOLVE')
    && str_contains($service, 'MAX_REDIRECTS')
    && str_contains($service, 'self::fetchableIp($current)'));

// --- Parsing fixtures. ---
$html = '<html><head><title>  Joe\'s Pizza &amp; Pasta </title>'
    . '<meta name="description" content="Best pizza in town">'
    . '</head><body><h1>Welcome</h1><h1>Again</h1>'
    . '<a href="/menu">Menu</a><a href="about.html">About</a>'
    . '<a href="https://other.example/x">Ext</a><a href="mailto:a@b.c">Mail</a>'
    . '<a href="#top">Top</a></body></html>';
$parsed = SA::parsePage($html, 'https://joes.example/');
check('parse: title/meta/h1/links extracted',
    $parsed['title'] === "Joe's Pizza & Pasta"
    && $parsed['meta'] === 'Best pizza in town'
    && $parsed['h1'] === 2
    && in_array('https://joes.example/menu', $parsed['links'], true)
    && in_array('https://joes.example/about.html', $parsed['links'], true)
    && !in_array('mailto:a@b.c', $parsed['links'], true));
$bare = SA::parsePage('<html><body><p>hi</p></body></html>', 'https://joes.example/');
check('parse: missing title/meta/h1 read as missing',
    $bare['title'] === null && $bare['meta'] === null && $bare['h1'] === 0);
check('urls: relative resolution incl. ../ and query',
    SA::absoluteUrl('../up', 'https://a.example/x/y/page') === 'https://a.example/x/up'
    && SA::absoluteUrl('?q=1', 'https://a.example/x') === 'https://a.example/x?q=1'
    && SA::absoluteUrl('javascript:alert(1)', 'https://a.example/') === null);
check('urls: www and bare host are the same site, others are not',
    SA::sameSite('https://www.a.example/', 'https://a.example/menu')
    && !SA::sameSite('https://a.example/', 'https://b.example/'));
check('robots: disallow rules for * parsed and honoured',
    SA::robotsDisallowed("User-agent: *\nDisallow: /private/\n\nUser-agent: OtherBot\nDisallow: /nope\n") === ['/private/']
    && !SA::robotsAllows(['/private/'], 'https://a.example/private/x')
    && SA::robotsAllows(['/private/'], 'https://a.example/menu'));

// --- Checks + weighted score. ---
$clean = SA::analyze([
    ['url' => 'https://a.example/', 'status' => 200, 'title' => 'Home', 'meta' => 'Welcome', 'h1' => 1],
    ['url' => 'https://a.example/menu', 'status' => 200, 'title' => 'Menu', 'meta' => 'Our menu', 'h1' => 1],
], ['https' => true, 'sitemap' => true, 'robots' => true]);
check('score: clean site scores 100 with no issues', $clean['score'] === 100 && $clean['issues'] === []);

$dirty = SA::analyze([
    ['url' => 'http://a.example/', 'status' => 200, 'title' => null, 'meta' => null, 'h1' => 0],
    ['url' => 'http://a.example/gone', 'status' => 404, 'title' => null, 'meta' => null, 'h1' => 0],
    ['url' => 'http://a.example/a', 'status' => 200, 'title' => 'Same', 'meta' => 'Same meta', 'h1' => 2],
    ['url' => 'http://a.example/b', 'status' => 200, 'title' => 'Same', 'meta' => 'Same meta', 'h1' => 1],
], ['https' => false, 'sitemap' => false, 'robots' => false]);
// 100 -10 https -5 sitemap -3 robots -5 broken -4 title -2 meta -3 h1
//     -3x2 dup title -2x2 dup meta -1 multi h1 = 100-43 = 57
check('score: weighted deductions with published weights', $dirty['score'] === 57);
$keys = array_count_values(array_column($dirty['issues'], 'key'));
check('checks: every v1 check fires on the dirty fixture',
    ($keys['broken_link'] ?? 0) === 1 && ($keys['non_https'] ?? 0) === 1
    && ($keys['missing_title'] ?? 0) === 1 && ($keys['duplicate_title'] ?? 0) === 2
    && ($keys['missing_meta'] ?? 0) === 1 && ($keys['duplicate_meta'] ?? 0) === 2
    && ($keys['missing_h1'] ?? 0) === 1 && ($keys['missing_sitemap'] ?? 0) === 1
    && ($keys['missing_robots'] ?? 0) === 1);
$severities = array_column($dirty['issues'], 'severity', 'key');
check('checks: severities grouped critical/warning/notice',
    $severities['broken_link'] === 'critical' && $severities['missing_title'] === 'warning'
    && $severities['missing_robots'] === 'notice');
$many = [];
for ($i = 0; $i < 20; $i++) $many[] = ['url' => "https://a.example/$i", 'status' => 500, 'title' => null, 'meta' => null, 'h1' => 0];
$capped = SA::analyze($many, ['https' => true, 'sitemap' => true, 'robots' => true]);
check('score: per-type cap stops one mistake zeroing the site', $capped['score'] === 75);

// --- Rate limits. ---
check('limits: daily cap and cooldown enforced',
    SA::rateLimitError(['today' => SA::MAX_RUNS_PER_DAY, 'seconds_since_last' => 9999]) !== null
    && SA::rateLimitError(['today' => 1, 'seconds_since_last' => 5]) !== null
    && SA::rateLimitError(['today' => 1, 'seconds_since_last' => 3600]) === null);
check('limits: crawl caps are bounded for shared hosting',
    SA::MAX_PAGES === 25 && SA::MAX_DEPTH === 3 && SA::REQUEST_TIMEOUT <= 10);

// --- Tenant isolation: every read/write carries business_id. ---
check('tenant: sites/runs/issues/pages queries scoped by business_id',
    str_contains($service, 'WHERE s.business_id=?')
    && str_contains($service, 'r.id=? AND r.business_id=?')
    && str_contains($service, 'i.run_id=? AND r.business_id=?')
    && str_contains($service, 'p.run_id=? AND r.business_id=?')
    && str_contains($service, 'WHERE id=? AND business_id=?'));
check('tenant: delete scoped to own business',
    str_contains($controller, 'DELETE FROM site_audit_sites WHERE id=? AND business_id=?'));

// --- Migration/schema/seed agree. ---
$migration = $read('database/migrations/021_site_audit.sql');
check('db: migration 021 creates 4 tables + plan rows, idempotent',
    substr_count($migration, 'CREATE TABLE IF NOT EXISTS site_audit_') === 4
    && str_contains($migration, 'INSERT IGNORE INTO plan_features')
    && str_contains($migration, "'site_audit'"));
check('db: schema.sql synced, seed carries all four plans',
    substr_count($read('database/schema.sql'), 'CREATE TABLE IF NOT EXISTS site_audit_') === 4
    && substr_count($read('database/seed.sql'), "'site_audit'") >= 4);

// --- Marketing: honest, priced, counted. ---
$landing = $read('app/Views/marketing/site_audit.php');
check('marketing: subscribed-members framing with actual prices',
    str_contains($landing, 'For subscribed members, enabled on request')
    && str_contains($landing, "'24.99'") && str_contains($landing, "'9.99'")
    && str_contains($landing, "'29.99'") && str_contains($landing, "'79.99'")
    && str_contains($landing, '14-day free trial'));
check('marketing: no keyword/backlink/GSC claims, later work labelled',
    str_contains($landing, 'later work')
    && !str_contains($landing, 'track your keywords')
    && !str_contains($landing, 'backlink profile'));
check('marketing: nav More, footer, sitemap, live-vs-setup, pricing fallback',
    str_contains($read('app/Views/layouts/main.php'), 'href="/site-audit"')
    && str_contains($read('app/Controllers/HomeController.php'), "'site-audit'")
    && str_contains($read('app/Views/partials/live_vs_setup.php'), 'enabled by our team on request')
    && str_contains($read('app/Controllers/HomeController.php'), "'customer_export', 'site_audit'"));
check('marketing: dashboard nav for both loyalty and REVIEWS shops',
    substr_count($read('app/Views/layouts/app.php'), "'/dashboard/site-audit'") === 2);
check('count: 86 merchant of 96 total with Site Audit catalogued',
    \App\Services\FeatureCatalog::merchantCount() === 86
    && \App\Services\FeatureCatalog::totalCount() === 96
    && str_contains($read('app/Controllers/HomeController.php'), '86 merchant features'));


// --- 20261227b: Super Admin enable per business, default OFF. ---
echo "Site Audit admin-enable (20261227b)\n";
$active = ['plan_slug' => 'growth', 'status' => 'active'];
$trial = ['plan_slug' => 'reviews', 'status' => 'trialing', 'trial_ends_at' => '2027-01-05 00:00:00'];
check('gate matrix: subscribed + enabled = allowed',
    SA::accessState($active, true, $now) === 'allowed'
    && SA::accessState($trial, true, $now) === 'allowed');
check('gate matrix: subscribed + not enabled = not_enabled (default off)',
    SA::accessState($active, false, $now) === 'not_enabled'
    && SA::accessState($trial, false, $now) === 'not_enabled');
check('gate matrix: not subscribed + enabled = not_subscribed (enable alone never opens)',
    SA::accessState(['plan_slug' => 'growth', 'status' => 'past_due'], true, $now) === 'not_subscribed'
    && SA::accessState(['plan_slug' => 'growth', 'status' => 'canceled'], true, $now) === 'not_subscribed'
    && SA::accessState(null, true, $now) === 'not_subscribed');
check('gate matrix: neither condition = not_subscribed (billing first)',
    SA::accessState(null, false, $now) === 'not_subscribed'
    && SA::accessState(['plan_slug' => 'lite', 'status' => 'trialing',
        'trial_ends_at' => '2026-12-20 00:00:00'], true, $now) === 'not_subscribed');
check('gate: enabled flag read from businesses, absent column fails closed',
    str_contains($service, 'SELECT site_audit_enabled FROM businesses WHERE id=?')
    && str_contains($service, 'pre-migration or DB hiccup: fail closed'));
check('gate: route layer refuses writes, page renders locked reason',
    str_contains($read('app/Services/PlanAccessService.php'), "SiteAuditService::canUse")
    && str_contains($read('app/Services/PlanAccessService.php'), "if (\$pattern === '/dashboard/site-audit') return;")
    && str_contains($read('app/Services/PlanAccessService.php'), 'Site Audit writes fail closed'));
$dash = $read('app/Views/dashboard/site_audit.php');
check('locked: not-enabled reason has contact CTA and no upgrade push',
    str_contains($dash, "Site Audit isn't enabled for your business yet")
    && str_contains($dash, 'Contact support to enable Site Audit')
    && str_contains($dash, "(\$lockReason ?? '') === 'not_enabled'")
    && str_contains($controller, "'lockReason' => \$access"));
check('locked: not-subscribed reason keeps billing/pricing path',
    str_contains($dash, 'Site Audit is for subscribed members')
    && str_contains($dash, 'href="/dashboard/billing"')
    && str_contains($dash, 'enabled by our team on request'));
$m022 = $read('database/migrations/022_site_audit_admin_enable.sql');
check('db: migration 022 adds default-off column idempotently, enables nobody',
    str_contains($m022, 'site_audit_enabled TINYINT(1) NOT NULL DEFAULT 0')
    && str_contains($m022, 'information_schema.COLUMNS')
    && !preg_match('/UPDATE businesses SET site_audit_enabled\s*=\s*1/i', $m022)
    && str_contains($m022, 'enabled on request'));
check('db: schema synced default off, seed label updated',
    str_contains($read('database/schema.sql'), 'site_audit_enabled TINYINT(1) NOT NULL DEFAULT 0')
    && substr_count($read('database/seed.sql'), 'enabled on request') >= 4);
$admin = $read('app/Controllers/AdminController.php');
check('admin: toggle is super-admin only, CSRF, explicit value, audit-logged',
    str_contains($admin, 'function businessSiteAuditToggle')
    && str_contains($admin, "Csrf::guard();\n        \$this->guard();")
    && str_contains($admin, "input('enabled') === '1' ? 1 : 0")
    && str_contains($admin, 'admin.site_audit_enabled')
    && str_contains($admin, 'admin.site_audit_disabled')
    && str_contains($read('config/routes.php'),
        "\$router->post('/admin/businesses/{id}/site-audit-toggle'"));
check('admin: list + detail show switch state and subscription together',
    str_contains($read('app/Views/admin/businesses.php'), 'site-audit-toggle')
    && str_contains($read('app/Views/admin/businesses.php'), '<th>Site Audit</th>')
    && str_contains($read('app/Views/admin/business_view.php'), 'Super Admin switch')
    && str_contains($read('app/Views/admin/business_view.php'), 'only when both are on'));
check('marketing: enabled-on-request wording, no auto-included claim',
    str_contains($landing, 'off by default')
    && str_contains($landing, 'Available on every plan, enabled on request')
    && !str_contains($landing, 'Included for subscribed members')
    && !str_contains($landing, 'included with your StampGrowth plan')
    && str_contains($read('app/Services/FeatureCatalog.php'), 'enabled by our team on request')
    && str_contains($read('app/Controllers/HomeController.php'), 'Enabled on Request'));
check('marketing: REVIEWS pricing card names Website Site Audit',
    str_contains($read('app/Views/partials/reviews_plan_card.php'), '✓ Website Site Audit')
    && str_contains($read('app/Views/partials/reviews_plan_card.php'), 'enabled by our team on request'));
check('count: still 86 merchant of 96 total after admin-enable',
    \App\Services\FeatureCatalog::merchantCount() === 86
    && \App\Services\FeatureCatalog::totalCount() === 96);
