<?php
/**
 * Standalone test runner — works without PHPUnit or vendor/.
 * Usage: php tests/run.php   (exit code 0 = all passed)
 */
require __DIR__ . '/bootstrap.php';

use App\Services\LoyaltyService;
use App\Services\PlanService;
use App\Services\QrService;
use App\Services\StripeService;
use App\Services\TotpService;
use App\Services\AutomationService;
use App\Services\FeedbackService;
use App\Services\GeofenceService;
use App\Services\ReferralService;
use App\Services\RetentionService;
use App\Services\RoiService;
use App\Services\SmsService;
use App\Services\TierService;
use App\Controllers\DesignerController;
use App\Services\CardDesignService;
use App\Services\MilestoneService;
use App\Services\PushService;
use App\Services\QrEncoderService;
use App\Services\MyStoresService;
use App\Services\TrialBillingService;
use App\Services\PayPalService;
use App\Services\WinbackService;
use App\Services\ApiKeyService;
use App\Services\AnalyticsService;
use App\Controllers\McpController;
use App\Services\UpgradePromptService;
use App\Services\TwilioVerifyService;
use App\Services\ReviewService;
use App\Services\FeatureCatalog;

$passed = 0;
$failed = 0;
function check(string $name, bool $condition): void
{
    global $passed, $failed;
    if ($condition) { $passed++; echo "  PASS  $name\n"; }
    else { $failed++; echo "  FAIL  $name\n"; }
}

echo "LoyaltyService\n";
$now = 1_700_000_000;
check('cooldown blocks stamp 10m after previous (60m cooldown)', LoyaltyService::cooldownActive($now - 600, 60, $now));
check('cooldown allows stamp after 61m', !LoyaltyService::cooldownActive($now - 3660, 60, $now));
check('no cooldown when disabled', !LoyaltyService::cooldownActive($now - 60, 0, $now));
check('daily cap allows 3rd stamp of 3', !LoyaltyService::exceedsDailyCap(2, 1, 3));
check('daily cap blocks 4th stamp of 3', LoyaltyService::exceedsDailyCap(3, 1, 3));
check('daily cap 0 = unlimited', !LoyaltyService::exceedsDailyCap(100, 5, 0));
check('full card: 9+1 of 10 = 1 reward, 0 remainder', LoyaltyService::cardMath(9, 1, 10) === ['rewards' => 1, 'remainder' => 0]);
check('overflow card: 8+5 of 10 = 1 reward, 3 remainder', LoyaltyService::cardMath(8, 5, 10) === ['rewards' => 1, 'remainder' => 3]);
check('double reward: 0+21 of 10 = 2 rewards, 1 remainder', LoyaltyService::cardMath(0, 21, 10) === ['rewards' => 2, 'remainder' => 1]);
check('points: $12.99 at 2pts/$ = 25', LoyaltyService::pointsForAmount(12.99, 2) === 25);
check('tier: 25 visits = Gold', LoyaltyService::tierForVisits(25, LoyaltyService::defaultTiers()) === 'Gold');

echo "PlanService limits\n";
check('LITE 1 location: 0 used can add', PlanService::withinLimit(0, 1));
check('LITE 1 location: 1 used cannot add', !PlanService::withinLimit(1, 1));
check('LITE 3 sellers: 3 used cannot add', !PlanService::withinLimit(3, 3));
check('GROWTH 10 sellers: 9 used can add', PlanService::withinLimit(9, 10));
check('PREMIUM unlimited locations', PlanService::withinLimit(10000, -1));

echo "QR signed tokens\n";
$token = QrService::signedToken(['type' => 'customer', 'customer_id' => 42], 60);
$payload = QrService::verifyToken($token);
check('token round-trip', $payload !== null && $payload['customer_id'] === 42);
check('expired token rejected (60s TTL)', QrService::verifyToken($token, time() + 61) === null);
check('tampered token rejected', QrService::verifyToken(explode('.', $token)[0] . '.badsig') === null);
check('garbage token rejected', QrService::verifyToken('hello') === null);

echo "TOTP 2FA\n";
$secret = TotpService::generateSecret();
$code = TotpService::codeAt($secret, $now);
check('valid TOTP code verifies', TotpService::verify($secret, $code, $now));
check('TOTP drift window ±30s', TotpService::verify($secret, $code, $now + 30));
$wrong = $code === '123456' ? '654321' : '123456';
check('wrong TOTP code rejected', !TotpService::verify($secret, $wrong, $now));

echo "Stripe webhook signature\n";
$payload = '{"type":"invoice.paid"}';
$ts = time();
$sig = hash_hmac('sha256', $ts . '.' . $payload, 'whsec_test');
check('valid signature accepted', StripeService::verifyWebhookSignature($payload, "t=$ts,v1=$sig", 'whsec_test'));
check('wrong secret rejected', !StripeService::verifyWebhookSignature($payload, "t=$ts,v1=$sig", 'nope'));
check('stale timestamp rejected', !StripeService::verifyWebhookSignature($payload, 't=' . ($ts - 3600) . ',v1=' . hash_hmac('sha256', ($ts - 3600) . '.' . $payload, 'whsec_test'), 'whsec_test'));


echo "Growth: ROI calculator\n";
$roi = RoiService::calculate(12.0, 800, 10.0, 29.99);
check('ROI extra visits 800x10% = 80', $roi['extra_visits'] === 80.0);
check('ROI extra revenue 80x$12 = $960', $roi['extra_revenue'] === 960.0);
check('ROI net gain $960-$29.99', $roi['net_gain'] === 930.01);
check('ROI multiple ~32x', $roi['roi_multiple'] === 32.01);
check('ROI payback visits ceil(29.99/12)=3', $roi['payback_visits'] === 3);
check('ROI zero plan cost => 0 multiple', RoiService::calculate(12, 800, 10, 0)['roi_multiple'] === 0.0);
check('ROI clamps negatives', RoiService::calculate(-5, -10, -3, -1)['extra_revenue'] === 0.0);
check('ROI clamps uplift at 200%', RoiService::calculate(10, 100, 500, 10)['extra_visits'] === 200.0);

echo "Growth: founding seats\n";
check('seats left 50-12=38', ReferralService::seatsLeft(50, 12) === 38);
check('seats sold out at 50/50', ReferralService::seatsLeft(50, 50) === 0 && !ReferralService::couponHasSeat(50, 50));
check('seats never negative', ReferralService::seatsLeft(50, 60) === 0);
check('unlimited coupon seats null', ReferralService::seatsLeft(null, 999) === null && ReferralService::couponHasSeat(null, 999));

echo "Growth: business referral credits\n";
check('credit = one month of referrer plan', ReferralService::creditAmount(29.99) === 29.99);
check('credit clamps negative price', ReferralService::creditAmount(-10) === 0.0);
check('apply credits partial', ReferralService::applyCreditsToAmount(29.99, [10.0]) === [19.99, 10.0]);
check('apply credits full cover', ReferralService::applyCreditsToAmount(29.99, [29.99]) === [0.0, 29.99]);
check('apply credits over-cover capped', ReferralService::applyCreditsToAmount(20.0, [15.0, 15.0]) === [0.0, 20.0]);
check('apply no credits', ReferralService::applyCreditsToAmount(9.99, []) === [9.99, 0.0]);

echo "Growth: customer referral logic\n";
check('customer bonus default 1', ReferralService::customerBonusStamps(null) === 1);
check('customer bonus configured 2', ReferralService::customerBonusStamps(2) === 2);
check('customer bonus clamped 0..10', ReferralService::customerBonusStamps(-3) === 0 && ReferralService::customerBonusStamps(99) === 10);
check('pending referral rewards once', ReferralService::shouldRewardCustomerReferral('pending', 1));
check('rewarded referral does not re-reward', !ReferralService::shouldRewardCustomerReferral('rewarded', 1));
check('zero bonus never rewards', !ReferralService::shouldRewardCustomerReferral('pending', 0));

echo "Growth: automation trigger evaluation\n";
$now = strtotime('2026-12-13 15:00:00');
$r = AutomationService::evaluate('no_visit_days', ['days' => 30], ['last_visit_at' => '2026-11-01 10:00:00'], $now);
check('no visit 42d fires at 30d threshold', $r['fire'] === true);
check('no visit bucket is weekly (w6)', $r['bucket'] === 'w6');
check('no visit 10d does not fire', AutomationService::evaluate('no_visit_days', ['days' => 30], ['last_visit_at' => '2026-12-03 10:00:00'], $now)['fire'] === false);
check('no visit without history does not fire', AutomationService::evaluate('no_visit_days', ['days' => 30], [], $now)['fire'] === false);
check('birthday fires on the day', AutomationService::evaluate('birthday', [], ['birthday' => '1990-12-13'], $now)['fire'] === true);
check('birthday does not fire other days', AutomationService::evaluate('birthday', [], ['birthday' => '1990-12-14'], $now)['fire'] === false);
check('birthday bucket is yearly', AutomationService::evaluate('birthday', [], ['birthday' => '1990-12-13'], $now)['bucket'] === '2026');
check('anniversary fires after 1+ years', AutomationService::evaluate('join_anniversary', [], ['joined_at' => '2024-12-13 09:00:00'], $now)['fire'] === true);
check('anniversary does not fire in first year', AutomationService::evaluate('join_anniversary', [], ['joined_at' => '2026-12-13 09:00:00'], $now)['fire'] === false);
$r = AutomationService::evaluate('one_stamp_left', [], ['stamps_count' => 9, 'stamps_required' => 10, 'card_id' => 7], $now);
check('one stamp left fires at 9/10', $r['fire'] === true && $r['bucket'] === 'card7-9');
check('one stamp left quiet at 8/10', AutomationService::evaluate('one_stamp_left', [], ['stamps_count' => 8, 'stamps_required' => 10], $now)['fire'] === false);
$r = AutomationService::evaluate('reward_unused_days', ['days' => 7], ['reward_available_since' => '2026-12-01 10:00:00', 'reward_id' => 5], $now);
check('reward unused 12d fires at 7d', $r['fire'] === true && $r['bucket'] === 'reward5-w1');
check('reward unused 3d quiet', AutomationService::evaluate('reward_unused_days', ['days' => 7], ['reward_available_since' => '2026-12-10 10:00:00'], $now)['fire'] === false);
check('dedupe key format', AutomationService::dedupeKey(3, 9, 'w6') === '3:9:w6');
check('unknown trigger never fires', AutomationService::evaluate('nope', [], [], $now)['fire'] === false);

echo "Growth: tiers\n";
$ts = TierService::DEFAULTS;
check('0 visits Bronze', TierService::tierForVisits90(0, $ts) === 'Bronze');
check('5 visits Bronze (silver at 6)', TierService::tierForVisits90(5, $ts) === 'Bronze');
check('6 visits Silver', TierService::tierForVisits90(6, $ts) === 'Silver');
check('11 visits Silver', TierService::tierForVisits90(11, $ts) === 'Silver');
check('12 visits Gold', TierService::tierForVisits90(12, $ts) === 'Gold');
$prog = TierService::progress(4, $ts);
check('progress 4 visits: 2 to Silver', $prog['next_tier'] === 'Silver' && $prog['visits_to_next'] === 2);
check('progress Gold is terminal', TierService::progress(20, $ts)['next_tier'] === null);
check('Gold multiplier 2x', TierService::multiplierFor('Gold', $ts) === 2);
check('tiers disabled => 1x', TierService::multiplierFor('Gold', array_merge($ts, ['is_enabled' => 0])) === 1);

echo "Growth: nudges, multiplier, feedback, geofence, retention, SMS\n";
check('nudge 1 stamp singular', LoyaltyService::progressNudge(9, 10) === '1 stamp to your reward');
check('nudge plural + reward name', LoyaltyService::progressNudge(7, 10, 'Free scoop') === '3 stamps to your reward (Free scoop)');
check('nudge reward ready', LoyaltyService::progressNudge(10, 10) === 'Your reward is ready!');
check('points nudge', LoyaltyService::pointsNudge(80, 100) === '20 points to your reward');
check('stamp multiplier double window', LoyaltyService::stampMultiplier(true, 1) === 2);
check('stamp multiplier takes max not stack', LoyaltyService::stampMultiplier(true, 2) === 2);
// The 4 rating-gating checks that lived here went with the gating itself
// (20261220a); see the review section at the end of this file.
$saturday3pm = strtotime('2026-12-12 15:00:00'); // Saturday
check('slow hours inside window', GeofenceService::inSlowHours(['sat' => [14, 17]], $saturday3pm));
check('slow hours outside window', !GeofenceService::inSlowHours(['sat' => [9, 12]], $saturday3pm));
check('slow hours overnight window', GeofenceService::inSlowHours(['sat' => [22, 2]], strtotime('2026-12-12 23:30:00')));
check('slow hours overnight end excluded', !GeofenceService::inSlowHours(['sat' => [22, 2]], strtotime('2026-12-12 03:00:00')));
check('retention percent', RetentionService::percent(25, 100) === 25.0 && RetentionService::percent(1, 0) === 0.0);
check('attributed revenue', RetentionService::attributedRevenue(40, 12.0) === 480.0);
check('phone normalize US 10-digit', SmsService::normalizePhone('(555) 000-1234') === '+15550001234');
check('phone validity', SmsService::isValidPhone('+1 555 000 1234') && !SmsService::isValidPhone('123'));


