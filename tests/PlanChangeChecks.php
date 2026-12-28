<?php
/** Plan-change double-billing safeguard (20261220i) + in-place fix (20261220j). */
use App\Services\PlanChangeService;

echo "Plan change safeguard (20261220i)\n";
$live = ['plan_id' => 2, 'billing_interval' => 'monthly', 'status' => 'active',
    'stripe_subscription_id' => 'sub_live123', 'payment_provider' => 'stripe'];
check('safeguard blocks upgrade with live Stripe subscription',
    PlanChangeService::checkoutGuard($live, 3, 'monthly') === 'blocked');
check('safeguard blocks downgrade to REVIEWS with live Stripe subscription',
    PlanChangeService::checkoutGuard($live, 4, 'monthly') === 'blocked');
check('safeguard blocks interval-only change with live Stripe subscription',
    PlanChangeService::checkoutGuard($live, 2, 'yearly') === 'blocked');
check('same plan+interval is a no-op, not checkout',
    PlanChangeService::checkoutGuard($live, 2, 'monthly') === 'same');
check('trialing live Stripe subscription is guarded',
    PlanChangeService::checkoutGuard(array_merge($live, ['status' => 'trialing']), 3, 'monthly') === 'blocked');
check('past_due live Stripe subscription is guarded',
    PlanChangeService::checkoutGuard(array_merge($live, ['status' => 'past_due']), 3, 'monthly') === 'blocked');
check('first signup (no subscription) checkout unaffected',
    PlanChangeService::checkoutGuard(null, 2, 'monthly') === null);
check('local-only trial (no Stripe id) checkout unaffected',
    PlanChangeService::checkoutGuard(['plan_id' => 2, 'billing_interval' => 'monthly',
        'status' => 'trialing', 'stripe_subscription_id' => null], 2, 'monthly') === null);
check('demo subscription checkout unaffected',
    PlanChangeService::checkoutGuard(array_merge($live, ['stripe_subscription_id' => 'sub_demo_1',
        'payment_provider' => 'demo']), 3, 'monthly') === null);
check('cancelled Stripe subscription may check out again',
    PlanChangeService::checkoutGuard(array_merge($live, ['status' => 'canceled']), 3, 'monthly') === null);

$billingCtl = file_get_contents(__DIR__ . '/../app/Controllers/BillingController.php');
$onboardingCtl = file_get_contents(__DIR__ . '/../app/Controllers/OnboardingController.php');
$stripeSvc = file_get_contents(__DIR__ . '/../app/Services/StripeService.php');
check('billing checkout guards before any provider checkout',
    (str_contains($billingCtl, 'PlanChangeService::checkoutGuard')
        || str_contains($billingCtl, 'PlanChangeService::changePlan'))
    && strpos($billingCtl, 'PlanChangeService::') < strpos($billingCtl, 'StripeService::checkoutUrl'));
check('onboarding payment guards back-resubmit second subscription',
    str_contains($onboardingCtl, 'PlanChangeService::checkoutGuard'));
check('checkoutUrl itself refuses a second subscription (defence in depth)',
    str_contains($stripeSvc, 'PlanChangeService::checkoutGuard')
    && str_contains($stripeSvc, 'SAFEGUARD_MESSAGE'));
check('safeguard message promises no charge and a support switch',
    str_contains(PlanChangeService::SAFEGUARD_MESSAGE, 'not opened checkout')
    && str_contains(PlanChangeService::SAFEGUARD_MESSAGE, 'Contact support'));

echo "Plan change in place (20261220j)\n";
$lite = ['id' => 1, 'name' => 'LITE', 'slug' => 'lite', 'price_monthly' => 9.99, 'price_quarterly' => 26.99, 'price_yearly' => 99.90,
    'stripe_price_monthly' => 'price_lite_m', 'stripe_price_quarterly' => 'price_lite_q', 'stripe_price_yearly' => 'price_lite_y'];
$growth = ['id' => 2, 'name' => 'GROWTH', 'slug' => 'growth', 'price_monthly' => 29.99, 'price_quarterly' => 80.99, 'price_yearly' => 299.90,
    'stripe_price_monthly' => 'price_growth_m', 'stripe_price_quarterly' => 'price_growth_q', 'stripe_price_yearly' => 'price_growth_y'];
