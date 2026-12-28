<?php
/**
 * Starter kit checks (20261220f), included by tests/run.php.
 *
 * The things worth pinning here aren't the happy paths. They're that
 * setup can finish through the owner's own work, that auto steps can't be
 * ticked by hand, that REVIEWS didn't gain a loyalty route on the way
 * past, that the staff script doesn't rebuild gating out loud, and that
 * the first email a customer gets still admits monitoring isn't live.
 */

use App\Services\AdminReviewsService;
use App\Services\OnboardingService;
use App\Services\PdfService;
use App\Services\PlanAccessService;
use App\Services\PlanService;
use App\Services\ReviewsStarterKitService;

echo "Starter kit: checklist state\n";
$none = ReviewsStarterKitService::state([]);
check('six steps totalling exactly 15 minutes',
    count(ReviewsStarterKitService::STEPS) === 6
    && array_sum(array_column(ReviewsStarterKitService::STEPS, 'minutes')) === 15
    && $none['minutes_left'] === 15);
check('Google listing is step one', ReviewsStarterKitService::STEPS[0]['key'] === 'google_link'
    && $none['next']['key'] === 'google_link' && $none['done'] === 0);
check('auto signals tick their own steps', (function () {
    $s = ReviewsStarterKitService::state(['google_link' => true, 'alert_preferences' => true,
        'materials_downloaded' => true]);
    return $s['done'] === 3 && $s['next']['key'] === 'counter_placed'
        && $s['steps'][0]['done_via'] === 'auto' && $s['minutes_left'] === 8;
})());
check('manual ticks finish setup with no customer involved', (function () {
    $s = ReviewsStarterKitService::state(
        ['google_link' => true, 'alert_preferences' => true, 'materials_downloaded' => true],
        ['counter_placed' => '2026-12-20 21:00:00', 'staff_briefed' => '2026-12-20 21:05:00',
         'test_scan' => '2026-12-20 21:06:00']);
    return $s['complete'] && $s['percent'] === 100 && $s['next'] === null
        && $s['milestone']['done'] === false;
})());
check('a recorded ask counts as the test scan, without claiming who scanned', (function () {
    $s = ReviewsStarterKitService::state(['google_link' => true, 'asks' => 1]);
    $step = $s['steps'][5];
    return $step['done'] && $step['done_via'] === 'auto' && $step['completed_at'] === null;
})());
check('first click or note is a milestone, never a step', (function () {
    $keys = array_column(ReviewsStarterKitService::STEPS, 'key');
    $click = ReviewsStarterKitService::state(['clicks' => 1]);
    $note = ReviewsStarterKitService::state(['feedback' => 1]);
    $askOnly = ReviewsStarterKitService::state(['asks' => 4]);
    return !in_array('first_signal', $keys, true)
        && $click['milestone']['done'] && $note['milestone']['done']
        && !$askOnly['milestone']['done'];
})());
check('only the physical steps are tickable',
    ReviewsStarterKitService::MANUAL_KEYS === ['counter_placed', 'staff_briefed', 'test_scan']
    && ReviewsStarterKitService::setManual(1, 'google_link', true) === false
    && ReviewsStarterKitService::setManual(1, 'materials_downloaded', true) === false
    && ReviewsStarterKitService::setManual(1, 'nonsense', true) === false);
check('unticking cannot erase a real download', (function () {
    $src = file_get_contents(__DIR__ . '/../app/Services/ReviewsStarterKitService.php');
    return str_contains($src, "source='manual'\"")
        && str_contains($src, 'DELETE FROM onboarding_step_completions');
})());
check('REVIEWS lands on the kit until done or dismissed; loyalty never does',
    ReviewsStarterKitService::shouldLand(false, false, false)
    && !ReviewsStarterKitService::shouldLand(false, true, false)
    && !ReviewsStarterKitService::shouldLand(false, false, true)
    && !ReviewsStarterKitService::shouldLand(true, false, false));
check('dashboard redirect keeps an escape hatch', (function () {
    $src = file_get_contents(__DIR__ . '/../app/Controllers/DashboardController.php');
    return str_contains($src, "empty(\$_GET['home'])")
        && str_contains($src, "redirect('/dashboard/starter-kit')");
})());

echo "Starter kit: plan gating\n";
$matrix = PlanService::FEATURE_MATRIX;
check('kit feature is REVIEWS + GROWTH + PREMIUM, not LITE',
    ReviewsStarterKitService::FEATURE === 'review_alerts'
    && $matrix['reviews']['review_alerts'] === '1'
    && $matrix['growth']['review_alerts'] === '1'
    && $matrix['premium']['review_alerts'] === '1'
    && $matrix['lite']['review_alerts'] === '0');