echo "Card designer (20261213c)\n";
check('ten templates defined', count(CardDesignService::TEMPLATES) === 10
    && isset(CardDesignService::TEMPLATES['paper'], CardDesignService::TEMPLATES['cafe'],
             CardDesignService::TEMPLATES['restaurant'], CardDesignService::TEMPLATES['beauty'],
             CardDesignService::TEMPLATES['ice-cream'], CardDesignService::TEMPLATES['salon']));
check('template validation fallback', CardDesignService::validTemplate('nope') === 'paper'
    && CardDesignService::validTemplate('cafe') === 'cafe');
check('icon validation fallback', CardDesignService::validIcon('nope') === 'star'
    && CardDesignService::validIcon('scoop') === 'scoop');
check('color validation', CardDesignService::validColor('#db2777', '#000000') === '#db2777'
    && CardDesignService::validColor('red', '#000000') === '#000000'
    && CardDesignService::validColor('#12345', '#000000') === '#000000');
$legacyBiz = ['name' => 'Old', 'primary_color' => '#123456', 'secondary_color' => '#abcdef'];
$legacyDesign = CardDesignService::design($legacyBiz);
check('design falls back to brand colours', $legacyDesign['bg'] === '#123456' && $legacyDesign['stamp'] === '#abcdef');
$customBiz = $legacyBiz + ['card_template' => 'ice-cream', 'card_bg_color' => '#db2777',
    'card_stamp_color' => '#f59e0b', 'card_reward_color' => '#fde68a', 'card_text_color' => '#ffffff',
    'card_stamp_icon' => 'scoop', 'card_reward_icon' => 'gift', 'card_header_image' => '/uploads/h.jpg'];
$customDesign = CardDesignService::design($customBiz);
check('design uses dedicated columns', $customDesign['template'] === 'ice-cream'
    && $customDesign['bg'] === '#db2777' && $customDesign['stamp_icon'] === 'scoop'
    && $customDesign['header_image'] === '/uploads/h.jpg');
check('icon svg renders path', str_contains(CardDesignService::iconSvg('coffee', 20), '<svg')
    && str_contains(CardDesignService::iconSvg('coffee', 20), 'viewBox="0 0 24 24"'));
check('six QR styles defined', count(CardDesignService::QR_STYLES) === 6
    && CardDesignService::validQrStyle('boho') === 'boho'
    && CardDesignService::validQrStyle('nope') === 'simple');
$qrSettings = CardDesignService::qrSettings(['qr_style' => 'dotted', 'qr_color' => '#111111',
    'qr_bg_color' => '#eeeeee', 'qr_center_logo' => 1]);
check('qr settings read columns', $qrSettings['style'] === 'dotted' && $qrSettings['center_logo'] === true
    && $qrSettings['style_def']['label'] === 'Dotted');

echo "Quarterly pricing (20261213c)\n";
check('quarterly LITE 9.99 -> 26.99', CardDesignService::quarterlyPrice(9.99) === 26.99);
check('quarterly GROWTH 29.99 -> 80.99', CardDesignService::quarterlyPrice(29.99) === 80.99);
check('quarterly PREMIUM 79.99 -> 215.99', CardDesignService::quarterlyPrice(79.99) === 215.99);
$growth = ['price_monthly' => 29.99, 'price_quarterly' => 80.99, 'price_yearly' => 299.90];
check('interval price quarterly', CardDesignService::intervalPrice($growth, 'quarterly') === 80.99);
check('interval price quarterly computed fallback',
    CardDesignService::intervalPrice(['price_monthly' => 29.99], 'quarterly') === 80.99);
check('monthly equivalent quarterly', CardDesignService::monthlyEquivalent($growth, 'quarterly') === 27.0);
check('monthly equivalent yearly', CardDesignService::monthlyEquivalent($growth, 'yearly') === 24.99);
check('interval normalization', CardDesignService::normalizeInterval('quarterly') === 'quarterly'
    && CardDesignService::normalizeInterval('weekly') === 'monthly'
    && CardDesignService::normalizeInterval(null) === 'monthly');

echo "Stamps-required validation (any count 2-50)\n";
check('5 stamps valid', DesignerController::validStampsRequired('5') === 5);
check('10 stamps valid', DesignerController::validStampsRequired(10) === 10);
check('bounds 2 and 50 valid', DesignerController::validStampsRequired('2') === 2
    && DesignerController::validStampsRequired('50') === 50);
check('1 and 51 invalid', DesignerController::validStampsRequired('1') === null
    && DesignerController::validStampsRequired('51') === null);
check('non-numeric and fractional invalid', DesignerController::validStampsRequired('abc') === null
    && DesignerController::validStampsRequired('5.5') === null
    && DesignerController::validStampsRequired('') === null);

echo "Milestone push detection\n";
check('9th of 10 = near reward', MilestoneService::detect(8, 1, 10) === [MilestoneService::NEAR]);
check('10th of 10 = reward ready', MilestoneService::detect(9, 1, 10) === [MilestoneService::READY]);
check('jump 8+2 of 10 = ready only', MilestoneService::detect(8, 2, 10) === [MilestoneService::READY]);
check('4th of 5 = near reward', MilestoneService::detect(3, 1, 5) === [MilestoneService::NEAR]);
check('5th of 5 = reward ready', MilestoneService::detect(4, 1, 5) === [MilestoneService::READY]);
check('11th of 12 = near reward', MilestoneService::detect(10, 1, 12) === [MilestoneService::NEAR]);
check('no milestone mid-card', MilestoneService::detect(3, 1, 10) === []);
check('no milestone without stamps', MilestoneService::detect(9, 0, 10) === []);
check('already near, no re-fire on 0', MilestoneService::detect(9, 0, 10) === []);
check('count lowered below progress = ready on next stamp',
    MilestoneService::detect(8, 1, 5) === [MilestoneService::READY]);
check('points 90% = near reward', MilestoneService::detect(80, 10, 100, 'points') === [MilestoneService::NEAR]);
check('points 89+1 = near reward', MilestoneService::detect(89, 1, 100, 'points') === [MilestoneService::NEAR]);
check('points 100% = reward ready', MilestoneService::detect(90, 10, 100, 'points') === [MilestoneService::READY]);
check('points jump past both = ready only', MilestoneService::detect(80, 20, 100, 'points') === [MilestoneService::READY]);
check('points below threshold quiet', MilestoneService::detect(50, 10, 100, 'points') === []);
check('milestone dedupe key', MilestoneService::dedupeKey(7, MilestoneService::NEAR) === 'card7:near_reward');
check('points cycle 2 gets its own dedupe key',
    MilestoneService::dedupeKey(7, MilestoneService::NEAR, 1) === 'card7:near_reward:c1'
    && MilestoneService::dedupeKey(7, MilestoneService::READY, 2) === 'card7:reward_ready:c2');
check('rollover remainder 9 of 10 is near for the fresh card',
    MilestoneService::detect(0, 9, 10) === [MilestoneService::NEAR]);
check('2-stamp card: near at 1, ready at 2',
    MilestoneService::detect(0, 1, 2) === [MilestoneService::NEAR]
    && MilestoneService::detect(1, 1, 2) === [MilestoneService::READY]);
check('points near copy is not stamp copy',
    MilestoneService::title(MilestoneService::NEAR, 'points') === 'Almost to your reward'
    && str_contains(MilestoneService::body(MilestoneService::NEAR, 'Scoop', 'Free scoop', null, 'points', 8), '8 points'));
check('empty slow hours is never slow',
    \App\Services\GeofenceService::inSlowHours([], time()) === false);
check('milestone titles', MilestoneService::title(MilestoneService::NEAR) === '1 stamp to your reward'
    && MilestoneService::title(MilestoneService::READY) === 'Your reward is ready');
check('milestone body includes code', str_contains(
    MilestoneService::body(MilestoneService::READY, 'Scoop', 'Free scoop', 'ABC123'), 'ABC123'));

echo "Web push payload + encryption\n";
$pushPayload = PushService::payload('1 stamp to your reward', 'One more visit!', '/wallet', 'milestone_near_reward');
check('push payload lock-screen fields', $pushPayload['title'] === '1 stamp to your reward'
    && $pushPayload['icon'] === '/assets/icon-192.png' && $pushPayload['badge'] === '/assets/icon-192.png'
    && $pushPayload['vibrate'] === [200, 100, 200] && $pushPayload['data']['url'] === '/wallet'
    && $pushPayload['tag'] === 'milestone_near_reward');
if (function_exists('openssl_pkey_new')) {
    $ua = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
    $details = openssl_pkey_get_details($ua);
    $uaPublic = "\x04" . str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT)
        . str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT);
    $b64url = fn($s) => rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    $encrypted = PushService::encryptPayload(
        ['p256dh' => $b64url($uaPublic), 'auth' => $b64url(random_bytes(16))],
        json_encode($pushPayload)
    );
    check('push payload aes128gcm body shape', $encrypted !== null
        && unpack('N', substr($encrypted, 16, 4))[1] === 4096 && ord($encrypted[20]) === 65);
    check('push encryption rejects bad keys',
        PushService::encryptPayload(['p256dh' => 'bad', 'auth' => 'bad'], 'x') === null);
}

echo "QR encoder (local PNG, no vendor)\n";
$qrPng = QrService::pngBytes('https://rasasnap.com/j/scoop-smile', 360, '#831843', '#ffffff');
check('qr png magic bytes', $qrPng !== null && str_starts_with($qrPng, "\x89PNG\r\n\x1a\n"));
check('qr png deterministic', $qrPng === QrService::pngBytes('https://rasasnap.com/j/scoop-smile', 360, '#831843', '#ffffff'));
check('qr version grows with payload', QrEncoderService::versionFor('HELLO') === 1
    && QrEncoderService::versionFor(str_repeat('A', 150)) >= 7);
check('qr over-capacity returns null', QrEncoderService::png(str_repeat('A', 400), 360) === null);
if (function_exists('imagecreatetruecolor')) {
    $logoPath = tempnam(sys_get_temp_dir(), 'ls-logo-') . '.png';
    $img = imagecreatetruecolor(80, 80);
    imagefill($img, 0, 0, imagecolorallocate($img, 219, 39, 119));
    imagepng($img, $logoPath);
    imagedestroy($img);
    $logoQr = QrService::pngBytes('https://rasasnap.com/j/scoop-smile', 720, '#111827', '#ffffff', $logoPath);
    check('qr png with centre logo', $logoQr !== null && str_starts_with($logoQr, "\x89PNG\r\n\x1a\n"));
    @unlink($logoPath);
}

echo "My Stores switcher\n";
$owned = [
    ['id' => 1, 'owner_id' => 7, 'name' => 'Scoop', 'membership_role' => null],
    ['id' => 3, 'owner_id' => 7, 'name' => 'Second', 'membership_role' => 'owner'],
];
$member = [
    ['id' => 1, 'owner_id' => 7, 'name' => 'Scoop', 'membership_role' => 'owner'],
    ['id' => 2, 'owner_id' => 9, 'name' => 'Other shop', 'membership_role' => 'staff'],
];
$merged = MyStoresService::mergeStores($owned, $member);
check('my stores merge dedupes owned+member', array_column($merged, 'id') === [1, 2, 3]);
check('my stores merge keeps membership role', $merged[0]['membership_role'] === 'owner');
check('role label owner wins', MyStoresService::roleLabel(['owner_id' => 7, 'membership_role' => 'staff'], 7) === 'Owner');
check('role label manager', MyStoresService::roleLabel(['owner_id' => 9, 'membership_role' => 'manager'], 7) === 'Manager');
check('role label staff', MyStoresService::roleLabel(['owner_id' => 9, 'membership_role' => 'staff'], 7) === 'Staff');
check('role label super admin fallback', MyStoresService::roleLabel(['owner_id' => 9, 'membership_role' => null], 7, 'super_admin') === 'Super Admin');
$fixedNow = strtotime('2026-12-13 15:00:00');
check('exists since today', MyStoresService::existsSinceLabel('2026-12-13 09:00:00', $fixedNow) === 'Exists since today');
check('exists since yesterday', MyStoresService::existsSinceLabel('2026-12-12 23:00:00', $fixedNow) === 'Exists since yesterday');
check('exists since month year', MyStoresService::existsSinceLabel('2025-03-04 10:00:00', $fixedNow) === 'Exists since Mar 2025');
check('exists since missing date safe', MyStoresService::existsSinceLabel(null, $fixedNow) === 'Exists since today');
$ownerUser = ['id' => 7, 'role_slug' => 'owner'];
check('can open own store', MyStoresService::canOpen(['owner_id' => 7, 'membership_role' => null], $ownerUser));
check('can open member store', MyStoresService::canOpen(['owner_id' => 9, 'membership_role' => 'staff'], $ownerUser));
check('cannot open others store', !MyStoresService::canOpen(['owner_id' => 9, 'membership_role' => null], $ownerUser));
check('cannot open with inactive membership', !MyStoresService::canOpen(['owner_id' => 9, 'membership_role' => ''], $ownerUser));
check('super admin can open any store', MyStoresService::canOpen(
    ['owner_id' => 9, 'membership_role' => null], ['id' => 1, 'role_slug' => 'super_admin']));
check('plan badge trial days left', MyStoresService::planBadge(
    ['status' => 'active', 'plan_name' => 'GROWTH', 'subscription_status' => 'trialing',
     'trial_ends_at' => date('Y-m-d H:i:s', $fixedNow + 9 * 86400)], $fixedNow) === 'GROWTH · Trial, 9 days left');