$reviews = ['id' => 4, 'name' => 'REVIEWS', 'slug' => 'reviews', 'price_monthly' => 24.99, 'price_quarterly' => 67.99, 'price_yearly' => 249.90,
    'stripe_price_monthly' => 'price_reviews_m', 'stripe_price_quarterly' => 'price_reviews_q', 'stripe_price_yearly' => 'price_reviews_y'];
check('classify LITE->GROWTH upgrade, GROWTH->REVIEWS downgrade, REVIEWS->LITE downgrade',
    PlanChangeService::classify($lite, 'monthly', $growth, 'monthly') === 'upgrade'
    && PlanChangeService::classify($growth, 'monthly', $reviews, 'monthly') === 'downgrade'
    && PlanChangeService::classify($reviews, 'monthly', $lite, 'monthly') === 'downgrade'
    && PlanChangeService::classify($growth, 'monthly', $growth, 'yearly') === 'upgrade'
    && PlanChangeService::classify($growth, 'monthly', $growth, 'monthly') === 'same');

$fakeStripe = function (array $remote) {
    $holder = new ArrayObject([]);
    $api = function (string $m, string $p, array $params = []) use ($holder, $remote) {
        $holder->append([$m, $p, $params]);
        if ($m === 'GET') return $remote;
        return array_merge($remote, ['status' => $remote['status'] ?? 'active']);
    };
    return [$api, $holder];
};
$biz = ['id' => 99, 'name' => 'Demo'];
$periodEnd = time() + 20 * 86400;
$remoteActive = ['id' => 'sub_live123', 'status' => 'active', 'current_period_start' => time() - 10 * 86400,
    'current_period_end' => $periodEnd, 'items' => ['data' => [['id' => 'si_1', 'price' => ['id' => 'price_lite_m']]]]];

// Upgrade: in place, proration invoiced now, no checkout, discounts untouched.
[$api, $calls] = $fakeStripe($remoteActive);
$subLite = ['id' => 7, 'plan_id' => 1, 'billing_interval' => 'monthly', 'status' => 'active',
    'stripe_subscription_id' => 'sub_live123', 'coupon_code' => 'FOUNDING40', '_current_plan' => $lite];
$r = PlanChangeService::changePlan($biz, $subLite, $growth, 'monthly', $api, false);
$post = null; foreach ($calls as $c) if ($c[0] === 'POST') $post = $c;
check('upgrade updates existing subscription item with always_invoice proration',
    $r['type'] === 'upgrade' && $post && $post[1] === '/v1/subscriptions/sub_live123'
    && $post[2]['items'][0]['id'] === 'si_1' && $post[2]['items'][0]['price'] === 'price_growth_m'
    && $post[2]['proration_behavior'] === 'always_invoice');
check('upgrade creates no Checkout Session and touches no discounts/coupon',
    !array_filter($calls->getArrayCopy(), fn($c) => str_contains($c[1], 'checkout'))
    && !isset($post[2]['discounts']) && !isset($post[2]['coupon']));

// Downgrade: price switched with no proration, effective at period end.
[$api, $calls] = $fakeStripe($remoteActive);
$subGrowth = ['id' => 7, 'plan_id' => 2, 'billing_interval' => 'monthly', 'status' => 'active',
    'stripe_subscription_id' => 'sub_live123', '_current_plan' => $growth,
    'current_period_end' => date('Y-m-d H:i:s', $periodEnd)];
$r = PlanChangeService::changePlan($biz, $subGrowth, $reviews, 'monthly', $api, false);
$post = null; foreach ($calls as $c) if ($c[0] === 'POST') $post = $c;
check('downgrade to REVIEWS: proration none, effective at period end, loyalty locks then',
    $r['type'] === 'downgrade' && $post[2]['proration_behavior'] === 'none'
    && $post[2]['items'][0]['price'] === 'price_reviews_m'
    && $r['effective_at'] === date('Y-m-d H:i:s', $periodEnd)
    && $post[2]['metadata']['pending_plan_id'] === '4');

