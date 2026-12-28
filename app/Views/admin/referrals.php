<?php
$statusBadge = [
    'pending-payment' => ['warning', 'Pending first payment'],
    'earned' => ['success', 'Earned'],
    'applying' => ['primary', 'Applying'],
    'applied' => ['secondary', 'Applied'],
    'expired' => ['dark', 'Expired'],
    'revoked' => ['danger', 'Revoked'],
];
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">🎁</span> Referral bonuses</h1>
<p class="text-muted">Referrer earns <strong>6 months free</strong> after the referred business's first package
payment; referred business gets <strong>1 month free</strong> as a 30-day trial extension.
Credits expire 24 months after earning. Adjust/revoke/apply actions are audit-logged.</p>

<div class="row g-3 mb-3">
  <?php foreach ([['Pending first payment', $totals['pending']],
                  ['Months earned', $totals['earned_months']],
                  ['Months remaining', $totals['remaining']],
                  ['Months applied', $totals['applied_months']]] as [$label, $value]): ?>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= e($label) ?></div><div class="fs-3 fw-bold"><?= e($value) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Bonus ledger</h2>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Type</th><th>Referrer → Referred</th><th>Signup</th><th>First payment</th>
    <th>Months</th><th>Status</th><th>Expires</th><th style="min-width:340px">Actions</th></tr></thead><tbody>
    <?php foreach ($ledger as $row): [$cls, $label] = $statusBadge[$row['status']] ?? ['light', $row['status']]; ?>
    <tr>
      <td><span class="badge text-bg-<?= $row['type'] === 'referrer_6mo' ? 'success' : 'info' ?>">
        <?= $row['type'] === 'referrer_6mo' ? 'Referrer 6 mo' : 'Referred 1 mo' ?></span></td>
      <td><strong><?= e($row['referrer_name'] ?? '—') ?></strong> → <?= e($row['referred_name']) ?>
        <div class="text-muted small">beneficiary: <?= e($row['beneficiary_name']) ?></div>
        <?php if (!empty($row['note'])): ?><div class="text-muted small"><?= e($row['note']) ?></div><?php endif; ?></td>
      <td><?= e(date('M j, Y', strtotime($row['referred_signup_at']))) ?></td>
      <td><?php if (!empty($row['first_payment_at'])): ?>
        <?= e(date('M j, Y', strtotime($row['first_payment_at']))) ?>
        <?php if ($row['first_payment_amount'] !== null): ?><div class="text-muted small"><?= e(money($row['first_payment_amount'])) ?></div><?php endif; ?>
        <?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
      <td><strong><?= (int)$row['months_remaining'] ?></strong> / <?= (int)$row['months_total'] ?> left</td>
      <td><span class="badge text-bg-<?= e($cls) ?>"><?= e($label) ?></span></td>
      <td><?= !empty($row['expires_at']) ? e(date('M j, Y', strtotime($row['expires_at']))) : '—' ?></td>
      <td>
        <form method="post" action="/admin/referrals/<?= (int)$row['id'] ?>/adjust" class="d-flex gap-1 mb-1">
          <?= csrf_field() ?>
          <input name="delta_months" type="number" min="-24" max="24" class="form-control form-control-sm" placeholder="+/- mo" style="width:80px" required aria-label="+/- mo">
          <input name="note" class="form-control form-control-sm" placeholder="Reason" aria-label="Reason">
          <button class="btn btn-sm btn-outline-primary">Adjust</button>
        </form>
        <div class="d-flex gap-1">
          <?php if ($row['type'] === 'referrer_6mo' && (int)$row['months_remaining'] > 0): ?>
          <form method="post" action="/admin/referrals/<?= (int)$row['id'] ?>/apply">
            <?= csrf_field() ?><button class="btn btn-sm btn-outline-success">Apply 1 month now</button>
          </form>
          <?php endif; ?>
          <?php if (!in_array($row['status'], ['revoked', 'expired'], true)): ?>
          <form method="post" action="/admin/referrals/<?= (int)$row['id'] ?>/revoke"
                onsubmit="return confirm('Revoke unapplied months for this bonus?')">
            <?= csrf_field() ?><input type="hidden" name="note" value="revoked by admin">
            <button class="btn btn-sm btn-outline-danger">Revoke</button>
          </form>
          <?php endif; ?>
        </div>
      </td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$ledger): ?>
    <tr><td colspan="8" class="text-muted">No referral bonuses yet. Rows appear when a business signs up via a referral link.</td></tr>
    <?php endif; ?>
  </tbody></table></div>
</div></div>

<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Credit applications</h2>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Applied</th><th>Business</th><th>Credit</th><th>Provider</th><th>Invoice</th><th>Free period</th><th>Note</th></tr></thead><tbody>
    <?php foreach ($applications as $app): ?>
    <tr>
      <td><?= e(date('M j, Y', strtotime($app['created_at']))) ?></td>
      <td><?= e($app['business_name']) ?></td>
      <td><?= (int)$app['months_applied'] ?> month · <?= e(money($app['amount_credited'])) ?></td>
      <td><?= e($app['provider'] ?? '—') ?></td>
      <td><?= $app['invoice_id'] ? '#' . (int)$app['invoice_id'] . ' ($0)' : '—' ?></td>
      <td><?= e(date('M j, Y', strtotime($app['period_start']))) ?> → <?= e(date('M j, Y', strtotime($app['period_end']))) ?></td>
      <td class="small text-muted"><?= e($app['note'] ?? '') ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$applications): ?>
    <tr><td colspan="7" class="text-muted">No free months applied yet.</td></tr>
    <?php endif; ?>
  </tbody></table></div>
</div></div>
