<h1 class="h3 fw-bold">Rewards</h1>
<div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table align-middle mb-0">
<thead><tr><th>Code</th><th>Reward</th><th>Customer</th><th>Status</th><th>Issued</th><th>Expires</th><th></th></tr></thead><tbody>
<?php foreach ($rewards as $r): ?>
<tr>
  <td><code><?= e($r['code']) ?></code></td>
  <td><?= e($r['description']) ?></td>
  <td><?= e($r['customer_name']) ?></td>
  <td><span class="badge text-bg-<?= $r['status'] === 'available' ? 'success' : ($r['status'] === 'redeemed' ? 'secondary' : 'danger') ?>"><?= e($r['status']) ?></span></td>
  <td><?= e(date('M j, Y', strtotime($r['created_at']))) ?></td>
  <td><?= e($r['expires_at'] ? date('M j, Y', strtotime($r['expires_at'])) : '—') ?></td>
  <td class="text-end"><?php if ($r['status'] === 'available'): ?>
    <form method="post" action="/dashboard/rewards/<?= (int)$r['id'] ?>/redeem" onsubmit="return confirm('Redeem this reward?')"><?= csrf_field() ?><button class="btn btn-sm btn-success">Redeem</button></form>
  <?php endif; ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$rewards): ?><tr><td colspan="7" class="text-muted">No rewards issued yet — they appear automatically when a card fills up.</td></tr><?php endif; ?>
</tbody></table>
</div></div>
