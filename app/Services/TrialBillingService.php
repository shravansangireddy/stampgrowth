<?php
namespace App\Services;

use App\Core\DB;

/**
 * "Card upfront, charge after trial" (build 20261213e).
 *
 * Payment details are collected when the 14-day trial starts, but the first
 * charge happens ONLY when the trial ends:
 *  - Stripe configured: hosted Checkout (subscription mode,
 *    trial_period_days=14) collects the card; Stripe itself charges on
 *    trial end and webhooks sync status/invoices/card brand+last4.
 *  - PayPal (default provider, build 20261213f): PayPal Subscriptions with
 *    a $0 trial cycle; PayPal charges when the trial cycle ends and
 *    webhooks sync status/invoices. There is no demo checkout any more.
 *  - Legacy demo rows (provider='demo', created before 20261213f) are
 *    grandfathered: cron still "charges" their stored brand/last4 on
 *    trial end so existing trials finish as promised. No new demo
 *    subscriptions can be created.
 *
 * Cancelling before trial end = immediate cancel, no charge, ever.
 */
class TrialBillingService
{
    public const TRIAL_DAYS = 14;

    /** Stripe's classic decline test card (demo simulation). */
    public const DECLINE_TEST_CARD = '4000000000000002';

    // ------------------------------------------------------------------
    // Pure card validation (unit-tested; never persists PAN/CVC)
    // ------------------------------------------------------------------

    public static function luhnValid(string $digits): bool
    {
        if ($digits === '' || !ctype_digit($digits)) return false;
        $sum = 0;
        $alt = false;
        for ($i = strlen($digits) - 1; $i >= 0; $i--) {
            $n = (int)$digits[$i];
            if ($alt) {
                $n *= 2;
                if ($n > 9) $n -= 9;
            }
            $sum += $n;
            $alt = !$alt;
        }
        return $sum % 10 === 0;
    }

    public static function brandFor(string $digits): string
    {
        if (preg_match('/^4/', $digits)) return 'Visa';
        if (preg_match('/^(5[1-5]|2[2-7])/', $digits)) return 'Mastercard';
        if (preg_match('/^3[47]/', $digits)) return 'American Express';
        if (preg_match('/^6(011|5|4[4-9])/', $digits)) return 'Discover';
        if (preg_match('/^3(0[0-5]|[68])/', $digits)) return 'Diners Club';
        if (preg_match('/^35/', $digits)) return 'JCB';
        return 'Card';
    }

    /**
     * Validate demo card input. Returns:
     * ['ok'=>bool, 'error'=>?string, 'brand'=>, 'last4'=>,
     *  'exp_month'=>int, 'exp_year'=>int, 'declined'=>bool]
     * The full number/CVC are used only inside this call.
     */
    public static function validateCard(string $number, string $expMonth, string $expYear, string $cvc, ?int $now = null): array
    {
        $now = $now ?? time();
        $digits = preg_replace('/\D/', '', $number);
        $fail = fn(string $msg) => ['ok' => false, 'error' => $msg, 'brand' => null, 'last4' => null,
            'exp_month' => null, 'exp_year' => null, 'declined' => false];

        $brand = self::brandFor($digits);
        $expectedLen = $brand === 'American Express' ? [15] : [13, 16, 19];
        if (!in_array(strlen($digits), $expectedLen, true) || !self::luhnValid($digits)) {
            return $fail('That card number does not look valid. Check it and try again.');
        }
        $month = (int)preg_replace('/\D/', '', $expMonth);
        $yearRaw = preg_replace('/\D/', '', $expYear);
        $year = strlen($yearRaw) === 2 ? 2000 + (int)$yearRaw : (int)$yearRaw;
        if ($month < 1 || $month > 12 || $year < 2000 || $year > 2100) {
            return $fail('Enter a valid expiry month and year.');
        }
        // Card is valid through the end of its expiry month.
        $expiryEnd = mktime(23, 59, 59, $month, 1, $year);
        $expiryEnd = strtotime('last day of this month', $expiryEnd);
        if ($expiryEnd < $now) return $fail('That card has expired. Use a different card.');
        $cvcDigits = preg_replace('/\D/', '', $cvc);
        $cvcLen = $brand === 'American Express' ? 4 : 3;
        if (strlen($cvcDigits) !== $cvcLen) {
            return $fail('Enter the ' . $cvcLen . '-digit security code (CVC).');
        }
        if ($digits === self::DECLINE_TEST_CARD) {
            return ['ok' => false, 'error' => 'Your card was declined. Try a different card.',
                'brand' => $brand, 'last4' => substr($digits, -4),
                'exp_month' => $month, 'exp_year' => $year, 'declined' => true];
        }
        return ['ok' => true, 'error' => null, 'brand' => $brand,
            'last4' => substr($digits, -4), 'exp_month' => $month, 'exp_year' => $year,
            'declined' => false];
    }