$kitRoutes = ['/dashboard/starter-kit', '/dashboard/starter-kit/google-link',
    '/dashboard/starter-kit/alerts', '/dashboard/starter-kit/step',
    '/dashboard/starter-kit.pdf', '/dashboard/review-counter-card.pdf'];
$routes = file_get_contents(__DIR__ . '/../config/routes.php');
check('every kit route is registered and none is loyalty-gated by accident', (function () use ($kitRoutes, $routes, $matrix) {
    foreach ($kitRoutes as $route) {
        if (!str_contains($routes, "'$route'")) return false;
        if (!PlanAccessService::allowed($matrix['reviews'], $route)) return false;
        if (isset(PlanAccessService::ROUTES[$route])) return false;
    }
    return true;
})());
check('controller gates every kit action on the same feature', (function () {
    $src = file_get_contents(__DIR__ . '/../app/Controllers/ReviewStarterKitController.php');
    // One private biz() does the guard, and every public action calls it.
    $actions = preg_match_all('/public function (index|googleLink|alerts|step|kitPdf|counterCardPdf)\(\)[^{]*\{\s*(Csrf::guard\(\);\s*)?\$biz = \$this->biz\(\);/s', $src);
    return $actions === 6 && str_contains($src, 'Middleware::guardFeature')
        && str_contains($src, 'ReviewsStarterKitService::FEATURE');
})());
// 20261220h: the kit promises a logo on the card, so every plan that gets
// the kit must be able to upload one after onboarding — without handing
// REVIEWS/GROWTH the PREMIUM colours and domain that share the old gate.
check('logo upload follows the starter kit, colours and domain stay PREMIUM',
    PlanService::logoUploadAllowed($matrix['reviews'])
    && PlanService::logoUploadAllowed($matrix['growth'])
    && PlanService::logoUploadAllowed($matrix['premium'])
    && !PlanService::logoUploadAllowed($matrix['lite'])
    && $matrix['reviews']['custom_branding'] === '0'
    && $matrix['growth']['custom_branding'] === '0');
check('branding save accepts a logo outside the custom-branding gate', (function () {
    $ctl = file_get_contents(__DIR__ . '/../app/Controllers/DashboardController.php');
    $view = file_get_contents(__DIR__ . '/../app/Views/dashboard/branding.php');
    return str_contains($ctl, 'PlanService::canUploadLogo')
        && str_contains($view, 'canUploadLogo')
        && str_contains($view, 'name="logo"')
        && str_contains($view, 'Custom colours and a custom domain are the <strong>PREMIUM</strong> part');
})());
check('loyalty routes stay locked for REVIEWS after the kit', (function () use ($matrix) {
    foreach (array_keys(PlanAccessService::ROUTES) as $route) {
        // Site Audit (20261227a) is on every plan incl. REVIEWS.
        if (str_starts_with($route, '/dashboard/site-audit')) continue;
        if (PlanAccessService::allowed($matrix['reviews'], $route)) return false;
    }
    return count(PlanAccessService::ROUTES) === 55;
})());
check('loyalty onboarding checklist is untouched', (function () {
    $src = file_get_contents(__DIR__ . '/../app/Services/OnboardingService.php');
    return str_contains($src, "'label' => 'Create your loyalty program'")
        && str_contains($src, "'label' => 'Print your QR poster'")
        && str_contains($src, 'Get your first 10 customers')
        && str_contains($src, 'ReviewsStarterKitService::forBusiness');
})());
check('kit Google form cannot switch review asks off', (function () {
    $src = file_get_contents(__DIR__ . '/../app/Controllers/ReviewStarterKitController.php');
    $start = strpos($src, 'function googleLink');
    $body = substr($src, $start, strpos($src, 'function alerts', $start) - $start);
    return !str_contains($body, 'review_enabled') || str_contains($body, 'also carries review_enabled');
})());

echo "Starter kit: welcome email\n";
$welcome = OnboardingService::reviewsDrip(0, [
    'owner_name' => 'Sam', 'business_name' => 'Scoop & Smile', 'slug' => 'scoop-smile']);
check('welcome carries the shop\'s own review link and the kit',
    str_contains($welcome['body'], '/review/scoop-smile?src=link')
    && str_contains($welcome['body'], '/dashboard/starter-kit')
    && str_contains($welcome['subject'], 'Scoop & Smile'));
