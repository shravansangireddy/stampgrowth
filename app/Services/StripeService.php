<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * Stripe billing (PRIMARY provider since build 20261215b; PayPal is
 * secondary when configured). Uses the Stripe PHP SDK when installed, otherwise
 * direct REST calls via cURL. There is no demo/simulated checkout: when
 * no secret key is configured Stripe checkout is simply unavailable and
 * PayPal is offered instead.
 */
class StripeService
{
    /** Stripe is usable only when a secret key is configured. */
    public static function isConfigured(): bool
    {
        return (bool)Env::get('STRIPE_SECRET_KEY');
    }

    /** @deprecated Use isConfigured(); kept for legacy call sites. */
    public static function isDemo(): bool
    {
        return !self::isConfigured();
    }

    /**
     * Low-level Stripe API call (SDK if present, else cURL REST).
     * $idempotencyKey, when given, is sent as Stripe's Idempotency-Key
     * header so a retried POST returns the first response instead of
     * creating a second object (20261220h).
     */
    public static function api(string $method, string $path, array $params = [], ?string $idempotencyKey = null): array
    {
        $key = Env::get('STRIPE_SECRET_KEY');
        if (!$key) throw new \RuntimeException('Stripe is not configured.');
        if (class_exists('Stripe\\StripeClient')) {
            // The SDK exposes resource services; for the generic calls we need,
            // its requestor is reachable via \Stripe\ApiRequestor.
            \Stripe\Stripe::setApiKey($key);
            $requestor = new \Stripe\ApiRequestor($key);
            [$response] = $requestor->request(strtolower($method), $path, $params,
                $idempotencyKey ? ['Idempotency-Key' => $idempotencyKey] : null);
            return $response->toArray();
        }
        $ch = curl_init('https://api.stripe.com' . $path);
        $opts = [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 30,
            CURLOPT_USERPWD => $key . ':',
            CURLOPT_HTTPHEADER => array_filter(['Content-Type: application/x-www-form-urlencoded',
                $idempotencyKey ? 'Idempotency-Key: ' . $idempotencyKey : null]),
        ];
        if (strtoupper($method) === 'POST') {
            $opts[CURLOPT_POST] = true;
            $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
        } elseif (in_array(strtoupper($method), ['DELETE', 'PUT', 'PATCH'], true)) {
            $opts[CURLOPT_CUSTOMREQUEST] = strtoupper($method);
            if ($params) $opts[CURLOPT_POSTFIELDS] = http_build_query($params);
        } elseif ($params) {
            curl_setopt($ch, CURLOPT_URL, 'https://api.stripe.com' . $path . '?' . http_build_query($params));
        }
        curl_setopt_array($ch, $opts);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        $data = json_decode((string)$body, true) ?: [];
        if ($code >= 400) {
            throw new \RuntimeException('Stripe error: ' . ($data['error']['message'] ?? $err ?: "HTTP $code"));
        }
        return $data;
    }

    public static function ensureCustomer(array $business, string $email): string
    {
        $sub = PlanService::subscription((int)$business['id']);
        if (!empty($sub['stripe_customer_id']) && !str_starts_with((string)$sub['stripe_customer_id'], 'cus_demo_')) return $sub['stripe_customer_id'];
        // Reuse before minting (20261220j): a lost local row or a racing
        // double submit used to create duplicate Stripe customers. Search
        // by email and match on our business_id metadata, then create with
        // a deterministic idempotency key so concurrent creates collide.
        try {
            $found = self::api('GET', '/v1/customers', ['email' => $email, 'limit' => 10]);
            foreach ($found['data'] ?? [] as $candidate) {
                if ((string)($candidate['metadata']['business_id'] ?? '') === (string)$business['id']
                    && empty($candidate['deleted'])) {
                    if ($sub) DB::update('subscriptions', ['stripe_customer_id' => $candidate['id']], 'id=?', [(int)$sub['id']]);
                    return $candidate['id'];
                }
            }
        } catch (\Throwable $e) {
            error_log('Stripe customer lookup failed: ' . $e->getMessage());
        }
        $customer = self::api('POST', '/v1/customers', [
            'email' => $email,
            'name' => $business['name'],
            'metadata' => ['business_id' => (string)$business['id']],
        ], 'stampgrowth-customer-' . (int)$business['id']);
        if ($sub) DB::update('subscriptions', ['stripe_customer_id' => $customer['id']], 'id=?', [(int)$sub['id']]);
        return $customer['id'];
    }

