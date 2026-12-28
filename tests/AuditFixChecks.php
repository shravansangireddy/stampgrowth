<?php
/**
 * UX & WCAG 2.2 audit fixes (build 20261224c): contact labels/autocomplete
 * + error wiring, video captions/transcript, pricing aria-pressed + CTA
 * under price, FAQ aria wiring, contrast tokens, nav trim, hero preview
 * label, no public seats counter, signup plan recap + password toggle,
 * homepage consolidation (no invented testimonials). Renders real views.
 */
echo "UX/WCAG audit fixes\n";
\App\Core\View::$base = __DIR__ . '/../app/Views';
$renderView = function (string $template, array $data = []): string {
    ob_start();
    \App\Core\View::partial($template, $data);
    return ob_get_clean();
};

// --- Contact ---
$contact = $renderView('marketing/contact');
check('contact: labels tied to fields with autocomplete',
    str_contains($contact, '<label class="form-label" for="contact-name">')
    && str_contains($contact, 'id="contact-name" name="name"')
    && str_contains($contact, 'autocomplete="name"')
    && str_contains($contact, '<label class="form-label" for="contact-email">')
    && str_contains($contact, 'autocomplete="email"')
    && str_contains($contact, 'for="contact-subject"') && str_contains($contact, 'for="contact-message"'));
check('contact: required/optional cues visible, support email shown',
    str_contains($contact, 'Fields marked') && str_contains($contact, '(optional)')
    && str_contains($contact, 'mailto:stampgrowth@gmail.com')
    && str_contains($contact, 'one business day'));
$contactErr = $renderView('marketing/contact', ['contactError' => [
    'message' => 'Please fill in your name, a valid email and a message.',
    'fields' => ['email'],
    'values' => ['name' => 'Jo', 'email' => 'bad', 'subject' => 'Hi', 'message' => 'Hello'],
]]);
check('contact error: summary focusable, only bad field wired, values kept',
    str_contains($contactErr, 'id="contact-error" tabindex="-1" data-focus-on-load')
    && substr_count($contactErr, 'aria-invalid="true" aria-describedby="contact-error"') === 1
    && str_contains($contactErr, 'value="Jo"') && str_contains($contactErr, 'value="bad"')
    && str_contains($contactErr, '>Hello</textarea>'));

// --- Video captions + transcript (home + features share the partial) ---
$video = $renderView('partials/how_it_works_video');
check('video: captions track + transcript present',
    str_contains($video, '<track kind="captions" src="/assets/video/how-it-works.en.vtt" srclang="en" label="English" default>')
    && str_contains($video, 'Video transcript')
    && str_contains($video, 'Customers scan the QR code and join instantly'));
$vtt = file_get_contents(__DIR__ . '/../public/assets/video/how-it-works.en.vtt');
check('video: WebVTT file valid shape with timed cues',
    str_starts_with($vtt, 'WEBVTT') && substr_count($vtt, '-->') >= 4
    && str_contains($vtt, 'No app download needed'));
$featuresSrc = file_get_contents(__DIR__ . '/../app/Views/marketing/features.php');
check('features: uses shared captioned video partial',
    str_contains($featuresSrc, "partial('partials/how_it_works_video')"));

// --- Pricing toggle + CTA + no seats counter ---
$pricingSrc = file_get_contents(__DIR__ . '/../app/Views/marketing/pricing.php');
check('pricing: aria-pressed on toggle, synced in JS',
    substr_count($pricingSrc, 'aria-pressed=') >= 3
    && str_contains($pricingSrc, "b.setAttribute('aria-pressed'"));
check('pricing: one compact CTA per plan card, directly under price (20261224d)',
    substr_count($pricingSrc, 'class="signup-link btn') === 1);
check('pricing/niche: no public seats counter',
    !str_contains($pricingSrc, 'seats left')
    && !str_contains(file_get_contents(__DIR__ . '/../app/Views/marketing/niche.php'), 'seats left'));

// --- FAQ accordion wiring ---
$faq = $renderView('marketing/faq');
$faqButtons = substr_count($faq, 'accordion-button');
check('faq: every button has aria-expanded + aria-controls, panels labelled',
    $faqButtons >= 11
    && substr_count($faq, 'aria-expanded=') === $faqButtons
    && substr_count($faq, 'aria-controls="faq') === $faqButtons
    && substr_count($faq, 'role="region" aria-labelledby="faq-btn-') === $faqButtons
    && str_contains($faq, 'aria-expanded="true"'));

// --- Contrast tokens ---
$css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('contrast: stars + filled stamp + step span darkened',
    str_contains($css, '.ls-stars{color:#b45309}')
    && str_contains($css, '.stamp-dot.filled { background: #b45309')
    && str_contains($css, '.ux-step span { color: #4b5563; }'));

// --- Nav trim ---
$mainLayout = file_get_contents(__DIR__ . '/../app/Views/layouts/main.php');
check('nav: primary links + accessible More dropdown, CTA kept',
    str_contains($mainLayout, 'id="nav-more" data-bs-toggle="dropdown" aria-expanded="false"')
    && str_contains($mainLayout, 'aria-labelledby="nav-more"')
    && str_contains($mainLayout, '>Reviews</a>') && str_contains($mainLayout, '>Kits</a>')
    && str_contains($mainLayout, '>API</a>')
    && str_contains($mainLayout, 'Start free trial'));

// --- Homepage consolidation ---
$home = $renderView('marketing/home', ['plans' => [], 'testimonials' => [], 'nichePages' => []]);
check('home: hero preview label, no wallet-install buttons',
    str_contains($home, 'Preview a customer card')
    && !str_contains($home, 'Add to Apple Wallet') && !str_contains($home, 'Add to Google Wallet'));
check('home: captioned video + pricing preview with real prices',
    str_contains($home, 'how-it-works.en.vtt')
    && str_contains($home, '$9.99') && str_contains($home, '$29.99')
    && str_contains($home, '$79.99') && str_contains($home, '$24.99'));
check('home: no invented testimonials, no catalog dump, sections trimmed',
    !str_contains($home, 'Maya R.') && !str_contains($home, 'Loved by local businesses')
    && !str_contains($home, 'Everything included')
    && substr_count($home, '<section') <= 10);
check('home: honest copy (no wallet/SMS live promises)',
    !str_contains($home, 'Add to Apple Wallet') && !str_contains($home, 'Add to Google Wallet')
    && !str_contains($home, 'text code')
    && str_contains($home, 'demo mode')
    && str_contains($home, 'digital stamp card on their phone'));

// --- Signup recap + toggle ---
$_GET = ['plan' => 'growth', 'interval' => 'quarterly'];
$signup = $renderView('auth/signup');
check('signup: plan + interval + price recapped, password toggle present',
    str_contains($signup, 'id="signup-plan-recap"')
    && str_contains($signup, 'GROWTH plan — $80.99/quarter')
    && str_contains($signup, 'data-toggle-visibility="signup-password"')
    && str_contains($signup, 'aria-pressed="false" aria-label="Show password"'));
$_GET = ['plan' => 'reviews', 'interval' => 'monthly'];
$signupReviews = $renderView('auth/signup');
check('signup: REVIEWS recap $24.99/month',
    str_contains($signupReviews, 'REVIEWS plan — $24.99/month'));
$_GET = [];
