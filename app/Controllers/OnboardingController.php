<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\AutomationService;
use App\Services\CrmService;
use App\Services\OnboardingService;
use App\Services\PlanService;
use App\Services\ReferralService;
use App\Services\PayPalService;
use App\Services\PlanChangeService;
use App\Services\StripeService;
use App\Services\TierService;
use App\Services\TrialBillingService;
use App\Services\ReviewService;

/**
 * Sign-up wizard: account (AuthController::signup) → business profile →
 * first location → first loyalty program → choose plan → payment method.
 * Card via Stripe (primary) or PayPal (secondary) is connected upfront
 * to activate the 14-day trial, but the
 * first charge happens ONLY when the trial ends (cancel before then and
 * nothing is ever charged). Progress is kept in the session.
 */
class OnboardingController
{
    public function index(): void
    {
        Middleware::requireRole(['owner']);
        $biz = Auth::business();
        if ($biz && empty($_SESSION['onboarding'])) {
            // Business created but trial never activated (no subscription):
            // resume at the payment step instead of a free dashboard.
            if (!PlanService::subscription((int)$biz['id'])) {
                $_SESSION['onboarding'] = ['step' => 6, 'business_id' => (int)$biz['id'],
                    'plan' => 'growth', 'interval' => 'monthly'];
            } else {
                redirect('/dashboard');
            }
        }
        $step = (int)($_SESSION['onboarding']['step'] ?? 2);
        $plans = DB::all('SELECT * FROM plans WHERE is_active=1 ORDER BY sort_order');
        $data = $_SESSION['onboarding'] ?? [];
        $selectedPlan = null;
        $couponRow = null;
        if ($step >= 6) {
            $selectedPlan = DB::one('SELECT * FROM plans WHERE id=? AND is_active=1', [(int)($data['plan_id'] ?? 0)])
                ?? DB::one('SELECT * FROM plans WHERE slug=?', [$data['plan'] ?? 'growth'])
                ?? ($plans[0] ?? null);
            if (!empty($data['coupon'])) {
                $couponRow = DB::one('SELECT * FROM coupons WHERE code=? AND is_active=1', [strtoupper($data['coupon'])]);
            }
        }
        $referralTrialDays = $biz
            ? ReferralService::trialDaysForBusiness($biz)
            : ReferralService::trialDaysFor(!empty($_SESSION['referred_by_business_id']));
        View::render('auth/onboarding', [
            'title' => 'Set up your business',
            'step' => $step,
            'plans' => $plans,
            'data' => $data,
            'selectedPlan' => $selectedPlan,
            'couponRow' => $couponRow,
            'provider' => PayPalService::defaultProvider(),
            'paypalConfigured' => PayPalService::isConfigured(),
            'paypalMerchantEmail' => PayPalService::merchantEmail(),
            'stripeConfigured' => StripeService::isConfigured(),
            'founding' => \App\Services\GrowthData::foundingOffer(),
            'trialDays' => $referralTrialDays,
            'referralBonus' => $referralTrialDays > TrialBillingService::TRIAL_DAYS,
            'trialEndDate' => date('M j, Y', time() + $referralTrialDays * 86400),
            'business' => $biz,
            'reviewUrl' => $biz ? ReviewService::publicUrl($biz['slug'], null, 'qr') : null,
        ], 'layouts/app');
    }

