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
    <?php if (!empty($subscription['pending_plan_id'])): ?>
    <p class="mb-1"><span class="badge text-bg-info">Downgrade scheduled</span>
    <span class="small">plan #<?= (int)$subscription['pending_plan_id'] ?> (<?= e($subscription['pending_billing_interval'] ?? '') ?>)
    from <?= e($subscription['pending_effective_at'] ?? 'period end') ?></span></p>
    <?php endif; ?>
    <?php foreach (($duplicateSubscriptions ?? []) as $dup): ?>
    <div class="alert alert-danger small py-2">⚠️ Duplicate Stripe subscription flagged
    (<?= e($dup['status']) ?>): <?= e($dup['duplicate_stripe_subscription_id']) ?>
    alongside <?= e($dup['existing_stripe_subscription_id'] ?? '') ?> via <?= e($dup['source'] ?? '') ?>.
    Not auto-cancelled — check Stripe and cancel the wrong one manually.</div>
    <?php endforeach; ?>
    <?php else: ?><p class="text-muted">No subscription.</p><?php endif; ?>
    <hr>
    <p class="mb-0"><?= (int)$stats['customers'] ?> customer<?= (int)$stats['customers'] === 1 ? '' : 's' ?> · <?= (int)$stats['stamps'] ?> stamp<?= (int)$stats['stamps'] === 1 ? '' : 's' ?> · <?= (int)$stats['rewards'] ?> reward<?= (int)$stats['rewards'] === 1 ? '' : 's' ?> redeemed</p>
  </div></div></div>
  <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Website Site Audit</h2>
    <?php $saOn = !empty($business['site_audit_enabled']);
          $saSub = $subscription && in_array(strtolower((string)$subscription['status']), ['active', 'trialing'], true); ?>
    <p class="mb-1">Super Admin switch <span class="badge text-bg-<?= $saOn ? 'success' : 'secondary' ?>"><?= $saOn ? 'Enabled' : 'Off (default)' ?></span></p>
    <p class="mb-1">Subscription <span class="badge text-bg-<?= $saSub ? 'success' : 'warning' ?>"><?= $subscription ? e($subscription['status']) : 'none' ?></span></p>
    <p class="small text-muted">The owner can use Site Audit only when both are on: this switch <em>and</em> an active or trialing subscription. Enabling here does not change billing.</p>
    <form method="post" action="/admin/businesses/<?= (int)$business['id'] ?>/site-audit-toggle">
      <?= csrf_field() ?><input type="hidden" name="enabled" value="<?= $saOn ? '0' : '1' ?>">
      <button class="btn <?= $saOn ? 'btn-outline-danger' : 'btn-primary' ?> w-100" style="min-height:44px"><?= $saOn ? 'Disable Site Audit for this business' : 'Enable Site Audit for this business' ?></button>
    </form>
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

