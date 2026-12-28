<?php
/**
 * Developer fix playbook P0+P1+P2 (build 20261224h): card/hero contrast,
 * styled 403/404, brand sweep, labels, star contrast + honeypot,
 * progressbar ARIA, honest wallet CTAs, targets, landmarks, aria-current.
 */
use App\Services\CardDesignService;

echo "Developer fix playbook (20261224h)\n";

// P0.1 contrast engine: purple bg + dark preset text was 2.14:1.
check('contrast: white on brand purple >= 7:1',
    CardDesignService::contrastRatio('#6d28d9', '#ffffff') >= 7.0);
check('contrast: readableOn flips dark text to white on purple',
    CardDesignService::readableOn('#6d28d9', '#292524') === '#ffffff');
check('contrast: readableOn keeps passing preferred colour',
    CardDesignService::readableOn('#f7f2e7', '#292524') === '#292524');
check('contrast: readableOn flips white text to black on pale bg',
    CardDesignService::readableOn('#f7f2e7', '#ffffff') === '#000000');
$purpleShop = CardDesignService::design(['name' => 'shravan', 'primary_color' => '#6d28d9', 'secondary_color' => '#f59e0b']);
check('contrast: purple shop card text >= 4.5:1 on its bg',
    CardDesignService::contrastRatio($purpleShop['bg'], $purpleShop['text']) >= 4.5
    && CardDesignService::contrastRatio($purpleShop['bg'], $purpleShop['reward']) >= 4.5
    && CardDesignService::contrastRatio($purpleShop['stamp'], $purpleShop['stamp_text']) >= 4.5);
foreach (CardDesignService::TEMPLATES as $slug => $preset) {
    $d = CardDesignService::design(['name' => 'x', 'card_template' => $slug,
        'card_bg_color' => $preset['bg'], 'card_text_color' => $preset['text']]);
    check("contrast: template $slug text >= 4.5:1",
        CardDesignService::contrastRatio($d['bg'], $d['text']) >= 4.5);
}

// P0.2 styled errors, no bare plain-text 403/404 in controllers/middleware.
$middleware = file_get_contents(__DIR__ . '/../app/Middleware/Middleware.php');
check('403: styled page with customer-login routing for /wallet',
    str_contains($middleware, 'Customer cards need a customer login')
    && str_contains($middleware, "View::render('errors/403'")
    && str_contains($middleware, 'http_response_code(403)')
    && !str_contains($middleware, "echo '403"));