    public function business(): void
    {
        Csrf::guard();
        $user = Middleware::requireRole(['owner']);
        // Back-resubmit guard (20261220j): this session already created its
        // business — resubmitting the form must not create a second one.
        $existingId = (int)($_SESSION['onboarding']['business_id'] ?? 0);
        if ($existingId) {
            $existing = DB::one('SELECT id FROM businesses WHERE id=? AND owner_id=?', [$existingId, (int)$user['id']]);
            if ($existing) {
                Auth::setActiveBusiness($existingId);
                if ((int)($_SESSION['onboarding']['step'] ?? 2) < 3) $_SESSION['onboarding']['step'] = 3;
                redirect('/onboarding');
            }
        }
        $name = trim((string)input('name'));
        if ($name === '') { flash('danger', 'Business name is required.'); redirect('/onboarding'); }
        $slug = slugify($name);
        $base = $slug; $i = 2;
        while (DB::one('SELECT id FROM businesses WHERE slug=?', [$slug])) $slug = $base . '-' . $i++;
        $logoPath = $this->handleLogoUpload();
        $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 6)) ?: 'SHOP';
        $baseCode = $code; $j = 2;
        while (DB::one('SELECT id FROM businesses WHERE business_code=?', [$code])) $code = $baseCode . $j++;
        $businessId = DB::insert('businesses', [
            'owner_id' => (int)$user['id'],
            'name' => $name,
            'slug' => $slug,
            'category' => trim((string)input('category')) ?: null,
            'description' => trim((string)input('description')) ?: null,
            'logo_path' => $logoPath,
            'primary_color' => $this->validColor((string)input('primary_color'), '#6d28d9'),
            'secondary_color' => $this->validColor((string)input('secondary_color'), '#f59e0b'),
            'business_code' => $code,
            'referred_by_business_id' => !empty($_SESSION['referred_by_business_id'])
                ? (int)$_SESSION['referred_by_business_id'] : null,
        ]);
        DB::insert('business_users', ['business_id' => $businessId, 'user_id' => (int)$user['id'], 'role' => 'owner']);
        $newBiz = DB::one('SELECT * FROM businesses WHERE id=?', [$businessId]);
        if ($newBiz) ReferralService::ensureBusinessCode($newBiz);
        // Referral bonuses: referred gets 1 month free (+30d trial);
        // referrer's 6 months wait for this business's first payment.
        ReferralService::ensureReferralBonuses($businessId);
        OnboardingService::ensureChecklist($businessId);
        OnboardingService::scheduleDrip($businessId);
        AutomationService::seedForBusiness($businessId);
        TierService::ensureSettings($businessId);
        CrmService::upsertLead([
            'name' => $user['name'], 'email' => $user['email'], 'business_name' => $name,
            'source' => !empty($_SESSION['referred_by_business_id']) ? 'referral' : 'signup',
            'status' => 'trial', 'business_id' => $businessId,
        ]);
        Auth::setActiveBusiness($businessId);
        $_SESSION['onboarding']['step'] = 3;
        $_SESSION['onboarding']['business_id'] = $businessId;
        AuditService::log('business.created', $businessId, 'business', $businessId);
        redirect('/onboarding');
    }

    public function location(): void
    {
        Csrf::guard();
        Middleware::requireRole(['owner']);
        $businessId = (int)($_SESSION['onboarding']['business_id'] ?? Auth::businessId());
        if (!$businessId) redirect('/onboarding');
        if ((int)DB::scalar('SELECT COUNT(*) FROM locations WHERE business_id=?', [$businessId]) > 0
            && (int)($_SESSION['onboarding']['step'] ?? 0) > 3) {
            redirect('/onboarding'); // back-resubmit: location already saved
        }
        $name = trim((string)input('name')) ?: 'Main location';
        DB::insert('locations', [
            'business_id' => $businessId,
            'name' => $name,
            'address' => trim((string)input('address')) ?: null,
            'city' => trim((string)input('city')) ?: null,
            'state' => trim((string)input('state')) ?: null,
            'zip' => trim((string)input('zip')) ?: null,
            'phone' => trim((string)input('phone')) ?: null,
            'lat' => input('lat') !== '' && input('lat') !== null ? (float)input('lat') : null,
            'lng' => input('lng') !== '' && input('lng') !== null ? (float)input('lng') : null,
            'google_maps_url' => trim((string)input('google_maps_url')) ?: null,
            'hours_json' => json_encode(['mon_fri' => input('hours_weekday') ?: '9:00–18:00', 'sat' => input('hours_saturday') ?: '10:00–16:00', 'sun' => input('hours_sunday') ?: 'Closed']),
        ]);
        $_SESSION['onboarding']['step'] = 4;
        redirect('/onboarding');
    }

    public function program(): void
    {
        Csrf::guard();
        Middleware::requireRole(['owner']);
        $businessId = (int)($_SESSION['onboarding']['business_id'] ?? Auth::businessId());
        if (!$businessId) redirect('/onboarding');
        if (!empty($_SESSION['onboarding']['program_done'])) {
            $_SESSION['onboarding']['step'] = !empty($_SESSION['onboarding']['plan_chosen']) ? 6 : 5;
            redirect('/onboarding'); // back-resubmit: program already saved
        }
        $type = in_array(input('type'), ['stamp', 'points', 'tiers'], true) ? input('type') : 'stamp';
        DB::insert('loyalty_programs', [
            'business_id' => $businessId,
            'name' => trim((string)input('name')) ?: 'Loyalty card',
            'type' => $type,
            'stamps_required' => max(2, int_input('stamps_required', 10)),
            'points_per_dollar' => (float)(input('points_per_dollar') ?: 1),
            'points_required' => max(10, int_input('points_required', 100)),
            'reward_description' => trim((string)input('reward_description')) ?: 'Free item',
            'expiry_days' => max(0, int_input('expiry_days', 0)),
            'max_stamps_per_day' => max(0, int_input('max_stamps_per_day', 0)),
            'cooldown_minutes' => max(0, int_input('cooldown_minutes', 0)),
            'welcome_bonus' => max(0, int_input('welcome_bonus', 1)),
            'birthday_reward' => trim((string)input('birthday_reward')) ?: null,
        ]);
        $_SESSION['onboarding']['program_done'] = true;
        $_SESSION['onboarding']['step'] = !empty($_SESSION['onboarding']['plan_chosen']) ? 6 : 5;
        redirect('/onboarding');
    }

    /**
     * Step 4 for REVIEWS (20261220e): Google review link or Place ID, then
     * the review page and its QR. Skippable — the page takes private notes
     * either way, and the checklist keeps asking for the link.
     */
    public function review(): void
    {
        Csrf::guard();
        Middleware::requireRole(['owner']);
        $businessId = (int)($_SESSION['onboarding']['business_id'] ?? Auth::businessId());
        if (!$businessId) redirect('/onboarding');
        if (!input('skip')) {
            $url = trim((string)input('google_review_url'));
            $placeId = trim((string)input('google_place_id'));
            $validUrl = $url !== '' ? ReviewService::validateReviewUrl($url) : null;
            if ($url !== '' && $validUrl === null) {
                flash('danger', 'That doesn\'t look like a Google review link. Paste the link Google gives you under \'Get more reviews\', or enter your Place ID instead.');
                redirect('/onboarding');
            }
            if ($placeId !== '' && ReviewService::urlFromPlaceId($placeId) === null) {
                flash('danger', 'That Place ID doesn\'t look right — Place IDs are letters, numbers, dashes and underscores, with no spaces or slashes.');
                redirect('/onboarding');
            }
            if ($validUrl !== null || $placeId !== '') {
                try { DB::update('businesses', ['google_review_url' => $validUrl], 'id=?', [$businessId]); } catch (\Throwable $e) {}
                try { DB::update('businesses', ['google_place_id' => $placeId !== '' ? $placeId : null], 'id=?', [$businessId]); } catch (\Throwable $e) {}
            }
        }
        $_SESSION['onboarding']['review_done'] = true;
        $_SESSION['onboarding']['step'] = !empty($_SESSION['onboarding']['plan_chosen']) ? 6 : 5;
        redirect('/onboarding');
    }

    /** Step 5: choose plan + interval + coupon, then collect payment info. */
    public function plan(): void
    {
        Csrf::guard();
        Middleware::requireRole(['owner']);
        $businessId = (int)($_SESSION['onboarding']['business_id'] ?? Auth::businessId());
        if (!$businessId) redirect('/onboarding');
        $plan = DB::one('SELECT * FROM plans WHERE id=? AND is_active=1', [int_input('plan_id')])
            ?? DB::one("SELECT * FROM plans WHERE slug='growth'");
        $interval = \App\Services\CardDesignService::normalizeInterval((string)input('interval'));
        $coupon = strtoupper(trim((string)input('coupon')));
        if ($coupon !== '') {
            $row = DB::one('SELECT * FROM coupons WHERE code=? AND is_active=1 AND (expires_at IS NULL OR expires_at>NOW())', [$coupon]);
            if (!$row) { flash('warning', 'That coupon code is not valid.'); redirect('/onboarding'); }
            if (!ReferralService::couponHasSeat(
                $row['max_redemptions'] !== null ? (int)$row['max_redemptions'] : null,
                (int)$row['times_redeemed']
            )) {
                flash('warning', 'That offer has sold out — all founding-member seats are claimed.');
                redirect('/onboarding');
            }
        }
        $_SESSION['onboarding']['business_id'] = $businessId;
        $_SESSION['onboarding']['plan_id'] = (int)$plan['id'];
        $_SESSION['onboarding']['plan'] = $plan['slug'];
        $_SESSION['onboarding']['plan_chosen'] = true;
        // Changing your mind here shouldn't skip the setup your plan needs
        // (20261220e). A program created on the way to REVIEWS stays in the
        // database, locked — upgrading later finds it where you left it.
        $hasProgram = !empty($_SESSION['onboarding']['program_done'])
            || (int)DB::scalar('SELECT COUNT(*) FROM loyalty_programs WHERE business_id=?', [$businessId]) > 0;
        if (PlanService::isReviewsOnly($plan) && empty($_SESSION['onboarding']['review_done'])) {
            $_SESSION['onboarding']['setup'] = 'reviews';
            $_SESSION['onboarding']['step'] = 4;
        } elseif (!PlanService::isReviewsOnly($plan) && !$hasProgram) {
            $_SESSION['onboarding']['setup'] = 'program';
            $_SESSION['onboarding']['step'] = 4;
        } else {
            $_SESSION['onboarding']['step'] = 6;
        }
        $_SESSION['onboarding']['interval'] = $interval;
        $_SESSION['onboarding']['coupon'] = $coupon !== '' ? $coupon : null;
        redirect('/onboarding');
    }

    /**
     * Step 6: payment information. Required to activate the trial; the
     * first charge happens only after the 14-day trial completes.
     * Primary: Stripe hosted Checkout (card, $0 trial). Secondary:
     * PayPal Subscriptions approval when chosen via provider=paypal and
     * configured. No demo/simulated checkout.
     */
    public function payment(): void
    {
        Csrf::guard();
        $user = Middleware::requireRole(['owner']);
        $businessId = (int)($_SESSION['onboarding']['business_id'] ?? Auth::businessId());
        $biz = $businessId ? DB::one('SELECT * FROM businesses WHERE id=?', [$businessId]) : null;
        if (!$biz) redirect('/onboarding');
        $data = $_SESSION['onboarding'] ?? [];
        $plan = DB::one('SELECT * FROM plans WHERE id=? AND is_active=1', [(int)($data['plan_id'] ?? 0)])
            ?? DB::one("SELECT * FROM plans WHERE slug='growth'");
        $interval = \App\Services\CardDesignService::normalizeInterval((string)($data['interval'] ?? 'monthly'));
        $coupon = !empty($data['coupon']) ? strtoupper((string)$data['coupon']) : null;
        $couponRow = $coupon ? DB::one('SELECT * FROM coupons WHERE code=? AND is_active=1', [$coupon]) : null;

        // Safeguard (20261220i): back-resubmit after the webhook already
        // created a live Stripe subscription must not mint a second one.
        $guard = PlanChangeService::checkoutGuard(
            PlanService::subscription($businessId), (int)$plan['id'], $interval);
        if ($guard === 'same') { flash('info', PlanChangeService::SAME_PLAN_MESSAGE); redirect('/dashboard/billing'); }
        if ($guard === 'blocked') { flash('warning', PlanChangeService::SAFEGUARD_MESSAGE); redirect('/dashboard/billing'); }

        // Referred signups: 44-day trial (14 + 1 month free).
        $trialDays = ReferralService::trialDaysForBusiness($biz);
        $provider = strtolower((string)input('provider', PayPalService::defaultProvider()));
        if ($provider !== 'paypal' && StripeService::isConfigured()) {
            try {
                $url = StripeService::checkoutUrl($biz, $plan, $interval, $user['email'], $coupon,
                    $trialDays,
                    'dashboard/billing?checkout=trial-started', 'onboarding');
            } catch (\Throwable $e) {
                flash('danger', $e->getMessage());
                redirect('/onboarding');
            }
            // Trial row is created by the checkout.session.completed webhook.
            unset($_SESSION['onboarding'], $_SESSION['referred_by_business_id'], $_SESSION['referral_code']);
            redirect($url);
        }

        if (!PayPalService::isConfigured()) {
            flash('warning', 'Checkout is being connected — please contact support to activate your trial.');
            redirect('/onboarding');
        }
        $_SESSION['paypal_checkout'] = [
            'business_id' => $businessId, 'plan_id' => (int)$plan['id'],
            'interval' => $interval, 'coupon' => $coupon,
            'trial_days' => $trialDays, 'return_to' => '/onboarding',
        ];
        try {
            $created = PayPalService::createSubscription($biz, $plan, $interval,
                $user['email'], $user['name'] ?? $biz['name'], $couponRow,
                $trialDays,
                app_url('billing/paypal/return'), app_url('billing/paypal/cancelled'));
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
            redirect('/onboarding');
        }
        // Local trial row is synced on the PayPal return URL / webhook.
        redirect($created['approval_url']);
    }

    public static function handleLogoUpload(): ?string
    {
        return self::handleImageUpload('logo', 'logo');
    }

    /** Validated image upload (images only, 2 MB, renamed) for any field. */
    public static function handleImageUpload(string $field, string $prefix): ?string
    {
        if (empty($_FILES[$field]) || $_FILES[$field]['error'] === UPLOAD_ERR_NO_FILE) return null;
        $file = $_FILES[$field];
        if ($file['error'] !== UPLOAD_ERR_OK) { flash('warning', 'Logo upload failed; you can add it later in Branding.'); return null; }
        if ($file['size'] > 2 * 1024 * 1024) { flash('warning', 'Logo must be under 2 MB.'); return null; }
        $mime = mime_content_type($file['tmp_name']);
        $allowed = ['image/png' => 'png', 'image/jpeg' => 'jpg', 'image/webp' => 'webp', 'image/gif' => 'gif'];
        if (!isset($allowed[$mime])) { flash('warning', 'Logo must be a PNG, JPG, WEBP or GIF image.'); return null; }
        $dir = dirname(__DIR__, 2) . '/storage/uploads';
        if (!is_dir($dir)) mkdir($dir, 0775, true);
        $name = $prefix . '_' . bin2hex(random_bytes(8)) . '.' . $allowed[$mime];
        if (!move_uploaded_file($file['tmp_name'], $dir . '/' . $name)) return null;
        return '/uploads/' . $name;
    }

    private function validColor(string $color, string $fallback): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $color) ? $color : $fallback;
    }
}