    /**
     * The ONLY card fields ever written to the database. Asserted in tests:
     * no PAN, no CVC, ever.
     */
    public static function storageFields(array $validated): array
    {
        return [
            'card_brand' => $validated['brand'],
            'card_last4' => $validated['last4'],
            'card_exp_month' => $validated['exp_month'],
            'card_exp_year' => $validated['exp_year'],
        ];
    }

    // ------------------------------------------------------------------
    // Pure trial-charge logic (unit-tested)
    // ------------------------------------------------------------------

    /** First-charge amount: interval price minus coupon (FOUNDING40 = 40% once). */
    public static function trialChargeAmount(array $plan, string $interval, ?array $coupon = null): float
    {
        $amount = CardDesignService::intervalPrice($plan, CardDesignService::normalizeInterval($interval));
        if ($coupon) {
            if (!empty($coupon['discount_percent'])) {
                $amount *= 1 - min(100, max(0, (int)$coupon['discount_percent'])) / 100;
            }
            if (!empty($coupon['amount_off'])) {
                $amount -= (float)$coupon['amount_off'];
            }
        }
        return round(max(0.0, $amount), 2);
    }

    public static function hasPaymentMethod(?array $sub): bool
    {
        if (!$sub) return false;
        return !empty($sub['card_last4'])
            || !empty($sub['stripe_payment_method_id'])
            || !empty($sub['paypal_subscription_id'])
            || !empty($sub['payment_method_id']);
    }

    /** A real provider id, never a legacy demo placeholder. */
    private static function realId($id, string $demoPrefix): bool
    {
        $id = trim((string)($id ?? ''));
        return $id !== '' && !str_starts_with($id, $demoPrefix);
    }

    public static function hasStripeBilling(?array $sub): bool
    {
        return $sub && (self::realId($sub['stripe_customer_id'] ?? null, 'cus_demo_')
            || self::realId($sub['stripe_subscription_id'] ?? null, 'sub_demo_'));
    }

    public static function hasStripeSubscription(?array $sub): bool
    {
        return $sub && self::realId($sub['stripe_subscription_id'] ?? null, 'sub_demo_');
    }

    /**
     * Provider actually connected to this subscription, judged by real
     * provider ids rather than payment_provider alone (20261217f).
     *
     * payment_provider defaults to 'paypal' in the schema, so a trial with
     * no payment method at all still said 'paypal' — that's how the billing
     * page showed "Manage billing at PayPal" next to "No payment method
     * connected", while PayPal Live credentials don't even exist. A
     * subscription with no provider ids has no provider yet, whatever the
     * column says.
     */
    public static function connectedProvider(?array $sub): ?string
    {
        if (!$sub) return null;
        $provider = (string)($sub['payment_provider'] ?? '');
        if ($provider === 'paypal' && !empty($sub['paypal_subscription_id'])) return 'paypal';
        if ($provider === 'stripe' && self::hasStripeBilling($sub)) return 'stripe';
        // Legacy rows can carry the wrong label: trust a real id over it,
        // but never promote a demo row into live billing.
        if ($provider !== 'demo') {
            if (!empty($sub['paypal_subscription_id'])) return 'paypal';
            if (self::hasStripeBilling($sub)) return 'stripe';
        }
        return null;
    }

    /**
     * Who may show a "manage billing" button. Requires BOTH a connected
     * subscription at that provider AND live credentials for it, so an
     * unconfigured provider never gets a button or a link.
     */
    public static function manageBillingProvider(?array $sub, bool $stripeConfigured, bool $paypalConfigured): ?string
    {
        $connected = self::connectedProvider($sub);
        if ($connected === 'stripe' && $stripeConfigured) return 'stripe';
        if ($connected === 'paypal' && $paypalConfigured) return 'paypal';
        return null;
    }