    /**
     * Create a Checkout Session for a plan. Returns the redirect URL.
     * Throws when Stripe keys are not configured (no simulated checkout).
     *
     * With $trialDays > 0 this is "card upfront, charge after trial":
     * Stripe collects the card on its hosted page, the subscription starts
     * in `trialing`, and Stripe charges automatically when the trial ends.
     * No charge (not even a $0 invoice that bills) happens during the trial.
     */
    public static function checkoutUrl(array $business, array $plan, string $interval, string $email, ?string $couponCode = null, int $trialDays = 0, string $successPath = 'dashboard/billing?checkout=success', string $cancelPath = 'dashboard/billing?checkout=cancelled', ?int $trialEnd = null): string
    {
        $interval = CardDesignService::normalizeInterval($interval);
        if (!self::isConfigured()) {
            throw new \RuntimeException('Stripe checkout is not configured.');
        }
        // Defence in depth (20261220i): no caller may open a subscription
        // Checkout for a business that already has a live Stripe
        // subscription — that is the double-billing hole. First signups
        // and local-only trials have no live Stripe id and pass through.
        $guard = PlanChangeService::checkoutGuard(
            PlanService::subscription((int)$business['id']), (int)$plan['id'], $interval);
        if ($guard === 'same') throw new \RuntimeException(PlanChangeService::SAME_PLAN_MESSAGE);
        if ($guard === 'blocked') throw new \RuntimeException(PlanChangeService::SAFEGUARD_MESSAGE);
        $priceId = match ($interval) {
            'yearly' => $plan['stripe_price_yearly'] ?? null,
            'quarterly' => $plan['stripe_price_quarterly'] ?? null,
            default => $plan['stripe_price_monthly'] ?? null,
        };
        $meta = ['business_id' => (string)$business['id'], 'plan_id' => (string)$plan['id'],
                 'interval' => $interval, 'trial' => $trialDays > 0 ? '1' : '0'];
        if ($couponCode) $meta['coupon'] = strtoupper($couponCode);
        $params = [
            'mode' => 'subscription',
            'customer' => self::ensureCustomer($business, $email),
            'success_url' => app_url($successPath),
            'cancel_url' => app_url($cancelPath),
            'payment_method_collection' => 'always',
            'metadata' => $meta,
            'subscription_data' => ['metadata' => $meta],
        ];
        if ($trialDays > 0) {
            // Card collected now; first charge only when the trial ends.
            // A coupon (e.g. FOUNDING40) discounts that first paid invoice.
            // An existing trial keeps its exact end date; rounding up to
            // whole days would quietly extend it.
            if ($trialEnd && $trialEnd > time() + 3600) {
                $params['subscription_data']['trial_end'] = $trialEnd;
            } else {
                $params['subscription_data']['trial_period_days'] = $trialDays;
            }
            $params['subscription_data']['trial_settings'] = [
                'end_behavior' => ['missing_payment_method' => 'cancel'],
            ];
        }
        // A plan with no stored price id (REVIEWS on its first signup, and
        // any older plan nobody filled in) gets a real, reusable Stripe
        // price rather than a fresh throwaway product on every checkout.
        if (!$priceId) {
            try {
                $priceId = self::ensurePrice($plan, $interval);
            } catch (\Throwable $e) {
                // The restricted key may not carry Products/Prices write.
                // Signup matters more than tidy Stripe objects, so this
                // falls through to the inline price_data that always worked,
                // and the log says why.
                error_log('Stripe price provisioning failed for ' . ($plan['slug'] ?? $plan['id'])
                    . '/' . $interval . ': ' . $e->getMessage() . ' — using inline price_data');
                $priceId = null;
            }
        }
        if ($priceId) {
            $params['line_items'] = [['price' => $priceId, 'quantity' => 1]];
        } else {
            $amount = CardDesignService::intervalPrice($plan, $interval);
            $params['line_items'] = [[
                'quantity' => 1,
                'price_data' => [
                    'currency' => 'usd',
                    'unit_amount' => (int)round($amount * 100),
                    'recurring' => $interval === 'yearly'
                        ? ['interval' => 'year', 'interval_count' => 1]
                        : ['interval' => 'month', 'interval_count' => $interval === 'quarterly' ? 3 : 1],
                    'product_data' => ['name' => 'StampGrowth ' . $plan['name']],
                ],
            ]];
        }
        if ($couponCode && self::ensureCoupon($couponCode)) $params['discounts'] = [['coupon' => strtoupper($couponCode)]];
        // Double-submit / back-resubmit inside ten minutes returns the same
        // Checkout Session instead of minting a second completable one
        // (20261220j). A later deliberate retry gets a fresh session.
        $idem = 'stampgrowth-checkout-' . hash('sha256', implode('|', [
            (int)$business['id'], (int)$plan['id'], $interval, $trialDays,
            strtoupper((string)$couponCode), intdiv(time(), 600),
        ]));
        $session = self::api('POST', '/v1/checkout/sessions', $params, $idem);
        return $session['url'];
    }

