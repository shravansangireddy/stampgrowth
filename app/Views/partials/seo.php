<?php
/**
 * Technical SEO head block (build 20261217a).
 *
 * One place for canonical, robots, Open Graph/Twitter and JSON-LD so every
 * public page agrees with itself. Deliberately NO aggregateRating/review
 * schema — StampGrowth has no public reviews to mark up, and inventing
 * them risks a manual action.
 */
use App\Core\Env;

$seoPath = '/' . trim((string)(parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/'), '/');
if ($seoPath !== '/') $seoPath = rtrim($seoPath, '/');
$seoCanonical = $seoPath === '/' ? rtrim(app_url(''), '/') . '/' : app_url(ltrim($seoPath, '/'));
$seoTitle = $title ?? ($appName ?? 'StampGrowth');
$seoDesc = $metaDescription ?? 'Digital stamp cards for small businesses. No app download — customers collect stamps by QR scan on a mobile web card.';
$seoImage = app_url('assets/brand/og-stampgrowth.png');

// Auth, account and error pages must never compete with marketing pages.
$seoPrivate = ['/login', '/login/2fa', '/forgot-password', '/reset-password',
    '/customer/login', '/customer/login/verify', '/customer/magic',
    '/onboarding', '/my-stores', '/wallet', '/dashboard', '/admin', '/staff'];
$seoNoindex = !empty($noindex) || (http_response_code() >= 400);
foreach ($seoPrivate as $p) {
    if ($seoPath === $p || str_starts_with($seoPath, $p . '/')) $seoNoindex = true;
}
// Customer join pages (/b/{slug}, /j/{slug}) are QR destinations, not
// landing pages: keep them out of the index to avoid thin duplicates.
if (preg_match('#^/(b|j)/#', $seoPath)) $seoNoindex = true;

$seoLabels = [
    '/features' => 'Features', '/pricing' => 'Pricing',
    '/referral-program' => 'Referral program', '/google-maps' => 'Google Maps', '/google-reviews' => 'Google reviews plan', '/review-kits' => 'NFC and QR review kits',
    '/faq' => 'FAQ', '/about' => 'About', '/contact' => 'Contact', '/signup' => 'Start free trial',
    '/terms' => 'Terms', '/privacy' => 'Privacy', '/api-docs' => 'API', '/mcp-docs' => 'AI assistant (MCP)',
    '/compare' => 'Compare',
];
$seoCrumbs = [['Home', rtrim(app_url(''), '/') . '/']];
if ($seoPath !== '/') {
    $parts = explode('/', trim($seoPath, '/'));
    if (count($parts) > 1 && in_array($parts[0], ['compare', 'for'], true)) {
        $seoCrumbs[] = $parts[0] === 'compare'
            ? ['Compare', app_url('compare')]
            : ['Features', app_url('features')];
    }
    $seoCrumbs[] = [$seoLabels[$seoPath] ?? trim(preg_replace('/\s*[—|]\s*StampGrowth.*$/u', '', $seoTitle)), $seoCanonical];
}

// Social profiles that actually exist (build 20261224a); the one list in
// partials/social_links.php feeds footer, contact page and sameAs alike.
$socialUrlsOnly = true;
require __DIR__ . '/social_links.php';
$seoOrg = [
    '@type' => 'Organization', '@id' => app_url('') . '#organization',
    'name' => 'StampGrowth', 'url' => rtrim(app_url(''), '/') . '/',
    'logo' => app_url('assets/brand/stampgrowth-logo.png'),
    'email' => 'stampgrowth@gmail.com',
    // Twilio number supplied by Kalyani 2026-12-28 ("add phone twilio").
    'telephone' => '+1-737-232-4091',
    'parentOrganization' => ['@type' => 'Organization', 'name' => 'VYOM LLC'],
    'areaServed' => ['@type' => 'Country', 'name' => 'United States'],
    'contactPoint' => [
        '@type' => 'ContactPoint', 'contactType' => 'customer support',
        'email' => 'stampgrowth@gmail.com', 'telephone' => '+1-737-232-4091',
        'url' => app_url('contact'),
        'availableLanguage' => 'en',
    ],
    // Address supplied by Kalyani 2026-12-28.
    'address' => [
        '@type' => 'PostalAddress',
        'streetAddress' => '7157 Bentz St',
        'addressLocality' => 'Charlotte',
        'addressRegion' => 'NC',
        'postalCode' => '28269',
        'addressCountry' => 'US',
    ],
    'sameAs' => array_column($socialLinks, 'url'),
    'description' => 'Digital stamp and loyalty cards for independent shops, with QR joining, milestone alerts and automated win-back campaigns.',
];
$seoGraph = [$seoOrg, [
    '@type' => 'WebSite', '@id' => app_url('') . '#website',
    'url' => rtrim(app_url(''), '/') . '/', 'name' => 'StampGrowth',
    'publisher' => ['@id' => app_url('') . '#organization'], 'inLanguage' => 'en-US',
]];
if (!$seoNoindex) {
    $seoGraph[] = [
        '@type' => 'SoftwareApplication', '@id' => app_url('') . '#app',
        'name' => 'StampGrowth', 'applicationCategory' => 'BusinessApplication',
        'applicationSubCategory' => 'Loyalty program software', 'operatingSystem' => 'Web',
        'url' => rtrim(app_url(''), '/') . '/',
        'description' => 'Digital stamp cards customers join by QR in about 10 seconds, with no app download. Milestone push alerts, a 30-day win-back sequence, Google review requests and a referral program.',
        'featureList' => ['QR stamp cards', 'No-app customer cards', 'Milestone notifications',
            '30-day win-back automation', 'Google review requests', 'Referral bonuses',
            'Multiple stores', 'Card designer', 'Campaigns', 'API'],
        'offers' => [
            '@type' => 'AggregateOffer', 'priceCurrency' => 'USD',
            'lowPrice' => '9.99', 'highPrice' => '79.99', 'offerCount' => 4,
            'url' => app_url('pricing'),
        ],
        'publisher' => ['@id' => app_url('') . '#organization'],
    ];
    if (count($seoCrumbs) > 1) {
        $seoGraph[] = [
            '@type' => 'BreadcrumbList',
            'itemListElement' => array_values(array_map(
                fn($i, $c) => ['@type' => 'ListItem', 'position' => $i + 1, 'name' => $c[0], 'item' => $c[1]],
                array_keys($seoCrumbs), $seoCrumbs)),
        ];
    }
}
$seoBing = trim((string)Env::get('BING_SITE_VERIFICATION', ''));
?>
<link rel="canonical" href="<?= e($seoCanonical) ?>">
<meta name="robots" content="<?= $seoNoindex ? 'noindex, follow' : 'index, follow, max-image-preview:large, max-snippet:-1' ?>">
<?php if ($seoBing !== ''): ?><meta name="msvalidate.01" content="<?= e($seoBing) ?>">
<?php endif; ?>
<meta property="og:title" content="<?= e($seoTitle) ?>">
<meta property="og:description" content="<?= e($seoDesc) ?>">
<meta property="og:type" content="website">
<meta property="og:url" content="<?= e($seoCanonical) ?>">
<meta property="og:image" content="<?= e($seoImage) ?>">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta property="og:image:alt" content="StampGrowth — digital stamp cards, no app download">
<meta property="og:site_name" content="StampGrowth">
<meta property="og:locale" content="en_US">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="<?= e($seoTitle) ?>">
<meta name="twitter:description" content="<?= e($seoDesc) ?>">
<meta name="twitter:image" content="<?= e($seoImage) ?>">
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@graph' => $seoGraph], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