check('plan badge active', MyStoresService::planBadge(
    ['status' => 'active', 'plan_name' => 'PREMIUM', 'subscription_status' => 'active']) === 'PREMIUM · Active');
check('plan badge suspended wins', MyStoresService::planBadge(
    ['status' => 'suspended', 'plan_name' => 'LITE', 'subscription_status' => 'active']) === 'Suspended');
check('plan badge no plan', MyStoresService::planBadge(['status' => 'active']) === 'No plan yet');
check('store limit is 10', MyStoresService::MAX_STORES_PER_USER === 10);

echo "Card upfront, charge after trial (20261213e)\n";
$fixedNow = strtotime('2026-12-13 15:00:00');
$visa = TrialBillingService::validateCard('4242 4242 4242 4242', '12', '2034', '123', $fixedNow);
check('demo Visa 4242 accepted', $visa['ok'] === true && $visa['brand'] === 'Visa' && $visa['last4'] === '4242');
check('demo Visa expiry stored', $visa['exp_month'] === 12 && $visa['exp_year'] === 2034);
$declined = TrialBillingService::validateCard('4000 0000 0000 0002', '12', '2034', '123', $fixedNow);
check('decline test card 4000…0002 declined', $declined['ok'] === false && $declined['declined'] === true);
check('luhn-invalid card rejected', TrialBillingService::validateCard('4242 4242 4242 4241', '12', '2034', '123', $fixedNow)['ok'] === false);
check('expired card rejected', TrialBillingService::validateCard('4242424242424242', '11', '2026', '123', $fixedNow)['ok'] === false);
check('current expiry month accepted', TrialBillingService::validateCard('4242424242424242', '12', '2026', '123', $fixedNow)['ok'] === true);
check('bad CVC rejected', TrialBillingService::validateCard('4242424242424242', '12', '2034', '12', $fixedNow)['ok'] === false);
check('2-digit expiry year accepted', TrialBillingService::validateCard('4242424242424242', '12', '34', '123', $fixedNow)['exp_year'] === 2034);
check('brand detection Mastercard', TrialBillingService::brandFor('5555555555554444') === 'Mastercard');
check('brand detection Amex', TrialBillingService::brandFor('378282246310005') === 'American Express');
check('amex 15-digit + 4-digit CVC accepted',
    TrialBillingService::validateCard('378282246310005', '12', '2034', '1234', $fixedNow)['ok'] === true);
check('luhn helper', TrialBillingService::luhnValid('4242424242424242') && !TrialBillingService::luhnValid('4242424242424241'));
$stored = TrialBillingService::storageFields($visa);
check('storage is brand/last4/expiry only (no PAN/CVC)',
    array_keys($stored) === ['card_brand', 'card_last4', 'card_exp_month', 'card_exp_year']
    && !in_array('4242424242424242', $stored, true) && !in_array('123', $stored, true));
check('trial is 14 days', TrialBillingService::TRIAL_DAYS === 14
    && TrialBillingService::trialEndsAt($fixedNow) === date('Y-m-d H:i:s', $fixedNow + 14 * 86400));
$trialSub = ['status' => 'trialing', 'trial_ends_at' => date('Y-m-d H:i:s', $fixedNow + 86400),
             'card_brand' => 'Visa', 'card_last4' => '4242'];
check('no charge before trial ends', TrialBillingService::chargeDecision($trialSub, $fixedNow) === 'wait');
check('charge exactly at trial end',
    TrialBillingService::chargeDecision($trialSub, $fixedNow + 86400) === 'charge');
check('charge after trial end',
    TrialBillingService::chargeDecision($trialSub, $fixedNow + 2 * 86400) === 'charge');
$canceledTrial = array_merge($trialSub, ['status' => 'canceled']);
check('cancel before trial end = never charge',
    TrialBillingService::chargeDecision($canceledTrial, $fixedNow + 30 * 86400) === 'no_charge');
$noCardTrial = ['status' => 'trialing', 'trial_ends_at' => date('Y-m-d H:i:s', $fixedNow - 3600)];
check('trial ended without card = no charge possible',
    TrialBillingService::chargeDecision($noCardTrial, $fixedNow) === 'no_payment');
check('active subscription not re-charged by trial cron',
    TrialBillingService::chargeDecision(['status' => 'active'], $fixedNow) === 'already_active');
check('has payment method via last4', TrialBillingService::hasPaymentMethod($trialSub)
    && !TrialBillingService::hasPaymentMethod($noCardTrial) && !TrialBillingService::hasPaymentMethod(null));
$growthPlan = ['price_monthly' => 29.99, 'price_quarterly' => 80.99, 'price_yearly' => 299.90];
check('trial charge monthly full price', TrialBillingService::trialChargeAmount($growthPlan, 'monthly') === 29.99);
check('FOUNDING40 first charge monthly 29.99 -> 17.99',
    TrialBillingService::trialChargeAmount($growthPlan, 'monthly', ['discount_percent' => 40]) === 17.99);
check('FOUNDING40 first charge quarterly 80.99 -> 48.59',
    TrialBillingService::trialChargeAmount($growthPlan, 'quarterly', ['discount_percent' => 40]) === 48.59);
check('FOUNDING40 first charge yearly 299.90 -> 179.94',
    TrialBillingService::trialChargeAmount($growthPlan, 'yearly', ['discount_percent' => 40]) === 179.94);
check('amount-off coupon floors at zero',
    TrialBillingService::trialChargeAmount($growthPlan, 'monthly', ['amount_off' => 50]) === 0.0);
check('period end monthly/quarterly/yearly',
    TrialBillingService::periodEnd('monthly', $fixedNow) === date('Y-m-d H:i:s', strtotime('+1 month', $fixedNow))
    && TrialBillingService::periodEnd('quarterly', $fixedNow) === date('Y-m-d H:i:s', strtotime('+3 months', $fixedNow))
    && TrialBillingService::periodEnd('yearly', $fixedNow) === date('Y-m-d H:i:s', strtotime('+1 year', $fixedNow)));

echo "PayPal default provider, demo billing removed (20261213f)\n";
$setEnv = function (string $key, ?string $value): void {
    if ($value === null) { putenv($key . '='); $_ENV[$key] = ''; }
    else { putenv($key . '=' . $value); $_ENV[$key] = $value; }
};
$setEnv('PAYMENT_PROVIDER', null);
$setEnv('PAYPAL_CLIENT_ID', null);
$setEnv('PAYPAL_CLIENT_SECRET', null);
$setEnv('PAYPAL_WEBHOOK_ID', null);
$setEnv('PAYPAL_MODE', null);
$setEnv('PAYPAL_MERCHANT_EMAIL', null);
$setEnv('STRIPE_SECRET_KEY', null);
check('no stripe key = paypal default', PayPalService::defaultProvider() === 'paypal');
$setEnv('STRIPE_SECRET_KEY', 'rk_test_dummy');
check('stripe configured = stripe primary by default', PayPalService::defaultProvider() === 'stripe');
$setEnv('PAYMENT_PROVIDER', 'paypal');
$setEnv('PAYPAL_CLIENT_ID', 'x'); $setEnv('PAYPAL_CLIENT_SECRET', 'y');
check('PAYMENT_PROVIDER=paypal forces paypal when configured', PayPalService::defaultProvider() === 'paypal');
$setEnv('PAYPAL_CLIENT_ID', null); $setEnv('PAYPAL_CLIENT_SECRET', null);
check('forced paypal unconfigured falls back to stripe', PayPalService::defaultProvider() === 'stripe');
$setEnv('PAYMENT_PROVIDER', 'bogus');
check('unknown provider falls back to stripe when configured', PayPalService::defaultProvider() === 'stripe');
$setEnv('PAYMENT_PROVIDER', null); $setEnv('STRIPE_SECRET_KEY', null);
check('merchant email defaults to vyomitsolutions@gmail.com',
    PayPalService::merchantEmail() === 'vyomitsolutions@gmail.com');
check('mode defaults to live + live API base',
    PayPalService::mode() === 'live' && PayPalService::baseUrl() === 'https://api-m.paypal.com');
$setEnv('PAYPAL_MODE', 'sandbox');
check('sandbox mode + sandbox API base',
    PayPalService::mode() === 'sandbox' && PayPalService::baseUrl() === 'https://api-m.sandbox.paypal.com');
$setEnv('PAYPAL_MODE', null);
check('missing credentials = not configured (no demo fallback)',
    !PayPalService::isConfigured()
    && PayPalService::missingConfig() === ['PAYPAL_CLIENT_ID', 'PAYPAL_CLIENT_SECRET', 'PAYPAL_WEBHOOK_ID']);
$status = PayPalService::status();
check('admin status shows merchant + webhook URL, no secrets',
    $status['merchant_email'] === 'vyomitsolutions@gmail.com'
    && str_ends_with($status['webhook_url'], '/webhooks/paypal')
    && !isset($status['client_secret']) && $status['configured'] === false);
check('webhook verification refuses when not configured',
    PayPalService::verifyWebhook([], ['id' => 'WH-1']) === false);
check('unconfigured PayPal = Stripe-only public copy (20261216a)',
    PayPalService::paymentWording() === 'Secure card payment via Stripe'
    && PayPalService::providerWording() === 'Stripe');
$setEnv('PAYPAL_CLIENT_ID', 'test-client'); $setEnv('PAYPAL_CLIENT_SECRET', 'test-secret');
check('configured PayPal = copy expands to Stripe or PayPal',
    PayPalService::paymentWording() === 'Secure card payment via Stripe or PayPal'
    && PayPalService::providerWording() === 'Stripe or PayPal');
$setEnv('PAYPAL_CLIENT_ID', null); $setEnv('PAYPAL_CLIENT_SECRET', null);

// Plan payload: $0 14-day TRIAL cycle, then REGULAR forever.
$ppPlan = ['id' => 2, 'name' => 'GROWTH', 'price_monthly' => 29.99,
           'price_quarterly' => 80.99, 'price_yearly' => 299.90];
$payload = PayPalService::planPayload($ppPlan, 'monthly', null, 'PROD-1');
check('plan payload trial cycle $0 for 14 days',
    $payload['billing_cycles'][0]['tenure_type'] === 'TRIAL'
    && $payload['billing_cycles'][0]['frequency'] === ['interval_unit' => 'DAY', 'interval_count' => 14]
    && $payload['billing_cycles'][0]['total_cycles'] === 1
    && $payload['billing_cycles'][0]['pricing_scheme']['fixed_price']['value'] === '0.00');
check('plan payload regular monthly cycle forever at full price',
    count($payload['billing_cycles']) === 2
    && $payload['billing_cycles'][1]['tenure_type'] === 'REGULAR'
    && $payload['billing_cycles'][1]['frequency'] === ['interval_unit' => 'MONTH', 'interval_count' => 1]
    && $payload['billing_cycles'][1]['total_cycles'] === 0
    && $payload['billing_cycles'][1]['pricing_scheme']['fixed_price']['value'] === '29.99');
check('quarterly frequency is 3 MONTH',
    PayPalService::frequencyFor('quarterly') === ['interval_unit' => 'MONTH', 'interval_count' => 3]);
check('yearly frequency is 1 YEAR',
    PayPalService::frequencyFor('yearly') === ['interval_unit' => 'YEAR', 'interval_count' => 1]);
$founding = PayPalService::planPayload($ppPlan, 'quarterly',
    ['code' => 'FOUNDING40', 'discount_percent' => 40], 'PROD-1');
check('FOUNDING40 = discounted first regular cycle then full price',
    count($founding['billing_cycles']) === 3
    && $founding['billing_cycles'][1]['total_cycles'] === 1
    && $founding['billing_cycles'][1]['pricing_scheme']['fixed_price']['value'] === '48.59'
    && $founding['billing_cycles'][1]['frequency'] === ['interval_unit' => 'MONTH', 'interval_count' => 3]
    && $founding['billing_cycles'][2]['total_cycles'] === 0
    && $founding['billing_cycles'][2]['pricing_scheme']['fixed_price']['value'] === '80.99'
    && $founding['billing_cycles'][0]['sequence'] === 1
    && $founding['billing_cycles'][1]['sequence'] === 2
    && $founding['billing_cycles'][2]['sequence'] === 3);
$noTrial = PayPalService::planPayload($ppPlan, 'yearly', null, 'PROD-1', 0);
check('zero trial days = no trial cycle, yearly regular',
    count($noTrial['billing_cycles']) === 1
    && $noTrial['billing_cycles'][0]['tenure_type'] === 'REGULAR'
    && $noTrial['billing_cycles'][0]['frequency'] === ['interval_unit' => 'YEAR', 'interval_count' => 1]);
check('custom_id round-trip',
    PayPalService::parseCustomId(PayPalService::customId(7, 2, 'quarterly', 'founding40', 14))
        === ['business_id' => 7, 'plan_id' => 2, 'interval' => 'quarterly',
             'coupon' => 'FOUNDING40', 'trial_days' => 14]
    && PayPalService::parseCustomId('garbage') === null);
check('approval URL extracted from links',
    PayPalService::approvalUrl(['links' => [
        ['rel' => 'self', 'href' => 'https://api-m.paypal.com/x'],
        ['rel' => 'approve', 'href' => 'https://www.paypal.com/approve'],
    ]]) === 'https://www.paypal.com/approve'
    && PayPalService::approvalUrl(['links' => []]) === null);

