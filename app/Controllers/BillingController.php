<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\Env;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\PayPalService;
use App\Services\PlanChangeService;
use App\Services\PdfService;
use App\Services\PlanService;
use App\Services\ReferralService;
use App\Services\StripeService;
use App\Services\TrialBillingService;

/**
 * Billing. Stripe is live and primary; PayPal Subscriptions is secondary
 * and stays completely hidden until Live credentials exist. Legacy
 * provider='demo' subscriptions are grandfathered read-only.
 */
class BillingController
{
    public function index(): void
    {
        $biz = Middleware::requireOwner();
        $bid = (int)$biz['id'];
        $subscription = PlanService::subscription($bid);
        View::render('dashboard/billing', [
            'title' => 'Billing',
            'business' => $biz,
            'subscription' => $subscription,
            'paymentMethod' => TrialBillingService::defaultPaymentMethod($bid),
            'hasCard' => TrialBillingService::hasPaymentMethod($subscription),
            'needsCard' => $subscription && $subscription['status'] === 'trialing'
                && !TrialBillingService::hasPaymentMethod($subscription),
            'trialChargeAmount' => $subscription && $subscription['status'] === 'trialing'
                ? ($subscription['trial_charge_amount'] !== null
                    ? (float)$subscription['trial_charge_amount']
                    : TrialBillingService::trialChargeAmount($subscription, $subscription['billing_interval']))
                : null,
            'usage' => PlanService::usage($bid),
            'features' => PlanService::features($bid),
            'plans' => DB::all('SELECT * FROM plans WHERE is_active=1 ORDER BY sort_order'),
            'invoices' => DB::all('SELECT * FROM invoices WHERE business_id=? ORDER BY id DESC', [$bid]),
            'provider' => PayPalService::defaultProvider(),
            'paypalConfigured' => PayPalService::isConfigured(),
            'paypalMerchantEmail' => PayPalService::merchantEmail(),
            'paypalManageUrl' => PayPalService::manageUrl(),
            'stripeConfigured' => StripeService::isConfigured(),
            'manageProvider' => TrialBillingService::manageBillingProvider(
                $subscription, StripeService::isConfigured(), PayPalService::isConfigured()),
            'connectedProvider' => TrialBillingService::connectedProvider($subscription),
            'preselectPlan' => (string)input('plan', ''),
            'founding' => \App\Services\GrowthData::foundingOffer(),
            'referredBonus' => ReferralService::referredBonus($bid),
            'bonusBalance' => ReferralService::bonusBalance($bid),
            'readOnly' => PlanService::isReadOnly($bid),
            'inGrace' => PlanService::inGrace($bid),
        ], 'layouts/app');
    }