    /**
     * Decide what should happen to a subscription right now.
     * 'wait'            trial still running — never charge early
     * 'charge'          trial ended, card on file — first charge due
     * 'no_payment'      trial ended, no card — read-only, no charge possible
     * 'no_charge'       canceled (incl. cancel during trial) — never charge
     * 'already_active'  paid/active/past_due — nothing for trial cron to do
     */
    public static function chargeDecision(?array $sub, ?int $now = null): string
    {
        if (!$sub) return 'no_charge';
        $now = $now ?? time();
        $status = $sub['status'] ?? '';
        if ($status === 'canceled' || $status === 'read_only') return 'no_charge';
        if ($status !== 'trialing') return 'already_active';
        $trialEnd = !empty($sub['trial_ends_at']) ? strtotime($sub['trial_ends_at']) : null;
        if ($trialEnd === null || $trialEnd > $now) return 'wait';
        return self::hasPaymentMethod($sub) ? 'charge' : 'no_payment';
    }

    public static function trialEndsAt(?int $now = null, int $trialDays = self::TRIAL_DAYS): string
    {
        return date('Y-m-d H:i:s', ($now ?? time()) + $trialDays * 86400);
    }

    public static function periodEnd(string $interval, ?int $from = null): string
    {
        $from = $from ?? time();
        return date('Y-m-d H:i:s', match (CardDesignService::normalizeInterval($interval)) {
            'yearly' => strtotime('+1 year', $from),
            'quarterly' => strtotime('+3 months', $from),
            default => strtotime('+1 month', $from),
        });
    }

    // ------------------------------------------------------------------
    // Persistence
    // ------------------------------------------------------------------

    /**
     * Store a payment method (brand/last4/expiry only) as the business's
     * default and mirror it onto the subscription row for quick display.
     */
    public static function recordPaymentMethod(
        int $businessId,
        ?int $subscriptionId,
        string $provider,
        ?string $brand,
        ?string $last4,
        ?int $expMonth,
        ?int $expYear,
        ?string $stripePaymentMethodId = null,
        ?string $stripeCustomerId = null,
        ?string $paypalSubscriptionId = null
    ): int {
        DB::query('UPDATE payment_methods SET is_default=0 WHERE business_id=?', [$businessId]);
        $row = [
            'business_id' => $businessId,
            'subscription_id' => $subscriptionId,
            'provider' => $provider,
            'stripe_payment_method_id' => $stripePaymentMethodId,
            'stripe_customer_id' => $stripeCustomerId,
            'brand' => $brand,
            'last4' => $last4,
            'exp_month' => $expMonth,
            'exp_year' => $expYear,
            'is_default' => 1,
        ];
        if ($paypalSubscriptionId !== null) $row['paypal_subscription_id'] = $paypalSubscriptionId;
        try {
            $id = DB::insert('payment_methods', $row);
        } catch (\Throwable $e) {
            // Pre-migration-005 database without the PayPal column.
            unset($row['paypal_subscription_id']);
            $id = DB::insert('payment_methods', $row);
        }
        if ($subscriptionId) {
            DB::update('subscriptions', [
                'payment_method_id' => $id,
                'card_brand' => $brand,
                'card_last4' => $last4,
                'card_exp_month' => $expMonth,
                'card_exp_year' => $expYear,
                'stripe_payment_method_id' => $stripePaymentMethodId,
            ], 'id=?', [$subscriptionId]);
        }
        return $id;
    }

    public static function defaultPaymentMethod(int $businessId): ?array
    {
        try {
            return DB::one(
                'SELECT * FROM payment_methods WHERE business_id=? AND is_default=1 ORDER BY id DESC LIMIT 1',
                [$businessId]
            );
        } catch (\Throwable $e) {
            return null; // pre-migration
        }
    }

    /**
     * Start (or restart) a 14-day trial with a demo card on file.
     * No invoice, no charge — the first charge is cron's job at trial end.
     * $couponRow must already be seat-claimed by the caller.
     */
    public static function startDemoTrial(
        int $businessId,
        array $plan,
        string $interval,
        array $validatedCard,
        ?array $couponRow = null
    ): int {
        $interval = CardDesignService::normalizeInterval($interval);
        // Referred legacy demo signup: 44-day trial (1 month free).
        $trialEnd = self::trialEndsAt(null, ReferralService::trialDaysForBusiness($businessId));
        $amount = self::trialChargeAmount($plan, $interval, $couponRow);
        $existing = PlanService::subscription($businessId);
        $data = [
            'business_id' => $businessId,
            'plan_id' => (int)$plan['id'],
            'status' => 'trialing',
            'billing_interval' => $interval,
            'trial_ends_at' => $trialEnd,
            'current_period_start' => date('Y-m-d H:i:s'),
            'current_period_end' => $trialEnd,
            'cancel_at_period_end' => 0,
            'grace_ends_at' => null,
            'stripe_customer_id' => 'cus_demo_' . $businessId,
            'stripe_subscription_id' => 'sub_demo_' . $businessId,
            'trial_charge_amount' => $amount,
            'coupon_code' => $couponRow['code'] ?? null,
        ] + self::storageFields($validatedCard);
        if ($existing) {
            DB::update('subscriptions', $data, 'id=?', [(int)$existing['id']]);
            $subId = (int)$existing['id'];
        } else {
            $subId = DB::insert('subscriptions', $data);
        }
        self::recordPaymentMethod($businessId, $subId, 'demo',
            $validatedCard['brand'], $validatedCard['last4'],
            $validatedCard['exp_month'], $validatedCard['exp_year']);
        AdminReviewsService::recordPlanChange($businessId, $existing ? (int)$existing['plan_id'] : null, (int)$plan['id'], $interval, 'trial');
        AuditService::log('subscription.trial_started_with_card', $businessId, 'subscription', $subId, [
            'plan_id' => (int)$plan['id'], 'interval' => $interval,
            'trial_ends_at' => $trialEnd, 'charge_amount' => $amount,
            'card' => $validatedCard['brand'] . ' •••• ' . $validatedCard['last4'],
        ]);
        CrmService::syncBusinessStatus($businessId, 'trial');
        return $subId;
    }