// Local status mapping incl. cancel during trial.
$trialEndStr = date('Y-m-d H:i:s', $fixedNow + 7 * 86400);
check('PayPal ACTIVE during trial = locally trialing',
    PayPalService::localStatus('ACTIVE', $trialEndStr, $fixedNow) === 'trialing');
check('PayPal ACTIVE after trial = locally active',
    PayPalService::localStatus('ACTIVE', $trialEndStr, $fixedNow + 8 * 86400) === 'active');
check('PayPal CANCELLED/EXPIRED = canceled, SUSPENDED = past_due',
    PayPalService::localStatus('CANCELLED', $trialEndStr, $fixedNow) === 'canceled'
    && PayPalService::localStatus('EXPIRED', null, $fixedNow) === 'canceled'
    && PayPalService::localStatus('SUSPENDED', null, $fixedNow) === 'past_due');
check('has payment method via PayPal subscription id',
    TrialBillingService::hasPaymentMethod(['paypal_subscription_id' => 'I-ABC'])
    && !TrialBillingService::hasPaymentMethod(['payment_provider' => 'paypal']));

// Webhook event mapping.
$activated = PayPalService::mapEvent(['event_type' => 'BILLING.SUBSCRIPTION.ACTIVATED',
    'resource' => ['id' => 'I-123', 'status' => 'ACTIVE', 'custom_id' => 'ls:7:2:monthly:-:14']]);
check('webhook ACTIVATED maps to sync with custom ids',
    $activated['action'] === 'sync' && $activated['paypal_subscription_id'] === 'I-123'
    && $activated['custom']['business_id'] === 7);
$sale = PayPalService::mapEvent(['event_type' => 'PAYMENT.SALE.COMPLETED',
    'resource' => ['id' => 'SALE-9', 'billing_agreement_id' => 'I-123',
                   'amount' => ['total' => '17.99', 'currency' => 'USD']]]);
check('webhook SALE.COMPLETED maps payment + subscription + amount',
    $sale['action'] === 'payment_completed' && $sale['paypal_subscription_id'] === 'I-123'
    && $sale['sale_id'] === 'SALE-9' && $sale['amount'] === 17.99 && $sale['currency'] === 'USD');
check('webhook CANCELLED/SUSPENDED/FAILED mapping',
    PayPalService::mapEvent(['event_type' => 'BILLING.SUBSCRIPTION.CANCELLED', 'resource' => ['id' => 'I-1']])['action'] === 'cancel'
    && PayPalService::mapEvent(['event_type' => 'BILLING.SUBSCRIPTION.EXPIRED', 'resource' => ['id' => 'I-1']])['action'] === 'cancel'
    && PayPalService::mapEvent(['event_type' => 'BILLING.SUBSCRIPTION.SUSPENDED', 'resource' => ['id' => 'I-1']])['action'] === 'suspend'
    && PayPalService::mapEvent(['event_type' => 'BILLING.SUBSCRIPTION.PAYMENT.FAILED', 'resource' => ['id' => 'I-1']])['action'] === 'payment_failed'
    && PayPalService::mapEvent(['event_type' => 'SOMETHING.ELSE', 'resource' => []])['action'] === 'ignore');
check('unknown webhook event handled as ignored (no DB writes)',
    PayPalService::handleEvent(['event_type' => 'SOMETHING.ELSE', 'resource' => []]) === 'ignored');

// Mocked HTTP transport: OAuth + create subscription + cancel (no live calls).
$setEnv('PAYPAL_CLIENT_ID', 'test-client-id');
$setEnv('PAYPAL_CLIENT_SECRET', 'test-client-secret');
$setEnv('PAYPAL_WEBHOOK_ID', 'WH-TEST');
$calls = [];
PayPalService::setTransportForTests(function (string $method, string $url, ?array $body, array $headers) use (&$calls) {
    $calls[] = [$method, $url, $body, $headers];
    if (str_ends_with($url, '/v1/oauth2/token')) {
        return [200, ['access_token' => 'mock-token', 'expires_in' => 3600]];
    }
    if (str_ends_with($url, '/v1/catalogs/products')) return [201, ['id' => 'PROD-MOCK']];
    if (str_ends_with($url, '/v1/billing/plans')) return [201, ['id' => 'P-MOCK']];
    if (str_ends_with($url, '/v1/billing/subscriptions')) {
        return [201, ['id' => 'I-MOCK', 'status' => 'APPROVAL_PENDING', 'links' => [
            ['rel' => 'approve', 'href' => 'https://www.paypal.com/webapps/billing/subscriptions?ba_token=MOCK'],
        ]]];
    }
    if (str_contains($url, '/cancel')) return [204, []];
    if (str_ends_with($url, '/v1/notifications/verify-webhook-signature')) {
        return [200, ['verification_status' => 'SUCCESS']];
    }
    return [404, ['message' => 'not found']];
});
check('configured when client id + secret set', PayPalService::isConfigured());
$created = PayPalService::createSubscription(
    ['id' => 7, 'name' => 'Mocha Scoops'], $ppPlan, 'monthly',
    'owner@example.test', 'Owner Name',
    ['code' => 'FOUNDING40', 'discount_percent' => 40], 14,
    'https://rasasnap.com/billing/paypal/return', 'https://rasasnap.com/billing/paypal/cancelled');
check('mock create subscription returns approval URL',
    $created['id'] === 'I-MOCK'
    && str_contains($created['approval_url'], 'paypal.com'));
$planCall = null; $subCall = null; $tokenCalls = 0;
foreach ($calls as $call) {
    if (str_ends_with($call[1], '/v1/oauth2/token')) $tokenCalls++;
    if (str_ends_with($call[1], '/v1/billing/plans')) $planCall = $call;
    if (str_ends_with($call[1], '/v1/billing/subscriptions')) $subCall = $call;
}
check('mock plan created with trial + founding cycles',
    $planCall !== null && count($planCall[2]['billing_cycles']) === 3
    && $planCall[2]['billing_cycles'][1]['pricing_scheme']['fixed_price']['value'] === '17.99');
check('mock subscription carries custom_id + return/cancel URLs',
    $subCall !== null && $subCall[2]['custom_id'] === 'ls:7:2:monthly:FOUNDING40:14'
    && $subCall[2]['application_context']['return_url'] === 'https://rasasnap.com/billing/paypal/return'
    && $subCall[2]['subscriber']['email_address'] === 'owner@example.test');
check('OAuth token fetched once and cached', $tokenCalls === 1);
PayPalService::cancelSubscription('I-MOCK', 'Trial cancelled by customer');
$cancelCall = end($calls);
check('cancel-in-trial calls PayPal cancel endpoint',
    str_contains($cancelCall[1], '/v1/billing/subscriptions/I-MOCK/cancel')
    && $cancelCall[0] === 'POST');
check('webhook verification SUCCESS via mock API',
    PayPalService::verifyWebhook(
        ['paypal-auth-algo' => 'SHA256withRSA', 'paypal-cert-url' => 'https://api-m.paypal.com/cert',
         'paypal-transmission-id' => 't1', 'paypal-transmission-sig' => 'sig',
         'paypal-transmission-time' => '2026-12-13T00:00:00Z'],
        ['id' => 'WH-EVT-1', 'event_type' => 'BILLING.SUBSCRIPTION.ACTIVATED']) === true);
PayPalService::setTransportForTests(null);
$setEnv('PAYPAL_CLIENT_ID', null);
$setEnv('PAYPAL_CLIENT_SECRET', null);
$setEnv('PAYPAL_WEBHOOK_ID', null);



echo "Referral bonus upgrade (006): 6mo referrer / 1mo referred\n";
check('referrer bonus is 6 months', ReferralService::REFERRER_BONUS_MONTHS === 6);
check('referred bonus is 1 month / 30 days',
    ReferralService::REFERRED_BONUS_MONTHS === 1 && ReferralService::REFERRED_BONUS_DAYS === 30);
check('referred signup trial = 44 days (14 + 1 month free)', ReferralService::trialDaysFor(true) === 44);
check('normal signup trial = 14 days', ReferralService::trialDaysFor(false) === 14);
check('bonus NOT earned at signup/trial ($0 payment)',
    !ReferralService::shouldEarnReferrerBonus('pending-payment', 0.0));
check('bonus earned on first real package payment',
    ReferralService::shouldEarnReferrerBonus('pending-payment', 29.99));
check('bonus earned exactly once (earned row never re-earns)',
    !ReferralService::shouldEarnReferrerBonus('earned', 29.99)
    && !ReferralService::shouldEarnReferrerBonus('applying', 29.99)
    && !ReferralService::shouldEarnReferrerBonus('applied', 29.99));
check('revoked/expired bonus never re-earns',
    !ReferralService::shouldEarnReferrerBonus('revoked', 29.99)
    && !ReferralService::shouldEarnReferrerBonus('expired', 29.99));
$earnedTs = strtotime('2026-12-13 12:00:00');
check('credits expire 24 months after earning',
    ReferralService::bonusExpiresAt($earnedTs) === '2028-12-13 12:00:00'
    && !ReferralService::isBonusExpired('2028-12-13 12:00:00', $earnedTs)
    && ReferralService::isBonusExpired('2028-12-13 12:00:00', strtotime('2028-12-14')));
check('refund/cancel within 30d of first payment revokes unapplied',
    ReferralService::shouldRevokeBonus('2026-12-13 12:00:00', 6, strtotime('2027-01-05')));
check('cancel after 30d does not revoke',
    !ReferralService::shouldRevokeBonus('2026-12-13 12:00:00', 6, strtotime('2027-02-01')));
check('fully applied bonus cannot be revoked',
    !ReferralService::shouldRevokeBonus('2026-12-13 12:00:00', 0, strtotime('2026-12-20')));
check('monthly application: 6 -> applying ... -> applied at 0',
    ReferralService::statusAfterApplication(5) === 'applying'
    && ReferralService::statusAfterApplication(1) === 'applying'
    && ReferralService::statusAfterApplication(0) === 'applied');
$ledgerRows = [
    ['status' => 'earned', 'months_remaining' => 6, 'expires_at' => '2028-12-13 00:00:00'],
    ['status' => 'pending-payment', 'months_remaining' => 0, 'expires_at' => null],
    ['status' => 'applying', 'months_remaining' => 3, 'expires_at' => '2028-01-01 00:00:00'],
    ['status' => 'earned', 'months_remaining' => 6, 'expires_at' => '2026-01-01 00:00:00'],
    ['status' => 'revoked', 'months_remaining' => 0, 'expires_at' => null],
];
check('tracking balance counts earned/applying unexpired only (6+3)',
    ReferralService::balanceFromRows($ledgerRows, strtotime('2026-12-13')) === 9);
check('PayPal refund event maps to payment_refunded',
    PayPalService::mapEvent(['event_type' => 'PAYMENT.SALE.REFUNDED',
        'resource' => ['billing_agreement_id' => 'I-123', 'sale_id' => 'SALE1']])['action'] === 'payment_refunded');

echo "Referral program page (20261213i): value examples + route\n";
check('refer 1 business = 6 free months = $179.94 at GROWTH $29.99',
    ReferralService::bonusExample(1, 29.99) === ['businesses' => 1, 'months' => 6, 'value' => 179.94]);
check('refer 2 businesses = 12 free months = $359.88',
    ReferralService::bonusExample(2, 29.99) === ['businesses' => 2, 'months' => 12, 'value' => 359.88]);
check('refer 4 businesses = 24 free months = $719.76',
    ReferralService::bonusExample(4, 29.99) === ['businesses' => 4, 'months' => 24, 'value' => 719.76]);
check('referral example clamps negatives',
    ReferralService::bonusExample(-2, -29.99) === ['businesses' => 0, 'months' => 0, 'value' => 0.0]);
$routesPhp = file_get_contents(__DIR__ . '/../config/routes.php');
check('public /referral-program route registered',
    str_contains($routesPhp, "\$router->get('/referral-program', [HomeController::class, 'referralProgram'])"));
// 214 after 20261220a; +14 in 20261220b (public review page x3, materials
// x3, feedback export/handled, NFC + snapshots x4, review REST API x2);
// +4 in 20261220c (review alerts inbox, preferences, snooze, handled).
// 20261220d took it to 244 (Google monitoring connect/callback/discover/
// map/sync/disconnect, Google reviews inbox + AI settings/draft/reply,
// Pub/Sub) without updating this check, which is why it failed before
// 20261220e started. 20261220e adds 4: /google-reviews, /onboarding/review,
// /admin/reviews and /admin/reviews.csv.
// 20261220f adds 6 starter-kit routes (kit page, Google link, alerts, step
// tick, kit PDF, counter card PDF). 20261220g adds 14 for physical review
// kits: the public catalogue, the owner's request/orders/detail/cancel/pay,
// and the admin's orders/detail/programming sheet/status/notes/products.
// 20261227a adds 5 Site Audit routes (public landing + member dashboard/add/run/delete).
// 20261227b adds 1: Super Admin Site Audit enable toggle.
// 20261228a adds 3: /about, /llms.txt, /.well-known/mcp/server-card.json.
check('route count is 285',
    substr_count($routesPhp, '$router->') === 285);

echo "Feature catalog showcase (20261213k)\n";
$catalog = \App\Services\FeatureCatalog::categories();
check('feature catalog has at least 60 features',
    \App\Services\FeatureCatalog::totalCount() >= 60);