    /**
     * Idempotent Stripe price for a plan + interval (build 20261220e).
     *
     * Three things keep this from creating duplicates, in the order they
     * usually matter: the id is stored back on the plan row, so the next
     * checkout never asks Stripe at all; the price carries a lookup_key
     * derived from slug, interval and amount, so a lost database value or a
     * second server finds the existing price instead of minting another; and
     * the product id is deterministic, so concurrent first signups collide
     * on the same product rather than each making one. The amount is part of
     * the lookup_key on purpose — if an admin changes $24.99 to $27.99 and
     * clears the stored id, the new price is a new price, because Stripe
     * prices are immutable and reusing the old one would charge the old
     * amount while the pricing page showed the new.
     *
     * Nothing here runs at deploy time. The first real checkout for an
     * interval creates that interval's price; monthly, quarterly and yearly
     * appear as people actually pick them. $api is injectable so the tests
     * can drive the whole flow against a fake and prove the second call
     * creates nothing.
     */
    public static function priceLookupKey(array $plan, string $interval): string
    {
        $interval = CardDesignService::normalizeInterval($interval);
        $cents = (int)round(CardDesignService::intervalPrice($plan, $interval) * 100);
        return 'stampgrowth_' . preg_replace('/[^a-z0-9]+/', '_', strtolower((string)($plan['slug'] ?? $plan['id'])))
            . '_' . $interval . '_' . $cents;
    }

    public static function productId(array $plan): string
    {
        return 'stampgrowth-' . preg_replace('/[^a-z0-9]+/', '-', strtolower((string)($plan['slug'] ?? $plan['id'])));
    }

    public static function ensurePrice(array $plan, string $interval, ?callable $api = null, bool $persist = true): ?string
    {
        $interval = CardDesignService::normalizeInterval($interval);
        $api ??= static fn(string $m, string $p, array $params = []): array => self::api($m, $p, $params);
        $amount = CardDesignService::intervalPrice($plan, $interval);
        if ($amount <= 0) return null;
        $key = self::priceLookupKey($plan, $interval);

        $found = self::findPriceByLookupKey($api, $key);
        if ($found) {
            if ($persist) self::storePriceId($plan, $interval, $found);
            return $found;
        }

        $product = self::productId($plan);
        try {
            $api('GET', '/v1/products/' . rawurlencode($product));
        } catch (\Throwable $e) {
            try {
                $api('POST', '/v1/products', [
                    'id' => $product,
                    'name' => 'StampGrowth ' . $plan['name'],
                    'description' => (string)($plan['description'] ?? ''),
                    'metadata' => ['plan_slug' => (string)($plan['slug'] ?? ''), 'plan_id' => (string)$plan['id']],
                ]);
            } catch (\Throwable $e2) {
                // Someone else created it between the GET and the POST.
                // Confirm it's really there before building a price on it.
                $api('GET', '/v1/products/' . rawurlencode($product));
            }
        }

        try {
            $price = $api('POST', '/v1/prices', [
                'product' => $product,
                'currency' => 'usd',
                'unit_amount' => (int)round($amount * 100),
                'lookup_key' => $key,
                'recurring' => $interval === 'yearly'
                    ? ['interval' => 'year', 'interval_count' => 1]
                    : ['interval' => 'month', 'interval_count' => $interval === 'quarterly' ? 3 : 1],
                'metadata' => ['plan_slug' => (string)($plan['slug'] ?? ''), 'interval' => $interval],
            ]);
            $id = (string)($price['id'] ?? '');
        } catch (\Throwable $e) {
            // Stripe refuses a second price with the same lookup_key, which
            // is exactly the race this is meant to survive. Read the winner.
            $id = (string)(self::findPriceByLookupKey($api, $key) ?? '');
            if ($id === '') throw $e;
        }
        if ($id === '') return null;
        if ($persist) self::storePriceId($plan, $interval, $id);
        return $id;
    }

    private static function findPriceByLookupKey(callable $api, string $key): ?string
    {
        try {
            $list = $api('GET', '/v1/prices', ['lookup_keys' => [$key], 'active' => 'true', 'limit' => 1]);
        } catch (\Throwable $e) {
            return null;
        }
        $id = $list['data'][0]['id'] ?? null;
        return $id ? (string)$id : null;
    }

    private static function storePriceId(array $plan, string $interval, string $priceId): void
    {
        $column = match ($interval) {
            'yearly' => 'stripe_price_yearly',
            'quarterly' => 'stripe_price_quarterly',
            default => 'stripe_price_monthly',
        };
        try {
            DB::update('plans', [$column => $priceId], 'id=?', [(int)$plan['id']]);
        } catch (\Throwable $e) {
            // The lookup_key still finds this price next time.
            error_log('Stripe price id could not be stored: ' . $e->getMessage());
        }
    }