    /**
     * Subscribe / upgrade / downgrade. Default: PayPal approval redirect
     * ($0 trial cycle, first charge when the trial ends). Stripe Checkout
     * only when explicitly chosen AND Stripe keys are configured.
     */
    public function checkout(): void
    {
        Csrf::guard();
        $biz = Middleware::requireOwner();
        $user = Auth::user();
        $plan = DB::one('SELECT * FROM plans WHERE id=? AND is_active=1', [int_input('plan_id')]);
        if (!$plan) { flash('danger', 'Plan not found.'); redirect('/dashboard/billing'); }
        $interval = \App\Services\CardDesignService::normalizeInterval((string)input('interval'));
        // Plan change on a live Stripe subscription (20261220j): update in
        // place, never a second Checkout (Stripe or PayPal) — that was the
        // double-billing hole the 20261220i safeguard blocked. Upgrades
        // apply immediately with proration invoiced now; downgrades are
        // scheduled for period end. First signups fall through to Checkout.
        $existingSub = PlanService::subscription((int)$biz['id']);
        if (PlanChangeService::hasLiveStripeSubscription($existingSub)) {
            if (!StripeService::isConfigured()) {
                flash('warning', PlanChangeService::SAFEGUARD_MESSAGE);
                redirect('/dashboard/billing');
            }
            try {
                $result = PlanChangeService::changePlan($biz, $existingSub, $plan, $interval);
            } catch (\Throwable $e) {
                flash('danger', $e->getMessage());
                redirect('/dashboard/billing');
            }
            $msg = $result['message'];
            if (trim((string)input('coupon')) !== '') {
                $msg .= ' Coupons only apply at signup, so that code was not used; any discount already on your subscription stays.';
            }
            flash($result['type'] === 'same' ? 'info' : 'success', $msg);
            redirect('/dashboard/billing');
        }
        $coupon = trim((string)input('coupon')) ?: null;
        $couponRow = null;
        if ($coupon) {
            $couponRow = DB::one('SELECT * FROM coupons WHERE code=? AND is_active=1 AND (expires_at IS NULL OR expires_at>NOW())', [strtoupper($coupon)]);
            if (!$couponRow) { flash('warning', 'That coupon code is not valid.'); redirect('/dashboard/billing'); }
            if (!ReferralService::couponHasSeat(
                $couponRow['max_redemptions'] !== null ? (int)$couponRow['max_redemptions'] : null,
                (int)$couponRow['times_redeemed']
            )) {
                flash('warning', 'That offer has sold out — all founding-member seats are claimed.');
                redirect('/dashboard/billing');
            }
            $_SESSION['pending_coupon'] = $couponRow['code'];
        }
        // Trial first, charge after: while trialing (or with no subscription
        // yet) the first charge is deferred to trial end. Remaining trial
        // days are preserved on a plan change.
        $sub = PlanService::subscription((int)$biz['id']);
        $trialDays = 0;
        if (!$sub) {
            // Referred business first checkout: 44-day trial (1 month free).
            $trialDays = ReferralService::trialDaysForBusiness($biz);
        } elseif ($sub['status'] === 'trialing' && !empty($sub['trial_ends_at'])) {
            $trialDays = max(1, (int)ceil((strtotime($sub['trial_ends_at']) - time()) / 86400));
        }
        $provider = strtolower((string)input('provider', PayPalService::defaultProvider()));
        if ($provider === 'stripe' && StripeService::isConfigured()) {
            try {
                $url = StripeService::checkoutUrl($biz, $plan, $interval, $user['email'], $coupon, $trialDays);
            } catch (\Throwable $e) {
                flash('danger', $e->getMessage());
                redirect('/dashboard/billing');
            }
            redirect($url);
        }
        // Default: PayPal.
        if (!PayPalService::isConfigured()) {
            flash('warning', 'That checkout option is not available right now — please pay by card via Stripe.');
            redirect('/dashboard/billing');
        }
        $_SESSION['paypal_checkout'] = [
            'business_id' => (int)$biz['id'], 'plan_id' => (int)$plan['id'],
            'interval' => $interval, 'coupon' => $couponRow['code'] ?? null,
            'trial_days' => $trialDays, 'return_to' => '/dashboard/billing',
        ];
        try {
            $created = PayPalService::createSubscription($biz, $plan, $interval,
                $user['email'], $user['name'] ?? $biz['name'], $couponRow, $trialDays,
                app_url('billing/paypal/return'), app_url('billing/paypal/cancelled'));
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
            redirect('/dashboard/billing');
        }
        redirect($created['approval_url']);
    }

    /** PayPal approval return: verify status via API, then sync locally. */
    public function paypalReturn(): void
    {
        $biz = Middleware::requireOwner();
        $paypalId = (string)input('subscription_id', '');
        $context = $_SESSION['paypal_checkout'] ?? [];
        if ($paypalId === '') {
            flash('warning', 'PayPal did not return a subscription. Please try again.');
            redirect($context['return_to'] ?? '/dashboard/billing');
        }
        try {
            $paypalSub = PayPalService::getSubscription($paypalId);
        } catch (\Throwable $e) {
            flash('danger', 'We could not verify your PayPal subscription yet: ' . $e->getMessage());
            redirect('/dashboard/billing');
        }
        $custom = PayPalService::parseCustomId($paypalSub['custom_id'] ?? null);
        $businessId = (int)($custom['business_id'] ?? $context['business_id'] ?? $biz['id']);
        if ($businessId !== (int)$biz['id']) {
            flash('danger', 'That PayPal subscription belongs to a different store.');
            redirect('/dashboard/billing');
        }
        $planId = (int)($custom['plan_id'] ?? $context['plan_id'] ?? 0);
        $interval = $custom['interval'] ?? $context['interval'] ?? 'monthly';
        $coupon = $custom['coupon'] ?? $context['coupon'] ?? null;
        $trialDays = (int)($custom['trial_days'] ?? $context['trial_days'] ?? TrialBillingService::TRIAL_DAYS);
        $status = strtoupper((string)($paypalSub['status'] ?? ''));
        if (!in_array($status, ['ACTIVE', 'APPROVED'], true)) {
            flash('warning', 'Your PayPal subscription is still ' . strtolower(str_replace('_', ' ', $status ?: 'pending'))
                . '. Once PayPal confirms it, your trial will activate automatically.');
            redirect('/dashboard/billing');
        }
        // Plan change: cancel the previous PayPal subscription so the buyer
        // is never billed twice (best effort; new one is already approved).
        $existing = PlanService::subscription((int)$biz['id']);
        if ($existing && !empty($existing['paypal_subscription_id'])
            && $existing['paypal_subscription_id'] !== $paypalId
            && in_array($existing['status'], ['trialing', 'active', 'past_due'], true)) {
            try {
                PayPalService::cancelSubscription($existing['paypal_subscription_id'], 'Replaced by a new StampGrowth plan');
            } catch (\Throwable $e) {
                error_log('PayPal old subscription cancel failed: ' . $e->getMessage());
            }
        }
        PayPalService::syncSubscription((int)$biz['id'], $planId, $interval, $coupon, $trialDays, $paypalSub);
        unset($_SESSION['paypal_checkout'], $_SESSION['pending_coupon'],
            $_SESSION['onboarding'], $_SESSION['referred_by_business_id'], $_SESSION['referral_code']);
        $plan = DB::one('SELECT * FROM plans WHERE id=?', [$planId]);
        if ($trialDays > 0) {
            $couponRow = $coupon ? DB::one('SELECT * FROM coupons WHERE code=?', [$coupon]) : null;
            $amount = $plan ? TrialBillingService::trialChargeAmount($plan, $interval, $couponRow) : 0;
            flash('success', '🎉 PayPal connected — $0 charged today. Your ' . ($plan['name'] ?? '')
                . ' trial runs until ' . date('M j, Y', time() + $trialDays * 86400)
                . ', when ' . money($amount) . ' will be charged via PayPal ('
                . PayPalService::merchantEmail() . '). Cancel anytime before then and you will not be charged.');
        } else {
            flash('success', '🎉 PayPal subscription active for ' . ($plan['name'] ?? 'your plan') . '.');
        }
        redirect('/dashboard/billing');
    }

