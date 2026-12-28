<?php
namespace App\Services;

use App\Core\DB;

/**
 * Plan changes (20261220i safeguard, 20261220j in-place update).
 *
 * The bug this closes: Billing checkout always created a NEW Stripe
 * Checkout Session in subscription mode, so an upgrade/downgrade by a
 * customer who already had a live Stripe subscription created a second
 * parallel subscription and nothing cancelled the first — double billing
 * from then on, with the webhook overwriting the local row so the old
 * subscription had no local record pointing at it.
 *
 * Policy is the site's own copy: "Upgrades apply immediately.
 * Downgrades and cancellations take effect next billing cycle."
 */
class PlanChangeService
{
    public const LIVE_STATUSES = ['trialing', 'active', 'past_due'];

    public const SAFEGUARD_MESSAGE = 'Plan changes are being upgraded right now, so we have not opened checkout '
        . 'or charged anything. Contact support and we will switch your plan for you — '
        . 'your current plan stays exactly as it is until then.';

    public const SAME_PLAN_MESSAGE = 'You are already on that plan — nothing to change and nothing was charged.';

    /** A real (non-demo) Stripe subscription that is still billing/trialing. */
    public static function hasLiveStripeSubscription(?array $sub): bool
    {
        if (!$sub) return false;
        $id = (string)($sub['stripe_subscription_id'] ?? '');
        if ($id === '' || str_starts_with($id, 'sub_demo_')) return false;
        return in_array((string)($sub['status'] ?? ''), self::LIVE_STATUSES, true);
    }

    /**
     * Guard for any path that would create a new subscription Checkout
     * Session (Stripe or PayPal — a second provider subscription alongside
     * a live Stripe one double-bills just the same).
     *
     * Returns null when checkout may proceed (no live Stripe subscription:
     * first signup, local-only trial, demo, cancelled), 'same' for a
     * same plan+interval pick (no-op), 'blocked' for a plan change that
     * must not go through Checkout.
     */
    public static function checkoutGuard(?array $sub, int $planId, string $interval): ?string
    {
        if (!self::hasLiveStripeSubscription($sub)) return null;
        $interval = CardDesignService::normalizeInterval($interval);
        $currentInterval = CardDesignService::normalizeInterval($sub['billing_interval'] ?? 'monthly');
        if ((int)($sub['plan_id'] ?? 0) === $planId && $currentInterval === $interval) return 'same';
        return 'blocked';
    }

    /**
     * Upgrade or downgrade? Compared on monthly-equivalent price, so
     * REVIEWS ($24.99) -> LITE ($9.99) is a downgrade and GROWTH -> REVIEWS
     * is a downgrade (loyalty locks at cycle end, not on click). A pure
     * interval change on the same plan is an upgrade-path change: the
     * customer is committing to a longer term and proration settles it now.
     */
    public static function classify(array $currentPlan, string $currentInterval, array $targetPlan, string $targetInterval): string
    {
        $currentInterval = CardDesignService::normalizeInterval($currentInterval);
        $targetInterval = CardDesignService::normalizeInterval($targetInterval);
        if ((int)$currentPlan['id'] === (int)$targetPlan['id']) {
            return $currentInterval === $targetInterval ? 'same' : 'upgrade';
        }
        $now = CardDesignService::monthlyEquivalent($currentPlan, $currentInterval);
        $next = CardDesignService::monthlyEquivalent($targetPlan, $targetInterval);
        return $next < $now ? 'downgrade' : 'upgrade';
    }