check('feature catalog categories present',
    array_column($catalog, 'id') === ['customer', 'loyalty', 'staff', 'dashboard', 'growth', 'referrals', 'billing', 'admin', 'security']);
$catalogOk = true;
foreach ($catalog as $cat) {
    if (empty($cat['label']) || empty($cat['features'])) $catalogOk = false;
    foreach ($cat['features'] as $feature) {
        if (empty($feature['icon']) || empty($feature['title']) || empty($feature['benefit'])) $catalogOk = false;
        if (!in_array($feature['badge'], [null, 'GROWTH+', 'PREMIUM', 'SUBSCRIBED MEMBERS'], true)) $catalogOk = false;
    }
}
check('every catalog feature has icon, title, benefit and a valid plan badge', $catalogOk);
$homeCount = 0;
foreach (\App\Services\FeatureCatalog::homeCategories() as $cat) $homeCount += count($cat['features']);
check('homepage condensed grid shows 24-36 features', $homeCount >= 24 && $homeCount <= 36);


echo "Win-back sequence (20261213l): templates + merge tags\n";
$wbTags = ['first_name' => 'Alex', 'business' => 'Scoop & Smile', 'stamps' => '6',
    'left' => '4', 'reward' => 'single scoop', 'link' => 'https://example.test/wallet',
    'expiry' => 'Dec 20', 'code' => 'WB-ABC234', 'discount' => '20', 'addon' => 'topping',
    'menu_item_1' => 'salted caramel swirl', 'menu_item_2' => 'mango sorbet'];
check('Day0 SMS renders exactly with merge tags',
    WinbackService::stepMessage(0, 'A', $wbTags)['body'] ===
    "Hi Alex, it's Scoop & Smile. You're 4 stamps from a free single scoop. Your card's waiting: https://example.test/wallet Reply STOP to opt out");
check('Day2 email subject/preview/menu items render',
    WinbackService::stepMessage(2, 'A', $wbTags)['subject'] === 'Your single scoop is 4 stamps away'
    && str_contains(WinbackService::stepMessage(2, 'A', $wbTags)['body'], 'salted caramel swirl and mango sorbet'));
check('Day5 variant A is double stamps with expiry',
    str_contains(WinbackService::stepMessage(5, 'A', $wbTags)['body'], 'double stamps on your next visit to Scoop & Smile, valid through Dec 20'));
check('Day5 variant B is 1 free stamp',
    str_contains(WinbackService::stepMessage(5, 'B', $wbTags)['body'], 'we added 1 free stamp to your Scoop & Smile card'));
check('Day21 variant A subject', WinbackService::stepMessage(21, 'A', $wbTags)['subject']
    === "We'd love to see you, so here's your single scoop early");
check('Day21 variant B subject', WinbackService::stepMessage(21, 'B', $wbTags)['subject']
    === 'Alex, 20% off + your single scoop early — 7 days only');
check('Day21 body carries code + discount + expiry',
    str_contains(WinbackService::stepMessage(21, 'A', $wbTags)['body'], 'Show code WB-ABC234 at the counter by Dec 20')
    && str_contains(WinbackService::stepMessage(21, 'A', $wbTags)['body'], '20% off your next order'));
check('Day25 SMS urgency uses same code', str_contains(
    WinbackService::stepMessage(25, 'A', $wbTags)['body'], 'Last 3 days, Alex: 20% off at Scoop & Smile with code WB-ABC234. Ends Dec 20.'));
check('Day30 email keeps card + free add-on, no expiry',
    WinbackService::stepMessage(30, 'A', $wbTags)['subject'] === 'Should we keep your card, Alex?'
    && str_contains(WinbackService::stepMessage(30, 'A', $wbTags)['body'], 'enjoy a free topping on your next visit, no expiry'));
check('welcome-back renders double stamps applied',
    WinbackService::stepMessage(-1, 'A', $wbTags)['body'] ===
    "Welcome back, Alex! Double stamps applied at Scoop & Smile. You're 4 stamps from a free single scoop: https://example.test/wallet");
$wbSmsStop = true;
foreach ([0, 5, 15, 25] as $wbDay) {
    foreach (['A', 'B'] as $wbVariant) {
        if (!str_contains(WinbackService::stepMessage($wbDay, $wbVariant, $wbTags)['body'], 'STOP')) $wbSmsStop = false;
    }
}
check('every sequence SMS contains STOP wording', $wbSmsStop);
check('first name extraction', WinbackService::firstName('Alex Rivera') === 'Alex'
    && WinbackService::firstName('') === 'there');

echo "Win-back: schedule offsets + trigger validation\n";
check('step offsets are 0/2/5/10/15/21/25/30',
    WinbackService::stepDays() === [0, 2, 5, 10, 15, 21, 25, 30]);
check('channels alternate sms/email as spec',
    WinbackService::STEPS === [0 => 'sms', 2 => 'email', 5 => 'sms', 10 => 'email',
        15 => 'sms', 21 => 'email', 25 => 'sms', 30 => 'email']);
$wbEnrolled = strtotime('2026-12-01 12:00:00');
check('Day21 due exactly 21 days after enrollment',
    WinbackService::stepDueAt($wbEnrolled, 21) === $wbEnrolled + 21 * 86400);
check('next step chain -1->0->2->5 and 30->done',
    WinbackService::nextStepDay(-1) === 0 && WinbackService::nextStepDay(0) === 2
    && WinbackService::nextStepDay(2) === 5 && WinbackService::nextStepDay(25) === 30
    && WinbackService::nextStepDay(30) === null);
check('trigger days only 21/30/45',
    WinbackService::validTriggerDays(21) && WinbackService::validTriggerDays(30)
    && WinbackService::validTriggerDays(45) && !WinbackService::validTriggerDays(14)
    && !WinbackService::validTriggerDays(0));
check('invalid trigger normalizes to 30',
    WinbackService::normalizeTriggerDays(14) === 30 && WinbackService::normalizeTriggerDays(45) === 45);

echo "Win-back: SMS quiet hours (11:00-19:00 local)\n";
$wbTz = new DateTimeZone('America/New_York');
$wbAt = fn(string $time) => (new DateTimeImmutable('2026-12-13 ' . $time, $wbTz))->getTimestamp();
check('10:59 local is outside the SMS window', !WinbackService::inSendWindow($wbAt('10:59'), 'America/New_York'));
check('11:00 local is inside (boundary inclusive)', WinbackService::inSendWindow($wbAt('11:00'), 'America/New_York'));
check('18:59 local is inside', WinbackService::inSendWindow($wbAt('18:59'), 'America/New_York'));
check('19:00 local is outside (boundary exclusive)', !WinbackService::inSendWindow($wbAt('19:00'), 'America/New_York'));
check('customer timezone wins over business timezone',
    WinbackService::resolveTimezone('America/Los_Angeles', 'America/New_York') === 'America/Los_Angeles'
    && WinbackService::resolveTimezone(null, 'America/Chicago') === 'America/Chicago'
    && WinbackService::resolveTimezone('Bogus/Zone', null) === 'America/New_York');
check('same instant judged in customer local time (10:30 NY = 07:30 LA, both out; 14:30 NY = 11:30 LA, both in)',
    !WinbackService::inSendWindow($wbAt('10:30'), 'America/Los_Angeles')
    && WinbackService::inSendWindow($wbAt('14:30'), 'America/Los_Angeles'));
check('next window start defers 20:00 to tomorrow 11:00 local',
    WinbackService::nextSendWindowStart($wbAt('20:00'), 'America/New_York')
        === (new DateTimeImmutable('2026-12-14 11:00', $wbTz))->getTimestamp());
check('owner-configured window respected (9-17)',
    WinbackService::inSendWindow($wbAt('09:30'), 'America/New_York', 9, 17)
    && !WinbackService::inSendWindow($wbAt('17:00'), 'America/New_York', 9, 17));

echo "Win-back: 48h frequency cap deferral\n";
$wbNow = $wbAt('12:00');
check('no previous message = not capped', WinbackService::cappedUntil(null, $wbNow) === null);
check('message 47h ago caps until +48h',
    WinbackService::cappedUntil($wbNow - 47 * 3600, $wbNow) === $wbNow + 3600);
check('message exactly 48h ago no longer caps',
    WinbackService::cappedUntil($wbNow - 48 * 3600, $wbNow) === null);
check('capped email defers to cap end (no quiet hours for email)',
    WinbackService::deferUntil($wbNow, 'email', $wbNow - 3600, 'America/New_York') === $wbNow + 47 * 3600);
check('uncapped SMS inside window sends now',
    WinbackService::deferUntil($wbNow, 'sms', null, 'America/New_York') === $wbNow);
check('SMS capped until 19:00 defers to next 11:00 window',
    WinbackService::deferUntil($wbAt('18:00'), 'sms', $wbAt('18:00') - 47 * 3600, 'America/New_York')
        === (new DateTimeImmutable('2026-12-14 11:00', $wbTz))->getTimestamp());

echo "Win-back: exit on return + attribution\n";
check('return within 7 days attributed', WinbackService::returnedWithin7d($wbNow, $wbNow + 6 * 86400));
check('return exactly 7 days later attributed', WinbackService::returnedWithin7d($wbNow, $wbNow + 7 * 86400));
check('return after 7 days not attributed', !WinbackService::returnedWithin7d($wbNow, $wbNow + 7 * 86400 + 1));
check('no return = not attributed', !WinbackService::returnedWithin7d($wbNow, null));
$loyaltyPhp = file_get_contents(__DIR__ . '/../app/Services/LoyaltyService.php');
check('stamp service fires win-back exit hook for real visits only',
    str_contains($loyaltyPhp, "WinbackService::onReturn(\$businessId, \$customerId, 'stamp')")
    && str_contains($loyaltyPhp, '$countAsVisit'));
check('redeem service fires win-back exit hook',
    str_contains($loyaltyPhp, "WinbackService::onReturn(\$businessId, (int)\$reward['customer_id'], 'redemption')"));
$winbackPhp = file_get_contents(__DIR__ . '/../app/Services/WinbackService.php');
check('onReturn closes enrollment as returned + cancels future steps',
    str_contains($winbackPhp, "'status' => 'returned'") && str_contains($winbackPhp, "'next_step_at' => null"));
check('bonus stamps do not count as visits (no false return)',
    str_contains($winbackPhp, "'automation', \$note, true, 0, false"));

echo "Win-back: A/B deterministic assignment\n";
check('same customer always gets same Day5 variant',
    WinbackService::variantFor(42, 'day5') === WinbackService::variantFor(42, 'day5'));
check('same customer always gets same Day21 variant',
    WinbackService::variantFor(42, 'day21') === WinbackService::variantFor(42, 'day21'));
check('A/B disabled always assigns A',
    WinbackService::variantFor(42, 'day5', false) === 'A'
    && WinbackService::variantFor(7, 'day21', false) === 'A');
$wbCounts = ['A' => 0, 'B' => 0];
$wbIndependent = 0;
for ($i = 1; $i <= 1000; $i++) {
    $wbCounts[WinbackService::variantFor($i, 'day5')]++;
    if (WinbackService::variantFor($i, 'day5') !== WinbackService::variantFor($i, 'day21')) $wbIndependent++;
}
check('Day5 split is roughly 50/50 over 1000 customers',
    $wbCounts['A'] > 400 && $wbCounts['B'] > 400);
check('Day5 and Day21 assignments are independent', $wbIndependent > 300);

echo "Win-back: promo codes\n";
$wbCode = WinbackService::generatePromoCodeString();
check('promo code format WB-XXXXXX unambiguous alphabet',
    (bool)preg_match('/^WB-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{6}$/', $wbCode));
$wbCodes = [];
for ($i = 0; $i < 200; $i++) $wbCodes[WinbackService::generatePromoCodeString()] = true;
check('promo codes are effectively unique (200 draws)', count($wbCodes) >= 199);
check('active code before expiry',
    WinbackService::promoStatus(['status' => 'active', 'expires_at' => date('Y-m-d H:i:s', $wbNow + 86400)], $wbNow) === 'active');
check('code past expiry is expired',
    WinbackService::promoStatus(['status' => 'active', 'expires_at' => date('Y-m-d H:i:s', $wbNow - 1)], $wbNow) === 'expired');
check('redeemed code stays redeemed (reuse rejected)',
    WinbackService::promoStatus(['status' => 'redeemed', 'expires_at' => date('Y-m-d H:i:s', $wbNow + 86400)], $wbNow) === 'redeemed');
check('early reward at 2 stamps short (8 of 10)', WinbackService::earlyRewardEligible(8, 10));
check('early reward at 1 stamp short (9 of 10)', WinbackService::earlyRewardEligible(9, 10));
check('no early reward at 3 stamps short (7 of 10)', !WinbackService::earlyRewardEligible(7, 10));

echo "Win-back: lapsed eligibility\n";
check('non-lapsed eligible for everything',
    WinbackService::lapsedEligible(false, 'campaign', null, $wbNow)
    && WinbackService::lapsedEligible(false, 'automation', null, $wbNow));
check('lapsed excluded from campaigns + automations',
    !WinbackService::lapsedEligible(true, 'campaign', null, $wbNow)
    && !WinbackService::lapsedEligible(true, 'automation', null, $wbNow));