<?php $rv = $reviews ?? []; ?>
<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 fw-bold"><span aria-hidden="true">⭐</span> Reviews usage</h2>
    <a class="small" href="/review/<?= e($business['slug']) ?>" target="_blank" rel="noopener">/review/<?= e($business['slug']) ?></a>
  </div>
  <div class="row g-3 text-center my-1">
    <?php foreach ([
      ['Asks 30d / all', (int)($rv['asks_30'] ?? 0) . ' / ' . (int)($rv['asks_total'] ?? 0)],
      ['Google clicks 30d / all', (int)($rv['clicks_30'] ?? 0) . ' / ' . (int)($rv['clicks_total'] ?? 0)],
      ['Private notes', (int)($rv['feedback_total'] ?? 0) . ' (' . (int)($rv['feedback_low'] ?? 0) . ' at 1–3★)'],
      ['Open alerts', (int)($rv['alerts_open'] ?? 0)],
      ['Snapshots', (int)($rv['snapshots'] ?? 0)],
      ['Google reviews stored', (int)($rv['google_reviews'] ?? 0)],
    ] as [$label, $value]): ?>
    <div class="col-6 col-lg-2"><div class="border rounded p-2">
      <div class="text-muted small"><?= e($label) ?></div><strong><?= e($value) ?></strong></div></div>
    <?php endforeach; ?>
  </div>
  <table class="table table-sm align-middle mb-0"><tbody>
    <tr><th scope="row" style="width:220px">Google link</th>
      <td><?= !empty($rv['place_id_set']) ? '✅ Place ID set' : (!empty($rv['review_link_set']) ? '🔗 Review link only — Places checks need a Place ID' : '<span class="text-danger">Not set, so the page can only take private notes</span>') ?></td></tr>
    <tr><th scope="row">Alerts</th><td><?= !empty($rv['alerts_on']) ? 'Email on (' . e(str_replace('_', ' ', $rv['alert_delivery'] ?? 'instant')) . ')' : 'Email off' ?>
      <?php if (!empty($rv['last_polled_at'])): ?>· listing last polled <?= e(date('M j, Y g:i a', strtotime($rv['last_polled_at']))) ?><?= (int)($rv['poll_failures'] ?? 0) ? ' · ' . (int)$rv['poll_failures'] . ' consecutive failures' : '' ?><?php endif; ?></td></tr>
    <tr><th scope="row">Google monitoring</th><td><?= !empty($rv['google_status']) ? e($rv['google_status']) : 'Not connected' ?>
      <span class="text-muted small"><?= \App\Services\GoogleBusinessService::isConfigured() ? '' : '(platform still waiting on Google approval)' ?></span></td></tr>
    <tr><th scope="row">AI reply drafts</th><td><?= (int)($rv['ai_limit'] ?? 0) > 0 ? (int)($rv['ai_used'] ?? 0) . ' of ' . (int)$rv['ai_limit'] . ' this month' : 'Not in this plan' ?></td></tr>
    <tr><th scope="row">Last review activity</th><td><?= !empty($rv['last_activity']) ? e(date('M j, Y g:i a', strtotime($rv['last_activity']))) . ' (' . e(time_ago($rv['last_activity'])) . ')' : 'Nothing yet' ?></td></tr>
    <?php if (($subscription['plan_slug'] ?? '') === 'reviews'): ?>
    <tr><th scope="row">Stamp card</th><td>Not in REVIEWS.
      <?= (int)$stats['customers'] > 0 ? (int)$stats['customers'] . ' customers, ' . (int)$stats['stamps'] . ' stamps and the programs below are kept and locked; an upgrade to GROWTH or PREMIUM brings them back.' : 'This shop has never had one.' ?></td></tr>
    <?php endif; ?>
  </tbody></table>
  <?php if (!empty($rv['changes'])): ?>
  <h3 class="h6 fw-bold mt-3">Plan history <span class="text-muted small">(recorded from build 20261220e)</span></h3>
  <ul class="list-group list-group-flush small">
    <?php foreach ($rv['changes'] as $m): ?>
    <li class="list-group-item px-0"><?= e(date('M j, Y', strtotime($m['created_at']))) ?> —
      <?= e($m['from_slug'] ? strtoupper($m['from_slug']) : 'new') ?> → <strong><?= e(strtoupper($m['to_slug'])) ?></strong>
      <span class="text-muted"><?= e(\App\Services\AdminReviewsService::CHANGE_LABELS[$m['change_type']] ?? $m['change_type']) ?> · <?= e($m['billing_interval'] ?? '') ?> · <?= e($m['source']) ?></span></li>
    <?php endforeach; ?>
  </ul>
  <?php endif; ?>
  <p class="text-muted small mb-0 mt-2">Clicks aren't reviews. Private feedback and review text aren't shown here.</p>
</div></div>

<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <h2 class="h5">Loyalty programs — stamps required<?= ($subscription['plan_slug'] ?? '') === 'reviews' ? ' <span class="badge text-bg-warning">locked on REVIEWS</span>' : '' ?></h2>
  <?php foreach (($programs ?? []) as $program): ?>
  <form method="post" action="/admin/businesses/<?= (int)$business['id'] ?>/program" class="row g-2 align-items-end mb-2">
    <?= csrf_field() ?>
    <input type="hidden" name="program_id" value="<?= (int)$program['id'] ?>">
    <div class="col-md-4"><label class="form-label small">Program</label>
      <div class="fw-semibold"><?= e($program['name']) ?> <span class="text-muted small">(<?= e($program['type']) ?> · <?= e($program['reward_description']) ?>)</span></div></div>
    <div class="col-md-3"><label class="form-label small" for="stamps-required-<?= (int)$program['id'] ?>">Stamps required (2–50)</label>
      <div class="d-flex gap-1 align-items-center flex-wrap">
        <?php foreach ([5, 8, 10, 12] as $preset): ?>
        <button type="button" class="btn btn-outline-primary btn-sm" onclick="this.closest('form').querySelector('[name=stamps_required]').value=<?= $preset ?>"><?= $preset ?></button>
        <?php endforeach; ?>
        <input id="stamps-required-<?= (int)$program['id'] ?>" name="stamps_required" type="number" min="2" max="50" step="1" required class="form-control" style="max-width:90px" value="<?= (int)$program['stamps_required'] ?>">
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