    /** Buyer cancelled on PayPal's approval page. */
    public function paypalCancelled(): void
    {
        Middleware::requireOwner();
        $returnTo = $_SESSION['paypal_checkout']['return_to'] ?? '/dashboard/billing';
        unset($_SESSION['paypal_checkout']);
        flash('warning', 'PayPal checkout was cancelled — nothing was charged. You can try again anytime.');
        redirect($returnTo);
    }

    /** Add / update payment method (existing trials without one). */
    public function paymentMethod(): void
    {
        $biz = Middleware::requireOwner();
        $sub = PlanService::subscription((int)$biz['id']);
        View::render('dashboard/payment_method', [
            'title' => 'Payment method',
            'business' => $biz,
            'subscription' => $sub,
            'paymentMethod' => TrialBillingService::defaultPaymentMethod((int)$biz['id']),
            'hasCard' => TrialBillingService::hasPaymentMethod($sub),
            'provider' => PayPalService::defaultProvider(),
            'paypalConfigured' => PayPalService::isConfigured(),
            'paypalMerchantEmail' => PayPalService::merchantEmail(),
            'paypalManageUrl' => PayPalService::manageUrl(),
            'stripeConfigured' => StripeService::isConfigured(),
            'manageProvider' => TrialBillingService::manageBillingProvider(
                $sub, StripeService::isConfigured(), PayPalService::isConfigured()),
            'connectedProvider' => TrialBillingService::connectedProvider($sub),
            'trialChargeAmount' => $sub && $sub['status'] === 'trialing'
                ? ($sub['trial_charge_amount'] !== null
                    ? (float)$sub['trial_charge_amount']
                    : TrialBillingService::trialChargeAmount($sub, $sub['billing_interval']))
                : null,
        ], 'layouts/app');
    }

