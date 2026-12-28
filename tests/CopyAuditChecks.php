<?php
/**
 * Copy & content audit fixes (build 20261224f): page titles cannot leak
 * section headings, wallet/SMS status is one honest label, win-back is
 * GROWTH+, upgrade timing is one rule, FOUNDING40 terms are stated,
 * signup carries consent + promo notes, US spelling, and the public
 * feature count excludes internal platform tools.
 */
echo "Copy audit fixes (20261224f)\n";

$read = static fn(string $rel): string => file_get_contents(__DIR__ . '/../' . $rel);

// --- Titles: render the two leaking pages through the real layout. ---
\App\Core\View::$base = __DIR__ . '/../app/Views';
$renderPage = static function (string $view, array $vars): string {
    ob_start();
    \App\Core\View::render($view, $vars);
    return ob_get_clean();
};
$gr = $renderPage('marketing/google_reviews', [
    'title' => 'Google Reviews Plan — $24.99/mo, No Hardware Required | StampGrowth',
    'metaDescription' => 'd', 'reviewsPlan' => null,
]);
check('title: /google-reviews keeps its SEO title, no heading leak',
    str_contains($gr, '<title>Google Reviews Plan — $24.99/mo, No Hardware Required | StampGrowth</title>')
    && !str_contains($gr, "<title>Numbers that"));
$rk = $renderPage('marketing/review_kits', [
    'title' => 'NFC & QR Review Kits — Tap or Scan, No App | StampGrowth',
    'metaDescription' => 'd', 'products' => [], 'isOwner' => false, 'stripeOn' => false,
]);
check('title: /review-kits keeps its SEO title, no heading leak',
    str_contains($rk, '<title>NFC &amp; QR Review Kits — Tap or Scan, No App | StampGrowth</title>')
    && !str_contains($rk, '<title>Away from the shop</title>'));
check('title: View preserves $title/$metaDescription around the view',
    str_contains($read('app/Core/View.php'), '$pageTitle = $title ?? null')
    && str_contains($read('app/Core/View.php'), '$title = $pageTitle;'));

// --- Wallet / SMS honesty: no live-wallet promise strings in public copy. ---
$publicCopy = '';
foreach (glob(__DIR__ . '/../app/Views/marketing/*.php') as $f) $publicCopy .= file_get_contents($f);
$publicCopy .= $read('app/Services/FeatureCatalog.php') . $read('app/Services/ComparisonData.php');
check('wallet: no live Apple/Google Wallet promise in public copy',
    !str_contains($publicCopy, 'Card lives in Apple Wallet')
    && !str_contains($publicCopy, 'Card lives in Google Wallet')
    && !str_contains($publicCopy, 'In Apple/Google Wallet or browser')
    && !str_contains($publicCopy, 'connect your Apple Developer certificate')
    && str_contains($publicCopy, 'still in setup (demo signing)'));
check('sms/phone: email join is the live path, SMS trial stated',
    !str_contains($publicCopy, 'enter a phone number, done')
    && !str_contains($publicCopy, 'QR scan + text code')
    && str_contains($publicCopy, 'verified numbers only'));

// --- Win-back is GROWTH+, never a LITE claim. ---
$compare = $read('app/Services/ComparisonData.php') . $read('app/Views/marketing/compare_index.php')
    . $read('app/Views/marketing/compare.php');
check('win-back: every compare claim carries the GROWTH+ qualifier',
    !preg_match("/win-back sequence(?![\\s'\\],]| \\(GROWTH| on GROWTH)/", $compare)
    && str_contains($compare, 'win-back sequence (GROWTH and PREMIUM)')
    && !str_contains($compare, 'when we checked\''));

// --- Upgrade timing: one rule everywhere. ---
$pricing = $read('app/Views/marketing/pricing.php');
$faq = $read('app/Views/marketing/faq.php');
$terms = $read('app/Views/marketing/terms.php');
check('upgrade timing: immediate+prorated, downgrades next cycle, all pages agree',
    str_contains($pricing, 'Upgrades apply right away (prorated); downgrades and cancellations take effect at the next billing cycle')
    && str_contains($faq, 'Upgrades apply right away; downgrades and cancellations take effect at the next billing cycle')
    && str_contains($terms, 'Upgrades apply immediately and are prorated')
    && !str_contains($pricing, 'changes take effect next billing cycle'));

// --- FOUNDING40: 40% off first payment, once, stated at banner + signup. ---
$signup = $read('app/Views/auth/signup.php');
check('FOUNDING40 terms stated (first payment, one time) on pricing + signup',
    str_contains($pricing, '% off your first payment')
    && str_contains($pricing, '(one time, after your 14-day trial; then the normal plan price)')
    && str_contains($signup, 'FOUNDING40 (40% off your first payment, one time)')
    && str_contains($terms, 'discount the first payment only (40% once, after the trial)'));

// --- Signup consent + default plan explanation. ---
check('signup: Terms/Privacy consent line and GROWTH preselect explained',
    str_contains($signup, 'By creating an account, you agree to our')
    && str_contains($signup, 'href="/terms"') && str_contains($signup, 'href="/privacy"')
    && str_contains($signup, 'GROWTH is preselected because'));

// --- Feature count: merchant-facing only, internal tools hidden. ---
check('feature count: 86 merchant of 96 total, internal excluded from showcase',
    \App\Services\FeatureCatalog::merchantCount() === 86
    && \App\Services\FeatureCatalog::totalCount() === 96
    && !str_contains(json_encode(\App\Services\FeatureCatalog::publicCategories()), 'Sales CRM')
    && !str_contains($publicCopy, '95 features'));
check('jargon translated: no Argon2id/TOTP/CSRF feature titles',
    !str_contains($publicCopy, "'Argon2id passwords'")
    && !str_contains($publicCopy, "'TOTP two-factor auth'")
    && !str_contains($publicCopy, "'CSRF + XSS protection'"));

// --- US spelling samples on public pages. ---
check('spelling: US variants on public pages',
    !preg_match('/\b(colours|programme|maths|normalised|centre logo)\b/', $publicCopy)
    && !str_contains($publicCopy, 'enrol a customer'));

// --- AI draft counts + export honesty + legal facts. ---
check('pricing: AI draft allowance rendered from plan value',
    str_contains($pricing, "feature_key'] === 'ai_reply_drafts'")
    && str_contains($pricing, 'a month'));
$privacy = $read('app/Views/marketing/privacy.php');
check('legal: VYOM LLC named, GA4 cookies disclosed, static updated date',
    str_contains($terms, 'operated by VYOM LLC') && str_contains($privacy, 'operated by VYOM LLC')
    && str_contains($privacy, 'G-G5SBNQ78Q5') && str_contains($privacy, '_ga')
    && str_contains($terms, 'Last updated: December 24, 2026')
    && !str_contains($terms . $privacy, "date('F j, Y')")
    && str_contains($terms, 'stampgrowth@gmail.com')
    && !str_contains($terms . $privacy, 'hello@stampgrowth.com'));
check('export: every stamp-card plan exports, stated in faq + terms (20261224h)',
    str_contains($faq, 'every stamp-card plan, LITE included, can export')
    && str_contains($terms, 'included on every stamp-card plan (LITE, GROWTH and PREMIUM)'));

// --- API docs legacy naming explained, internal wording gone. ---
$apiDocs = $read('app/Views/marketing/api_docs.php');
check('api-docs: legacy LoyaltyStamp identifiers explained, no source-package wording',
    str_contains($apiDocs, 'LoyaltyStamp was our original name')
    && !str_contains($apiDocs, 'in the source package'));
