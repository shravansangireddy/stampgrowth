<h1 class="h3 fw-bold">🔒 <?= e($label) ?></h1>
<p class="lead text-muted">This feature is available on
  <strong><?= e($suggestedPlan['name'] ?? 'a higher plan') ?></strong>
  <?php if ($suggestedPlan): ?>($<?= e(number_format((float)$suggestedPlan['price_monthly'], 2)) ?>/month)<?php endif; ?>.
  You are currently on <strong><?= e($subscription['plan_name'] ?? 'LITE') ?></strong>.</p>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Your current usage</h2>
  <p class="mb-1">Locations: <strong><?= (int)$usage['locations_used'] ?> / <?= (int)$usage['plan']['max_locations'] < 0 ? '∞' : (int)$usage['plan']['max_locations'] ?></strong>
  · Sellers: <strong><?= (int)$usage['sellers_used'] ?> / <?= (int)$usage['plan']['max_sellers'] < 0 ? '∞' : (int)$usage['plan']['max_sellers'] ?></strong>
  · Customers: <strong><?= (int)$usage['customers'] ?></strong></p>
  <p class="text-muted small mb-0">Upgrades apply immediately; downgrades take effect next billing cycle. Yearly billing = 2 months free.</p>
</div></div>
<div class="row g-3">
<?php foreach ($plans as $plan): $suggested = $suggestedPlan && (int)$plan['id'] === (int)$suggestedPlan['id']; ?>
  <div class="col-md-4"><div class="card h-100 shadow-sm <?= $suggested ? 'border-primary border-2' : '' ?>"><div class="card-body d-flex flex-column">
    <?php if ($suggested): ?><span class="badge text-bg-primary align-self-start mb-2">Recommended for <?= e($label) ?></span><?php endif; ?>
    <h2 class="h5 fw-bold"><?= e($plan['name']) ?></h2>
    <p class="text-muted small"><?= e($plan['description']) ?></p>
    <div class="fs-3 fw-bold">$<?= e(number_format((float)$plan['price_monthly'], 2)) ?><span class="fs-6 text-muted">/mo</span></div>
    <p class="text-muted small flex-grow-1">or $<?= e(number_format((float)$plan['price_yearly'], 2)) ?>/year</p>
    <?php if ($suggested): ?>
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