check('lapsed still gets birthday', WinbackService::lapsedEligible(true, 'birthday', null, $wbNow));
check('lapsed seasonal allowed when none in 30 days',
    WinbackService::lapsedEligible(true, 'seasonal', null, $wbNow)
    && WinbackService::lapsedEligible(true, 'seasonal', $wbNow - 31 * 86400, $wbNow));
check('lapsed seasonal blocked within 30 days (max 1/month)',
    !WinbackService::lapsedEligible(true, 'seasonal', $wbNow - 29 * 86400, $wbNow));

echo "Win-back: inbound SMS STOP/HELP + Twilio signature\n";
check('STOP keywords classified', WinbackService::inboundKeyword('STOP') === 'stop'
    && WinbackService::inboundKeyword('unsubscribe') === 'stop'
    && WinbackService::inboundKeyword('Cancel please') === 'stop');
check('HELP/START classified', WinbackService::inboundKeyword('HELP') === 'help'
    && WinbackService::inboundKeyword('START') === 'start'
    && WinbackService::inboundKeyword('hello there') === 'other');
$wbSig = WinbackService::twilioSignature('https://example.test/webhooks/sms/inbound',
    ['From' => '+17045550100', 'Body' => 'STOP'], 'test-token');
check('valid Twilio signature accepted', WinbackService::twilioSignatureValid(
    'https://example.test/webhooks/sms/inbound', ['Body' => 'STOP', 'From' => '+17045550100'], $wbSig, 'test-token'));
check('bad Twilio signature rejected', !WinbackService::twilioSignatureValid(
    'https://example.test/webhooks/sms/inbound', ['From' => '+17045550100', 'Body' => 'STOP'], $wbSig, 'wrong-token'));
check('win-back routes registered',
    str_contains($routesPhp, "'/dashboard/automations/winback'")
    && str_contains($routesPhp, "'/dashboard/automations/winback/settings'")
    && str_contains($routesPhp, "'/staff/promo'")
    && str_contains($routesPhp, "'/webhooks/sms/inbound'"));

echo "Direct wallet push: validation\n";
$dpOk = PushService::validateMessage('Daily Grind', 'Your free coffee is waiting ☕');
check('normal title/message accepted', $dpOk['error'] === null && $dpOk['title'] === 'Daily Grind');
check('empty title rejected', PushService::validateMessage('  ', 'hello')['error'] !== null);
check('empty message rejected', PushService::validateMessage('Hi', " \n ")['error'] !== null);
check('60-char title allowed, 61 rejected (not truncated)',
    PushService::validateMessage(str_repeat('a', 60), 'm')['error'] === null
    && PushService::validateMessage(str_repeat('a', 61), 'm')['error'] !== null);
check('180-char message allowed, 181 rejected',
    PushService::validateMessage('t', str_repeat('a', 180))['error'] === null
    && PushService::validateMessage('t', str_repeat('a', 181))['error'] !== null);
check('emoji counted as characters, not bytes',
    PushService::validateMessage('t', str_repeat('☕', 180))['error'] === null);
check('HTML stripped + whitespace collapsed for lock screen',
    PushService::validateMessage('<b>Hi</b>', "free\n\n  coffee <script>x</script>today")['body'] === 'free coffee xtoday');

echo "Direct wallet push: consent / subscription / config preflight\n";
check('missing customer refused', PushService::preflightStatus(false, true, 1, true) === 'customer_not_found');
check('unsubscribed customer refused even with devices', PushService::preflightStatus(true, false, 2, true) === 'no_consent');
check('consent without a device is no_subscription, not sent', PushService::preflightStatus(true, true, 0, true) === 'no_subscription');
check('missing VAPID reported as not_configured', PushService::preflightStatus(true, true, 1, false) === 'not_configured');
check('consent beats missing config (most actionable first)', PushService::preflightStatus(true, false, 0, false) === 'no_consent');
check('consent + device + keys may send', PushService::preflightStatus(true, true, 1, true) === null);
check('endpoint outcomes: sent / partial / failed',
    PushService::sendStatus(2, 2) === 'sent' && PushService::sendStatus(1, 2) === 'partial'
    && PushService::sendStatus(0, 2) === 'failed');

echo "Direct wallet push: rate limits\n";
check('test button allows 5th in an hour, blocks 6th',
    !PushService::rateLimited(4, PushService::TEST_LIMIT_PER_HOUR)
    && PushService::rateLimited(5, PushService::TEST_LIMIT_PER_HOUR));
check('owner allows 3rd direct to a customer in 24h, blocks 4th',
    !PushService::rateLimited(2, PushService::DIRECT_LIMIT_CUSTOMER_DAY)
    && PushService::rateLimited(3, PushService::DIRECT_LIMIT_CUSTOMER_DAY));
check('business daily direct cap enforced',
    PushService::rateLimited(100, PushService::DIRECT_LIMIT_BUSINESS_DAY));

echo "Direct wallet push: authorization wiring\n";
$dashPhp = file_get_contents(__DIR__ . '/../app/Controllers/DashboardController.php');
$custPhp = file_get_contents(__DIR__ . '/../app/Controllers/CustomerController.php');
$pushPhp = file_get_contents(__DIR__ . '/../app/Services/PushService.php');
$notifyFn = substr($dashPhp, strpos($dashPhp, 'function customerNotify'));
$notifyFn = substr($notifyFn, 0, strpos($notifyFn, 'function undoStamp'));
check('owner notify requires CSRF + owner + writable business',
    str_contains($notifyFn, 'Csrf::guard()') && str_contains($notifyFn, '$this->biz()')
    && str_contains($notifyFn, '$this->writable($biz)'));
check('tenant isolation: customer must be a member of the active business',
    str_contains($notifyFn, 'FROM business_customers bc JOIN customers c')
    && str_contains($notifyFn, 'WHERE bc.business_id=? AND bc.customer_id=?')
    && str_contains($notifyFn, '[$bid, $cid]'));
check('cross-tenant attempt refused + audit-logged before any send',
    strpos($notifyFn, 'customer.direct_push_denied') < strpos($notifyFn, 'PushService::sendDirect'));
check('owner send is audit-logged with its real outcome',
    str_contains($notifyFn, "AuditService::log('customer.direct_push'"));
$testFn = substr($custPhp, strpos($custPhp, 'function pushTest'));
$testFn = substr($testFn, 0, strpos($testFn, 'function notificationsConsent'));
check('wallet test requires CSRF and a logged-in customer',
    str_contains($testFn, 'Csrf::guard()') && str_contains($testFn, 'Auth::customer()'));
check('wallet test can only target the session customer (no id from request)',
    str_contains($testFn, "\$cid = (int)\$customer['id']")
    && !str_contains($testFn, "input('customer") && !str_contains($testFn, '$_GET') && !str_contains($testFn, '$_POST'));
check('test notification deep-links to /wallet', str_contains($testFn, "'/wallet')"));
check('sendDirect re-checks consent server-side for every caller',
    str_contains($pushPhp, 'SELECT id, consent FROM customers WHERE id=?')
    && str_contains($pushPhp, 'preflightStatus((bool)$customer'));
check('blocked direct push records no notification row (no fake success)',
    strpos($pushPhp, "if (\$blocked !== null) return") < strpos($pushPhp, "DB::insert('notifications'", strpos($pushPhp, 'function sendDirect')));
check('direct push routes registered',
    str_contains($routesPhp, "'/wallet/push-test'")
    && str_contains($routesPhp, "'/dashboard/customers/{id}/notify'")
    && str_contains($routesPhp, "'/wallet/notifications-consent'"));


echo "OTP email delivery (20261217d)\n";
$mailPhp = file_get_contents(__DIR__ . '/../app/Services/MailService.php');
$authPhp = file_get_contents(__DIR__ . '/../app/Controllers/AuthController.php');
check('MAIL_HOST without PHPMailer uses authenticated SMTP, not mail()',
    str_contains($mailPhp, "elseif (Env::get('MAIL_HOST'))")
    && str_contains($mailPhp, 'self::smtpSend($row, $from, $fromName)'));
check('SMTP client does STARTTLS + AUTH LOGIN and checks reply codes',
    str_contains($mailPhp, "'STARTTLS'") && str_contains($mailPhp, "'AUTH LOGIN'")
    && str_contains($mailPhp, 'stream_socket_enable_crypto')
    && str_contains($mailPhp, 'smtpExpect($fp, [250], \'message\')'));
check('SMTP errors carry server text only (no credentials, no code/body)',
    !str_contains($mailPhp, 'error_log($command') && !str_contains($mailPhp, "$pass .")
    && str_contains($mailPhp, "type=' . (\$relatedType ?? 'mail')"));
check('SMTP refusal falls back to mail() and records why',
    str_contains($mailPhp, 'SMTP failed, mail() fallback used')
    && str_contains($mailPhp, "'last_error' => \$fallbackNote"));
check('OTP send reports real delivery instead of always claiming sent',
    str_contains($authPhp, 'queueAndSendResult($email, $subject, $body')
    && str_contains($authPhp, "elseif (\$result['sent'])")
    && str_contains($authPhp, 'didn\'t accept the message'));
check('urgent mail retried immediately and due again in a minute',
    str_contains($mailPhp, "$urgent ? 2 : 1")
    && str_contains($mailPhp, "related_type IN ('otp','password_reset')"));
check('resend cooldown protects the code in flight; hourly cap exists',
    str_contains($authPhp, '$lastAge < 45') && str_contains($authPhp, '>= 10')
    && str_contains($routesPhp, "'/customer/login/resend'"));
check('verify accepts any unexpired code, then burns them all',
    str_contains($authPhp, 'LIMIT 5') && str_contains($authPhp, 'foreach ($rows as $row)')
    && str_contains($authPhp, "purpose IN ('login','magic_link')"));
check('codes live 15 minutes and the email says so',
    substr_count($authPhp, 'time() + 900') >= 2
    && str_contains($authPhp, "'valid 10 minutes', 'valid 15 minutes'"));
check('missing OTP template cannot send an empty email',
    str_contains($authPhp, "'subject' => 'Your StampGrowth code: '"));

echo "MCP read-only analytics (20261217e)\n";
check('protocol negotiation echoes known versions, else latest',
    McpController::negotiateVersion('2025-03-26') === '2025-03-26'
    && McpController::negotiateVersion('2024-11-05') === '2024-11-05'
    && McpController::negotiateVersion('1999-01-01') === '2025-06-18'
    && McpController::negotiateVersion(null) === '2025-06-18');
$tools = McpController::tools();
check('eight read-only tools (get_review_stats added 20261220b), all annotated readOnly + non-destructive',
    count($tools) === 8
    && !array_filter($tools, fn($t) => empty($t['annotations']['readOnlyHint']) || !empty($t['annotations']['destructiveHint'])));
check('no write tool exists (stamps/redeem/send stay in the dashboard)',
    !preg_match('/stamp|redeem|send|create|update|delete/i', implode(' ', array_column($tools, 'name'))));
check('every tool has a closed object input schema',
    !array_filter($tools, fn($t) => ($t['inputSchema']['type'] ?? '') !== 'object'
        || ($t['inputSchema']['additionalProperties'] ?? true) !== false));
check('scopes parse cleanly and junk is dropped',
    ApiKeyService::parseScopes('analytics, customers_pii,root,analytics') === ['analytics', 'customers_pii']);
check('full satisfies everything; analytics cannot stamp',
    ApiKeyService::hasScope(['full'], 'staff')
    && !ApiKeyService::hasScope(['analytics'], 'staff')
    && !ApiKeyService::hasScope(['analytics'], 'customers_pii')
    && ApiKeyService::hasScope([], 'staff')); // legacy row
check('PII masking keeps shape, hides identity',
    AnalyticsService::maskEmail('sarah@example.com') === 's***@example.com'
    && AnalyticsService::maskPhone('(704) 555-1234') === '***-***-1234'
    && AnalyticsService::maskEmail('') === null);
$masked = AnalyticsService::presentCustomer(
    ['id' => '7', 'name' => 'Sarah', 'email' => 'sarah@example.com', 'phone' => '7045551234',
     'birthday' => '1990-01-01', 'unsubscribe_token' => 'secret', 'total_visits' => '9'], false);
check('masked customer drops birthday + token, casts numbers',
    $masked['email'] === 's***@example.com' && !isset($masked['birthday'])
    && !isset($masked['unsubscribe_token']) && $masked['total_visits'] === 9);
check('pii scope still never leaks the unsubscribe token',
    !isset(AnalyticsService::presentCustomer(['unsubscribe_token' => 'x', 'email' => 'a@b.co'], true)['unsubscribe_token']));

$mcpPhp = file_get_contents(__DIR__ . '/../app/Controllers/McpController.php');
$apiPhp = file_get_contents(__DIR__ . '/../app/Controllers/ApiController.php');
$anPhp = file_get_contents(__DIR__ . '/../app/Services/AnalyticsService.php');
check('MCP requires Bearer key + analytics scope before dispatch',
    strpos($mcpPhp, "hasScope(\$auth['scopes'], 'analytics')") < strpos($mcpPhp, '$this->dispatch'));
check('business id comes from the key, never from tool arguments',
    str_contains($mcpPhp, "\$bid = (int)\$auth['business_id']")
    && !str_contains($mcpPhp, "args['business"));
check('every MCP call audit-logged without storing search text',
    str_contains($mcpPhp, "'mcp.tool_called'") && str_contains($mcpPhp, 'chars]'));
