<?php
/**
 * Customer design pages (build 20261224j): QR module shapes + contrast
 * guard, ready card templates, scan-cards list, staff email invitations,
 * period statistics, support ticket categories/numbers, dashboard QR
 * placement card, Google reviews toggle on the designer.
 */
echo "Design pages (20261224j)\n";

use App\Services\AnalyticsService;
use App\Services\CardDesignService;
use App\Services\LoyaltyService;
use App\Services\PlanAccessService;
use App\Services\QrService;
use App\Services\StaffInviteService;
use App\Services\SupportTicketService;

$read = static fn(string $rel): string => file_get_contents(__DIR__ . '/../' . $rel);

// --- QR module styles + contrast guard ---
check('qr module styles: six shapes, unknown falls back to classic',
    count(CardDesignService::QR_MODULE_STYLES) === 6
    && CardDesignService::validQrModuleStyle('dots') === 'dots'
    && CardDesignService::validQrModuleStyle('nope') === 'classic'
    && CardDesignService::validQrModuleStyle(null) === 'classic');
check('qr contrast guard: dark-on-light passes, inverted/low contrast refused',
    CardDesignService::qrContrastOk('#111827', '#ffffff')
    && CardDesignService::qrContrastOk('#6d28d9', '#ffffff')
    && !CardDesignService::qrContrastOk('#ffffff', '#111827')
    && !CardDesignService::qrContrastOk('#facc15', '#ffffff')
    && !CardDesignService::qrContrastOk('#777777', '#888888'));
check('qr safe colors: unscannable pair replaced, good pair kept',
    CardDesignService::qrSafeColors('#ffffff', '#000000') === ['#111827', '#ffffff']
    && CardDesignService::qrSafeColors('#111827', '#ffffff') === ['#111827', '#ffffff']);
check('qr settings: module style read, saved bad colors auto-corrected',
    CardDesignService::qrSettings(['qr_module_style' => 'boho', 'qr_color' => '#ffffff', 'qr_bg_color' => '#111827'])
        === ['style' => 'simple', 'style_def' => CardDesignService::QR_STYLES['simple'],
             'module_style' => 'boho', 'color' => '#111827', 'bg' => '#ffffff', 'center_logo' => false]);
foreach (array_keys(CardDesignService::QR_MODULE_STYLES) as $shape) {
    $png = QrService::pngBytes('https://stampgrowth.com/j/example', 360, '#111827', '#ffffff', null, $shape);
    check("qr render: $shape produces a PNG", $png !== null && str_starts_with($png, "\x89PNG"));
}
check('qr save refuses unscannable colors, pdf route exists',
    str_contains($read('app/Controllers/DesignerController.php'), 'qrContrastOk($color, $bg)')
    && str_contains($read('config/routes.php'), "'/dashboard/qr/download.pdf'")
    && str_contains($read('app/Views/dashboard/qr.php'), 'qr-contrast-warning')
    && str_contains($read('app/Views/dashboard/qr.php'), 'name="qr_module_style"'));
check('qr stand pdf: no wallet-pass promise on printed graphic',
    !str_contains($read('app/Services/PdfService.php'), '[ Add to Apple Wallet ]'));

// --- Ready templates ---
check('templates: ten ready templates incl bakery/car wash/generic',
    count(CardDesignService::TEMPLATES) === 10
    && isset(CardDesignService::TEMPLATES['bakery'], CardDesignService::TEMPLATES['car-wash'],
             CardDesignService::TEMPLATES['fitness'], CardDesignService::TEMPLATES['generic']));
$templateOk = true;
foreach (CardDesignService::TEMPLATES as $slug => $tpl) {
    $design = CardDesignService::design(['card_template' => $slug]);
    if ($design['template'] !== $slug
        || CardDesignService::contrastRatio($design['text'], $design['bg']) < 4.5
        || !isset(CardDesignService::ICONS[$tpl['stamp_icon']], CardDesignService::ICONS[$tpl['reward_icon']])) {
        $templateOk = false;
    }
}
check('templates: every template applies with readable text and real icons', $templateOk);
check('designer: reviews toggle posts to same review_enabled switch, honest wallet copy',
    str_contains($read('app/Views/dashboard/designer.php'), 'name="review_enabled"')
    && str_contains($read('app/Controllers/DesignerController.php'), "'review_enabled' => input('review_enabled')")
    && str_contains($read('app/Views/dashboard/designer.php'), 'still in setup')
    && str_contains($read('app/Views/dashboard/designer.php'), 'aria-pressed'));

// --- Scan cards ---
check('masking: phone keeps last 2 digits, email keeps first letter + domain',
    LoyaltyService::maskPhone('+1 (704) 699-5877') === '••• ••• ••77'
    && LoyaltyService::maskEmail('kalyani@example.com') === 'k•••@example.com'
    && LoyaltyService::maskPhone(null) === '' && LoyaltyService::maskEmail('') === '');
check('scan cards: route, search, progressbar, load, scan, phone link, masked list',
    str_contains($read('config/routes.php'), "'/staff/cards'")
    && str_contains($read('app/Views/staff/scan_cards.php'), 'SCAN CARD')
    && str_contains($read('app/Views/staff/scan_cards.php'), 'role="progressbar"')
    && str_contains($read('app/Views/staff/scan_cards.php'), 'Copy link to send to your phone')
    && str_contains($read('app/Controllers/StaffController.php'), "unset(\$card['phone'], \$card['email'])"));

