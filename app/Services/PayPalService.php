<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * PayPal Subscriptions — secondary provider since build 20261215b
 * (Stripe card checkout is primary when configured).
 *
 * Live mode only: there is no simulated/demo checkout any more. When the
 * PayPal REST credentials are missing the UI shows a professional
 * "PayPal checkout is being connected" state instead of a fake card form.
 *
 * Flow: ensure Product -> ensure Billing Plan (cached in paypal_plans)
 * -> create Subscription -> redirect buyer to PayPal approval URL ->
 * return URL verifies status via API -> webhooks keep local state in sync.
 *
 * Trial: the billing plan starts with a $0 TRIAL cycle of N days
 * (14 for new signups), then REGULAR cycles at the plan price. A coupon
 * (e.g. FOUNDING40, 40% off first payment) is implemented as a discounted
 * first REGULAR cycle (total_cycles=1) followed by full-price REGULAR
 * cycles (total_cycles=0) — PayPal has no per-subscription coupon, so the
 * discount lives in a plan variant cached per coupon code.
 *
 * Credentials come from .env only (PAYPAL_CLIENT_ID / PAYPAL_CLIENT_SECRET /
 * PAYPAL_WEBHOOK_ID). The merchant email is display/config only.
 * HTTP goes through a small transport callable so unit tests can mock it —
 * tests never make live PayPal calls.
 */
class PayPalService
{
    public const DEFAULT_MERCHANT_EMAIL = 'vyomitsolutions@gmail.com';
    public const WEBHOOK_EVENTS = [
        'BILLING.SUBSCRIPTION.CREATED',
        'BILLING.SUBSCRIPTION.ACTIVATED',
        'BILLING.SUBSCRIPTION.CANCELLED',
        'BILLING.SUBSCRIPTION.SUSPENDED',
        'BILLING.SUBSCRIPTION.EXPIRED',
        'BILLING.SUBSCRIPTION.PAYMENT.FAILED',
        'PAYMENT.SALE.COMPLETED',
    ];

    /** @var null|callable(string,string,?array,array):array{0:int,1:array} */
    private static $transport = null;
    private static ?string $accessToken = null;
    private static int $tokenExpiresAt = 0;

    // ------------------------------------------------------------------
    // Configuration / provider selection
    // ------------------------------------------------------------------

    /**
     * Default payment provider (build 20261215b): Stripe card checkout
     * when a Stripe key is configured; PayPal secondary. Explicit
     * PAYMENT_PROVIDER=paypal|stripe still wins when that provider is
     * configured; otherwise fall back to whichever is configured.
     */
    public static function defaultProvider(): string
    {
        $provider = strtolower(trim((string)Env::get('PAYMENT_PROVIDER', '')));
        if ($provider === 'stripe' && StripeService::isConfigured()) return 'stripe';
        if ($provider === 'paypal' && self::isConfigured()) return 'paypal';
        if (StripeService::isConfigured()) return 'stripe';
        return 'paypal';
    }

    public static function mode(): string
    {
        return strtolower(trim((string)Env::get('PAYPAL_MODE', 'live'))) === 'sandbox'
            ? 'sandbox' : 'live';
    }

    public static function baseUrl(): string
    {
        return self::mode() === 'sandbox'
            ? 'https://api-m.sandbox.paypal.com'
            : 'https://api-m.paypal.com';
    }

    public static function merchantEmail(): string
    {
        $email = trim((string)Env::get('PAYPAL_MERCHANT_EMAIL', ''));
        return $email !== '' ? $email : self::DEFAULT_MERCHANT_EMAIL;
    }

    public static function isConfigured(): bool
    {
        return (bool)Env::get('PAYPAL_CLIENT_ID') && (bool)Env::get('PAYPAL_CLIENT_SECRET');
    }

    /**
     * Public payment copy (build 20261216a): Stripe-only wording until
     * PayPal Live credentials are configured, so visitors are never
     * promised a PayPal option checkout cannot offer. Once PayPal is
     * configured the wording expands automatically — no copy edit needed.
     */
    public static function paymentWording(): string
    {
        return self::isConfigured()
            ? 'Secure card payment via Stripe or PayPal'
            : 'Secure card payment via Stripe';
    }

    /** Provider names for legal/feature copy, same conditional rule. */
    public static function providerWording(): string
    {
        return self::isConfigured() ? 'Stripe or PayPal' : 'Stripe';
    }

