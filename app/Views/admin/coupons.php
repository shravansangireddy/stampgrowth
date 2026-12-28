<h1 class="h3 fw-bold">Coupons</h1>
<div class="row g-3">
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Create / update coupon</h2>
  <form method="post" action="/admin/coupons">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Code</label><input name="code" class="form-control text-uppercase" required placeholder="WELCOME20" aria-label="Code"></div>
    <div class="row">
      <div class="col-6 mb-2"><label class="form-label small">Discount %</label><input name="discount_percent" type="number" min="1" max="100" class="form-control" aria-label="Discount %"></div>
      <div class="col-6 mb-2"><label class="form-label small">Amount off $</label><input name="amount_off" type="number" step="0.01" min="0" class="form-control" aria-label="Amount off $"></div>
    </div>
    <div class="row">
      <div class="col-6 mb-2"><label class="form-label small">Duration</label>
        <select name="duration" class="form-select" aria-label="Duration"><option value="once">Once</option><option value="repeating">Repeating</option><option value="forever">Forever</option></select></div>
      <div class="col-6 mb-2"><label class="form-label small">Max redemptions</label><input name="max_redemptions" type="number" min="1" class="form-control" aria-label="Max redemptions"></div>
    </div>
    <div class="mb-2"><label class="form-label small">Expires</label><input name="expires_at" type="datetime-local" class="form-control" aria-label="Expires"></div>
    <div class="form-check mb-2"><input type="checkbox" name="is_active" value="1" class="form-check-input" id="coupon-active" checked><label class="form-check-label" for="coupon-active">Active</label></div>
    <div class="form-check mb-2"><input type="checkbox" name="is_founding" value="1" class="form-check-input" id="coupon-founding"><label class="form-check-label" for="coupon-founding">Founding-member offer (seats = max redemptions, shown on pricing)</label></div>
    <div class="mb-3"><label class="form-label small">Founding label</label><input name="founding_label" class="form-control" placeholder="Founding members" aria-label="Founding label"></div>
    <button class="btn btn-primary w-100">Save coupon</button>
    <div class="form-text">Create the matching coupon in Stripe too for live checkout discounts.</div>
  </form>
</div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table align-middle mb-0"><thead><tr><th>Code</th><th>Discount</th><th>Duration</th><th>Redeemed</th><th>Expires</th><th>Active</th><th></th></tr></thead><tbody>
<?php foreach ($coupons as $c): ?>
<tr><td><code><?= e($c['code']) ?></code><?= !empty($c['is_founding']) ? ' <span class="badge text-bg-warning">founding</span>' : '' ?></td>
<td><?= $c['discount_percent'] ? (int)$c['discount_percent'] . '%' : money($c['amount_off'] ?? 0) ?></td>
<td><?= e($c['duration']) ?></td><td><?= (int)$c['times_redeemed'] ?><?= $c['max_redemptions'] ? ' / ' . (int)$c['max_redemptions'] : '' ?></td>
<td><?= e($c['expires_at'] ? date('M j, Y', strtotime($c['expires_at'])) : '—') ?></td>
<td><?= $c['is_active'] ? '✓' : '✗' ?></td>
<td class="text-end"><form method="post" action="/admin/coupons/<?= (int)$c['id'] ?>/delete" onsubmit="return confirm('Delete this coupon?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
<?php endforeach; ?>
<?php if (!$coupons): ?><tr><td colspan="7" class="text-muted">No coupons yet.</td></tr><?php endif; ?>
</tbody></table>
</div></div></div>
</div>