    /**
     * Ensure a local coupon (e.g. FOUNDING40) exists in Stripe with the
     * same id, creating it (duration=once = first invoice) if missing.
     * Without this, Checkout rejects unknown coupon ids and signup fails.
     * Needs Coupons read/write on the restricted key. Returns false (and
     * checkout proceeds undiscounted, logged) only if provisioning fails.
     */
    public static function ensureCoupon(string $code): bool
    {
        $code = strtoupper(trim($code));
        if ($code === '') return false;
        try {
            self::api('GET', '/v1/coupons/' . rawurlencode($code));
            return true;
        } catch (\Throwable $e) {
            // Not found (or unreadable): try to create from the local row.
        }
        $row = DB::one('SELECT * FROM coupons WHERE code=? AND is_active=1', [$code]);
        if (!$row) return false;
        $params = ['id' => $code, 'duration' => 'once', 'name' => $code];
        if (!empty($row['discount_percent'])) $params['percent_off'] = (float)$row['discount_percent'];
        elseif (!empty($row['amount_off'])) { $params['amount_off'] = (int)round((float)$row['amount_off'] * 100); $params['currency'] = 'usd'; }
        else return false;
        try {
            self::api('POST', '/v1/coupons', $params);
            return true;
        } catch (\Throwable $e) {
            error_log('Stripe coupon provisioning failed for ' . $code . ': ' . $e->getMessage());
            return false;
        }
    }

    public static function portalUrl(array $business, string $email): string
    {
        if (!self::isConfigured()) throw new \RuntimeException('Stripe portal is not configured.');
        $session = self::api('POST', '/v1/billing_portal/sessions', [
            'customer' => self::ensureCustomer($business, $email),
            'return_url' => app_url('dashboard/billing'),
        ]);
        return $session['url'];
    }

    /**
     * Hosted Checkout in setup mode: collect/replace the card on file
     * (SetupIntent) without charging. Used by "Add payment method" /
     * "Update card" for existing trials and active subscriptions.
     * The card is entered on Stripe's page and never touches our server;
     * checkout.session.completed / setup_intent.succeeded webhooks store
     * brand + last4 only.
     */
    public static function setupUrl(array $business, string $email): string
    {
        if (!self::isConfigured()) throw new \RuntimeException('Stripe is not configured.');
        $session = self::api('POST', '/v1/checkout/sessions', [
            'mode' => 'setup',
            'customer' => self::ensureCustomer($business, $email),
            'success_url' => app_url('dashboard/billing?card=updated'),
            'cancel_url' => app_url('dashboard/billing?card=cancelled'),
            'metadata' => ['business_id' => (string)$business['id'], 'purpose' => 'payment_method'],
            'setup_intent_data' => ['metadata' => ['business_id' => (string)$business['id']]],
        ]);
        return $session['url'];
    }

    /**
     * Fetch card brand/last4/expiry for a Stripe payment method id.
     * Returns [brand, last4, exp_month, exp_year] or nulls on failure.
     */
    public static function cardDetails(?string $paymentMethodId): array
    {
        $none = [null, null, null, null];
        if (!$paymentMethodId || !self::isConfigured()) return $none;
        try {
            $pm = self::api('GET', '/v1/payment_methods/' . $paymentMethodId);
            $card = $pm['card'] ?? [];
            return [$card['brand'] ?? null, $card['last4'] ?? null,
                    isset($card['exp_month']) ? (int)$card['exp_month'] : null,
                    isset($card['exp_year']) ? (int)$card['exp_year'] : null];
        } catch (\Throwable $e) {
            error_log('Stripe cardDetails failed: ' . $e->getMessage());
            return $none;
        }
    }