    /**
     * Change the plan on the EXISTING Stripe subscription (20261220j).
     * Never creates a Checkout Session, never touches discounts (FOUNDING40
     * / referral coupons stay attached and no founding seat is re-claimed).
     *
     * Upgrade: item price updated with proration invoiced immediately
     * (always_invoice; during trial nothing charges and trial_end is
     * preserved exactly), local plan synced at once.
     * Downgrade: item price updated with proration_behavior=none, so the
     * current paid period is untouched and Stripe invoices the new price
     * at period end; local plan/features stay until pending_effective_at,
     * when cron/webhook flips them. This beats a subscription schedule
     * here: one object, discounts untouched, and Stripe — not a cron race
     * at period end — decides what the next invoice charges.
     *
     * $api is injectable for fake-Stripe tests; $persist=false keeps tests
     * out of the database. Returns [type, message, effective_at].
     */
    public static function changePlan(array $business, array $sub, array $targetPlan, string $targetInterval, ?callable $api = null, bool $persist = true, ?int $now = null): array
    {
        $now ??= time();
        $targetInterval = CardDesignService::normalizeInterval($targetInterval);
        if (!self::hasLiveStripeSubscription($sub)) {
            throw new \RuntimeException('No live Stripe subscription to change.');
        }
        $currentPlan = $persist
            ? DB::one('SELECT * FROM plans WHERE id=?', [(int)$sub['plan_id']])
            : ($sub['_current_plan'] ?? null);
        if (!$currentPlan) throw new \RuntimeException('Current plan not found.');
        $currentInterval = CardDesignService::normalizeInterval($sub['billing_interval'] ?? 'monthly');
        $pendingPlanId = !empty($sub['pending_plan_id']) ? (int)$sub['pending_plan_id'] : null;
        $pendingInterval = !empty($sub['pending_billing_interval'])
            ? CardDesignService::normalizeInterval($sub['pending_billing_interval']) : null;

        $sameAsCurrent = (int)$targetPlan['id'] === (int)$currentPlan['id'] && $targetInterval === $currentInterval;
        if ($sameAsCurrent && !$pendingPlanId) {
            return ['type' => 'same', 'message' => self::SAME_PLAN_MESSAGE, 'effective_at' => null];
        }
        if ($pendingPlanId && (int)$targetPlan['id'] === $pendingPlanId && $targetInterval === $pendingInterval) {
            return ['type' => 'downgrade',
                'message' => 'That downgrade is already scheduled for ' . self::fmtDate($sub['pending_effective_at'] ?? null) . '.',
                'effective_at' => $sub['pending_effective_at'] ?? null];
        }

        $api ??= static fn(string $m, string $p, array $params = []): array => StripeService::api($m, $p, $params);
        $stripeId = (string)$sub['stripe_subscription_id'];
        $remote = $api('GET', '/v1/subscriptions/' . rawurlencode($stripeId));
        $itemId = $remote['items']['data'][0]['id'] ?? null;
        if (!$itemId) throw new \RuntimeException('Stripe subscription has no item to update.');
        $trialing = ($remote['status'] ?? $sub['status']) === 'trialing' || ($sub['status'] ?? '') === 'trialing';
        $trialEnd = !empty($remote['trial_end']) ? (int)$remote['trial_end']
            : (!empty($sub['trial_ends_at']) ? strtotime((string)$sub['trial_ends_at']) : null);
        $periodEnd = !empty($remote['current_period_end']) ? (int)$remote['current_period_end']
            : (!empty($sub['current_period_end']) ? strtotime((string)$sub['current_period_end']) : null);

        // Reverting a scheduled downgrade is its own case: put the Stripe
        // price back to the current plan, clear pending, charge nothing.
        $cancellingPending = $sameAsCurrent && $pendingPlanId;
        $kind = $cancellingPending ? 'pending_cancelled'
            : self::classify($currentPlan, $currentInterval, $targetPlan, $targetInterval);

        $priceId = match ($targetInterval) {
            'yearly' => $targetPlan['stripe_price_yearly'] ?? null,
            'quarterly' => $targetPlan['stripe_price_quarterly'] ?? null,
            default => $targetPlan['stripe_price_monthly'] ?? null,
        };
        if (!$priceId) {
            try {
                $priceId = StripeService::ensurePrice($targetPlan, $targetInterval, $api, $persist);
            } catch (\Throwable $e) {
                error_log('Stripe price provisioning failed on plan change: ' . $e->getMessage());
                $priceId = null;
            }
        }
        $item = ['id' => $itemId];
        if ($priceId) {
            $item['price'] = $priceId;
        } else {
            // Restricted key without Prices write: inline price_data on the
            // item update, same fallback checkout uses.
            $amount = CardDesignService::intervalPrice($targetPlan, $targetInterval);
            $item['price_data'] = [
                'currency' => 'usd',
                'unit_amount' => (int)round($amount * 100),
                'recurring' => $targetInterval === 'yearly'
                    ? ['interval' => 'year', 'interval_count' => 1]
                    : ['interval' => 'month', 'interval_count' => $targetInterval === 'quarterly' ? 3 : 1],
                'product' => StripeService::productId($targetPlan),
            ];
        }

        $params = [
            'items' => [$item],
            'proration_behavior' => $kind === 'upgrade' && !$trialing ? 'always_invoice' : 'none',
            'metadata' => [
                'business_id' => (string)$business['id'],
                'plan_id' => (string)($kind === 'downgrade' ? $currentPlan['id'] : $targetPlan['id']),
                'interval' => $kind === 'downgrade' ? $currentInterval : $targetInterval,
                'pending_plan_id' => $kind === 'downgrade' ? (string)$targetPlan['id'] : '',
                'pending_interval' => $kind === 'downgrade' ? $targetInterval : '',
            ],
        ];
        if ($trialing && $trialEnd && $trialEnd > $now) {
            // Exact trial end preserved — a plan change during trial changes
            // what charges at trial end, never when.
            $params['trial_end'] = $trialEnd;
        }
        $updated = $api('POST', '/v1/subscriptions/' . rawurlencode($stripeId), $params);

        $effectiveAt = null;
        if ($kind === 'downgrade') {
            $effectiveTs = $trialing && $trialEnd ? $trialEnd : $periodEnd;
            $effectiveAt = $effectiveTs ? date('Y-m-d H:i:s', $effectiveTs) : null;
        }

        if ($persist) {
            $data = [];
            if ($kind === 'upgrade' || $kind === 'pending_cancelled') {
                $data = [
                    'plan_id' => (int)$targetPlan['id'],
                    'billing_interval' => $targetInterval,
                    'pending_plan_id' => null,
                    'pending_billing_interval' => null,
                    'pending_effective_at' => null,
                ];
                if ($trialing) {
                    $coupon = !empty($sub['coupon_code'])
                        ? DB::one('SELECT * FROM coupons WHERE code=?', [$sub['coupon_code']]) : null;
                    $data['trial_charge_amount'] = TrialBillingService::trialChargeAmount($targetPlan, $targetInterval, $coupon);
                }
            } else {
                $data = [
                    'pending_plan_id' => (int)$targetPlan['id'],
                    'pending_billing_interval' => $targetInterval,
                    'pending_effective_at' => $effectiveAt,
                ];
                if ($trialing) {
                    $coupon = !empty($sub['coupon_code'])
                        ? DB::one('SELECT * FROM coupons WHERE code=?', [$sub['coupon_code']]) : null;
                    $data['trial_charge_amount'] = TrialBillingService::trialChargeAmount($targetPlan, $targetInterval, $coupon);
                }
            }
            if (!empty($updated['current_period_end'])) {
                $data['current_period_end'] = date('Y-m-d H:i:s', (int)$updated['current_period_end']);
            }
            if (!empty($updated['current_period_start'])) {
                $data['current_period_start'] = date('Y-m-d H:i:s', (int)$updated['current_period_start']);
            }
            try {
                DB::update('subscriptions', $data, 'id=?', [(int)$sub['id']]);
            } catch (\Throwable $e) {
                // Pre-018 database: pending columns missing. Stripe already
                // switched price, so surface it loudly rather than pretend.
                error_log('Plan change local sync failed (migration 018?): ' . $e->getMessage());
                throw new \RuntimeException('Your plan change reached Stripe but could not be recorded locally — contact support before changing anything else.');
            }
            if ($kind === 'upgrade') {
                AdminReviewsService::recordPlanChange((int)$business['id'],
                    (int)$currentPlan['id'], (int)$targetPlan['id'], $targetInterval, 'stripe_plan_change');
            }
            AuditService::log('subscription.plan_change_' . $kind, (int)$business['id'],
                'subscription', (int)$sub['id'], [
                    'from_plan_id' => (int)$currentPlan['id'], 'to_plan_id' => (int)$targetPlan['id'],
                    'interval' => $targetInterval, 'effective_at' => $effectiveAt,
                ]);
        }

        $message = match ($kind) {
            'upgrade' => $trialing
                ? 'You are on ' . $targetPlan['name'] . ' now. Nothing charges today — your trial end date is unchanged.'
                : 'You are on ' . $targetPlan['name'] . ' now. The prorated difference has been invoiced to your card on file.',
            'downgrade' => 'Downgrade to ' . $targetPlan['name'] . ' scheduled for '
                . self::fmtDate($effectiveAt) . '. You keep ' . $currentPlan['name']
                . ' until then, and the next invoice will be at the new price.',
            default => 'Your scheduled downgrade is cancelled — you stay on ' . $currentPlan['name'] . '.',
        };
        return ['type' => $kind, 'message' => $message, 'effective_at' => $effectiveAt];
    }