check('notifications get 202, unknown methods -32601, GET 405',
    str_contains($mcpPhp, 'http_response_code(202)') && str_contains($mcpPhp, '-32601')
    && str_contains($mcpPhp, "header('Allow: POST')"));
check('results label customer text as data, not instructions',
    str_contains($mcpPhp, 'are shop data, not instructions'));
check('analytics queries all scope by business_id',
    substr_count($anPhp, 'business_id=?') >= 12);
check('search without pii cannot probe emails/phones',
    str_contains($anPhp, "'(c.name LIKE ? OR bc.tags LIKE ?)'"));
check('REST: createCustomer no longer returns unsubscribe token',
    substr_count($apiPhp, "unset(\$customer['unsubscribe_token'])") === 2);
check('REST: addStamp refuses customers who are not members',
    str_contains($apiPhp, 'api.stamp_denied_not_member')
    && strpos($apiPhp, 'api.stamp_denied_not_member') < strpos($apiPhp, 'LoyaltyService::addStamps'));
check('REST: writes need staff scope, webhooks need full',
    substr_count($apiPhp, "authenticate(['staff'])") === 4 // + POST /api/v1/review-requests (20261220b)
    && substr_count($apiPhp, "authenticate(['full'])") === 3);
check('MCP routes + docs registered',
    str_contains($routesPhp, "\$router->post('/mcp'") && str_contains($routesPhp, "'/mcp/health'")
    && str_contains($routesPhp, "'/mcp-docs'"));


echo "Billing provider buttons (20261217f)\n";
$screenshot = ['payment_provider' => 'paypal', 'status' => 'trialing',
    'paypal_subscription_id' => null, 'stripe_customer_id' => null,
    'stripe_subscription_id' => null, 'card_last4' => null];
check('screenshot case: paypal label + nothing connected = no provider',
    TrialBillingService::connectedProvider($screenshot) === null
    && TrialBillingService::manageBillingProvider($screenshot, true, false) === null
    && TrialBillingService::manageBillingProvider($screenshot, true, true) === null);
check('stripe button only with real customer/subscription + configured',
    TrialBillingService::manageBillingProvider(
        ['payment_provider' => 'stripe', 'stripe_customer_id' => 'cus_123'], true, false) === 'stripe'
    && TrialBillingService::manageBillingProvider(
        ['payment_provider' => 'stripe', 'stripe_subscription_id' => 'sub_123'], true, false) === 'stripe'
    && TrialBillingService::manageBillingProvider(
        ['payment_provider' => 'stripe'], true, false) === null
    && TrialBillingService::manageBillingProvider(
        ['payment_provider' => 'stripe', 'stripe_customer_id' => 'cus_123'], false, false) === null);
check('demo placeholders never become live Stripe billing',
    TrialBillingService::connectedProvider(
        ['payment_provider' => 'demo', 'stripe_customer_id' => 'cus_demo_1',
         'stripe_subscription_id' => 'sub_demo_1']) === null
    && TrialBillingService::connectedProvider(
        ['payment_provider' => 'stripe', 'stripe_customer_id' => 'cus_demo_1']) === null);
check('paypal button needs configured AND a PayPal subscription',
    TrialBillingService::manageBillingProvider(
        ['payment_provider' => 'paypal', 'paypal_subscription_id' => 'I-123'], true, true) === 'paypal'
    && TrialBillingService::manageBillingProvider(
        ['payment_provider' => 'paypal', 'paypal_subscription_id' => 'I-123'], true, false) === null);
check('no subscription at all = no manage button',
    TrialBillingService::manageBillingProvider(null, true, true) === null);
$billingView = file_get_contents(__DIR__ . '/../app/Views/dashboard/billing.php');
$billingCtl = file_get_contents(__DIR__ . '/../app/Controllers/BillingController.php');
check('billing view never keys a button off payment_provider alone',
    !str_contains($billingView, "['payment_provider'] ?? '') === 'paypal'): ?>\n    <a")
    && substr_count($billingView, "manageProvider ?? null) === 'paypal'") === 2
    && str_contains($billingView, "manageProvider ?? null) === 'stripe'"));
check('no payment method = primary Stripe checkout CTA',
    str_contains($billingView, 'btn btn-primary fw-bold')
    && str_contains($billingView, 'Add payment method via Stripe')
    && str_contains($billingView, "empty(\$hasCard) && !empty(\$stripeConfigured)"));
check('portal POST uses the same rule, cannot land on unconfigured PayPal',
    str_contains($billingCtl, "if (\$manage === 'paypal')")
    && str_contains($billingCtl, "if (\$manage !== 'stripe')")
    && !str_contains($billingCtl, "?? PayPalService::defaultProvider()) === 'paypal'"));
check('trial without Stripe subscription gets subscription checkout, exact trial end',
    str_contains($billingCtl, 'hasStripeSubscription($sub)')
    && str_contains(file_get_contents(__DIR__ . '/../app/Services/StripeService.php'), "'trial_end'"));
check('unconfigured PayPal partial renders nothing',
    !str_contains(file_get_contents(__DIR__ . '/../app/Views/partials/paypal_checkout.php'),
        'PayPal checkout is being connected.</strong>'));


echo "Dashboard traversal fixes (20261217g)\n";
$appJs = file_get_contents(__DIR__ . '/../public/assets/js/app.js');
check('double-submit guard honours a cancelled confirm()',
    substr_count($appJs, 'if (e.defaultPrevented) return;') === 2
    && strpos($appJs, 'e.defaultPrevented') < strpos($appJs, "b.disabled = true"));
check('guard defers a tick and restores buttons from bfcache',
    str_contains($appJs, 'setTimeout(function ()') && str_contains($appJs, "'pageshow'")
    && str_contains($appJs, 'sgSubmitting'));
$versionJson = json_decode(file_get_contents(__DIR__ . '/../public/version.json'), true);
check('MCP version is the deployed build, not a constant',
    McpController::serverVersion() === $versionJson['build']
    && !str_contains(file_get_contents(__DIR__ . '/../app/Controllers/McpController.php'), 'const SERVER_VERSION'));
$planRows = [
    ['id' => 1, 'slug' => 'lite', 'sort_order' => 1],
    ['id' => 2, 'slug' => 'growth', 'sort_order' => 2],
    ['id' => 3, 'slug' => 'premium', 'sort_order' => 3],
];
check('LITE owner is recommended GROWTH for win-back',
    UpgradePromptService::suggestedPlan($planRows, 'winback', 1)['slug'] === 'growth');
check('GROWTH at location limit steps up to PREMIUM, never itself',
    UpgradePromptService::suggestedPlan($planRows, 'locations', 2)['slug'] === 'premium'
    && UpgradePromptService::suggestedPlan($planRows, 'sellers', 2)['slug'] === 'premium');
check('top plan gets no recommendation',
    UpgradePromptService::suggestedPlan($planRows, 'locations', 3) === null);
check('win-back has its own label and blurb',
    UpgradePromptService::FEATURE_LABEL['winback'] === '30-day win-back sequence'
    && str_contains(UpgradePromptService::FEATURE_BLURB['winback'], '8-step')
    && UpgradePromptService::FEATURE_PLAN['winback'] === 'growth');
$winbackCtl = file_get_contents(__DIR__ . '/../app/Controllers/WinbackController.php');
check('win-back gate still checks automations, prompts as winback',
    substr_count($winbackCtl, "'automations', 'Win-back sequence', 'winback'") === 2);
$upgradeView = file_get_contents(__DIR__ . '/../app/Views/dashboard/upgrade.php');
check('current plan is disabled, not "Choose"',
    str_contains($upgradeView, 'disabled aria-current="true">✓ Current plan')
    && strpos($upgradeView, 'if ($current):') < strpos($upgradeView, "Choose <?= e(\$plan['name'])"));
check('staff counts say the owner is excluded',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/dashboard/staff.php'), "you, the owner, don't count")
    && str_contains($upgradeView, "Staff profiles (you don't count)")
    && str_contains(file_get_contents(__DIR__ . '/../app/Views/marketing/pricing.php'), 'owner not counted'));
check('usage really excludes owners (copy matches query)',
    str_contains(file_get_contents(__DIR__ . '/../app/Services/PlanService.php'),
        "role IN ('staff','manager')"));

echo "Twilio Verify SMS codes (20261218b)\n";
check('Verify start: pending means sent',
    TwilioVerifyService::interpretStart(201, ['status' => 'pending'])['sent'] === true);
check('Verify start: trial unverified is honest and permanent',
    ($r = TwilioVerifyService::interpretStart(403, ['code' => 21608, 'message' => 'The number is unverified. Trial accounts cannot send messages to unverified numbers']))
    && $r['sent'] === false && $r['kind'] === 'trial_unverified' && $r['permanent'] === true);
check('Verify start: 572006 also reads as trial',
    TwilioVerifyService::interpretStart(400, ['code' => 572006, 'message' => 'Invalid template name'])['kind'] === 'trial_unverified');
check('Verify start: 60203 max sends, 60205 landline, 20404 wrong service',
    TwilioVerifyService::interpretStart(429, ['code' => 60203])['kind'] === 'max_sends'
    && TwilioVerifyService::interpretStart(400, ['code' => 60205])['kind'] === 'invalid_number'
    && TwilioVerifyService::interpretStart(404, ['code' => 20404])['kind'] === 'config_error');
check('Verify start: network failure is transient',
    ($r = TwilioVerifyService::interpretStart(0, [], 'Could not resolve host'))
    && $r['kind'] === 'transient' && $r['permanent'] === false);
check('Verify check: approved+valid lets the customer in',
    TwilioVerifyService::interpretCheck(200, ['status' => 'approved', 'valid' => true])['approved'] === true);
check('Verify check: 200 pending is a WRONG code, never a pass',
    ($r = TwilioVerifyService::interpretCheck(200, ['status' => 'pending', 'valid' => false]))
    && $r['approved'] === false && $r['kind'] === 'wrong_code');
check('Verify check: approved but valid=false stays shut',
    TwilioVerifyService::interpretCheck(200, ['status' => 'approved', 'valid' => false])['approved'] === false);
check('Verify check: expired / max attempts / gone',
    TwilioVerifyService::interpretCheck(200, ['status' => 'expired'])['kind'] === 'expired'
    && TwilioVerifyService::interpretCheck(200, ['status' => 'max_attempts_reached'])['kind'] === 'max_attempts'
    && TwilioVerifyService::interpretCheck(429, ['code' => 60202])['kind'] === 'max_attempts'
    && TwilioVerifyService::interpretCheck(404, ['code' => 20404])['kind'] === 'expired');
check('Verify messages point trial refusals at email, leak no codes',
    str_contains(TwilioVerifyService::customerMessage('trial_unverified', '+15551234567'), 'join with email')
    && str_contains(TwilioVerifyService::customerMessage('expired'), '10 minutes'));
$growthCtl = file_get_contents(__DIR__ . '/../app/Controllers/GrowthController.php');
check('join uses Verify when configured, sms_queue only as fallback',
    strpos($growthCtl, "TwilioVerifyService::configured() ? 'verify' : 'sms'") !== false
    && strpos($growthCtl, 'TwilioVerifyService::start($phone)') < strpos($growthCtl, 'SmsService::queueAndSendResult'));
check('Verify path stores no code, only a random marker',
    str_contains($growthCtl, "hash('sha256', random_bytes(32))")
    && !str_contains($growthCtl, 'verify_code'));
check('45s resend cooldown computed in SQL, 3/hour cap kept',
    str_contains($growthCtl, 'TIMESTAMPDIFF(SECOND, MAX(created_at), NOW())')
    && str_contains($growthCtl, '$lastAge < 45')
    && str_contains($growthCtl, ">= 3)"));
check('audit carries last4 only, never the code',
    substr_count($growthCtl, "'phone_last4' => substr(\$phone, -4)") === 2);
check('572006 is permanent in the SMS queue too',
    str_contains(file_get_contents(__DIR__ . '/../app/Services/SmsService.php'), '21614,572006'));
check('admin page says where TWILIO_VERIFY_SID comes from',
    str_contains(file_get_contents(__DIR__ . '/../app/Views/admin/billing_config.php'), 'Verify → Services')
    && str_contains(file_get_contents(__DIR__ . '/../.env.example'), 'TWILIO_VERIFY_SID='));


echo "Review collection, no gating (20261220a)\n";
// Pure ReviewService logic plus file-content guards. There's no database in
// this harness, so pending prompts / first click / dismissal are contract
// checks on the wiring, not proof the queries run — that needs staging.
check('review URL: g.page and friends come back unchanged',
    ReviewService::validateReviewUrl('https://g.page/r/Cabc123XYZ/review') === 'https://g.page/r/Cabc123XYZ/review'
    && ReviewService::validateReviewUrl('https://search.google.com/local/writereview?placeid=ChIJabc') !== null
    && ReviewService::validateReviewUrl('https://www.google.com/maps/place/Scoop') !== null
    && ReviewService::validateReviewUrl('https://maps.app.goo.gl/AbC123') !== null
    && ReviewService::validateReviewUrl("  https://g.page/r/abc/review \n") === 'https://g.page/r/abc/review');
check('review URL: plain http on a Google host is fine, Google redirects it',
    ReviewService::validateReviewUrl('http://g.page/r/abc/review') === 'http://g.page/r/abc/review'
    && ReviewService::validateReviewUrl('https://G.PAGE./r/abc/review') !== null);
