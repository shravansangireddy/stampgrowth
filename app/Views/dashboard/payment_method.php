<div class="row justify-content-center"><div class="col-md-6">
<h1 class="h3 fw-bold"><?= $hasCard ? 'Update payment method' : 'Add payment method' ?></h1>
<?php if ($subscription && $subscription['status'] === 'trialing'): ?>
<div class="alert alert-success">🎉 <strong>$0 today.</strong> Your trial runs until
<strong><?= e(date('M j, Y', strtotime($subscription['trial_ends_at']))) ?></strong>.
<?php if ($trialChargeAmount !== null): ?>You will be charged <strong><?= e(money($trialChargeAmount)) ?></strong>
(<?= e($subscription['plan_name']) ?>, <?= e($subscription['billing_interval']) ?>)
only when the trial ends.<?php endif; ?>
Cancel anytime before then and you will not be charged.</div>
<?php endif; ?>
<?php if ($hasCard): ?>
<p class="text-muted">Current payment method:
<?php if (($subscription['payment_provider'] ?? '') === 'demo'): ?>
<strong>Legacy demo</strong> — connect your card (<?= e(\App\Services\PayPalService::paymentWording()) ?>) below to move to live billing.
<?php elseif (($connectedProvider ?? null) === 'paypal'): ?>
<strong>PayPal</strong> subscription <code><?= e($subscription['paypal_subscription_id'] ?? '') ?></code>
(<?= e($subscription['paypal_status'] ?? '') ?>) —
<?php if (($manageProvider ?? null) === 'paypal'): ?><a href="<?= e($paypalManageUrl) ?>" target="_blank" rel="noopener">manage at PayPal</a><?php endif; ?>
<?php else: ?>
<strong><?= e($subscription['card_brand'] ?? $paymentMethod['brand'] ?? 'Card') ?>
•••• <?= e($subscription['card_last4'] ?? $paymentMethod['last4'] ?? '') ?></strong>
<?php $expM = $subscription['card_exp_month'] ?? $paymentMethod['exp_month'] ?? null;
      $expY = $subscription['card_exp_year'] ?? $paymentMethod['exp_year'] ?? null; ?>
<?php if ($expM && $expY): ?>· expires <?= e(sprintf('%02d/%d', $expM, $expY)) ?><?php endif; ?>
<?php endif; ?></p>
<?php endif; ?>
<div class="card border-0 shadow-sm"><div class="card-body">
<?php if (!empty($stripeConfigured)): ?>
<form method="post" action="/dashboard/billing/payment-method">
  <?= csrf_field() ?><input type="hidden" name="provider" value="stripe">
  <button class="btn btn-primary btn-lg w-100">💳 <?= $hasCard ? 'Update card via Stripe' : 'Add payment method via Stripe' ?></button>
  <p class="text-muted small text-center mt-2 mb-0">🔒 Recommended. Card collected on Stripe's secure page; $0 today.</p>
</form>
<?php endif; ?>
<?php if (!empty($paypalConfigured)): ?>
<?php if (!empty($stripeConfigured)): ?><div class="d-flex align-items-center gap-3 my-3"><hr class="flex-grow-1"><span class="text-muted small">or</span><hr class="flex-grow-1"></div><?php endif; ?>
<?php \App\Core\View::partial('partials/paypal_checkout', [
    'ppAction' => '/dashboard/billing/payment-method',
    'ppSubmit' => $hasCard ? 'Update payment with' : 'Add payment method with',
    'ppConfigured' => true,
    'ppMerchantEmail' => $paypalMerchantEmail ?? '',
    'ppAmount' => $trialChargeAmount ?? null,
    'ppTrialEndDate' => $subscription && $subscription['status'] === 'trialing'
        ? date('M j, Y', strtotime($subscription['trial_ends_at'])) : null,
    'ppHidden' => ['provider' => 'paypal'],
]); ?>
<?php endif; ?>
<?php if (empty($stripeConfigured) && empty($paypalConfigured)): ?>
<div class="alert alert-info mb-0">Checkout is being connected — please contact support.</div>
<?php endif; ?>
<a href="/dashboard/billing" class="btn btn-link w-100">Back to billing</a>
</div></div>
</div></div>