    /**
     * Attach/update the demo card on an existing trial (no charge, trial
     * dates unchanged). Used by "Add payment method" for legacy trials.
     */
    public static function attachDemoCard(array $sub, array $validatedCard): void
    {
        $plan = DB::one('SELECT * FROM plans WHERE id=?', [(int)$sub['plan_id']]);
        $coupon = !empty($sub['coupon_code'])
            ? DB::one('SELECT * FROM coupons WHERE code=?', [$sub['coupon_code']]) : null;
        DB::update('subscriptions', self::storageFields($validatedCard) + [
            'trial_charge_amount' => $plan
                ? self::trialChargeAmount($plan, $sub['billing_interval'], $coupon) : null,
            'stripe_customer_id' => $sub['stripe_customer_id'] ?: 'cus_demo_' . $sub['business_id'],
            'stripe_subscription_id' => $sub['stripe_subscription_id'] ?: 'sub_demo_' . $sub['business_id'],
        ], 'id=?', [(int)$sub['id']]);
        self::recordPaymentMethod((int)$sub['business_id'], (int)$sub['id'], 'demo',
            $validatedCard['brand'], $validatedCard['last4'],
            $validatedCard['exp_month'], $validatedCard['exp_year']);
        AuditService::log('subscription.card_added', (int)$sub['business_id'], 'subscription', (int)$sub['id'], [
            'card' => $validatedCard['brand'] . ' •••• ' . $validatedCard['last4'],
        ]);
    }

    /**
     * Cancel during trial: immediate, and the card is never charged.
     * Returns true when this was a trial cancel.
     */
    public static function cancelDuringTrial(array $sub): bool
    {
        if (($sub['status'] ?? '') !== 'trialing') return false;
        DB::update('subscriptions', [
            'status' => 'canceled',
            'cancel_at_period_end' => 0,
            'current_period_end' => date('Y-m-d H:i:s'),
        ], 'id=?', [(int)$sub['id']]);
        AuditService::log('subscription.trial_canceled_no_charge', (int)$sub['business_id'],
            'subscription', (int)$sub['id']);
        CrmService::syncBusinessStatus((int)$sub['business_id'], 'churned');
        return true;
    }

    // ------------------------------------------------------------------
    // Cron: first charge at trial end (demo mode), idempotent
    // ------------------------------------------------------------------

    /**
     * Charge every LEGACY demo trial (provider='demo', pre-20261213f) that
     * has ended with a card on file. PayPal/Stripe subscriptions are
     * charged by the provider itself and synced via webhooks, so they are
     * deliberately skipped here. Trials that ended
     * with no card are left for subscription_sync (read-only).
     */
    public static function processTrialEnds(?int $now = null): array
    {
        $now = $now ?? time();
        $charged = $skipped = 0;
        try {
            $subs = DB::all(
                "SELECT s.*, p.name AS plan_name, p.price_monthly, p.price_quarterly, p.price_yearly
                 FROM subscriptions s JOIN plans p ON p.id=s.plan_id
                 WHERE s.status='trialing' AND s.trial_ends_at IS NOT NULL AND s.trial_ends_at<=?",
                [date('Y-m-d H:i:s', $now)]
            );
        } catch (\Throwable $e) {
            return ['charged' => 0, 'skipped' => 0, 'error' => 'subscriptions query failed'];
        }
        foreach ($subs as $sub) {
            if (self::chargeDecision($sub, $now) !== 'charge') { $skipped++; continue; }
            // Grandfathered legacy demo rows only. PayPal/Stripe trials are
            // charged by the provider and synced via webhooks — never here.
            $isDemoSub = ($sub['payment_provider'] ?? null) === 'demo'
                || (($sub['payment_provider'] ?? null) === null
                    && str_starts_with((string)($sub['stripe_subscription_id'] ?? ''), 'sub_demo_'));
            if (!$isDemoSub) { $skipped++; continue; }
            if (self::chargeDemoTrial($sub, $now)) $charged++; else $skipped++;
        }
        return ['charged' => $charged, 'skipped' => $skipped];
    }

