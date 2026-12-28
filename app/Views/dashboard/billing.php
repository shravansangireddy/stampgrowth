<?php $isReviews = ($subscription['plan_slug'] ?? '') === 'reviews'; ?>
<h1 class="h3 fw-bold">Billing</h1>
<?php if (!empty($referredBonus)): ?>
<div class="alert alert-success">🎉 <strong>You joined via referral: 1 month free
<?= $referredBonus['status'] === 'applied' ? 'applied' : 'pending' ?>.</strong>
Your trial was extended by 30 days<?php if (!empty($subscription['trial_ends_at']) && ($subscription['status'] ?? '') === 'trialing'): ?>
— first charge <?= e(date('M j, Y', strtotime($subscription['trial_ends_at']))) ?><?php endif; ?>.
<?php if (!$isReviews): ?><a href="/dashboard/referrals">Track referral bonuses</a><?php endif; ?></div>
<?php endif; ?>
<?php if (!empty($bonusBalance)): ?>
<div class="alert alert-success">🎁 <strong><?= (int)$bonusBalance ?> referral free month<?= (int)$bonusBalance === 1 ? '' : 's' ?> remaining.</strong>
One month is applied automatically at each renewal as a $0 invoice.
<?php if (!$isReviews): ?><a href="/dashboard/referrals">Bonus tracking</a><?php endif; ?></div>
<?php endif; ?>
<?php if (empty($paypalConfigured) && empty($stripeConfigured)): ?>
<div class="alert alert-info">💳 <strong>Checkout is being connected.</strong> Please contact support to start or change
your subscription.</div>
<?php endif; ?>
<?php if (($subscription['payment_provider'] ?? '') === 'demo'): ?>
<div class="alert alert-secondary">This subscription is a <strong>legacy demo</strong> row from before live billing
billing. Choose a plan below to move to live billing.</div>
<?php endif; ?>
<?php if (!empty($needsCard)): ?>
<div class="alert alert-warning">💳 <strong>Add a payment method to keep your trial running.</strong>
Your trial ends <?= e(date('M j, Y', strtotime($subscription['trial_ends_at']))) ?> — add your card — <?= e(\App\Services\PayPalService::paymentWording()) ?> — now
and we charge <strong><?= e(money($trialChargeAmount ?? 0)) ?></strong> only when the trial ends.
Cancel anytime before then and you will not be charged.
<a class="btn btn-sm btn-primary ms-2" href="/dashboard/billing/payment-method">Add payment method</a></div>
<?php endif; ?>
<?php if (!empty($_GET['checkout']) && $_GET['checkout'] === 'trial-started'): ?>
<div class="alert alert-success">🎉 Your 14-day free trial has started — $0 charged today. You will be
charged only when the trial ends; cancel anytime before then and you pay nothing.</div>
<?php endif; ?>
<?php if (!empty($_GET['card']) && $_GET['card'] === 'updated'): ?>
<div class="alert alert-success">💳 Payment method saved — nothing was charged today.</div>
<?php endif; ?>
<?php if ($readOnly): ?>
<div class="alert alert-danger">🔒 Your account is <strong>read-only</strong> because payment failed and the 7-day grace period ended. Choose a plan below to restore full access. <?= $isReviews ? 'Your review page and notes stay where they are.' : 'Customers keep their cards and stamps.' ?></div>
<?php elseif ($inGrace): ?>
<div class="alert alert-warning">⚠️ Payment failed — you are in the 7-day grace period (until <?= e($subscription['grace_ends_at']) ?>). Please update billing to avoid read-only mode.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="row">
    <div class="col-md-4"><div class="text-muted small">Current plan</div><div class="fs-4 fw-bold"><?= e($subscription['plan_name'] ?? '—') ?></div></div>
    <div class="col-md-4"><div class="text-muted small">Status</div><div class="fs-5"><?= e(ucfirst(str_replace('_',' ', $subscription['status'] ?? 'none'))) ?>
      <?php if (!empty($subscription['cancel_at_period_end'])): ?><span class="badge text-bg-warning">cancels at period end</span><?php endif; ?></div></div>
    <div class="col-md-4"><div class="text-muted small"><?= ($subscription['status'] ?? '') === 'trialing' ? 'Trial ends' : 'Current period ends' ?></div>
      <div class="fs-5"><?= e(!empty($subscription['trial_ends_at']) && $subscription['status'] === 'trialing' ? date('M j, Y', strtotime($subscription['trial_ends_at'])) : (!empty($subscription['current_period_end']) ? date('M j, Y', strtotime($subscription['current_period_end'])) : '—')) ?></div></div>
  </div>
  <hr>
  <div class="row text-center">
    <div class="col-4"><div class="text-muted small">Locations</div><strong><?= $usage['locations_used'] ?> / <?= (int)$usage['plan']['max_locations'] < 0 ? '∞' : (int)$usage['plan']['max_locations'] ?></strong></div>
    <?php if ($isReviews): ?>
    <div class="col-4"><div class="text-muted small">Plan type</div><strong>Reviews only</strong></div>
    <div class="col-4"><div class="text-muted small">Stamp card</div><strong><?= (int)$usage['customers'] > 0 ? (int)$usage['customers'] . ' customers kept, locked' : 'Not included' ?></strong></div>
    <?php else: ?>
    <div class="col-4"><div class="text-muted small">Staff <span class="d-block">(you don't count)</span></div><strong><?= $usage['sellers_used'] ?> / <?= (int)$usage['plan']['max_sellers'] < 0 ? '∞' : (int)$usage['plan']['max_sellers'] ?></strong></div>
    <div class="col-4"><div class="text-muted small">Customers</div><strong><?= $usage['customers'] ?></strong></div>
    <?php endif; ?>
  </div>
  <hr>
  <div class="row align-items-center">
    <div class="col-md-8">
      <div class="text-muted small">Payment method</div>
      <?php if (($connectedProvider ?? null) === 'paypal'): ?>
      <div class="fs-5">💙 <strong>PayPal</strong> <span class="text-muted small">(<?= e($paypalMerchantEmail) ?>)</span></div>
      <div class="small text-muted">Subscription <code><?= e($subscription['paypal_subscription_id']) ?></code>
        · status <?= e($subscription['paypal_status'] ?? $subscription['status']) ?>
        <?php if (($manageProvider ?? null) === 'paypal'): ?>· <a href="<?= e($paypalManageUrl) ?>" target="_blank" rel="noopener">manage at PayPal</a><?php endif; ?></div>
      <?php if (($subscription['status'] ?? '') === 'trialing'): ?>
      <div class="small text-muted">First charge <strong><?= e(money($trialChargeAmount ?? 0)) ?></strong> on
        <?= e(date('M j, Y', strtotime($subscription['trial_ends_at']))) ?> when your trial ends.
        Cancel before then and you will not be charged.</div>
      <?php elseif (!empty($subscription['current_period_end'])): ?>
      <div class="small text-muted">Next charge <?= e(date('M j, Y', strtotime($subscription['current_period_end']))) ?>
        (<?= e($subscription['billing_interval']) ?>).</div>
      <?php endif; ?>
      <?php elseif (($subscription['payment_provider'] ?? '') === 'demo'): ?>
      <div class="fs-5 text-muted">Legacy demo subscription — connect your card (<?= e(\App\Services\PayPalService::paymentWording()) ?>) below to move to live billing.</div>
      <?php elseif (!empty($hasCard)): ?>
      <div class="fs-5">💳 <?= e($subscription['card_brand'] ?? $paymentMethod['brand'] ?? 'Card') ?>
        •••• <?= e($subscription['card_last4'] ?? $paymentMethod['last4'] ?? '') ?>
        <?php $expM = $subscription['card_exp_month'] ?? $paymentMethod['exp_month'] ?? null;
              $expY = $subscription['card_exp_year'] ?? $paymentMethod['exp_year'] ?? null; ?>
        <?php if ($expM && $expY): ?><span class="text-muted small">expires <?= e(sprintf('%02d/%d', $expM, $expY)) ?></span><?php endif; ?>
      </div>
      <?php if (($subscription['status'] ?? '') === 'trialing'): ?>
      <div class="small text-muted">First charge <strong><?= e(money($trialChargeAmount ?? 0)) ?></strong> on
        <?= e(date('M j, Y', strtotime($subscription['trial_ends_at']))) ?> when your trial ends.
        Cancel before then and you will not be charged.</div>
      <?php endif; ?>
      <?php else: ?>
      <div class="fs-5 text-muted">No payment method connected</div>
      <?php endif; ?>
    </div>
    <div class="col-md-4 text-md-end mt-2 mt-md-0">
      <?php if (empty($hasCard) && !empty($stripeConfigured)): ?>
      <form method="post" action="/dashboard/billing/payment-method">
        <?= csrf_field() ?><input type="hidden" name="provider" value="stripe">
        <button class="btn btn-primary fw-bold">💳 Add payment method via Stripe</button>
      </form>
      <div class="small text-muted mt-1">$0 today · card collected on Stripe's secure checkout</div>
      <?php else: ?>
      <a class="btn btn-outline-primary" href="/dashboard/billing/payment-method"><?= !empty($hasCard) ? 'Update payment method' : 'Add payment method' ?></a>
      <?php endif; ?>
    </div>
  </div>
  <div class="d-flex gap-2 mt-3 flex-wrap">
    <?php /* Manage button only for a provider that's actually connected
             AND configured — payment_provider alone defaults to 'paypal'
             even when nothing is connected (20261217f). */ ?>
    <?php if (($manageProvider ?? null) === 'paypal'): ?>
    <a class="btn btn-outline-primary" href="<?= e($paypalManageUrl) ?>" target="_blank" rel="noopener">Manage billing at PayPal</a>
    <?php elseif (($manageProvider ?? null) === 'stripe'): ?>
    <form method="post" action="/dashboard/billing/portal"><?= csrf_field() ?><button class="btn btn-outline-primary">Manage billing at Stripe</button></form>
    <?php endif; ?>
    <?php if (empty($subscription['cancel_at_period_end']) && ($subscription['status'] ?? '') !== 'canceled'): ?>
    <?php $isTrial = ($subscription['status'] ?? '') === 'trialing'; ?>
    <form method="post" action="/dashboard/billing/cancel"
          onsubmit="return confirm('<?= $isTrial ? 'Cancel your trial now? You will not be charged.' : 'Cancel at the end of the current billing period?' ?>')">
      <?= csrf_field() ?><button class="btn btn-outline-danger"><?= $isTrial ? 'Cancel trial — no charge' : 'Cancel subscription' ?></button></form>
    <?php endif; ?>
  </div>
</div></div>

<?php if (!empty($founding) && ($founding['seats_left'] === null || $founding['seats_left'] > 0)): ?>
<div class="alert alert-warning">🎉 <strong>Founding members:</strong> <?= (int)$founding['discount_percent'] ?>% off with code
<code><?= e($founding['code']) ?></code><?php if ($founding['seats_left'] !== null): ?> — <?= (int)$founding['seats_left'] ?> of <?= (int)$founding['seats_total'] ?> seats left<?php endif; ?>.
<?php if (!$isReviews): ?>Refer a business: they get 1 month free, you get 6 months free after their first payment:
<a href="/dashboard/referrals">your referral link</a>.<?php endif; ?></div>
<?php endif; ?>
<?php if (!empty($subscription['pending_plan_id'])):
  $pendingPlan = null; foreach ($plans as $pp) if ((int)$pp['id'] === (int)$subscription['pending_plan_id']) $pendingPlan = $pp; ?>
<div class="alert alert-info">Downgrade to <strong><?= e($pendingPlan['name'] ?? 'your new plan') ?></strong>
(<?= e($subscription['pending_billing_interval'] ?? 'monthly') ?>) is scheduled for
<strong><?= e(!empty($subscription['pending_effective_at']) ? date('M j, Y', strtotime($subscription['pending_effective_at'])) : 'the end of your current billing period') ?></strong>.
You keep your current plan until then. Picking your current plan below cancels the downgrade.</div>
<?php endif; ?>
<h2 class="h4 fw-bold">Change plan</h2>
<p class="text-muted"><?php if (($subscription['status'] ?? '') === 'trialing'): ?>
Changing plan during your trial charges nothing today — the new plan is what you are charged when the trial ends.
<?php else: ?>Upgrades apply immediately. Downgrades and cancellations take effect next billing cycle.<?php endif; ?>
Yearly = 2 months free.</p>
<div class="row g-3 mb-4">
<?php foreach ($plans as $plan): $current = (int)($subscription['plan_id'] ?? 0) === (int)$plan['id'];
  $preselected = !empty($preselectPlan) && $preselectPlan === $plan['slug']; ?>
<div class="col-md-6 col-xl-3"><div class="card h-100 shadow-sm <?= $current || $preselected ? 'border-primary border-2' : '' ?>"><div class="card-body d-flex flex-column">
  <h3 class="h5 fw-bold"><?= e($plan['name']) ?> <?= $current ? '<span class="badge text-bg-primary">current</span>' : '' ?>
  <?= $preselected && !$current ? '<span class="badge text-bg-success">recommended</span>' : '' ?></h3>
  <p class="text-muted small"><?= e($plan['description']) ?></p>
  <div class="fs-3 fw-bold">$<?= e(number_format((float)$plan['price_monthly'],2)) ?><span class="fs-6 text-muted">/mo</span></div>
  <div class="text-muted small mb-3">$<?= e(number_format(\App\Services\CardDesignService::intervalPrice($plan, 'quarterly'),2)) ?>/quarter (save 10%) · or $<?= e(number_format((float)$plan['price_yearly'],2)) ?>/year (2 months free)</div>
  <?php if ($plan['slug'] === 'reviews'): ?>
  <ul class="small flex-grow-1">
    <li>1 location, reviews only</li>
    <li>Review QR, posters, private feedback, analytics, alerts</li>
    <li>Google monitoring + 50 AI drafts a month, once Google approves us</li>
    <li class="text-muted">No stamp cards, customers, campaigns, staff app or API</li>
  </ul>
  <?php if (!$isReviews): ?>
  <div class="alert alert-warning small py-2">Once this plan is active, your cards, customers, stamps,
  rewards, API keys and webhooks are <strong>kept but locked</strong>. Stamps stop, campaigns and win-back
  pause, and customers see their card as paused. Moving back to GROWTH or PREMIUM unlocks everything where
  you left it — nothing is deleted and nothing expires while it's locked.</div>
  <?php endif; ?>
  <?php else: ?>
  <ul class="small flex-grow-1">
    <li><?= (int)$plan['max_locations'] < 0 ? 'Unlimited locations' : (int)$plan['max_locations'] . ' location(s)' ?></li>
    <li><?= (int)$plan['max_sellers'] < 0 ? 'Unlimited employees' : (int)$plan['max_sellers'] . ' staff profiles, owner not counted' ?></li>
    <?php if ($isReviews && $plan['slug'] === 'lite'): ?><li class="text-danger">LITE has no review alerts, monitoring, analytics or AI drafts — you'd lose those.</li><?php endif; ?>
    <?php if ($isReviews && $plan['slug'] !== 'lite'): ?><li>Keeps your reviews and adds the stamp card</li><?php endif; ?>
  </ul>
  <?php endif; ?>
  <form method="post" action="/dashboard/billing/checkout"<?= $plan['slug'] === 'reviews' && !$isReviews ? ' onsubmit="return confirm(\'Switch to REVIEWS? Your stamp card, customers, stamps and rewards will be kept but locked, and campaigns will pause. You can move back any time.\')"' : '' ?>>
    <?= csrf_field() ?><input type="hidden" name="plan_id" value="<?= (int)$plan['id'] ?>">
    <div class="input-group mb-2">
      <select name="interval" class="form-select" aria-label="Interval">
        <option value="monthly">Monthly</option>
        <option value="quarterly">Quarterly (save 10%)</option>
        <option value="yearly">Yearly (2 mo free)</option>
      </select>
      <input name="coupon" class="form-control" placeholder="Coupon (optional)"
             value="<?= !empty($founding) && ($founding['seats_left'] === null || $founding['seats_left'] > 0) ? e($founding['code']) : '' ?>" aria-label="Coupon (optional)">
    </div>
    <?php if (!empty($stripeConfigured)): ?>
    <button class="btn btn-primary w-100 fw-bold" name="provider" value="stripe">
      💳 <?= $current ? 'Renew / switch interval' : 'Choose ' . e($plan['name']) ?> — pay by card via Stripe</button>
    <?php endif; ?>
    <?php if (!empty($paypalConfigured)): ?>
    <button class="btn w-100 fw-bold mt-2" name="provider" value="paypal" style="background:#ffc439;color:#003087;border:1px solid #e0a800;border-radius:24px">
      <?= $current ? 'Renew / switch interval with' : 'Choose ' . e($plan['name']) . ' with' ?>
      <span style="font-style:italic;color:#003087">Pay</span><span style="font-style:italic;color:#0079c1">Pal</span></button>
    <?php endif; ?>
    <?php if (empty($paypalConfigured) && empty($stripeConfigured)): ?>
    <button class="btn btn-secondary w-100" disabled>Checkout being connected</button>
    <?php endif; ?>
  </form>
</div></div></div>
<?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Invoices</h2>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>#</th><th>Description</th><th>Amount</th><th>Status</th><th>Paid</th><th></th></tr></thead><tbody>
    <?php foreach ($invoices as $invoice): ?>
    <tr>
      <td><?= e($invoice['paypal_sale_id'] ?? $invoice['stripe_invoice_id'] ?? ('#' . $invoice['id'])) ?></td>
      <td><?= e($invoice['description']) ?></td>
      <td><?= e(money($invoice['amount'], $invoice['currency'])) ?></td>
      <td><span class="badge text-bg-<?= $invoice['status'] === 'paid' ? 'success' : 'warning' ?>"><?= e($invoice['status']) ?></span></td>
      <td><?= e($invoice['paid_at'] ? date('M j, Y', strtotime($invoice['paid_at'])) : '—') ?></td>
      <td class="text-end">
        <?php if ($invoice['pdf_url']): ?><a class="btn btn-sm btn-outline-secondary" href="<?= e($invoice['pdf_url']) ?>" target="_blank" rel="noopener">Provider PDF</a><?php endif; ?>
        <a class="btn btn-sm btn-outline-primary" href="/dashboard/billing/invoices/<?= (int)$invoice['id'] ?>/pdf">Download PDF</a>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$invoices): ?><tr><td colspan="6" class="text-muted">No invoices yet — your trial is free.</td></tr><?php endif; ?>
    </tbody></table></div>
</div></div>