    private static function fmtDate(?string $dt): string
    {
        return $dt ? date('M j, Y', strtotime($dt)) : 'the end of your current billing period';
    }

    /**
     * Flip due pending downgrades (cron + webhook). Returns count flipped.
     * Fail-soft pre-018.
     */
    public static function applyDuePending(?int $businessId = null): int
    {
        try {
            $rows = $businessId
                ? DB::all('SELECT * FROM subscriptions WHERE business_id=? AND pending_plan_id IS NOT NULL AND pending_effective_at IS NOT NULL AND pending_effective_at<=NOW()', [$businessId])
                : DB::all('SELECT * FROM subscriptions WHERE pending_plan_id IS NOT NULL AND pending_effective_at IS NOT NULL AND pending_effective_at<=NOW()');
        } catch (\Throwable $e) {
            return 0;
        }
        $flipped = 0;
        foreach ($rows as $sub) {
            $from = (int)$sub['plan_id'];
            $to = (int)$sub['pending_plan_id'];
            $interval = CardDesignService::normalizeInterval($sub['pending_billing_interval'] ?? 'monthly');
            DB::update('subscriptions', [
                'plan_id' => $to,
                'billing_interval' => $interval,
                'pending_plan_id' => null,
                'pending_billing_interval' => null,
                'pending_effective_at' => null,
            ], 'id=?', [(int)$sub['id']]);
            AdminReviewsService::recordPlanChange((int)$sub['business_id'], $from, $to, $interval, 'stripe_downgrade_effective');
            AuditService::log('subscription.downgrade_effective', (int)$sub['business_id'],
                'subscription', (int)$sub['id'], ['from_plan_id' => $from, 'to_plan_id' => $to, 'interval' => $interval]);
            $flipped++;
        }
        return $flipped;
    }

