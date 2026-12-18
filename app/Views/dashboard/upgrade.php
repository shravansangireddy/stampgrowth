<h1 class="h3 fw-bold">🔒 <?= e($label) ?></h1>
<p class="lead text-muted"><?php if ($suggestedPlan): ?>This feature is available on
  <strong><?= e($suggestedPlan['name']) ?></strong><?php else: ?>You're already on our top plan<?php endif; ?>
  <?php if ($suggestedPlan): ?>($<?= e(number_format((float)$suggestedPlan['price_monthly'], 2)) ?>/month)<?php endif; ?>.
  You are currently on <strong><?= e($subscription['plan_name'] ?? 'LITE') ?></strong>.</p>
<?php if (!empty($blurb)): ?><p class="text-muted"><?= e($blurb) ?></p><?php endif; ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Your current usage</h2>
  <p class="mb-1">Locations: <strong><?= (int)$usage['locations_used'] ?> / <?= (int)$usage['plan']['max_locations'] < 0 ? '∞' : (int)$usage['plan']['max_locations'] ?></strong>
  · Staff profiles (you don't count): <strong><?= (int)$usage['sellers_used'] ?> / <?= (int)$usage['plan']['max_sellers'] < 0 ? '∞' : (int)$usage['plan']['max_sellers'] ?></strong>
  · Customers: <strong><?= (int)$usage['customers'] ?></strong></p>
  <p class="text-muted small mb-0">Upgrades apply immediately; downgrades take effect next billing cycle. Yearly billing = 2 months free.</p>
</div></div>
<div class="row g-3">
<?php $currentPlanId = (int)($subscription['plan_id'] ?? $usage['plan']['id'] ?? 0);
foreach ($plans as $plan): $suggested = $suggestedPlan && (int)$plan['id'] === (int)$suggestedPlan['id'];
  $current = (int)$plan['id'] === $currentPlanId; ?>
  <div class="col-md-4"><div class="card h-100 shadow-sm <?= $suggested ? 'border-primary border-2' : '' ?>"><div class="card-body d-flex flex-column">
    <?php if ($current): ?><span class="badge text-bg-secondary align-self-start mb-2">Your plan now</span>
    <?php elseif ($suggested): ?><span class="badge text-bg-primary align-self-start mb-2">Recommended for <?= e($label) ?></span><?php endif; ?>
    <h2 class="h5 fw-bold"><?= e($plan['name']) ?></h2>
    <p class="text-muted small"><?= e($plan['description']) ?></p>
    <div class="fs-3 fw-bold">$<?= e(number_format((float)$plan['price_monthly'], 2)) ?><span class="fs-6 text-muted">/mo</span></div>
    <p class="text-muted small flex-grow-1">or $<?= e(number_format((float)$plan['price_yearly'], 2)) ?>/year</p>
    <?php if ($current): ?>
    <button class="btn btn-secondary w-100" disabled aria-current="true">✓ Current plan</button>
    <p class="text-muted small text-center mt-2 mb-0">Change interval or coupon in <a href="/dashboard/billing">Billing</a>.</p>
    <?php elseif ($suggested): ?>
    <form method="post" action="/dashboard/upgrade/click">
      <?= csrf_field() ?><input type="hidden" name="feature" value="<?= e($feature) ?>">
      <button class="btn btn-primary w-100">Upgrade to <?= e($plan['name']) ?></button>
    </form>
    <?php else: ?>
    <a class="btn btn-outline-primary w-100" href="/dashboard/billing?plan=<?= e($plan['slug']) ?>">Choose <?= e($plan['name']) ?></a>
    <?php endif; ?>
  </div></div></div>
<?php endforeach; ?>
</div>
<p class="mt-3"><a href="/dashboard">← Back to dashboard</a></p>
