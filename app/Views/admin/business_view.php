<a href="/admin/businesses">← All businesses</a>
<h1 class="h3 fw-bold mt-2"><?= e($business['name']) ?> <?= $business['status'] === 'suspended' ? '<span class="badge text-bg-danger">suspended</span>' : '' ?></h1>
<p class="text-muted">Owner <?= e($business['owner_name']) ?> (<?= e($business['owner_email']) ?>) · /b/<?= e($business['slug']) ?> · code <?= e($business['business_code']) ?></p>
<div class="d-flex gap-2 flex-wrap mb-3">
  <form method="post" action="/admin/businesses/<?= (int)$business['id'] ?>/impersonate" onsubmit="return confirm('Impersonate this owner? Actions are audited.')"><?= csrf_field() ?><button class="btn btn-warning">👤 Impersonate owner</button></form>
  <form method="post" action="/admin/businesses/<?= (int)$business['id'] ?>/suspend" onsubmit="return confirm('<?= $business['status'] === 'suspended' ? 'Reactivate' : 'Suspend' ?> this business?')"><?= csrf_field() ?><button class="btn btn-outline-danger"><?= $business['status'] === 'suspended' ? 'Reactivate' : 'Suspend' ?></button></form>
  <form method="post" action="/admin/businesses/<?= (int)$business['id'] ?>/extend-trial" class="d-flex gap-2">
    <?= csrf_field() ?><input name="days" type="number" min="1" value="14" class="form-control" style="width:90px" aria-label="Days">
    <button class="btn btn-outline-primary">Extend trial (days)</button>
  </form>
  <a class="btn btn-outline-secondary" href="/b/<?= e($business['slug']) ?>" target="_blank">Public page</a>
</div>
<div class="row g-3">
  <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Subscription</h2>
    <?php if ($subscription): ?>
    <p class="mb-1">Plan <strong><?= e($subscription['plan_name']) ?></strong> (<?= e($subscription['billing_interval']) ?>)</p>
    <p class="mb-1">Status <span class="badge text-bg-info"><?= e($subscription['status']) ?></span></p>
    <p class="mb-1">Provider
      <?php $connected = \App\Services\TrialBillingService::connectedProvider($subscription); ?>
      <?php if (($subscription['payment_provider'] ?? '') === 'demo'): ?>
      <span class="badge text-bg-secondary">Legacy demo</span>
      <?php elseif ($connected === 'paypal'): ?>
      <span class="badge text-bg-primary">PayPal</span>
      <span class="small text-muted"><?= e($subscription['paypal_subscription_id'] ?? '') ?> <?= e($subscription['paypal_status'] ?? '') ?></span>
      <?php elseif ($connected === 'stripe'): ?>
      <span class="badge text-bg-dark">Stripe</span>
      <span class="small text-muted"><?= e($subscription['stripe_subscription_id'] ?? $subscription['stripe_customer_id'] ?? '') ?></span>
      <?php else: ?>
      <span class="badge text-bg-warning">None connected</span>
      <?php endif; ?></p>
    <p class="mb-1 small text-muted">Trial ends <?= e($subscription['trial_ends_at'] ?? '—') ?><br>Period ends <?= e($subscription['current_period_end'] ?? '—') ?></p>
    <?php else: ?><p class="text-muted">No subscription.</p><?php endif; ?>
    <hr>
    <p class="mb-0"><?= $stats['customers'] ?> customers · <?= $stats['stamps'] ?> stamps · <?= $stats['rewards'] ?> rewards redeemed</p>
  </div></div></div>
  <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Locations &amp; staff</h2>
    <ul class="list-group list-group-flush">
      <?php foreach ($locations as $l): ?><li class="list-group-item px-0">📍 <?= e($l['name']) ?> <span class="text-muted small"><?= e($l['city']) ?></span></li><?php endforeach; ?>
      <?php foreach ($staff as $s): ?><li class="list-group-item px-0">🧑 <?= e($s['name']) ?> <span class="badge text-bg-light"><?= e($s['role']) ?></span><div class="small text-muted"><?= e($s['email']) ?></div></li><?php endforeach; ?>
    </ul>
  </div></div></div>
  <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Invoices</h2>
    <ul class="list-group list-group-flush">
      <?php foreach ($invoices as $i): ?>
      <li class="list-group-item d-flex justify-content-between px-0"><span><?= e($i['description']) ?></span><strong><?= e(money($i['amount'], $i['currency'])) ?></strong></li>
      <?php endforeach; ?>
      <?php if (!$invoices): ?><li class="list-group-item px-0 text-muted">No invoices.</li><?php endif; ?>
    </ul>
  </div></div></div>
</div>

<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <h2 class="h5">Loyalty programs — stamps required</h2>
  <?php foreach (($programs ?? []) as $program): ?>
  <form method="post" action="/admin/businesses/<?= (int)$business['id'] ?>/program" class="row g-2 align-items-end mb-2">
    <?= csrf_field() ?>
    <input type="hidden" name="program_id" value="<?= (int)$program['id'] ?>">
    <div class="col-md-4"><label class="form-label small">Program</label>
      <div class="fw-semibold"><?= e($program['name']) ?> <span class="text-muted small">(<?= e($program['type']) ?> · <?= e($program['reward_description']) ?>)</span></div></div>
    <div class="col-md-3"><label class="form-label small">Stamps required (2–50)</label>
      <div class="d-flex gap-1 align-items-center flex-wrap">
        <?php foreach ([5, 8, 10, 12] as $preset): ?>
        <button type="button" class="btn btn-outline-primary btn-sm" onclick="this.closest('form').querySelector('[name=stamps_required]').value=<?= $preset ?>"><?= $preset ?></button>
        <?php endforeach; ?>
        <input name="stamps_required" type="number" min="2" max="50" step="1" required class="form-control" style="max-width:90px" value="<?= (int)$program['stamps_required'] ?>">
      </div></div>
    <div class="col-md-3 form-check form-switch pb-2">
      <input type="checkbox" name="milestone_push_enabled" value="1" class="form-check-input" id="admin-milestone-<?= (int)$program['id'] ?>" <?= !isset($program['milestone_push_enabled']) || $program['milestone_push_enabled'] ? 'checked' : '' ?>>
      <label class="form-check-label" for="admin-milestone-<?= (int)$program['id'] ?>">Milestone pushes</label>
    </div>
    <div class="col-md-2"><button class="btn btn-primary btn-sm w-100">Save</button></div>
  </form>
  <?php endforeach; ?>
  <?php if (empty($programs)): ?><p class="text-muted mb-0">No loyalty programs yet.</p><?php endif; ?>
  <p class="text-muted small mb-0">Changing the count preserves existing customers' progress; the reward triggers when the new count is reached, and milestone pushes fire at required−1 and required.</p>
</div></div>