    /**
     * Atomically claim one ended demo trial and create its first paid
     * invoice. The conditional UPDATE (status still 'trialing') makes
     * concurrent/repeat cron runs safe: only one run wins, one invoice.
     */
    public static function chargeDemoTrial(array $sub, ?int $now = null): bool
    {
        $now = $now ?? time();
        if (self::chargeDecision($sub, $now) !== 'charge') return false;
        $interval = CardDesignService::normalizeInterval($sub['billing_interval']);
        $trialEnd = strtotime($sub['trial_ends_at']);
        $periodStart = date('Y-m-d H:i:s', $trialEnd);
        $periodEnd = self::periodEnd($interval, $trialEnd);
        $plan = ['price_monthly' => $sub['price_monthly'] ?? 0,
                 'price_quarterly' => $sub['price_quarterly'] ?? null,
                 'price_yearly' => $sub['price_yearly'] ?? 0];
        $amount = isset($sub['trial_charge_amount']) && $sub['trial_charge_amount'] !== null
            ? (float)$sub['trial_charge_amount']
            : self::trialChargeAmount($plan, $interval);
        // Earned referral credits reduce the first demo charge, like checkout.
        $creditApplied = ReferralService::consumeDemoCredits((int)$sub['business_id'], $amount);
        $net = round(max(0.0, $amount - $creditApplied), 2);

        $claimed = DB::query(
            "UPDATE subscriptions SET status='active', current_period_start=?, current_period_end=?,
                    grace_ends_at=NULL, cancel_at_period_end=0
             WHERE id=? AND status='trialing'",
            [$periodStart, $periodEnd, (int)$sub['id']]
        )->rowCount();
        if ($claimed === 0) return false; // another run / cancel won the race

        $invoiceId = DB::insert('invoices', [
            'business_id' => (int)$sub['business_id'],
            'subscription_id' => (int)$sub['id'],
            'stripe_invoice_id' => 'in_demo_trial_' . bin2hex(random_bytes(6)),
            'amount' => $net,
            'currency' => 'USD',
            'status' => 'paid',
            'description' => 'StampGrowth ' . ($sub['plan_name'] ?? 'plan') . ' (' . $interval . ')'
                . ' — first charge after 14-day trial'
                . (!empty($sub['coupon_code']) ? ', coupon ' . $sub['coupon_code'] : '')
                . ($creditApplied > 0 ? ' — referral credit applied: ' . money($creditApplied) : ''),
            'period_start' => $periodStart,
            'period_end' => $periodEnd,
            'paid_at' => date('Y-m-d H:i:s', $now),
        ]);
        AuditService::log('subscription.trial_charged', (int)$sub['business_id'], 'subscription',
            (int)$sub['id'], ['amount' => $net, 'interval' => $interval]);
        UpgradePromptService::markConverted((int)$sub['business_id'], (int)$sub['plan_id']);
        ReferralService::onBusinessPaid((int)$sub['business_id'], [
            'amount' => $amount, 'paid_at' => date('Y-m-d H:i:s', $now),
            'invoice_id' => $invoiceId, 'provider' => 'demo',
        ]);
        CrmService::syncBusinessStatus((int)$sub['business_id'], 'paid');
        StripeService::emailOwner((int)$sub['business_id'], 'trial_charged', [
            'subject' => 'Your StampGrowth trial ended — first payment complete',
            'body' => '<p>Hi {{name}},</p><p>Your 14-day trial for <strong>{{business}}</strong> has ended and your card'
                . ' (' . e($sub['card_brand'] ?? 'Card') . ' •••• ' . e($sub['card_last4'] ?? '') . ') was charged '
                . '<strong>' . e(money($net)) . '</strong> for the ' . e($interval) . ' plan. '
                . 'Manage billing anytime: <a href="{{billing_url}}">Billing</a>.</p>',
            'amount' => money($net),
        ]);
        return true;
    }
}
