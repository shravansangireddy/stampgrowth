<?php
$tracking = $tracking ?? ['ledger' => [], 'applications' => [], 'balance' => 0,
    'months_earned' => 0, 'months_applied' => 0, 'paid_conversions' => 0];
$statusBadge = [
    'pending-payment' => ['warning', 'Pending first payment'],
    'earned' => ['success', 'Earned'],
    'applying' => ['primary', 'Applying'],
    'applied' => ['secondary', 'Applied'],
    'expired' => ['dark', 'Expired'],
    'revoked' => ['danger', 'Revoked'],
];
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">🎁</span> Referrals</h1>
<p class="text-muted">Refer another business: <strong>they get 1 month free</strong> (trial extended by 30 days)
and <strong>you get 6 months free</strong> after they make their first package payment.
Free months are applied automatically at renewal — one month at a time as a $0 invoice.
Your customers can refer friends too — both sides earn bonus stamps.</p>

<?php if (!empty($referredBonus)): ?>
<div class="alert alert-success">
  🎉 <strong>You joined via referral<?php if (!empty($referredBonus['referrer_name'])): ?> from <?= e($referredBonus['referrer_name']) ?><?php endif; ?>:
  1 month free <?= $referredBonus['status'] === 'applied' ? 'applied' : 'pending' ?>.</strong>
  <?php if (!empty($referredBonus['trial_ends_at'])): ?>
  Your trial was extended by 30 days — first charge <?= e(date('M j, Y', strtotime($referredBonus['trial_ends_at']))) ?>.
  <?php else: ?>Your trial is extended by 30 days when you connect payment.<?php endif; ?>
</div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Your business referral link</h2>
  <div class="input-group">
    <input id="ref-link" class="form-control" readonly value="<?= e($referralUrl) ?>">
    <button class="btn btn-primary" onclick="navigator.clipboard.writeText(document.getElementById('ref-link').value);this.textContent='Copied!'">Copy link</button>
  </div>
  <p class="text-muted small mt-2 mb-0">Code: <code><?= e($referralCode) ?></code>
  · They get <strong>1 month free</strong> · You get <strong>6 months free</strong> after their first payment</p>
</div></div>

<div class="row g-3 mb-3">
  <?php foreach ([['Link clicks', $stats['clicks']], ['Business signups', $stats['signups']],
                  ['Paid conversions', $tracking['paid_conversions']],
                  ['Free months remaining', $tracking['balance']],
                  ['Free months earned', $tracking['months_earned']],
                  ['Free months applied', $tracking['months_applied']]] as [$label, $value]): ?>
  <div class="col-6 col-lg-2"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= e($label) ?></div><div class="fs-3 fw-bold"><?= e($value) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Bonus tracking</h2>
  <p class="text-muted small">One 6-month bonus per referred business, earned when they make their first
  package payment (after their trial). Credits expire 24 months after earning.</p>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Referred business</th><th>Signed up</th><th>First payment</th>
    <th>Bonus</th><th>Status</th><th>Months left</th><th>Expires</th></tr></thead><tbody>
    <?php foreach ($tracking['ledger'] as $row): [$cls, $label] = $statusBadge[$row['status']] ?? ['light', $row['status']]; ?>
    <tr>
      <td><strong><?= e($row['referred_name']) ?></strong>
        <?php if (!empty($row['referred_sub_status'])): ?><div class="text-muted small">subscription: <?= e(str_replace('_', ' ', $row['referred_sub_status'])) ?></div><?php endif; ?></td>
      <td><?= e(date('M j, Y', strtotime($row['referred_signup_at']))) ?></td>
      <td><?php if (!empty($row['first_payment_at'])): ?>
        <?= e(date('M j, Y', strtotime($row['first_payment_at']))) ?>
        <?php if ($row['first_payment_amount'] !== null): ?><div class="text-muted small"><?= e(money($row['first_payment_amount'])) ?></div><?php endif; ?>
        <?php else: ?><span class="text-muted">— waiting —</span><?php endif; ?></td>
      <td><?= (int)$row['months_total'] ?> months free</td>
      <td><span class="badge text-bg-<?= e($cls) ?>"><?= e($label) ?></span></td>
      <td><strong><?= (int)$row['months_remaining'] ?></strong></td>
      <td><?= !empty($row['expires_at']) ? e(date('M j, Y', strtotime($row['expires_at']))) : '—' ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$tracking['ledger']): ?>
    <tr><td colspan="7" class="text-muted">No referred businesses yet — share your link with a neighbouring shop.
    Their signup appears here as “Pending first payment”, then flips to “Earned” with 6 months when they first pay.</td></tr>
    <?php endif; ?>
  </tbody></table></div>

  <h2 class="h5 mt-4">Free-month history</h2>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Applied</th><th>From referral</th><th>Credit</th><th>Invoice</th><th>Free period</th></tr></thead><tbody>
    <?php foreach ($tracking['applications'] as $app): ?>
    <tr>
      <td><?= e(date('M j, Y', strtotime($app['created_at']))) ?></td>
      <td><?= e($app['referred_name']) ?></td>
      <td><?= (int)$app['months_applied'] ?> month · <?= e(money($app['amount_credited'])) ?></td>
      <td><?= $app['invoice_id'] ? '#' . (int)$app['invoice_id'] . ' ($0)' : '—' ?></td>
      <td><?= e(date('M j, Y', strtotime($app['period_start']))) ?> → <?= e(date('M j, Y', strtotime($app['period_end']))) ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$tracking['applications']): ?>
    <tr><td colspan="5" class="text-muted">No free months applied yet — earned months apply automatically at renewal.</td></tr>
    <?php endif; ?>
  </tbody></table></div>
</div></div>

<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Customer referrals</h2>
  <p class="text-muted small">Customers share their personal link from their wallet. When a friend collects their first stamp,
  both earn <?= (int)($business['referral_bonus_stamps'] ?? 1) ?> bonus stamp(s) — change this in Branding.</p>
  <?php if ($customerReferrals): ?><ul class="list-group list-group-flush">
    <?php foreach ($customerReferrals as $cr): ?><li class="list-group-item d-flex justify-content-between px-0">
      <span><?= e($cr['referrer_name']) ?> → <?= e($cr['referred_name']) ?></span>
      <span class="badge text-bg-<?= $cr['status'] === 'rewarded' ? 'success' : 'warning' ?>"><?= e($cr['status']) ?></span></li><?php endforeach; ?>
  </ul><?php else: ?><p class="text-muted mb-0">No customer referrals yet.</p><?php endif; ?>
</div></div>
