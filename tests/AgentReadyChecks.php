<?php
/**
 * Agent-ready audit fixes (build 20261228a): WebMCP, MCP Server Card,
 * llms.txt, Markdown negotiation, Link headers, Content-Signal,
 * Organization schema and the About page.
 */
echo "Agent-ready (20261228a)\n";

use App\Services\AgentReadyService as AR;

$readA = static fn(string $rel): string => file_get_contents(__DIR__ . '/../' . $rel);
$routesA = $readA('config/routes.php');
$homeCtl = $readA('app/Controllers/HomeController.php');
$mainLayout = $readA('app/Views/layouts/main.php');

// --- Routes ---
foreach (["'/about'", "'/llms.txt'", "'/.well-known/mcp/server-card.json'"] as $route) {
    check("route registered: $route", str_contains($routesA, "\$router->get($route"));
}

// --- llms.txt ---
$llms = AR::llmsTxt();
check('llms.txt starts with StampGrowth heading', str_starts_with($llms, "# StampGrowth\n"));
foreach (['REVIEWS $24.99', 'LITE $9.99', 'GROWTH $29.99', 'PREMIUM $79.99'] as $price) {
    check("llms.txt actual price $price", str_contains($llms, $price));
}
foreach (['/pricing', '/features', '/google-reviews', '/site-audit', '/review-kits', '/faq', '/about', '/contact', '/mcp-docs'] as $link) {
    check("llms.txt links $link", str_contains($llms, 'https://stampgrowth.com' . $link));
}
check('llms.txt honesty limits (wallet demo, SMS trial, Google waiting)',
    str_contains($llms, 'demo mode') && str_contains($llms, 'Twilio-trial')
    && str_contains($llms, 'switched off until Google approves'));
check('llms.txt supplied address, no invented phone, no from-price',
    !preg_match('/\(\d{3}\) \d{3}-\d{4}/', $llms) && !str_contains($llms, 'from $')
    && str_contains($llms, '7157 Bentz St, Charlotte, NC 28269'));
check('llms.txt served text/plain',
    str_contains($homeCtl, "header('Content-Type: text/plain; charset=UTF-8')")
    && str_contains($homeCtl, 'AgentReadyService::llmsTxt()'));

// --- MCP Server Card ---
$card = AR::serverCard('20261228a');
check('server card name/version/endpoint',
    $card['name'] === 'StampGrowth' && $card['version'] === '20261228a'
    && $card['endpoint'] === 'https://stampgrowth.com/mcp');
check('server card tools match real MCP (8, same names)',
    count($card['tools']) === 8
    && array_column($card['tools'], 'name') === array_column(\App\Controllers\McpController::tools(), 'name'));
check('server card honest auth (PREMIUM, scoped key, PII masked, no ChatGPT OAuth claim)',
    str_contains($card['auth']['description'], 'PREMIUM')
    && str_contains($card['auth']['description'], 'masked')
    && str_contains($card['auth']['description'], 'not supported yet'));
check('server card docs link', $card['documentation'] === 'https://stampgrowth.com/mcp-docs');
check('server card JSON encodes cleanly', json_decode(json_encode($card), true)['name'] === 'StampGrowth');

// --- Markdown negotiation ---
check('wantsMarkdown: text/markdown yes', AR::wantsMarkdown('text/markdown'));
check('wantsMarkdown: mixed accept yes', AR::wantsMarkdown('text/html, text/markdown;q=0.9'));
check('wantsMarkdown: browser accept no', !AR::wantsMarkdown('text/html,application/xhtml+xml,*/*;q=0.8'));
check('wantsMarkdown: empty/null no', !AR::wantsMarkdown('') && !AR::wantsMarkdown(null));
foreach (['/', '/pricing', '/features', '/about', '/site-audit', '/google-reviews', '/faq', '/contact'] as $path) {
    $md = AR::markdownFor($path);
    check("markdown for $path", is_string($md) && str_starts_with($md, '# '));
}
check('markdown unknown path null', AR::markdownFor('/dashboard') === null);
check('homepage markdown actual prices + limits',
    str_contains(AR::markdownFor('/'), 'REVIEWS $24.99/month')
    && str_contains(AR::markdownFor('/'), 'demo mode'));
check('markdown served text/markdown with Vary: Accept',
    str_contains($homeCtl, "header('Content-Type: text/markdown; charset=UTF-8')")
    && str_contains($homeCtl, "header('Vary: Accept')"));

// --- Link headers ---
$link = AR::linkHeader();
check('Link header llms + markdown alternate + server card',
    str_contains($link, '</llms.txt>; rel="describedby"')
    && str_contains($link, 'rel="alternate"; type="text/markdown"')
    && str_contains($link, '/.well-known/mcp/server-card.json'));
check('homepage emits Link header',
    str_contains($homeCtl, "header('Link: ' . AgentReadyService::linkHeader())"));

// --- robots.txt Content-Signal ---
$robots = $readA('public/robots.txt');
check('robots Content-Signal exact', str_contains($robots, "Content-Signal: search=yes, ai-train=no\n"));
check('robots existing rules + sitemap kept',
    str_contains($robots, 'Disallow: /dashboard')
    && str_contains($robots, 'Sitemap: https://stampgrowth.com/sitemap.xml'));