// --- Staff invitations ---
$now = strtotime('2026-12-24 12:00:00');
check('invite expiry: pending before expiry, dead after/accepted/cancelled',
    StaffInviteService::isPending(['expires_at' => '2026-12-31 12:00:00', 'accepted_at' => null, 'cancelled_at' => null], $now)
    && !StaffInviteService::isPending(['expires_at' => '2026-12-20 12:00:00', 'accepted_at' => null, 'cancelled_at' => null], $now)
    && !StaffInviteService::isPending(['expires_at' => '2026-12-31 12:00:00', 'accepted_at' => '2026-12-24 13:00:00', 'cancelled_at' => null], $now)
    && !StaffInviteService::isPending(['expires_at' => '2026-12-31 12:00:00', 'accepted_at' => null, 'cancelled_at' => '2026-12-24 13:00:00'], $now));
check('invite tokens: hashed at rest, raw token never stored',
    StaffInviteService::hashToken('abc') === hash('sha256', 'abc')
    && str_contains($read('app/Services/StaffInviteService.php'), "'token_hash' => self::hashToken(\$token)")
    && !str_contains($read('database/migrations/020_design_pages.sql'), 'token VARCHAR'));
check('invite flow: routes, pending list, resend/cancel, accept sets own password',
    str_contains($read('config/routes.php'), "'/dashboard/staff/invite'")
    && str_contains($read('config/routes.php'), "'/staff/invite/{token}'")
    && str_contains($read('app/Views/dashboard/staff.php'), 'Pending invitations')
    && str_contains($read('app/Views/auth/staff_invite.php'), 'autocomplete="new-password"')
    && str_contains($read('app/Services/StaffInviteService.php'), 'canAddSeller'));

// --- Period statistics math ---
$rates = AnalyticsService::periodRates([
    'active_customers' => 12, 'stamps' => 59, 'members_before' => 10,
    'retained_customers' => 8, 'rewards_earned' => 2, 'rewards_redeemed' => 1,
]);
check('stats math: avg stamps, retention, redemption on fixtures',
    $rates === ['avg_stamps_per_customer' => 4.9, 'retention_rate' => 80.0, 'redemption_rate' => 50.0]);
check('stats math: zero denominators give 0, not errors',
    AnalyticsService::periodRates([]) === ['avg_stamps_per_customer' => 0.0, 'retention_rate' => 0.0, 'redemption_rate' => 0.0]);
check('stats periods: 24h/7d/30d/month valid, junk falls back, month starts on the 1st',
    AnalyticsService::validPeriod('24h') === '24h'
    && AnalyticsService::validPeriod('junk') === '30d'
    && AnalyticsService::periodRange('month', strtotime('2026-12-24 15:00:00'))[0] === '2026-12-01 00:00:00'
    && AnalyticsService::periodRange('7d', strtotime('2026-12-24 15:00:00'))[0] === '2026-12-17 15:00:00');
check('stats page: selector, csv export, definitions stated',
    str_contains($read('app/Views/dashboard/stats.php'), 'id="stats-period"')
    && str_contains($read('config/routes.php'), "'/dashboard/stats/export.csv'")
    && str_contains($read('app/Views/dashboard/stats.php'), 'Retention = share'));

// --- Support tickets ---
check('ticket categories + number format',
    SupportTicketService::validCategory('billing') === 'billing'
    && SupportTicketService::validCategory('junk') === 'general'
    && SupportTicketService::number(['id' => 7, 'created_at' => '2026-12-24 10:00:00']) === 'SG-20261224-0007'
    && SupportTicketService::categoryLabel('reviews') === 'Google reviews');
check('ticket flow: category select, filters, admin notify to platform inbox',
    str_contains($read('app/Views/dashboard/tickets.php'), 'name="category"')
    && str_contains($read('app/Views/admin/tickets.php'), 'admin-ticket-category')
    && str_contains($read('app/Services/SupportTicketService.php'), "'stampgrowth@gmail.com'")
    && str_contains($read('app/Controllers/DashboardController.php'), 'notifyNewTicket'));

// --- Dashboard home + plan locks ---
check('dashboard: QR placement card, phone scan link, returning/rewards KPIs',
    str_contains($read('app/Views/dashboard/index.php'), 'QR placement')
    && str_contains($read('app/Views/dashboard/index.php'), 'Scan cards from your phone')
    && str_contains($read('app/Views/dashboard/index.php'), 'Returning customers')
    && str_contains($read('app/Views/dashboard/index.php'), 'full cards earned'));
$routes = PlanAccessService::ROUTES;
check('plan locks: new loyalty routes gated for REVIEWS, stats stays GROWTH+',
    ($routes['/staff/cards'][0] ?? '') === 'loyalty_program'
    && ($routes['/dashboard/qr/download.pdf'][0] ?? '') === 'loyalty_program'
    && ($routes['/dashboard/staff/invite'][0] ?? '') === 'loyalty_program'
    && ($routes['/dashboard/stats/export.csv'][0] ?? '') === 'advanced_stats');
check('migration 020: idempotent columns + invitations table',
    str_contains($read('database/migrations/020_design_pages.sql'), 'qr_module_style')
    && str_contains($read('database/migrations/020_design_pages.sql'), 'CREATE TABLE IF NOT EXISTS staff_invitations')
    && str_contains($read('database/migrations/020_design_pages.sql'), 'information_schema.COLUMNS'));
check('feature count: 86 merchant (Site Audit genuinely new)',
    \App\Services\FeatureCatalog::merchantCount() === 86);