    public function paymentMethodSave(): void
    {
        Csrf::guard();
        $biz = Middleware::requireOwner();
        $user = Auth::user();
        $sub = PlanService::subscription((int)$biz['id']);
        $provider = strtolower((string)input('provider', PayPalService::defaultProvider()));
        // Stripe is live and primary: anything that isn't an explicit,
        // configured PayPal choice goes to Stripe Checkout.
        if (StripeService::isConfigured() && ($provider === 'stripe' || !PayPalService::isConfigured())) {
            try {
                // A trial with no Stripe subscription needs subscription-mode
                // Checkout, not setup mode. Setup would save the card and
                // then charge nothing when the trial ends, because the trial
                // cron deliberately leaves live providers to bill themselves.
                if ($sub && ($sub['status'] ?? '') === 'trialing'
                    && !TrialBillingService::hasStripeSubscription($sub)) {
                    $plan = DB::one('SELECT * FROM plans WHERE id=?', [(int)$sub['plan_id']]);
                    if ($plan) {
                        $trialEnd = !empty($sub['trial_ends_at']) ? strtotime($sub['trial_ends_at']) : null;
                        redirect(StripeService::checkoutUrl($biz, $plan,
                            \App\Services\CardDesignService::normalizeInterval($sub['billing_interval']),
                            $user['email'], $sub['coupon_code'] ?? null,
                            $trialEnd && $trialEnd > time()
                                ? max(1, (int)ceil(($trialEnd - time()) / 86400)) : 0,
                            'dashboard/billing?checkout=trial-started',
                            'dashboard/billing/payment-method',
                            $trialEnd ?: null));
                    }
                }
                redirect(StripeService::setupUrl($biz, $user['email']));
            } catch (\Throwable $e) {
                flash('danger', $e->getMessage());
                redirect('/dashboard/billing');
            }
        }
        if (!$sub) {
            flash('warning', 'Choose a plan first — your card is connected when your trial starts.');
            redirect('/dashboard/billing');
        }
        if (!PayPalService::isConfigured()) {
            flash('warning', 'That checkout option is not available right now — please add a card via Stripe.');
            redirect('/dashboard/billing/payment-method');
        }
        $plan = DB::one('SELECT * FROM plans WHERE id=?', [(int)$sub['plan_id']]);
        if (!$plan) redirect('/dashboard/billing');
        $interval = \App\Services\CardDesignService::normalizeInterval($sub['billing_interval']);
        $couponRow = !empty($sub['coupon_code'])
            ? DB::one('SELECT * FROM coupons WHERE code=?', [$sub['coupon_code']]) : null;
        $trialDays = 0;
        if ($sub['status'] === 'trialing' && !empty($sub['trial_ends_at'])) {
            $trialDays = max(1, (int)ceil((strtotime($sub['trial_ends_at']) - time()) / 86400));
        }
        $_SESSION['paypal_checkout'] = [
            'business_id' => (int)$biz['id'], 'plan_id' => (int)$plan['id'],
            'interval' => $interval, 'coupon' => $couponRow['code'] ?? null,
            'trial_days' => $trialDays, 'return_to' => '/dashboard/billing/payment-method',
        ];
        try {
            $created = PayPalService::createSubscription($biz, $plan, $interval,
                $user['email'], $user['name'] ?? $biz['name'], $couponRow, $trialDays,
                app_url('billing/paypal/return'), app_url('billing/paypal/cancelled'));
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
            redirect('/dashboard/billing/payment-method');
        }
        redirect($created['approval_url']);
    }

    public function portal(): void
    {
        Csrf::guard();
        $biz = Middleware::requireOwner();
        $sub = PlanService::subscription((int)$biz['id']);
        // Same rule as the button: no connected provider, no portal. This
        // also stops a direct POST from landing on PayPal (unconfigured) or
        // silently creating a Stripe customer just to open an empty portal.
        $manage = TrialBillingService::manageBillingProvider(
            $sub, StripeService::isConfigured(), PayPalService::isConfigured());
        if ($manage === 'paypal') {
            redirect(PayPalService::manageUrl());
        }
        if ($manage !== 'stripe') {
            flash('warning', 'No payment method is connected yet — add your card via Stripe first.');
            redirect('/dashboard/billing/payment-method');
        }
        try {
            redirect(StripeService::portalUrl($biz, Auth::user()['email']));
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
            redirect('/dashboard/billing');
        }
    }