    /**
     * Sync a Stripe subscription that is trialing (card on file, no charge
     * yet) into the local row. Deliberately creates NO invoice.
     */
    public static function syncTrialingSubscription(int $businessId, int $planId, string $interval, ?string $stripeSubId, ?string $stripeCustomerId, ?string $couponCode = null): void
    {
        $interval = CardDesignService::normalizeInterval($interval);
        $plan = DB::one('SELECT * FROM plans WHERE id=?', [$planId]);
        $coupon = $couponCode ? DB::one('SELECT * FROM coupons WHERE code=?', [strtoupper($couponCode)]) : null;
        // Referred signups: 44-day trial (14 + 1 month free).
        $trialEnd = date('Y-m-d H:i:s',
            time() + ReferralService::trialDaysForBusiness($businessId) * 86400);
        $pmId = null;
        if ($stripeSubId && self::isConfigured()) {
            try {
                $stripeSub = self::api('GET', '/v1/subscriptions/' . $stripeSubId);
                if (!empty($stripeSub['trial_end'])) $trialEnd = date('Y-m-d H:i:s', (int)$stripeSub['trial_end']);
                $pmId = $stripeSub['default_payment_method'] ?? null;
                if (!$pmId && $stripeCustomerId) {
                    $customer = self::api('GET', '/v1/customers/' . $stripeCustomerId);
                    $pmId = $customer['invoice_settings']['default_payment_method'] ?? null;
                }
            } catch (\Throwable $e) {
                error_log('Stripe trial sync fetch failed: ' . $e->getMessage());
            }
        }
        $existing = PlanService::subscription($businessId);
        $data = [
            'business_id' => $businessId,
            'plan_id' => $planId,
            'status' => 'trialing',
            'billing_interval' => $interval,
            'payment_provider' => 'stripe',
            'trial_ends_at' => $trialEnd,
            'current_period_start' => date('Y-m-d H:i:s'),
            'current_period_end' => $trialEnd,
            'cancel_at_period_end' => 0,
            'grace_ends_at' => null,
            'stripe_subscription_id' => $stripeSubId,
            'stripe_customer_id' => $stripeCustomerId,
            'stripe_payment_method_id' => $pmId,
            'trial_charge_amount' => $plan ? TrialBillingService::trialChargeAmount($plan, $interval, $coupon) : null,
            'coupon_code' => $couponCode ? strtoupper($couponCode) : null,
        ];
        if ($existing) {
            DB::update('subscriptions', $data, 'id=?', [(int)$existing['id']]);
            $subId = (int)$existing['id'];
        } else {
            $subId = DB::insert('subscriptions', $data);
        }
        if ($pmId) {
            [$brand, $last4, $expM, $expY] = self::cardDetails($pmId);
            TrialBillingService::recordPaymentMethod($businessId, $subId, 'stripe',
                $brand ? ucfirst($brand) : null, $last4, $expM, $expY, $pmId, $stripeCustomerId);
        }
        // checkout.session.completed AND customer.subscription.created both
        // fire for one trial — claim the founding seat only on first sync.
        $alreadySynced = $existing
            && ($existing['stripe_subscription_id'] ?? null) === $stripeSubId
            && strtoupper((string)($existing['coupon_code'] ?? '')) === strtoupper((string)$couponCode);
        if ($couponCode && !$alreadySynced) self::claimCouponSeat(strtoupper($couponCode));
        AdminReviewsService::recordPlanChange($businessId, $existing ? (int)$existing['plan_id'] : null, $planId, $interval, 'stripe_trial');
        ReferralService::markReferredBonusApplied($businessId, $trialEnd);
        AuditService::log('subscription.trial_started_with_card', $businessId, 'subscription', $subId, [
            'plan_id' => $planId, 'interval' => $interval, 'trial_ends_at' => $trialEnd, 'via' => 'stripe',
        ]);
        CrmService::syncBusinessStatus($businessId, 'trial');
    }

    /** Atomically claim one coupon seat (founding-member cap). */
    public static function claimCouponSeat(string $code): bool
    {
        return DB::query(
            'UPDATE coupons SET times_redeemed=times_redeemed+1
             WHERE code=? AND is_active=1 AND (max_redemptions IS NULL OR times_redeemed < max_redemptions)',
            [$code]
        )->rowCount() > 0;
    }

    /** Apply a successful Stripe subscription purchase locally. */
    public static function activateSubscription(int $businessId, int $planId, string $interval, ?string $stripeSubId = null, ?string $stripeCustomerId = null): void
    {
        $interval = CardDesignService::normalizeInterval($interval);
        $plan = DB::one('SELECT * FROM plans WHERE id=?', [$planId]);
        $amount = CardDesignService::intervalPrice($plan, $interval);
        $periodEnd = match ($interval) {
            'yearly' => strtotime('+1 year'),
            'quarterly' => strtotime('+3 months'),
            default => strtotime('+1 month'),
        };
        $existing = PlanService::subscription($businessId);
        $data = [
            'business_id' => $businessId,
            'plan_id' => $planId,
            'status' => 'active',
            'billing_interval' => $interval,
            'payment_provider' => 'stripe',
            'current_period_start' => date('Y-m-d H:i:s'),
            'current_period_end' => date('Y-m-d H:i:s', $periodEnd),
            'cancel_at_period_end' => 0,
            'grace_ends_at' => null,
            'stripe_subscription_id' => $stripeSubId ?? ($existing['stripe_subscription_id'] ?? null),
            'stripe_customer_id' => $stripeCustomerId ?? ($existing['stripe_customer_id'] ?? null),
        ];
        if ($existing) {
            DB::update('subscriptions', $data, 'id=?', [(int)$existing['id']]);
            $subId = (int)$existing['id'];
        } else {
            $subId = DB::insert('subscriptions', $data);
        }
        $creditApplied = 0.0;
        $invoiceId = DB::insert('invoices', [
            'business_id' => $businessId,
            'subscription_id' => $subId,
            'stripe_invoice_id' => null,
            'amount' => round(max(0.0, $amount - $creditApplied), 2),
            'currency' => 'USD',
            'status' => 'paid',
            'description' => 'StampGrowth ' . $plan['name'] . ' (' . $interval . ')'
                . ($creditApplied > 0 ? ' — referral credit applied: ' . money($creditApplied) : ''),
            'period_start' => date('Y-m-d H:i:s'),
            'period_end' => date('Y-m-d H:i:s', $periodEnd),
            'paid_at' => date('Y-m-d H:i:s'),
        ]);
        AdminReviewsService::recordPlanChange($businessId, $existing ? (int)$existing['plan_id'] : null, $planId, $interval, 'stripe');
        AuditService::log('subscription.activated', $businessId, 'subscription', $subId, ['plan_id' => $planId, 'interval' => $interval]);
        UpgradePromptService::markConverted($businessId, $planId);
        ReferralService::onBusinessPaid($businessId, [
            'amount' => $amount, 'paid_at' => date('Y-m-d H:i:s'),
            'invoice_id' => $invoiceId, 'payment_id' => $stripeSubId,
            'provider' => 'stripe',
        ]);
        CrmService::syncBusinessStatus($businessId, 'paid');
    }