    /** Names of env vars still missing for live PayPal checkout. */
    public static function missingConfig(): array
    {
        $missing = [];
        if (!Env::get('PAYPAL_CLIENT_ID')) $missing[] = 'PAYPAL_CLIENT_ID';
        if (!Env::get('PAYPAL_CLIENT_SECRET')) $missing[] = 'PAYPAL_CLIENT_SECRET';
        if (!Env::get('PAYPAL_WEBHOOK_ID')) $missing[] = 'PAYPAL_WEBHOOK_ID';
        return $missing;
    }

    /** Buyer-facing manage-subscriptions page at PayPal. */
    public static function manageUrl(): string
    {
        return self::mode() === 'sandbox'
            ? 'https://www.sandbox.paypal.com/myaccount/autopay/'
            : 'https://www.paypal.com/myaccount/autopay/';
    }

    /** Status summary for the super-admin billing-config page (no secrets). */
    public static function status(): array
    {
        return [
            'provider' => self::defaultProvider(),
            'configured' => self::isConfigured(),
            'mode' => self::mode(),
            'merchant_email' => self::merchantEmail(),
            'client_id_set' => (bool)Env::get('PAYPAL_CLIENT_ID'),
            'client_secret_set' => (bool)Env::get('PAYPAL_CLIENT_SECRET'),
            'webhook_id_set' => (bool)Env::get('PAYPAL_WEBHOOK_ID'),
            'missing' => self::missingConfig(),
            'webhook_url' => app_url('webhooks/paypal'),
            'webhook_events' => self::WEBHOOK_EVENTS,
            'stripe_configured' => !StripeService::isDemo(),
        ];
    }

    // ------------------------------------------------------------------
    // HTTP transport (mockable for tests)
    // ------------------------------------------------------------------

    /** Inject a mock transport: fn(method,url,body,headers): [status, json]. */
    public static function setTransportForTests(?callable $transport): void
    {
        self::$transport = $transport;
        self::$accessToken = null;
        self::$tokenExpiresAt = 0;
    }