    /**
     * Cancel subscription. During the trial this is immediate and nothing
     * is ever charged; after the trial it cancels at period end. PayPal
     * subscriptions are cancelled through the PayPal API so the trial-end
     * (or next) charge can never happen.
     */
    public function cancel(): void
    {
        Csrf::guard();
        $biz = Middleware::requireOwner();
        $sub = PlanService::subscription((int)$biz['id']);
        if (!$sub) redirect('/dashboard/billing');
        $provider = $sub['payment_provider'] ?? 'demo';
        if ($provider === 'paypal' && !empty($sub['paypal_subscription_id'])) {
            try {
                PayPalService::cancelSubscription($sub['paypal_subscription_id'],
                    $sub['status'] === 'trialing' ? 'Trial cancelled by customer' : 'Cancelled by customer');
            } catch (\Throwable $e) {
                flash('danger', $e->getMessage());
                redirect('/dashboard/billing');
            }
            DB::update('subscriptions', ['paypal_status' => 'CANCELLED'], 'id=?', [(int)$sub['id']]);
        } elseif ($provider === 'stripe' && StripeService::isConfigured()
            && !empty($sub['stripe_subscription_id'])
            && !str_starts_with((string)$sub['stripe_subscription_id'], 'sub_demo_')) {
            try {
                if ($sub['status'] === 'trialing') {
                    StripeService::api('DELETE', '/v1/subscriptions/' . $sub['stripe_subscription_id']);
                } else {
                    StripeService::api('POST', '/v1/subscriptions/' . $sub['stripe_subscription_id'], ['cancel_at_period_end' => 'true']);
                }
            } catch (\Throwable $e) {
                flash('danger', $e->getMessage());
                redirect('/dashboard/billing');
            }
        }
        if ($sub['status'] === 'trialing') {
            TrialBillingService::cancelDuringTrial($sub);
            // Cancelled before first payment: referrer bonus never earns.
            ReferralService::onReferredCancelledOrRefunded((int)$biz['id'], 'cancelled during trial');
            flash('success', 'Your trial is cancelled and you will not be charged. You can restart anytime from Billing.');
            redirect('/dashboard/billing');
        }
        DB::update('subscriptions', ['cancel_at_period_end' => 1], 'id=?', [(int)$sub['id']]);
        AuditService::log('subscription.cancel_scheduled', (int)$biz['id'], 'subscription', (int)$sub['id']);
        flash('success', 'Your subscription will cancel at the end of the current billing period. You keep full access until then.');
        redirect('/dashboard/billing');
    }

    public function invoicePdf(array $params): void
    {
        $biz = Middleware::requireOwner();
        $invoice = DB::one('SELECT * FROM invoices WHERE id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        if (!$invoice) { Middleware::notFound('Invoice not found.'); return; }
        PdfService::download('invoice-' . $invoice['id'] . '.pdf', 'StampGrowth Invoice #' . $invoice['id'], [
            '## ' . $biz['name'],
            'Invoice: ' . ($invoice['paypal_sale_id'] ?? $invoice['stripe_invoice_id'] ?? ('#' . $invoice['id'])),
            'Description: ' . ($invoice['description'] ?? 'Subscription'),
            'Amount: ' . money($invoice['amount'], $invoice['currency']),
            'Status: ' . ucfirst($invoice['status']),
            'Period: ' . ($invoice['period_start'] ?? '-') . ' to ' . ($invoice['period_end'] ?? '-'),
            'Paid at: ' . ($invoice['paid_at'] ?? '-'),
            '',
            'Thank you for using StampGrowth.',
        ]);
    }

    /** PayPal webhook endpoint (verified via PayPal's signature API). */
    public function paypalWebhook(): void
    {
        $payload = file_get_contents('php://input');
        $event = json_decode((string)$payload, true);
        if (!is_array($event)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid JSON']);
            return;
        }
        if (!Env::get('PAYPAL_WEBHOOK_ID') || !PayPalService::isConfigured()) {
            // Never process unverified events.
            http_response_code(500);
            echo json_encode(['error' => 'PayPal webhook not configured']);
            return;
        }
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (str_starts_with($key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr($key, 5)))] = $value;
            }
        }
        if (!PayPalService::verifyWebhook($headers, $event)) {
            http_response_code(400);
            echo json_encode(['error' => 'Invalid signature']);
            return;
        }
        try {
            $result = PayPalService::handleEvent($event);
        } catch (\Throwable $e) {
            error_log('PayPal webhook error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Handler error']);
            return;
        }
        header('Content-Type: application/json');
        echo json_encode(['received' => true, 'result' => $result]);
    }

    /** Stripe webhook endpoint (signature-verified; optional provider). */
    public function webhook(): void
    {
        $payload = file_get_contents('php://input');
        $secret = Env::get('STRIPE_WEBHOOK_SECRET');
        if ($secret) {
            $header = $_SERVER['HTTP_STRIPE_SIGNATURE'] ?? '';
            if (!StripeService::verifyWebhookSignature($payload, $header, $secret)) {
                http_response_code(400);
                echo json_encode(['error' => 'Invalid signature']);
                return;
            }
        } else {
            // Never process unsigned events — a forged event could
            // activate/cancel any subscription.
            http_response_code(500);
            echo json_encode(['error' => 'Webhook secret not configured']);
            return;
        }
        $event = json_decode($payload, true);
        if (!is_array($event)) { http_response_code(400); echo json_encode(['error' => 'Invalid JSON']); return; }
        try {
            StripeService::handleEvent($event);
        } catch (\Throwable $e) {
            error_log('Stripe webhook error: ' . $e->getMessage());
            http_response_code(500);
            echo json_encode(['error' => 'Handler error']);
            return;
        }
        header('Content-Type: application/json');
        echo json_encode(['received' => true]);
    }
}