check('welcome lists the same six steps as the kit', (function () use ($welcome) {
    foreach (ReviewsStarterKitService::STEPS as $step) {
        if (!str_contains($welcome['body'], e($step['label']))) return false;
        if (!str_contains($welcome['body'], '(' . $step['minutes'] . ' min)')) return false;
    }
    return true;
})());
check('welcome admits monitoring is not live and promises no review',
    str_contains($welcome['body'], 'Still waiting on Google')
    && str_contains($welcome['body'], e("isn't a review"))
    && str_contains($welcome['body'], e("can't promise a first review"))
    && !preg_match('/guarantee|get you (to )?#1|more 5-star/i', $welcome['body']));
check('welcome has no stamp-card copy',
    !preg_match('/stamp card|loyalty program|wallet pass/i', $welcome['body']));
check('drip waits for a subscription rather than guessing LITE', (function () {
    $src = file_get_contents(__DIR__ . '/../app/Services/OnboardingService.php');
    $start = strpos($src, 'function processDrip');
    $body = substr($src, $start);
    return str_contains($body, 'if (!$sub)') && strpos($body, 'if (!$sub)') < strpos($body, 'reviewsDrip');
})());
check('later drip days still exist and trial reminders are unchanged',
    str_contains(OnboardingService::reviewsDrip(12, ['owner_name' => 'Sam'])['subject'], 'trial ends in 2 days')
    && str_contains(OnboardingService::reviewsDrip(7, ['owner_name' => 'Sam'])['body'], "Clicks aren't reviews"));

echo "Starter kit: staff script compliance\n";
$script = ReviewsStarterKitService::staffScript();
$sayText = implode("\n", array_map(fn($r) => $r[1], $script['say']));
check('script invites everyone and asks how the visit went',
    str_contains($script['say'][0][0], 'every customer')
    && str_contains($sayText, 'how we did')
    && str_contains(implode(' ', $script['rules']), 'Ask everyone the same way'));
check('no spoken line asks for a rating or offers anything',
    !preg_match('/five stars|5 stars|good review|positive review|% off|free (stamp|item|coffee)|discount for/i', $sayText)
    || str_contains($sayText, 'no discount or freebie for a review'));
check('spoken lines never route anyone away from Google',
    !preg_match("/don't put that on google|instead of google|only.*privately|keep it private/i",
        str_replace("isn't instead of Google", '', $sayText)));
check('unhappy line fixes first, then offers both options', (function () use ($script) {
    $line = '';
    foreach ($script['say'] as [$label, $text]) if (str_contains($label, 'unhappy')) $line = $text;
    return str_contains($line, "I'm sorry") && str_contains($line, 'fix what I can')
        && str_contains($line, 'review us on Google') && str_contains($line, 'private note')
        && str_contains($line, "isn't instead of Google")
        && strpos($line, 'fix what I can') < strpos($line, 'review us on Google');
})());
check('rules ban screening, incentives and staff reviews', (function () use ($script) {
    $rules = implode(' ', $script['rules']);
    return str_contains($rules, 'review gating') && str_contains($rules, 'Never ask for five stars')
        && str_contains($rules, 'Offer nothing in exchange')
        && str_contains($rules, "shouldn't review the shop");
})());
check('honesty lines keep today and waiting apart', (function () {
    $h = ReviewsStarterKitService::honestyLines();
    return str_contains($h['today'], 'private feedback')
        && str_contains($h['waiting'], "aren't live")
        && !str_contains($h['today'], 'AI reply drafts')
        && str_contains($h['clicks'], "isn't a review");
})());

echo "Starter kit: print materials\n";
$kitBiz = ['id' => 99, 'name' => 'Scoop & Smile', 'slug' => 'scoop-smile',
    'primary_color' => '#831843', 'secondary_color' => '#f59e0b', 'logo_path' => null];
$kitLoc = ['id' => 3, 'name' => 'Downtown', 'address' => '1 Main St', 'city' => 'Charlotte'];
$kitUrls = [
    'qr' => 'https://stampgrowth.com/review/scoop-smile/3?src=qr',
    'nfc' => 'https://stampgrowth.com/review/scoop-smile/3?src=nfc',
    'receipt' => 'https://stampgrowth.com/review/scoop-smile/3?src=receipt',
    'link' => 'https://stampgrowth.com/review/scoop-smile/3?src=link',
    'receipt_text' => "How did we do at Scoop & Smile (Downtown)?\nReview us on Google, or tell the owner privately:\nhttps://stampgrowth.com/review/scoop-smile/3?src=receipt",
];
$kitPdf = PdfService::starterKitPdf($kitBiz, $kitLoc, $kitUrls, true);
check('kit PDF is five pages with a real xref',
    str_starts_with($kitPdf, '%PDF-1.4') && substr_count($kitPdf, '/Type /Page ') === 5
    && str_contains($kitPdf, '/Count 5') && str_ends_with($kitPdf, '%%EOF'));