    private static function http(string $method, string $url, ?array $body, array $headers): array
    {
        if (self::$transport) {
            return call_user_func(self::$transport, $method, $url, $body, $headers);
        }
        $ch = curl_init($url);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => strtoupper($method),
            CURLOPT_HTTPHEADER => $headers,
        ];
        if ($body !== null) {
            $isForm = in_array('Content-Type: application/x-www-form-urlencoded', $headers, true);
            $opts[CURLOPT_POSTFIELDS] = $isForm ? http_build_query($body) : json_encode($body);
        }
        curl_setopt_array($ch, $opts);
        $raw = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($raw === false) throw new \RuntimeException('PayPal connection error: ' . $err);
        return [$code, json_decode((string)$raw, true) ?: []];
    }

    /** OAuth2 client-credentials access token (cached until near expiry). */
    public static function accessToken(): string
    {
        if (!self::isConfigured()) {
            throw new \RuntimeException('PayPal is not configured yet (missing PAYPAL_CLIENT_ID / PAYPAL_CLIENT_SECRET).');
        }
        if (self::$accessToken && self::$tokenExpiresAt > time() + 60) {
            return self::$accessToken;
        }
        $basic = base64_encode(Env::get('PAYPAL_CLIENT_ID') . ':' . Env::get('PAYPAL_CLIENT_SECRET'));
        [$code, $data] = self::http('POST', self::baseUrl() . '/v1/oauth2/token',
            ['grant_type' => 'client_credentials'],
            ['Authorization: Basic ' . $basic,
             'Content-Type: application/x-www-form-urlencoded',
             'Accept: application/json']);
        if ($code >= 400 || empty($data['access_token'])) {
            throw new \RuntimeException('PayPal authentication failed (HTTP ' . $code . '). Check PAYPAL_CLIENT_ID / PAYPAL_CLIENT_SECRET and PAYPAL_MODE.');
        }
        self::$accessToken = (string)$data['access_token'];
        self::$tokenExpiresAt = time() + (int)($data['expires_in'] ?? 3600);
        return self::$accessToken;
    }

    /** Authenticated PayPal REST call. Throws with PayPal's message on error. */
    public static function api(string $method, string $path, ?array $body = null): array
    {
        $headers = [
            'Authorization: Bearer ' . self::accessToken(),
            'Content-Type: application/json',
            'Accept: application/json',
            'PayPal-Request-Id: ' . bin2hex(random_bytes(16)),
        ];
        [$code, $data] = self::http($method, self::baseUrl() . $path, $body, $headers);
        if ($code >= 400) {
            $message = $data['message'] ?? ($data['details'][0]['description'] ?? ('HTTP ' . $code));
            throw new \RuntimeException('PayPal error: ' . $message);
        }
        return $data;
    }

    // ------------------------------------------------------------------
    // Pure payload construction (unit-tested)
    // ------------------------------------------------------------------

    /** Billing frequency per interval: quarterly = 3 MONTH, yearly = 1 YEAR. */
    public static function frequencyFor(string $interval): array
    {
        return match (CardDesignService::normalizeInterval($interval)) {
            'yearly' => ['interval_unit' => 'YEAR', 'interval_count' => 1],
            'quarterly' => ['interval_unit' => 'MONTH', 'interval_count' => 3],
            default => ['interval_unit' => 'MONTH', 'interval_count' => 1],
        };
    }

    private static function moneyValue(float $amount): array
    {
        return ['value' => number_format(max(0.0, $amount), 2, '.', ''), 'currency_code' => 'USD'];
    }

    /**
     * Billing-plan payload: [$0 TRIAL cycle] -> [discounted first REGULAR
     * cycle when a coupon applies] -> full-price REGULAR cycles forever.
     */
    public static function planPayload(array $plan, string $interval, ?array $coupon, string $productId, int $trialDays = TrialBillingService::TRIAL_DAYS): array
    {
        $interval = CardDesignService::normalizeInterval($interval);
        $regular = CardDesignService::intervalPrice($plan, $interval);
        $first = TrialBillingService::trialChargeAmount($plan, $interval, $coupon);
        $frequency = self::frequencyFor($interval);
        $cycles = [];
        $sequence = 1;
        if ($trialDays > 0) {
            $cycles[] = [
                'frequency' => ['interval_unit' => 'DAY', 'interval_count' => $trialDays],
                'tenure_type' => 'TRIAL',
                'sequence' => $sequence++,
                'total_cycles' => 1,
                'pricing_scheme' => ['fixed_price' => self::moneyValue(0.0)],
            ];
        }
        if ($coupon && $first < $regular) {
            // Discounted first paid cycle only (e.g. FOUNDING40), then full price.
            $cycles[] = [
                'frequency' => $frequency,
                'tenure_type' => 'REGULAR',
                'sequence' => $sequence++,
                'total_cycles' => 1,
                'pricing_scheme' => ['fixed_price' => self::moneyValue($first)],
            ];
        }
        $cycles[] = [
            'frequency' => $frequency,
            'tenure_type' => 'REGULAR',
            'sequence' => $sequence,
            'total_cycles' => 0, // until cancelled
            'pricing_scheme' => ['fixed_price' => self::moneyValue($regular)],
        ];
        $name = 'StampGrowth ' . $plan['name'] . ' (' . $interval . ')'
            . ($trialDays > 0 ? ', ' . $trialDays . '-day free trial' : '')
            . ($coupon ? ', coupon ' . strtoupper((string)$coupon['code']) : '');
        return [
            'product_id' => $productId,
            'name' => substr($name, 0, 127),
            'description' => substr('StampGrowth ' . $plan['name'] . ' plan, billed ' . $interval
                . ' via PayPal (' . self::merchantEmail() . ').', 0, 127),
            'status' => 'ACTIVE',
            'billing_cycles' => $cycles,
            'payment_preferences' => [
                'auto_bill_outstanding' => true,
                'setup_fee' => self::moneyValue(0.0),
                'setup_fee_failure_action' => 'CONTINUE',
                'payment_failure_threshold' => 3,
            ],
            'taxes' => ['percentage' => '0', 'inclusive' => false],
        ];
    }

    /** custom_id carries our ids through approval + webhooks (max 127 chars). */
    public static function customId(int $businessId, int $planId, string $interval, ?string $coupon, int $trialDays): string
    {
        return implode(':', ['ls', $businessId, $planId,
            CardDesignService::normalizeInterval($interval),
            $coupon ? strtoupper($coupon) : '-', $trialDays]);
    }

    public static function parseCustomId(?string $customId): ?array
    {
        if (!$customId || !str_starts_with($customId, 'ls:')) return null;
        $parts = explode(':', $customId);
        if (count($parts) < 6) return null;
        return [
            'business_id' => (int)$parts[1],
            'plan_id' => (int)$parts[2],
            'interval' => CardDesignService::normalizeInterval($parts[3]),
            'coupon' => $parts[4] === '-' ? null : strtoupper($parts[4]),
            'trial_days' => (int)$parts[5],
        ];
    }

    public static function subscriptionPayload(string $paypalPlanId, array $business, string $email, string $name, string $returnUrl, string $cancelUrl, string $customId): array
    {
        $nameParts = preg_split('/\s+/', trim($name), 2) ?: [];
        return [
            'plan_id' => $paypalPlanId,
            'custom_id' => $customId,
            'subscriber' => [
                'name' => [
                    'given_name' => $nameParts[0] ?? 'Customer',
                    'surname' => $nameParts[1] ?? '',
                ],
                'email_address' => $email,
            ],
            'application_context' => [
                'brand_name' => 'StampGrowth',
                'locale' => 'en-US',
                'shipping_preference' => 'NO_SHIPPING',
                'user_action' => 'SUBSCRIBE_NOW',
                'payment_method' => [
                    'payer_selected' => 'PAYPAL',
                    'payee_preferred' => 'IMMEDIATE_PAYMENT_REQUIRED',
                ],
                'return_url' => $returnUrl,
                'cancel_url' => $cancelUrl,
            ],
        ];
    }

    /** Extract the buyer-approval URL from a create-subscription response. */
    public static function approvalUrl(array $subscription): ?string
    {
        foreach ($subscription['links'] ?? [] as $link) {
            if (($link['rel'] ?? '') === 'approve' && !empty($link['href'])) return $link['href'];
        }
        return null;
    }

    // ------------------------------------------------------------------
    // Product / plan provisioning (cached in paypal_plans)
    // ------------------------------------------------------------------

    public static function ensureProductId(): string
    {
        $row = null;
        try {
            $row = DB::one('SELECT paypal_product_id FROM paypal_plans WHERE paypal_product_id IS NOT NULL LIMIT 1');
        } catch (\Throwable $e) { /* pre-migration */ }
        if (!empty($row['paypal_product_id'])) return $row['paypal_product_id'];
        $product = self::api('POST', '/v1/catalogs/products', [
            'name' => 'StampGrowth',
            'description' => 'Digital stamp-card loyalty platform for local businesses.',
            'type' => 'SERVICE',
            'category' => 'SOFTWARE',
            'home_url' => app_url(''),
        ]);
        if (empty($product['id'])) throw new \RuntimeException('PayPal did not return a product id.');
        return (string)$product['id'];
    }

    /**
     * PayPal billing-plan id for plan x interval x coupon x trial length,
     * creating + caching it on first use. A cached plan whose prices no
     * longer match the local plan is replaced (PayPal plans are immutable
     * in price once subscribers exist).
     */
    public static function ensurePlanId(array $plan, string $interval, ?array $coupon, int $trialDays = TrialBillingService::TRIAL_DAYS): string
    {
        $interval = CardDesignService::normalizeInterval($interval);
        $couponCode = $coupon ? strtoupper((string)$coupon['code']) : '';
        $regular = CardDesignService::intervalPrice($plan, $interval);
        $first = TrialBillingService::trialChargeAmount($plan, $interval, $coupon);
        $cached = null;
        try {
            $cached = DB::one(
                'SELECT * FROM paypal_plans WHERE plan_id=? AND billing_interval=? AND coupon_code=? AND trial_days=?',
                [(int)$plan['id'], $interval, $couponCode, $trialDays]
            );
        } catch (\Throwable $e) { /* pre-migration: create uncached */ }
        if ($cached
            && abs((float)$cached['regular_amount'] - $regular) < 0.005
            && abs((float)$cached['first_amount'] - $first) < 0.005) {
            return $cached['paypal_plan_id'];
        }
        $productId = self::ensureProductId();
        $created = self::api('POST', '/v1/billing/plans',
            self::planPayload($plan, $interval, $coupon, $productId, $trialDays));
        if (empty($created['id'])) throw new \RuntimeException('PayPal did not return a billing plan id.');
        try {
            DB::query(
                'INSERT INTO paypal_plans
                   (plan_id, billing_interval, coupon_code, trial_days, paypal_product_id, paypal_plan_id, regular_amount, first_amount)
                 VALUES (?,?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE paypal_product_id=VALUES(paypal_product_id),
                   paypal_plan_id=VALUES(paypal_plan_id), regular_amount=VALUES(regular_amount),
                   first_amount=VALUES(first_amount)',
                [(int)$plan['id'], $interval, $couponCode, $trialDays, $productId,
                 $created['id'], $regular, $first]
            );
        } catch (\Throwable $e) {
            error_log('PayPal plan cache write failed: ' . $e->getMessage());
        }
        return (string)$created['id'];
    }

    // ------------------------------------------------------------------
    // Subscriptions
    // ------------------------------------------------------------------

    /**
     * Create a PayPal subscription and return
     * ['id'=>, 'status'=>, 'approval_url'=>] for the buyer redirect.
     */
    public static function createSubscription(array $business, array $plan, string $interval, string $email, string $name, ?array $coupon, int $trialDays, string $returnUrl, string $cancelUrl): array
    {
        $interval = CardDesignService::normalizeInterval($interval);
        $paypalPlanId = self::ensurePlanId($plan, $interval, $coupon, $trialDays);
        $customId = self::customId((int)$business['id'], (int)$plan['id'], $interval,
            $coupon['code'] ?? null, $trialDays);
        $subscription = self::api('POST', '/v1/billing/subscriptions',
            self::subscriptionPayload($paypalPlanId, $business, $email, $name, $returnUrl, $cancelUrl, $customId));
        $approval = self::approvalUrl($subscription);
        if (empty($subscription['id']) || !$approval) {
            throw new \RuntimeException('PayPal did not return an approval URL. Please try again.');
        }
        return ['id' => $subscription['id'], 'status' => $subscription['status'] ?? 'APPROVAL_PENDING',
                'approval_url' => $approval];
    }

    public static function getSubscription(string $paypalSubscriptionId): array
    {
        return self::api('GET', '/v1/billing/subscriptions/' . urlencode($paypalSubscriptionId));
    }

    public static function cancelSubscription(string $paypalSubscriptionId, string $reason = 'Cancelled by customer'): void
    {
        self::api('POST', '/v1/billing/subscriptions/' . urlencode($paypalSubscriptionId) . '/cancel',
            ['reason' => substr($reason, 0, 128)]);
    }

    public static function suspendSubscription(string $paypalSubscriptionId, string $reason = 'Suspended by merchant'): void
    {
        self::api('POST', '/v1/billing/subscriptions/' . urlencode($paypalSubscriptionId) . '/suspend',
            ['reason' => substr($reason, 0, 128)]);
    }

    public static function reactivateSubscription(string $paypalSubscriptionId, string $reason = 'Reactivated by merchant'): void
    {
        self::api('POST', '/v1/billing/subscriptions/' . urlencode($paypalSubscriptionId) . '/activate',
            ['reason' => substr($reason, 0, 128)]);
    }

    /**
     * Local status for a PayPal subscription state. PayPal reports ACTIVE
     * during the $0 trial cycle too, so an ACTIVE subscription whose trial
     * has not ended yet is locally 'trialing' (no charge has happened).
     */
    public static function localStatus(string $paypalStatus, ?string $trialEndsAt, ?int $now = null): string
    {
        $now = $now ?? time();
        return match (strtoupper($paypalStatus)) {
            'ACTIVE' => ($trialEndsAt && strtotime($trialEndsAt) > $now) ? 'trialing' : 'active',
            'APPROVAL_PENDING', 'APPROVED' => 'trialing',
            'SUSPENDED' => 'past_due',
            'CANCELLED', 'EXPIRED' => 'canceled',
            default => 'trialing',
        };
    }

    /**
     * Persist a PayPal subscription locally after buyer approval (return
     * URL) or from a webhook. Creates NO invoice — the first charge is
     * PayPal's job when the trial cycle ends.
     */
    public static function syncSubscription(int $businessId, int $planId, string $interval, ?string $couponCode, int $trialDays, array $paypalSub): int
    {
        $interval = CardDesignService::normalizeInterval($interval);
        $plan = DB::one('SELECT * FROM plans WHERE id=?', [$planId]);
        $coupon = $couponCode ? DB::one('SELECT * FROM coupons WHERE code=?', [strtoupper($couponCode)]) : null;
        $existing = PlanService::subscription($businessId);
        $paypalId = $paypalSub['id'] ?? null;
        $paypalStatus = strtoupper((string)($paypalSub['status'] ?? 'ACTIVE'));

        // Trial end: keep an existing future trial end (plan change during
        // trial), else start_time + trial days, else now + trial days.
        $trialEnd = null;
        if ($trialDays > 0) {
            if ($existing && $existing['status'] === 'trialing' && !empty($existing['trial_ends_at'])
                && strtotime($existing['trial_ends_at']) > time()
                && ($existing['payment_provider'] ?? '') === 'paypal') {
                $trialEnd = $existing['trial_ends_at'];
            } else {
                $start = !empty($paypalSub['start_time']) ? strtotime($paypalSub['start_time']) : time();
                $trialEnd = date('Y-m-d H:i:s', $start + $trialDays * 86400);
            }
        }
        $nextBilling = $paypalSub['billing_info']['next_billing_time'] ?? null;
        $status = self::localStatus($paypalStatus, $trialEnd);
        if ($trialDays === 0 && $paypalStatus === 'ACTIVE') $status = 'active';

        $data = [
            'business_id' => $businessId,
            'plan_id' => $planId,
            'status' => $status,
            'billing_interval' => $interval,
            'payment_provider' => 'paypal',
            'paypal_subscription_id' => $paypalId,
            'paypal_status' => $paypalStatus,
            'trial_ends_at' => $trialEnd,
            'current_period_start' => date('Y-m-d H:i:s'),
            'current_period_end' => $nextBilling
                ? date('Y-m-d H:i:s', strtotime($nextBilling))
                : ($trialEnd ?: TrialBillingService::periodEnd($interval)),
            'cancel_at_period_end' => 0,
            'grace_ends_at' => null,
            'trial_charge_amount' => $plan ? TrialBillingService::trialChargeAmount($plan, $interval, $coupon) : null,
            'coupon_code' => $couponCode ? strtoupper($couponCode) : null,
        ];
        // Claim the founding seat only the first time this PayPal
        // subscription is synced (return URL + ACTIVATED webhook both fire).
        $alreadySynced = $existing && $paypalId
            && ($existing['paypal_subscription_id'] ?? null) === $paypalId;
        if ($existing) {
            DB::update('subscriptions', $data, 'id=?', [(int)$existing['id']]);
            $subId = (int)$existing['id'];
        } else {
            $subId = DB::insert('subscriptions', $data);
        }
        if ($couponCode && !$alreadySynced) StripeService::claimCouponSeat(strtoupper($couponCode));
        try {
            TrialBillingService::recordPaymentMethod($businessId, $subId, 'paypal',
                'PayPal', null, null, null, null, null, $paypalId);
        } catch (\Throwable $e) { /* pre-migration payment_methods */ }
        AdminReviewsService::recordPlanChange($businessId, $existing ? (int)$existing['plan_id'] : null, $planId, $interval, 'paypal');
        AuditService::log('subscription.paypal_synced', $businessId, 'subscription', $subId, [
            'paypal_subscription_id' => $paypalId, 'paypal_status' => $paypalStatus,
            'status' => $status, 'trial_ends_at' => $trialEnd,
        ]);
        if ($status === 'trialing') {
            ReferralService::markReferredBonusApplied($businessId, $trialEnd);
        }
        CrmService::syncBusinessStatus($businessId, $status === 'active' ? 'paid' : 'trial');
        return $subId;
    }

    // ------------------------------------------------------------------
    // Webhooks
    // ------------------------------------------------------------------

    /**
     * Verify a webhook via PayPal's verify-webhook-signature API.
     * Returns true only on verification_status=SUCCESS. Callers must reject
     * when PAYPAL_WEBHOOK_ID is unset — never process unverified events.
     */
    public static function verifyWebhook(array $headers, array $event): bool
    {
        $webhookId = Env::get('PAYPAL_WEBHOOK_ID');
        if (!$webhookId || !self::isConfigured()) return false;
        $get = fn(string $name) => $headers[strtolower($name)] ?? '';
        try {
            $result = self::api('POST', '/v1/notifications/verify-webhook-signature', [
                'auth_algo' => $get('paypal-auth-algo'),
                'cert_url' => $get('paypal-cert-url'),
                'transmission_id' => $get('paypal-transmission-id'),
                'transmission_sig' => $get('paypal-transmission-sig'),
                'transmission_time' => $get('paypal-transmission-time'),
                'webhook_id' => $webhookId,
                'webhook_event' => $event,
            ]);
        } catch (\Throwable $e) {
            error_log('PayPal webhook verification failed: ' . $e->getMessage());
            return false;
        }
        return ($result['verification_status'] ?? '') === 'SUCCESS';
    }

    /**
     * Pure event mapping (unit-tested): what a webhook event means locally.
     * Returns ['action'=>, 'paypal_subscription_id'=>, 'status'=>?,
     *          'amount'=>?, 'currency'=>?, 'sale_id'=>?, 'custom'=>?]
     */
    public static function mapEvent(array $event): array
    {
        $type = strtoupper((string)($event['event_type'] ?? ''));
        $resource = $event['resource'] ?? [];
        $base = [
            'event_type' => $type,
            'action' => 'ignore',
            'paypal_subscription_id' => $resource['id'] ?? null,
            'paypal_status' => isset($resource['status']) ? strtoupper((string)$resource['status']) : null,
            'custom' => self::parseCustomId($resource['custom_id'] ?? ($resource['custom'] ?? null)),
            'amount' => null,
            'currency' => null,
            'sale_id' => null,
            'next_billing_time' => $resource['billing_info']['next_billing_time'] ?? null,
        ];
        switch ($type) {
            case 'BILLING.SUBSCRIPTION.CREATED':
            case 'BILLING.SUBSCRIPTION.ACTIVATED':
                $base['action'] = 'sync';
                break;
            case 'BILLING.SUBSCRIPTION.CANCELLED':
            case 'BILLING.SUBSCRIPTION.EXPIRED':
                $base['action'] = 'cancel';
                break;
            case 'BILLING.SUBSCRIPTION.SUSPENDED':
                $base['action'] = 'suspend';
                break;
            case 'BILLING.SUBSCRIPTION.PAYMENT.FAILED':
                $base['action'] = 'payment_failed';
                break;
            case 'PAYMENT.SALE.REFUNDED':
            case 'PAYMENT.SALE.REVERSED':
                $base['action'] = 'payment_refunded';
                $base['paypal_subscription_id'] = $resource['billing_agreement_id'] ?? null;
                $base['sale_id'] = $resource['sale_id'] ?? ($resource['id'] ?? null);
                break;
            case 'PAYMENT.SALE.COMPLETED':
                $base['action'] = 'payment_completed';
                // For sale events the subscription id is billing_agreement_id.
                $base['paypal_subscription_id'] = $resource['billing_agreement_id'] ?? null;
                $base['sale_id'] = $resource['id'] ?? null;
                $base['amount'] = isset($resource['amount']['total'])
                    ? (float)$resource['amount']['total'] : null;
                $base['currency'] = strtoupper((string)($resource['amount']['currency'] ?? 'USD'));
                break;
        }
        return $base;
    }

    private static function subscriptionByPayPalId(?string $paypalId): ?array
    {
        if (!$paypalId) return null;
        try {
            return DB::one('SELECT * FROM subscriptions WHERE paypal_subscription_id=?', [$paypalId]);
        } catch (\Throwable $e) {
            return null; // pre-migration
        }
    }

    /**
     * Handle a verified webhook event. Idempotent: each PayPal event id is
     * recorded in paypal_webhook_events first; replays are no-ops.
     * Returns 'processed' | 'duplicate' | 'ignored'.
     */
    public static function handleEvent(array $event): string
    {
        $eventId = (string)($event['id'] ?? '');
        $mapped = self::mapEvent($event);
        if ($eventId !== '') {
            try {
                DB::insert('paypal_webhook_events', [
                    'event_id' => $eventId,
                    'event_type' => $mapped['event_type'],
                    'paypal_subscription_id' => $mapped['paypal_subscription_id'],
                    'payload_json' => json_encode($event),
                ]);
            } catch (\PDOException $e) {
                if (str_contains($e->getMessage(), 'Duplicate') || (string)$e->getCode() === '23000') {
                    return 'duplicate';
                }
                throw $e;
            } catch (\Throwable $e) {
                // Pre-migration table missing: process without the ledger
                // rather than dropping a payment event.
                error_log('PayPal webhook ledger unavailable: ' . $e->getMessage());
            }
        }
        try {
            return self::applyEvent($event, $mapped);
        } catch (\Throwable $e) {
            // Roll back the ledger row so PayPal's retry can reprocess.
            if ($eventId !== '') {
                try { DB::query('DELETE FROM paypal_webhook_events WHERE event_id=?', [$eventId]); }
                catch (\Throwable $ignored) { }
            }
            throw $e;
        }
    }

    private static function applyEvent(array $event, array $mapped): string
    {
        $resource = $event['resource'] ?? [];
        $sub = self::subscriptionByPayPalId($mapped['paypal_subscription_id']);
        switch ($mapped['action']) {
            case 'sync':
                $custom = $mapped['custom'];
                if (!$custom && $sub) {
                    $custom = ['business_id' => (int)$sub['business_id'], 'plan_id' => (int)$sub['plan_id'],
                        'interval' => $sub['billing_interval'], 'coupon' => $sub['coupon_code'] ?? null,
                        'trial_days' => TrialBillingService::TRIAL_DAYS];
                }
                if (!$custom) return 'ignored';
                self::syncSubscription($custom['business_id'], $custom['plan_id'], $custom['interval'],
                    $custom['coupon'], $custom['trial_days'], $resource);
                return 'processed';

            case 'cancel':
                if (!$sub) return 'ignored';
                DB::update('subscriptions', [
                    'status' => 'canceled', 'cancel_at_period_end' => 0,
                    'paypal_status' => $mapped['paypal_status'] ?: 'CANCELLED',
                ], 'id=?', [(int)$sub['id']]);
                AuditService::log('subscription.paypal_canceled', (int)$sub['business_id'],
                    'subscription', (int)$sub['id']);
                CrmService::syncBusinessStatus((int)$sub['business_id'], 'churned');
                // Cancel within 30d of first payment revokes unapplied
                // referrer bonus months; pre-payment cancel revokes pending.
                ReferralService::onReferredCancelledOrRefunded((int)$sub['business_id'], 'cancelled');
                return 'processed';

            case 'payment_refunded':
                if (!$sub) return 'ignored';
                AuditService::log('subscription.paypal_payment_refunded', (int)$sub['business_id'],
                    'subscription', (int)$sub['id'], ['sale_id' => $mapped['sale_id']]);
                ReferralService::onReferredCancelledOrRefunded((int)$sub['business_id'], 'refunded');
                return 'processed';

            case 'suspend':
            case 'payment_failed':
                if (!$sub) return 'ignored';
                DB::update('subscriptions', [
                    'status' => 'past_due',
                    'grace_ends_at' => date('Y-m-d H:i:s', time() + 7 * 86400),
                    'paypal_status' => $mapped['paypal_status'] ?: 'SUSPENDED',
                ], 'id=?', [(int)$sub['id']]);
                StripeService::emailOwner((int)$sub['business_id'], 'payment_failed', []);
                AuditService::log('subscription.paypal_payment_failed', (int)$sub['business_id'],
                    'subscription', (int)$sub['id'], ['event' => $mapped['event_type']]);
                return 'processed';

            case 'payment_completed':
                if (!$sub) return 'ignored';
                $saleId = $mapped['sale_id'];
                $existingInvoice = $saleId
                    ? DB::one('SELECT id FROM invoices WHERE paypal_sale_id=?', [$saleId]) : null;
                $paidAt = !empty($resource['create_time'])
                    ? date('Y-m-d H:i:s', strtotime($resource['create_time'])) : date('Y-m-d H:i:s');
                $interval = CardDesignService::normalizeInterval($sub['billing_interval']);
                $periodEnd = TrialBillingService::periodEnd($interval, strtotime($paidAt));
                $invoiceId = $existingInvoice ? (int)$existingInvoice['id'] : null;
                if (!$existingInvoice) {
                    $invoiceId = DB::insert('invoices', [
                        'business_id' => (int)$sub['business_id'],
                        'subscription_id' => (int)$sub['id'],
                        'paypal_sale_id' => $saleId,
                        'amount' => $mapped['amount'] ?? 0,
                        'currency' => $mapped['currency'] ?: 'USD',
                        'status' => 'paid',
                        'description' => 'StampGrowth subscription (' . $interval . ') — paid via PayPal',
                        'period_start' => $paidAt,
                        'period_end' => $periodEnd,
                        'paid_at' => $paidAt,
                    ]);
                }
                DB::update('subscriptions', [
                    'status' => 'active',
                    'paypal_status' => 'ACTIVE',
                    'grace_ends_at' => null,
                    'current_period_start' => $paidAt,
                    'current_period_end' => $periodEnd,
                ], 'id=?', [(int)$sub['id']]);
                AuditService::log('subscription.paypal_payment_completed', (int)$sub['business_id'],
                    'subscription', (int)$sub['id'],
                    ['sale_id' => $saleId, 'amount' => $mapped['amount']]);
                UpgradePromptService::markConverted((int)$sub['business_id'], (int)$sub['plan_id']);
                // First package payment earns the referrer 6 months free
                // (idempotent; renewals are no-ops in the ledger).
                ReferralService::onBusinessPaid((int)$sub['business_id'], [
                    'amount' => $mapped['amount'], 'paid_at' => $paidAt,
                    'invoice_id' => $invoiceId, 'payment_id' => $saleId,
                    'provider' => 'paypal',
                ]);
                CrmService::syncBusinessStatus((int)$sub['business_id'], 'paid');
                return 'processed';
        }
        return 'ignored';
    }
}