    /** Verify a Stripe webhook signature (t=...,v1=... HMAC-SHA256). */
    public static function verifyWebhookSignature(string $payload, string $header, string $secret, int $tolerance = 300): bool
    {
        $timestamp = null; $signatures = [];
        foreach (explode(',', $header) as $part) {
            [$k, $v] = array_pad(explode('=', trim($part), 2), 2, '');
            if ($k === 't') $timestamp = (int)$v;
            if ($k === 'v1') $signatures[] = $v;
        }
        if (!$timestamp || !$signatures) return false;
        if (abs(time() - $timestamp) > $tolerance) return false;
        $expected = hash_hmac('sha256', $timestamp . '.' . $payload, $secret);
        foreach ($signatures as $sig) if (hash_equals($expected, $sig)) return true;
        return false;
    }

    /** Handle a decoded Stripe webhook event. */
    public static function handleEvent(array $event): void
    {
        // Review kit orders (20261220g) first, and only when the event says
        // so itself: metadata.type=review_kit_order is the whole test, so a
        // kit payment or refund can never activate a subscription, claim a
        // coupon seat or revoke a referral bonus. Everything without that
        // metadata falls through exactly as before.
        if (ReviewKitService::handleStripeEvent($event)) return;
        $type = $event['type'] ?? '';
        $obj = $event['data']['object'] ?? [];
        switch ($type) {
            case 'checkout.session.completed':
                $businessId = (int)($obj['metadata']['business_id'] ?? 0);
                if (($obj['mode'] ?? '') === 'setup') {
                    // Card collected/replaced, nothing charged.
                    if ($businessId && !empty($obj['setup_intent'])) {
                        self::syncSetupIntent($businessId, (string)$obj['setup_intent'], $obj['customer'] ?? null);
                    }
                    break;
                }
                $planId = (int)($obj['metadata']['plan_id'] ?? 0);
                $interval = CardDesignService::normalizeInterval($obj['metadata']['interval'] ?? 'monthly');
                if ($businessId && $planId
                    && PlanChangeService::recordDuplicateIfAny($businessId, $obj['subscription'] ?? null, 'checkout.session.completed')) {
                    break; // flagged for admin; local row untouched
                }
                if ($businessId && $planId) {
                    if (($obj['metadata']['trial'] ?? '0') === '1') {
                        // Card upfront: subscription is trialing at Stripe;
                        // first charge happens automatically at trial end.
                        self::syncTrialingSubscription($businessId, $planId, $interval,
                            $obj['subscription'] ?? null, $obj['customer'] ?? null,
                            $obj['metadata']['coupon'] ?? null);
                    } else {
                        self::activateSubscription($businessId, $planId, $interval, $obj['subscription'] ?? null, $obj['customer'] ?? null);
                        if (!empty($obj['metadata']['coupon'])) self::claimCouponSeat(strtoupper($obj['metadata']['coupon']));
                        self::syncSubscriptionCard($businessId, $obj['subscription'] ?? null, $obj['customer'] ?? null);
                    }
                }
                break;
            case 'setup_intent.succeeded':
                $businessId = (int)($obj['metadata']['business_id'] ?? 0);
                if ($businessId && !empty($obj['payment_method'])) {
                    self::recordStripeCard($businessId, (string)$obj['payment_method'], $obj['customer'] ?? null);
                }
                break;
            case 'customer.subscription.created':
                $businessId = (int)($obj['metadata']['business_id'] ?? 0);
                $planId = (int)($obj['metadata']['plan_id'] ?? 0);
                if ($businessId
                    && PlanChangeService::recordDuplicateIfAny($businessId, $obj['id'] ?? null, 'customer.subscription.created')) {
                    break;
                }
                if ($businessId && $planId && ($obj['status'] ?? '') === 'trialing') {
                    self::syncTrialingSubscription($businessId, $planId,
                        CardDesignService::normalizeInterval($obj['metadata']['interval'] ?? 'monthly'),
                        $obj['id'] ?? null, $obj['customer'] ?? null,
                        $obj['metadata']['coupon'] ?? null);
                }
                break;
            case 'invoice.paid':
            case 'invoice.payment_succeeded':
                self::syncInvoice($obj, 'paid');
                $sub = self::subscriptionByStripeId($obj['subscription'] ?? null);
                if ($sub) {
                    // Includes the first charge when a trial ends at Stripe.
                    $period = $obj['lines']['data'][0]['period'] ?? [];
                    $update = ['status' => 'active', 'grace_ends_at' => null];
                    if (!empty($period['start'])) $update['current_period_start'] = date('Y-m-d H:i:s', (int)$period['start']);
                    if (!empty($period['end'])) $update['current_period_end'] = date('Y-m-d H:i:s', (int)$period['end']);
                    DB::update('subscriptions', $update, 'id=?', [(int)$sub['id']]);
                    PlanChangeService::applyDuePending((int)$sub['business_id']);
                    AuditService::log('subscription.invoice_paid', (int)$sub['business_id'], 'subscription', (int)$sub['id'],
                        ['amount' => ((int)($obj['amount_paid'] ?? 0)) / 100]);
                    // $0 trial invoices never earn the referrer bonus;
                    // first real payment earns 6 months (idempotent).
                    $invRow = !empty($obj['id'])
                        ? DB::one('SELECT id FROM invoices WHERE stripe_invoice_id=?', [$obj['id']]) : null;
                    ReferralService::onBusinessPaid((int)$sub['business_id'], [
                        'amount' => ((int)($obj['amount_paid'] ?? 0)) / 100,
                        'paid_at' => date('Y-m-d H:i:s'),
                        'invoice_id' => $invRow ? (int)$invRow['id'] : null,
                        'payment_id' => $obj['id'] ?? null,
                        'provider' => 'stripe',
                    ]);
                    CrmService::syncBusinessStatus((int)$sub['business_id'], 'paid');
                }
                break;
            case 'invoice.payment_failed':
                self::syncInvoice($obj, 'open');
                $sub = self::subscriptionByStripeId($obj['subscription'] ?? null);
                if ($sub) {
                    // 7-day grace period, then read-only (enforced by PlanService/cron).
                    DB::update('subscriptions', [
                        'status' => 'past_due',
                        'grace_ends_at' => date('Y-m-d H:i:s', time() + 7 * 86400),
                    ], 'id=?', [(int)$sub['id']]);
                    self::emailOwner((int)$sub['business_id'], 'payment_failed', []);
                    AuditService::log('subscription.payment_failed', (int)$sub['business_id'], 'subscription', (int)$sub['id']);
                }
                break;
            case 'customer.subscription.updated':
                $sub = self::subscriptionByStripeId($obj['id'] ?? null);
                if ($sub) {
                    $status = $obj['status'] ?? 'active';
                    $update = [
                        'status' => in_array($status, ['active', 'trialing', 'past_due', 'canceled'], true) ? $status : 'active',
                        'cancel_at_period_end' => !empty($obj['cancel_at_period_end']) ? 1 : 0,
                        'current_period_end' => !empty($obj['current_period_end']) ? date('Y-m-d H:i:s', (int)$obj['current_period_end']) : $sub['current_period_end'],
                    ];
                    if (!empty($obj['trial_end'])) $update['trial_ends_at'] = date('Y-m-d H:i:s', (int)$obj['trial_end']);
                    if (!empty($obj['current_period_start'])) $update['current_period_start'] = date('Y-m-d H:i:s', (int)$obj['current_period_start']);
                    DB::update('subscriptions', $update, 'id=?', [(int)$sub['id']]);
                    PlanChangeService::applyDuePending((int)$sub['business_id']);
                    $pmId = $obj['default_payment_method'] ?? null;
                    if ($pmId && $pmId !== ($sub['stripe_payment_method_id'] ?? null)) {
                        self::recordStripeCard((int)$sub['business_id'], (string)$pmId, $obj['customer'] ?? null);
                    }
                }
                break;
            case 'customer.subscription.deleted':
                $sub = self::subscriptionByStripeId($obj['id'] ?? null);
                if ($sub) {
                    DB::update('subscriptions', ['status' => 'canceled', 'cancel_at_period_end' => 0], 'id=?', [(int)$sub['id']]);
                    AuditService::log('subscription.canceled', (int)$sub['business_id'], 'subscription', (int)$sub['id']);
                    CrmService::syncBusinessStatus((int)$sub['business_id'], 'churned');
                    ReferralService::onReferredCancelledOrRefunded((int)$sub['business_id'], 'cancelled');
                }
                break;
            case 'charge.refunded':
                $sub = !empty($obj['customer'])
                    ? DB::one('SELECT * FROM subscriptions WHERE stripe_customer_id=? ORDER BY id DESC LIMIT 1',
                        [$obj['customer']]) : null;
                if ($sub) {
                    AuditService::log('subscription.charge_refunded', (int)$sub['business_id'],
                        'subscription', (int)$sub['id'], ['charge' => $obj['id'] ?? null]);
                    ReferralService::onReferredCancelledOrRefunded((int)$sub['business_id'], 'refunded');
                }
                break;
        }
    }

