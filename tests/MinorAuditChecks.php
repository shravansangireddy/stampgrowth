<?php
/**
 * Minor audit items (build 20261224d): header banner landmark, footer
 * brand tap target, decorative logo alt, single pricing CTA per card,
 * no emoji-led FOUNDING40 banner.
 */
echo "Minor audit items (20261224d)\n";

foreach (['main', 'admin', 'app', 'staff', 'wallet'] as $layout) {
    $body = file_get_contents(__DIR__ . "/../app/Views/layouts/$layout.php");
    check("layout $layout: exactly one <header> banner wrapping the top nav",
        substr_count($body, '<header') === 1
        && strpos($body, '<header') < strpos($body, '<nav')
        && strpos($body, '</nav>') < strpos($body, '</header>'));
}
$main = file_get_contents(__DIR__ . '/../app/Views/layouts/main.php');
check('main: skip-link first, sticky moved to header so nav still sticks',
    strpos($main, 'skip-link') < strpos($main, '<header')
    && str_contains($main, '<header class="sticky-top">')
    && !str_contains($main, 'border-bottom sticky-top'));
check('main: logo images decorative (alt=""), link name from aria-label',
    substr_count($main, 'stampgrowth-logo.png" alt="" aria-hidden="true"') === 2
    && substr_count($main, 'aria-label="<?= e($appName) ?> home"') === 2
    && !str_contains($main, 'alt="<?= e($appName) ?>"'));

$css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('css: footer + header brand links 44px tap height',
    str_contains($css, '.ls-footer-brand{display:inline-flex;align-items:center;min-height:44px}')
    && str_contains($css, '.navbar-brand{display:inline-flex;align-items:center;min-height:44px}'));

$pricing = file_get_contents(__DIR__ . '/../app/Views/marketing/pricing.php');
check('pricing: one trial CTA per loyalty card, interval JS still rewires it',
    substr_count($pricing, 'class="signup-link btn') === 1
    && str_contains($pricing, "querySelectorAll('.signup-link')")
    && str_contains($pricing, 'mb-3">Start free trial</a>'));
$reviewsCard = file_get_contents(__DIR__ . '/../app/Views/partials/reviews_plan_card.php');
check('pricing: REVIEWS card single signup CTA',
    substr_count($reviewsCard, 'signup-link btn') === 1);
check('pricing/niche: FOUNDING40 banner has no party emoji, no seats counter',
    !str_contains($pricing, '🎉') && !str_contains($pricing, 'seats left')
    && str_contains($pricing, '<strong>Founding offer:</strong>')
    && !str_contains(file_get_contents(__DIR__ . '/../app/Views/marketing/niche.php'), '🎉'));

check('pricing headings: no decorative emoji (20261224e)',
    str_contains($reviewsCard, '>REVIEWS</h2>') && !str_contains($reviewsCard, '⭐')
    && str_contains($pricing, '>ROI calculator</h2>') && !str_contains($pricing, '📈')
    && str_contains($pricing, '>Refer a business — get 6 months free</h2>') && !str_contains($pricing, '🎁'));