// Trialing: exact trial_end preserved, nothing invoiced.
$trialEnd = time() + 9 * 86400;
$remoteTrial = array_merge($remoteActive, ['status' => 'trialing', 'trial_end' => $trialEnd,
    'current_period_end' => $trialEnd]);
[$api, $calls] = $fakeStripe($remoteTrial);
$subTrial = ['id' => 7, 'plan_id' => 1, 'billing_interval' => 'monthly', 'status' => 'trialing',
    'stripe_subscription_id' => 'sub_live123', '_current_plan' => $lite,
    'trial_ends_at' => date('Y-m-d H:i:s', $trialEnd)];
$r = PlanChangeService::changePlan($biz, $subTrial, $growth, 'monthly', $api, false);
$post = null; foreach ($calls as $c) if ($c[0] === 'POST') $post = $c;
check('trial upgrade preserves exact trial_end and charges nothing today',
    $r['type'] === 'upgrade' && ($post[2]['trial_end'] ?? null) === $trialEnd
    && $post[2]['proration_behavior'] === 'none');

// Interval-only: upgrade path with proration.
[$api, $calls] = $fakeStripe($remoteActive);
$r = PlanChangeService::changePlan($biz, $subGrowth, $growth, 'yearly', $api, false);
$post = null; foreach ($calls as $c) if ($c[0] === 'POST') $post = $c;
check('interval-only monthly->yearly prorates immediately',
    $r['type'] === 'upgrade' && $post[2]['items'][0]['price'] === 'price_growth_y'
    && $post[2]['proration_behavior'] === 'always_invoice');

// Same plan: no API call at all.
[$api, $calls] = $fakeStripe($remoteActive);
$r = PlanChangeService::changePlan($biz, $subGrowth, $growth, 'monthly', $api, false);
check('same plan pick is a no-op with zero Stripe calls', $r['type'] === 'same' && count($calls) === 0);

// Cancelling a scheduled downgrade puts the price back.
[$api, $calls] = $fakeStripe($remoteActive);
$subPending = array_merge($subGrowth, ['pending_plan_id' => 4, 'pending_billing_interval' => 'monthly',
    'pending_effective_at' => date('Y-m-d H:i:s', $periodEnd)]);
$r = PlanChangeService::changePlan($biz, $subPending, $growth, 'monthly', $api, false);
$post = null; foreach ($calls as $c) if ($c[0] === 'POST') $post = $c;
check('re-picking current plan cancels scheduled downgrade, price restored, no proration',
    $r['type'] === 'pending_cancelled' && $post[2]['items'][0]['price'] === 'price_growth_m'
    && $post[2]['proration_behavior'] === 'none');
[$api, $calls] = $fakeStripe($remoteActive);
$r = PlanChangeService::changePlan($biz, $subPending, $reviews, 'monthly', $api, false);
check('re-picking the scheduled downgrade is a no-op', $r['type'] === 'downgrade' && count($calls) === 0);

$billingCtl = file_get_contents(__DIR__ . '/../app/Controllers/BillingController.php');
check('billing checkout routes live Stripe plan changes in place, not Checkout',
    str_contains($billingCtl, 'PlanChangeService::changePlan')
    && strpos($billingCtl, 'changePlan') < strpos($billingCtl, 'StripeService::checkoutUrl'));
check('webhook duplicate safety net records and never overwrites or auto-cancels',
    str_contains($stripeSvc, 'recordDuplicateIfAny')
    && str_contains(file_get_contents(__DIR__ . '/../app/Services/PlanChangeService.php'), 'stripe_duplicate_subscriptions'));
check('checkout sessions and customers are idempotency-keyed against double submit',
    str_contains($stripeSvc, 'stampgrowth-checkout-') && str_contains($stripeSvc, 'stampgrowth-customer-'));
$migration018 = file_get_contents(__DIR__ . '/../database/migrations/018_plan_changes.sql');
check('migration 018 idempotent pending columns + duplicate table',
    str_contains($migration018, 'pending_plan_id') && str_contains($migration018, 'CREATE TABLE IF NOT EXISTS stripe_duplicate_subscriptions')
    && str_contains($migration018, 'information_schema.COLUMNS'));