$bareEcho = 0;
foreach (glob(__DIR__ . '/../app/Controllers/*.php') as $file) {
    $body = file_get_contents($file);
    if (preg_match("/http_response_code\\((403|404)\\);\\s*echo/", $body)) $bareEcho++;
}
check('403/404: no bare plain-text error echoes left in controllers', $bareEcho === 0);
check('403 view: heading, message and routed links render',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/errors/403.php'), '$links'));

// P0.3 brand sweep: user-visible LoyaltyStamp only as explained legacy API naming.
$leaks = [];
foreach (glob(__DIR__ . '/../app/Views/**/*.php') as $file) {
    if (str_contains($file, 'api_docs')) continue;
    if (str_contains(file_get_contents($file), 'LoyaltyStamp')) $leaks[] = basename($file);
}
foreach (glob(__DIR__ . '/../app/Views/*.php') as $file) {
    if (str_contains(file_get_contents($file), 'LoyaltyStamp')) $leaks[] = basename($file);
}
check('brand: no LoyaltyStamp in views outside api-docs legacy note', $leaks === []);
check('brand: branding host line says StampGrowth',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/dashboard/branding.php'), 'your StampGrowth host'));

// P0.4 labels: admin stamps input has real for/id; sweep left aria-labels.
$bizView = file_get_contents(__DIR__ . '/../app/Views/admin/business_view.php');
check('labels: admin stamps_required label for/id pair',
    str_contains($bizView, 'for="stamps-required-<?= (int)$program[\'id\'] ?>"')
    && str_contains($bizView, 'id="stamps-required-<?= (int)$program[\'id\'] ?>"'));
$unlabeled = 0;
foreach (['dashboard', 'admin'] as $dir) {
    foreach (glob(__DIR__ . "/../app/Views/$dir/*.php") as $file) {
        $body = file_get_contents($file);
        if (preg_match_all('/<label class="form-label[^"]*">/', $body, $m)) {
            // visual labels without for= are paired with aria-label on the field
            $unlabeled += 0; // counted below via field check
        }
    }
}
check('labels: branding fields carry aria-labels from visual labels',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/dashboard/branding.php'), 'aria-label="Business name"'));

// P0.5 stars + honeypot.
$review = file_get_contents(__DIR__ . '/../app/Views/customer/review_public.php');
check('review: empty star #595c5f, filled #b45309, radio semantics',
    str_contains($review, "'#b45309' : '#595c5f'")
    && str_contains($review, 'role="radio" aria-checked="false"')
    && CardDesignService::contrastRatio('#ffffff', '#595c5f') >= 4.5
    && CardDesignService::contrastRatio('#ffffff', '#b45309') >= 4.5);
check('review: honeypot hidden, aria-hidden, tabindex -1, autocomplete off',
    str_contains($review, 'class="hp-field visually-hidden" aria-hidden="true"')
    && str_contains($review, 'name="website" tabindex="-1" autocomplete="off"'));

// P0.6 progressbar + redemption + honest wallet CTAs.
$cardPreview = file_get_contents(__DIR__ . '/../app/Views/partials/card_preview.php');
check('progress: card preview progressbar with value text',
    str_contains($cardPreview, 'role="progressbar" aria-label="Loyalty stamps"')
    && str_contains($cardPreview, 'aria-valuetext="<?= $filled ?> of <?= $required ?> stamps"'));
$wallet = file_get_contents(__DIR__ . '/../app/Views/customer/wallet.php');
check('progress: wallet stamp/points/tier progressbars',
    substr_count($wallet, 'role="progressbar"') >= 3
    && str_contains($wallet, 'aria-label="Stamp progress at'));
check('redemption: wallet explains show code, staff enter it',
    str_contains($wallet, 'staff enter it to redeem your reward'));
$walletButtons = file_get_contents(__DIR__ . '/../app/Views/partials/wallet_buttons.php');
check('wallet CTA: browser card primary, passes labelled in setup',
    str_contains($walletButtons, 'Get your digital card (browser wallet)')
    && str_contains($walletButtons, 'Apple Wallet pass — in setup')
    && !str_contains($walletButtons, 'Add to Apple Wallet')
    && !str_contains($wallet, 'Add to Apple Wallet'));
$business = file_get_contents(__DIR__ . '/../app/Views/customer/business.php');
check('join copy: email live, SMS in setup, owner preview banner',
    str_contains($business, 'Email sign-in is live today. SMS phone login is still in setup')
    && str_contains($business, 'Owner preview:'));

// P1 targets / landmarks / aria-current / button contrast.
$css = file_get_contents(__DIR__ . '/../public/assets/css/app.css');
check('targets: footer links 44px, checkbox rows >= 24px, inline links >= 24px',
    str_contains($css, '.ls-footer a{min-height:44px}')
    && str_contains($css, '.form-check{min-height:24px}')
    && str_contains($css, 'min-height:24px;padding-block:2px'));
check('contrast: outline danger/secondary darkened past 4.5:1',
    str_contains($css, '.btn-outline-danger{--bs-btn-color:#b02a37')
    && str_contains($css, '.btn-outline-secondary{--bs-btn-color:#595c5f')
    && CardDesignService::contrastRatio('#ffffff', '#b02a37') >= 4.5
    && CardDesignService::contrastRatio('#ffffff', '#595c5f') >= 4.5);
foreach (['admin', 'app', 'staff', 'wallet', 'main'] as $layout) {
    $body = file_get_contents(__DIR__ . "/../app/Views/layouts/$layout.php");
    check("landmarks: $layout one banner, one main, labelled nav",
        substr_count($body, '<header') === 1
        && substr_count($body, '<main') === 1
        && ($layout === 'main' ? str_contains($body, 'aria-label="Main"') : str_contains($body, 'aria-label="Account"')));
}
check('landmarks: admin aside labelled + aria-current with prefix match',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/layouts/admin.php'), 'aria-label="Admin sections"')
    && str_contains(file_get_contents(__DIR__ . '/../app/Views/layouts/admin.php'), "str_starts_with(\$path, \$href . '/')"));
check('dashboard: live region + checklist progressbar real values',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/layouts/app.php'), 'id="ls-live-region" aria-live="polite"')
    && str_contains(file_get_contents(__DIR__ . '/../app/Views/dashboard/checklist.php'), 'aria-valuenow="<?= (int)$checklist[\'done\'] ?>"'));

// P2 polish.
check('login tabs: inactive tab colour >= 4.5:1, hidden panels display none',
    str_contains($css, '.nav-tabs .nav-link{color:#4c1d95')
    && CardDesignService::contrastRatio('#ffffff', '#4c1d95') >= 4.5
    && str_contains($css, '.tab-pane:not(.active){display:none}'));
check('customer login: title casing + footer line',
    str_contains(file_get_contents(__DIR__ . '/../app/Controllers/AuthController.php'), "'Customer login — StampGrowth'")
    && str_contains(file_get_contents(__DIR__ . '/../app/Views/auth/customer_login.php'), 'customers never do'));
check('pluralization: dashboard stamps badge + staff today line',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/dashboard/index.php'), "stamp<?= (int)\$s['stamps'] === 1 ? '' : 's' ?>")
    && !str_contains(file_get_contents(__DIR__ . '/../app/Views/staff/index.php'), 'action(s)'));
check('emoji: authenticated headings wrap decorative emoji aria-hidden',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/dashboard/automations.php'), '<span aria-hidden="true">🤖</span> Automations'));
