<h1 class="h3 fw-bold">Support tickets</h1>
<p class="text-muted">PREMIUM businesses are queued first, then by priority and age.</p>
<div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table align-middle mb-0">
<thead><tr><th>#</th><th>Subject</th><th>Business</th><th>Plan</th><th>Priority</th><th>Status</th><th>Age</th></tr></thead><tbody>
<?php foreach ($tickets as $t): ?>
<tr>
  <td><?= (int)$t['id'] ?></td>
  <td><a href="/admin/tickets/<?= (int)$t['id'] ?>"><strong><?= e($t['subject']) ?></strong></a><div class="small text-muted"><?= e($t['user_name']) ?></div></td>
  <td><?= e($t['business_name'] ?? '—') ?></td>
  <td><?php if (($t['plan_slug'] ?? '') === 'premium'): ?><span class="badge text-bg-warning text-dark">PREMIUM</span><?php else: ?><?= e($t['plan_slug'] ?? '—') ?><?php endif; ?></td>
  <td><span class="badge text-bg-<?= in_array($t['priority'], ['urgent','high']) ? 'danger' : 'secondary' ?>"><?= e($t['priority']) ?></span></td>
  <td><span class="badge text-bg-<?= $t['status'] === 'closed' ? 'secondary' : 'success' ?>"><?= e($t['status']) ?></span></td>
  <td><?= e(time_ago($t['created_at'])) ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$tickets): ?><tr><td colspan="7" class="text-muted">No tickets. 🎉</td></tr><?php endif; ?>
</tbody></table>
</div></div>