// --- Organization schema ---
$seo = $readA('app/Views/partials/seo.php');
check('org schema email/logo/url/sameAs',
    str_contains($seo, "'email' => 'stampgrowth@gmail.com'")
    && str_contains($seo, "'logo' => app_url('assets/brand/stampgrowth-logo.png')")
    && str_contains($seo, "'sameAs' => array_column(\$socialLinks, 'url')"));
check('org schema areaServed US + contactPoint + VYOM LLC parent',
    str_contains($seo, "'areaServed'") && str_contains($seo, "'contactPoint'")
    && str_contains($seo, "'name' => 'VYOM LLC'"));
check('org schema PostalAddress + Twilio telephone supplied by Kalyani',
    str_contains($seo, "'@type' => 'PostalAddress'")
    && str_contains($seo, "'streetAddress' => '7157 Bentz St'")
    && str_contains($seo, "'addressLocality' => 'Charlotte'")
    && str_contains($seo, "'addressRegion' => 'NC'")
    && str_contains($seo, "'postalCode' => '28269'")
    && str_contains($seo, "'addressCountry' => 'US'")
    && substr_count($seo, "'telephone' => '+1-737-232-4091'") === 2);
check('address on about/contact/terms/privacy',
    str_contains($readA('app/Views/marketing/about.php'), '7157 Bentz St, Charlotte, NC 28269')
    && str_contains($readA('app/Views/marketing/contact.php'), '7157 Bentz St, Charlotte, NC 28269')
    && str_contains($readA('app/Views/marketing/terms.php'), '7157 Bentz St, Charlotte, NC 28269')
    && str_contains($readA('app/Views/marketing/privacy.php'), '7157 Bentz St, Charlotte, NC 28269'));

// --- About page ---
$about = $readA('app/Views/marketing/about.php');
check('about: VYOM LLC, who for, live-vs-setup, contact',
    str_contains($about, 'VYOM LLC') && str_contains($about, 'independent local shops')
    && str_contains($about, "partials/live_vs_setup")
    && str_contains($about, 'stampgrowth@gmail.com'));
check('about: actual prices, no from-price',
    str_contains($about, 'REVIEWS $24.99') && str_contains($about, 'PREMIUM $79.99')
    && !str_contains($about, 'from $'));
check('about linked nav More + footer Company',
    substr_count($mainLayout, 'href="/about"') >= 2);
check('about in sitemap list', str_contains($homeCtl, "'faq', 'about', 'contact'"));
check('about title/meta in controller',
    str_contains($homeCtl, 'About StampGrowth — Digital Stamp Cards by VYOM LLC'));

// --- WebMCP ---
$webmcp = $readA('public/assets/js/webmcp.js');
check('webmcp guarded registerTool',
    str_contains($webmcp, 'navigator.modelContext')
    && str_contains($webmcp, "typeof mc.registerTool !== 'function'")
    && str_contains($webmcp, 'try {'));
foreach (['get_pricing', 'get_features', 'site_audit_info', 'contact_info'] as $tool) {
    check("webmcp tool $tool with schema+execute",
        str_contains($webmcp, "name: '$tool'") && str_contains($webmcp, 'inputSchema'));
}
check('webmcp actual prices + honesty',
    str_contains($webmcp, '24.99') && str_contains($webmcp, '79.99')
    && str_contains($webmcp, 'demo mode') && str_contains($webmcp, 'Twilio-trial'));
check('webmcp loaded on public layout cache-busted',
    str_contains($mainLayout, '/assets/js/webmcp.js?v=20261230a'));
check('telephone on about/contact/llms/markdown/webmcp, SMS trial honest',
    str_contains($about, 'tel:+17372324091')
    && str_contains($readA('app/Views/marketing/contact.php'), 'tel:+17372324091')
    && str_contains(AR::llmsTxt(), '+1-737-232-4091')
    && str_contains(AR::markdownFor('/contact'), '+1-737-232-4091')
    && str_contains(AR::markdownFor('/about'), '+1-737-232-4091')
    && str_contains($webmcp, "telephone: '+1-737-232-4091'")
    && str_contains($webmcp, 'Twilio-trial limited'));

check('static public/llms.txt (shadows route on server) has phone+address and matches route',
    str_contains($readA('public/llms.txt'), '+1-737-232-4091')
    && str_contains($readA('public/llms.txt'), '7157 Bentz St, Charlotte, NC 28269')
    && $readA('public/llms.txt') === AR::llmsTxt());

$contact = $readA('app/Views/marketing/contact.php');
check('contact form toolname/tooldescription annotation',
    str_contains($contact, 'toolname="contact_stampgrowth"')
    && str_contains($contact, 'tooldescription='));

// --- Build + count unchanged ---
check('build 20261230a in version.json',
    str_contains($readA('public/version.json'), '"build": "20261230a"'));
check('feature count unchanged 86 merchant',
    \App\Services\FeatureCatalog::merchantCount() === 86);