    /** Setup-mode checkout finished: resolve its payment method and store it. */
    private static function syncSetupIntent(int $businessId, string $setupIntentId, ?string $customerId): void
    {
        try {
            $intent = self::api('GET', '/v1/setup_intents/' . $setupIntentId);
            if (!empty($intent['payment_method'])) {
                self::recordStripeCard($businessId, (string)$intent['payment_method'],
                    $customerId ?: ($intent['customer'] ?? null));
            }
        } catch (\Throwable $e) {
            error_log('Stripe setup intent sync failed: ' . $e->getMessage());
        }
    }

    /**
     * Store a Stripe card (brand/last4 only) and make it the default for
     * the customer + subscription, so the trial-end charge uses this card.
     */
    public static function recordStripeCard(int $businessId, string $paymentMethodId, ?string $customerId): void
    {
        $sub = PlanService::subscription($businessId);
        [$brand, $last4, $expM, $expY] = self::cardDetails($paymentMethodId);
        TrialBillingService::recordPaymentMethod($businessId, $sub ? (int)$sub['id'] : null, 'stripe',
            $brand ? ucfirst($brand) : null, $last4, $expM, $expY, $paymentMethodId, $customerId);
        if (self::isConfigured()) {
            try {
                if ($customerId) {
                    self::api('POST', '/v1/customers/' . $customerId, [
                        'invoice_settings' => ['default_payment_method' => $paymentMethodId],
                    ]);
                }
                if (!empty($sub['stripe_subscription_id'])
                    && !str_starts_with((string)$sub['stripe_subscription_id'], 'sub_demo_')) {
                    self::api('POST', '/v1/subscriptions/' . $sub['stripe_subscription_id'], [
                        'default_payment_method' => $paymentMethodId,
                    ]);
                }
            } catch (\Throwable $e) {
                error_log('Stripe default payment method update failed: ' . $e->getMessage());
            }
        }
        AuditService::log('subscription.card_added', $businessId, 'subscription',
            $sub ? (int)$sub['id'] : null, ['card' => ($brand ?: 'Card') . ' •••• ' . ($last4 ?: '')]);
    }