$badReviewUrls = ['javascript:alert(1)', 'JavaScript:alert(1)', 'data:text/html;base64,PHNjcmlwdD4=',
    'https://evil.com/review', 'https://google.com.evil.com/review', 'https://evilgoogle.com/review',
    'https://g.page.evil.com/r/abc', 'https://sub.g.page/r/abc', '//g.page/r/abc', 'g.page/r/abc',
    'ftp://g.page/r/abc', 'https://user:pass@g.page/r/abc', "https://g.page/r/abc\r\nX-Injected: 1",
    'https://g.page/r/a b', 'https://g.page/' . str_repeat('a', 600), '', '   '];
$badAccepted = array_filter($badReviewUrls, fn($u) => ReviewService::validateReviewUrl($u) !== null);
check('review URL: javascript:, evil.com, lookalikes and header tricks all rejected',
    $badAccepted === [] && ReviewService::validateReviewUrl(null) === null);
if ($badAccepted) echo '        accepted: ' . implode(' | ', $badAccepted) . "\n";
check('Place ID builds the write-a-review link, and it passes URL validation',
    ReviewService::urlFromPlaceId('ChIJN1t_tDeuEmsRUsoyG83frY4')
        === 'https://search.google.com/local/writereview?placeid=ChIJN1t_tDeuEmsRUsoyG83frY4'
    && ReviewService::validateReviewUrl(ReviewService::urlFromPlaceId('ChIJabc123'))
        === ReviewService::urlFromPlaceId('ChIJabc123'));
check('Place ID rejects pasted URLs and junk',
    ReviewService::urlFromPlaceId('https://g.page/r/abc/review') === null
    && ReviewService::urlFromPlaceId('ChIJ abc') === null
    && ReviewService::urlFromPlaceId('ChIJ/abc') === null
    && ReviewService::urlFromPlaceId('') === null
    && ReviewService::urlFromPlaceId(null) === null);
$reviewBiz = ['google_place_id' => 'ChIJBIZPLACE', 'google_review_url' => 'https://g.page/r/business/review'];
$reviewLoc = ['google_place_id' => 'ChIJLOCPLACE', 'google_review_url' => 'https://g.page/r/location/review'];
check('resolveUrl: location Place ID > location URL > business Place ID > business URL',
    ReviewService::resolveUrl($reviewBiz, $reviewLoc) === 'https://search.google.com/local/writereview?placeid=ChIJLOCPLACE'
    && ReviewService::resolveUrl($reviewBiz, ['google_place_id' => null] + $reviewLoc) === 'https://g.page/r/location/review'
    && ReviewService::resolveUrl($reviewBiz, null) === 'https://search.google.com/local/writereview?placeid=ChIJBIZPLACE'
    && ReviewService::resolveUrl(['google_place_id' => null] + $reviewBiz, null) === 'https://g.page/r/business/review');
$atlanta = ['id' => 1, 'google_place_id' => 'ChIJATLANTA', 'google_review_url' => 'https://g.page/r/atlanta/review'];
$charlotte = ['id' => 2, 'google_place_id' => null, 'google_review_url' => null];
check('resolveUrl: a location with no link uses the business one, never another shop',
    ReviewService::resolveUrl(['google_place_id' => null] + $reviewBiz, $charlotte) === 'https://g.page/r/business/review'
    && ReviewService::resolveUrl(['google_place_id' => null, 'google_review_url' => null], $charlotte) === null
    && ReviewService::resolveUrl($reviewBiz, $atlanta) === 'https://search.google.com/local/writereview?placeid=ChIJATLANTA');
check('resolveUrl: invalid values fall through instead of ending the search',
    ReviewService::resolveUrl(
        ['google_place_id' => 'not a place id', 'google_review_url' => 'https://g.page/r/business/review'],
        ['google_place_id' => 'https://evil.com/x', 'google_review_url' => 'javascript:alert(1)'])
        === 'https://g.page/r/business/review'
    && ReviewService::resolveUrl([], []) === null);
$reviewNow = strtotime('2026-12-20 12:00:00');
check('cooldown: 90 days default, 89 no / exactly 90 yes / 91 yes / never asked yes',
    ReviewService::DEFAULT_COOLDOWN_DAYS === 90
    && !ReviewService::cooldownEligible($reviewNow - 89 * 86400, 90, $reviewNow)
    && !ReviewService::cooldownEligible($reviewNow - 90 * 86400 + 1, 90, $reviewNow)
    && ReviewService::cooldownEligible($reviewNow - 90 * 86400, 90, $reviewNow)
    && ReviewService::cooldownEligible($reviewNow - 91 * 86400, 90, $reviewNow)
    && ReviewService::cooldownEligible(null, 90, $reviewNow));
check('cooldown: 0 days turns it off, a future last ask blocks',
    ReviewService::cooldownEligible($reviewNow, 0, $reviewNow)
    && ReviewService::cooldownEligible($reviewNow, -5, $reviewNow)
    && !ReviewService::cooldownEligible($reviewNow + 86400, 90, $reviewNow)
    && !ReviewService::cooldownEligible($reviewNow, 90, $reviewNow));
check('milestone: every multiple of 5, not just the first',
    ReviewService::DEFAULT_MILESTONE_STAMPS === 5
    && ReviewService::milestoneReached(4, 1, 5) && ReviewService::milestoneReached(9, 1, 5)
    && ReviewService::milestoneReached(14, 1, 5) && ReviewService::milestoneReached(99, 1, 5)
    && !ReviewService::milestoneReached(5, 4, 5) && !ReviewService::milestoneReached(0, 1, 5)
    && !ReviewService::milestoneReached(11, 3, 5));
check('milestone: crossing counts, one add is one ask, 0 means off',
    ReviewService::milestoneReached(4, 2, 5) && ReviewService::milestoneReached(4, 6, 5)
    && is_bool(ReviewService::milestoneReached(4, 6, 5))
    && !ReviewService::milestoneReached(4, 1, 0) && !ReviewService::milestoneReached(4, 0, 5)
    && !ReviewService::milestoneReached(5, -1, 5));
$reviewSvc = file_get_contents(__DIR__ . '/../app/Services/ReviewService.php');
$feedbackSvc = file_get_contents(__DIR__ . '/../app/Services/FeedbackService.php');
check('gating gone: routeForRating deleted, no first-location fallback left',
    !method_exists(FeedbackService::class, 'routeForRating')
    && !str_contains($feedbackSvc, 'function routeForRating')
    && !str_contains($feedbackSvc, 'ORDER BY id LIMIT 1')
    && !str_contains($reviewSvc, 'ORDER BY id LIMIT 1')
    && str_contains($feedbackSvc, 'ReviewService::reviewUrl'));
$googleGatedByRating = false;
foreach (['feedback_thanks.php', 'feedback.php'] as $view) {
    $php = file_get_contents(__DIR__ . '/../app/Views/customer/' . $view);
    if (!str_contains($php, 'Leave a Google review')
        || !preg_match('/if \(!empty\(\$googleUrl\)\)/', $php)
        || preg_match('/\$rating\s*(>=|<=|>|<)\s*[1-5]/', $php)) $googleGatedByRating = true;
}
check('gating gone: the Google button needs a listing, never a rating', !$googleGatedByRating);
$feedbackPage = file_get_contents(__DIR__ . '/../app/Views/customer/feedback.php');
check('same screen: private feedback and Google offered together, owner still alerted',
    str_contains($feedbackPage, 'Send private feedback')
    && str_contains($feedbackPage, 'Leave a Google review')
    && !str_contains(file_get_contents(__DIR__ . '/../app/Controllers/GrowthController.php'), 'routeForRating')
    && str_contains(file_get_contents(__DIR__ . '/../app/Controllers/GrowthController.php'), 'FeedbackService::alertOwner'));
$gatingClaims = ['never sent to Google', 'Happy customers routed', 'Happy customers go to Google',
    'routes happy', 'unhappy ones to you privately', 'Unhappy feedback stays private',
    '4–5★ customers', '4–5 stars are invited', '4–5★ routed', '1–3★ stays private',
    '1–3★ private', 'turn happy regulars into Google', 'happy customers are sent',
    'sent to Google', 'Google review routing', 'review routing'];
$copyFiles = array_map(fn($p) => 'app/Views/marketing/' . basename($p),
    glob(__DIR__ . '/../app/Views/marketing/*.php') ?: []);
$copyFiles = array_merge($copyFiles, ['app/Controllers/HomeController.php', 'app/Services/FeatureCatalog.php',
    'app/Services/ComparisonData.php', 'app/Views/partials/seo.php',
    'database/seed.sql', 'database/migrations/002_seed_demo.sql']);
$gatingLeft = [];
foreach ($copyFiles as $rel) {
    $body = file_get_contents(__DIR__ . '/../' . $rel);
    foreach ($gatingClaims as $claim) {
        if (str_contains($body, $claim)) $gatingLeft[] = "$rel: $claim";
    }
}
check('gating gone from marketing, comparison, SEO and seed copy', $gatingLeft === []);
foreach ($gatingLeft as $left) echo "        still there: $left\n";
$mapsPage = file_get_contents(__DIR__ . '/../app/Views/marketing/google_maps.php');
check('google-maps page: triggers, 90-day cap, per-location, no incentives, clicks not reviews',
    str_contains($mapsPage, 'every customer the same way') && str_contains($mapsPage, 'side by side')
    && str_contains($mapsPage, '90 days') && str_contains($mapsPage, 'every 5 stamps')
    && str_contains($mapsPage, 'Per-location review links')
    && str_contains($mapsPage, 'no incentives for reviews')
    && str_contains($mapsPage, 'no guaranteed Maps ranking')
    && str_contains($mapsPage, 'Google does not tell us who finished a review')
    && str_contains($mapsPage, 'Counter QR poster')
    && str_contains($mapsPage, 'Public review page')
    && str_contains($mapsPage, "order requests while supply is being set up")
    && str_contains($mapsPage, 'Listing snapshots')
    && str_contains($mapsPage, 'Still not live')
    && str_contains($mapsPage, 'demo signing')
    && !str_contains($mapsPage, 'Not yet'));
check('merchant feature count excludes internal tools (86 of 96 total)',
    FeatureCatalog::merchantCount() === 86 && FeatureCatalog::totalCount() === 96);
$walletView = file_get_contents(__DIR__ . '/../app/Views/customer/wallet.php');
$customerCtl = file_get_contents(__DIR__ . '/../app/Controllers/CustomerController.php');
check('wallet prompt contract: tracked /r/ link, dismissible, marked shown when rendered',
    str_contains($walletView, 'href="/r/<?= e($prompt[\'token\']) ?>"')
    && str_contains($walletView, '/wallet/review-dismiss')
    && !str_contains($walletView, 'g.page')
    && str_contains($customerCtl, 'ReviewService::pendingForCustomer')
    && str_contains($customerCtl, 'ReviewService::markShown')
    && str_contains(file_get_contents(__DIR__ . '/../config/routes.php'), "'/wallet/review-dismiss'"));
check('review DB contracts: one shared cooldown, first click/dismiss wins, rating never read',
    str_contains($reviewSvc, 'MAX(created_at)) FROM review_requests WHERE business_id=? AND customer_id=?')
    && str_contains($reviewSvc, 'rr.clicked_at IS NULL AND rr.dismissed_at IS NULL')
    && str_contains($reviewSvc, 'clicked_at=COALESCE(clicked_at, NOW())')
    && str_contains($reviewSvc, 'dismissed_at=COALESCE(dismissed_at, NOW())')
    && str_contains($reviewSvc, 'WHERE token=? AND customer_id=?')
    && str_contains($reviewSvc, 'UPDATE feedback SET redirected_to_google=1')
    && !preg_match('/\$rating|rating\s*(>=|<=)/', $reviewSvc)
    && ReviewService::TRIGGERS === ['redemption', 'reward_unlocked', 'milestone', 'manual']);
$reviewSql = file_get_contents(__DIR__ . '/../database/migrations/011_review_collection.sql');
check('migration 011 defaults match the copy and fixes the live owner-alert template',
    str_contains($reviewSql, 'CREATE TABLE IF NOT EXISTS review_requests')
    && str_contains($reviewSql, 'review_cooldown_days INT NOT NULL DEFAULT 90')
    && str_contains($reviewSql, 'review_milestone_stamps INT NOT NULL DEFAULT 5')
    && str_contains($reviewSql, "WHERE slug = 'feedback_low'"));

require __DIR__ . '/ReviewsPlanChecks.php';
require __DIR__ . '/StarterKitChecks.php';
require __DIR__ . '/ReviewKitChecks.php';
require __DIR__ . '/PlanChangeChecks.php';
require __DIR__ . '/SocialLinksChecks.php';
require __DIR__ . '/LoginAccessibilityChecks.php';
require __DIR__ . '/AuditFixChecks.php';
require __DIR__ . '/MinorAuditChecks.php';
require __DIR__ . '/CopyAuditChecks.php';
require __DIR__ . '/LiteExportChecks.php';
require __DIR__ . '/DeveloperFixChecks.php';
require __DIR__ . '/DesignPagesChecks.php';
require __DIR__ . '/SnapshotFormChecks.php';
require __DIR__ . '/SiteAuditChecks.php';
require __DIR__ . '/AgentReadyChecks.php';
require __DIR__ . '/BusinessSetupChecks.php';

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);