check('kit PDF holds checklist, card, poster, script and receipt copy',
    str_contains($kitPdf, 'Your 15-minute setup') && str_contains($kitPdf, 'Counter card')
    && str_contains($kitPdf, 'How did we do?') && str_contains($kitPdf, 'What staff can say')
    && str_contains($kitPdf, 'Receipt copy') && str_contains($kitPdf, 'src=receipt'));
check('kit PDF keeps the honesty limits on paper',
    str_contains($kitPdf, 'Still waiting on Google')
    && str_contains($kitPdf, "can't promise a first review"));
check('unconnected kit warns before printing, connected one doesn\'t',
    str_contains(PdfService::starterKitPdf($kitBiz, $kitLoc, $kitUrls, false), 'BEFORE YOU PRINT')
    && !str_contains($kitPdf, 'BEFORE YOU PRINT'));
check('printed ask stays neutral',
    !preg_match('/five stars|5 stars|% off|free stamp for/i',
        PdfService::reviewCounterCardPdf($kitBiz, $kitLoc, $kitUrls['qr'])));
check('counter card and poster still build on their own',
    substr_count(PdfService::reviewCounterCardPdf($kitBiz, $kitLoc, $kitUrls['qr']), '/Type /Page ') === 1
    && substr_count(PdfService::reviewPosterPdf($kitBiz, $kitLoc, $kitUrls['qr']), '/Type /Page ') === 1
    && substr_count(PdfService::posterPdf($kitBiz, null, 'https://stampgrowth.com/b/scoop-smile'), '/Type /Page ') === 1);
check('long URLs wrap instead of running off the page',
    max(array_map('strlen', PdfService::wrapPdfText(str_repeat('x', 300), 92))) <= 92);
check('poster download now records itself', (function () {
    $src = file_get_contents(__DIR__ . '/../app/Controllers/ReviewController.php');
    return str_contains($src, 'ReviewsStarterKitService::recordDownload');
})());

echo "Starter kit: migration and admin\n";
$sql = file_get_contents(__DIR__ . '/../database/migrations/016_reviews_starter_kit.sql');
check('migration 016 is one idempotent table with a cascade',
    substr_count(preg_replace('/^--.*$/m', '', $sql), 'CREATE TABLE IF NOT EXISTS') === 1
    && !preg_match('/^\s*(ALTER|DROP|UPDATE|INSERT|DELETE)\b/mi', preg_replace('/^--.*$/m', '', $sql))
    && str_contains($sql, 'ON DELETE CASCADE')
    && str_contains($sql, 'UNIQUE KEY uq_onboarding_step (business_id, step_key)'));
check('schema.sql carries the same table',
    str_contains(file_get_contents(__DIR__ . '/../database/schema.sql'), 'onboarding_step_completions'));
check('admin reads kit progress from the kit itself', (function () {
    $src = file_get_contents(__DIR__ . '/../app/Services/AdminReviewsService.php');
    $view = file_get_contents(__DIR__ . '/../app/Views/admin/reviews.php');
    return str_contains($src, 'ReviewsStarterKitService::state')
        && str_contains($src, 'onboarding_step_completions')
        && str_contains($view, 'Starter kit') && str_contains($view, 'google_link');
})());
check('admin CSV names the next step', (function () {
    $cells = AdminReviewsService::csvCells([[
        'name' => 'Scoop & Smile', 'slug' => 'scoop-smile', 'owner_email' => 'o@example.test',
        'locations' => 1, 'asks_30' => 0, 'clicks_30' => 0, 'click_rate_30' => null,
        'feedback_30' => 0, 'alerts_open' => 0, 'alerts_on' => true, 'ai_used' => 0,
        'ai_limit' => 50, 'customers_kept' => 0,
        'starter_kit' => ReviewsStarterKitService::state([]),
    ]]);
    return in_array('Starter kit next step', $cells[0], true)
        && in_array('Connect your Google listing', $cells[1], true)
        && in_array('0/6', $cells[1], true);
})());
check('materials page stops promising stamp-card joins to REVIEWS', (function () {
    $view = file_get_contents(__DIR__ . '/../app/Views/dashboard/review_materials.php');
    return substr_count($view, '$hasLoyalty') >= 3 && str_contains($view, 'starter-kit');
})());