    /**
     * Webhook safety net: a second, different Stripe subscription for a
     * business that already has a live one. Record + audit for admin and
     * return true so the caller does NOT overwrite the local row. Never
     * auto-cancels: we cannot prove which subscription is the paying one,
     * and cancelling the wrong one is worse than flagging it.
     */
    public static function recordDuplicateIfAny(int $businessId, ?string $incomingStripeSubId, string $source): bool
    {
        if (!$businessId || !$incomingStripeSubId) return false;
        $existing = PlanService::subscription($businessId);
        if (!self::hasLiveStripeSubscription($existing)) return false;
        if ((string)$existing['stripe_subscription_id'] === $incomingStripeSubId) return false;
        try {
            DB::query(
                'INSERT IGNORE INTO stripe_duplicate_subscriptions
                 (business_id, existing_stripe_subscription_id, duplicate_stripe_subscription_id, source)
                 VALUES (?,?,?,?)',
                [$businessId, $existing['stripe_subscription_id'], $incomingStripeSubId, $source]
            );
        } catch (\Throwable $e) {
            error_log('Duplicate Stripe subscription could not be recorded (migration 018?): ' . $e->getMessage());
        }
        AuditService::log('subscription.duplicate_stripe_detected', $businessId, 'subscription',
            (int)$existing['id'], [
                'existing' => $existing['stripe_subscription_id'],
                'duplicate' => $incomingStripeSubId, 'source' => $source,
            ]);
        error_log("Duplicate Stripe subscription for business $businessId: existing "
            . $existing['stripe_subscription_id'] . ", duplicate $incomingStripeSubId via $source — flagged for admin, not cancelled.");
        return true;
    }
}