    /** After a paid checkout, pull the subscription's card brand/last4. */
    private static function syncSubscriptionCard(int $businessId, ?string $stripeSubId, ?string $customerId): void
    {
        if (!$stripeSubId || !self::isConfigured()) return;
        try {
            $stripeSub = self::api('GET', '/v1/subscriptions/' . $stripeSubId);
            $pmId = $stripeSub['default_payment_method'] ?? null;
            if ($pmId) self::recordStripeCard($businessId, (string)$pmId, $customerId);
        } catch (\Throwable $e) {
            error_log('Stripe subscription card sync failed: ' . $e->getMessage());
        }
    }

    private static function subscriptionByStripeId(?string $stripeSubId): ?array
    {
        if (!$stripeSubId) return null;
        return DB::one('SELECT * FROM subscriptions WHERE stripe_subscription_id=?', [$stripeSubId]);
    }

    private static function syncInvoice(array $obj, string $status): void
    {
        $sub = self::subscriptionByStripeId($obj['subscription'] ?? null);
        if (!$sub) return;
        $existing = DB::one('SELECT id FROM invoices WHERE stripe_invoice_id=?', [$obj['id'] ?? '']);
        $data = [
            'business_id' => (int)$sub['business_id'],
            'subscription_id' => (int)$sub['id'],
            'stripe_invoice_id' => $obj['id'] ?? null,
            'amount' => ((int)($obj['amount_paid'] ?? $obj['amount_due'] ?? 0)) / 100,
            'currency' => strtoupper($obj['currency'] ?? 'usd'),
            'status' => $status,
            'description' => $obj['description'] ?? 'StampGrowth subscription',
            'hosted_url' => $obj['hosted_invoice_url'] ?? null,
            'pdf_url' => $obj['invoice_pdf'] ?? null,
            'paid_at' => $status === 'paid' ? date('Y-m-d H:i:s') : null,
        ];
        if ($existing) DB::update('invoices', $data, 'id=?', [(int)$existing['id']]);
        else DB::insert('invoices', $data);
    }

    public static function emailOwner(int $businessId, string $template, array $vars): void
    {
        $owner = DB::one(
            "SELECT u.email, u.name, b.name AS business FROM businesses b JOIN users u ON u.id=b.owner_id WHERE b.id=?",
            [$businessId]
        );
        if (!$owner) return;
        [$subject, $body] = MailService::template($template, array_merge([
            'name' => e($owner['name']), 'business' => e($owner['business']),
            'billing_url' => app_url('dashboard/billing'),
        ], $vars));
        MailService::queue($owner['email'], $subject, $body, $owner['name']);
    }
}
