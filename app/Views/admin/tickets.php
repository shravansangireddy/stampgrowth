<h1 class="h3 fw-bold">Support tickets</h1>
<p class="text-muted">PREMIUM businesses are queued first, then by priority and age.</p>
<form method="get" action="/admin/tickets" class="d-flex gap-2 mb-3">
  <label class="visually-hidden" for="admin-ticket-status">Status</label>
  <select name="status" id="admin-ticket-status" class="form-select" style="width:auto" onchange="this.form.submit()">
    <option value="">All statuses</option>
    <?php foreach (['open','pending','closed'] as $st): ?><option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?>
  </select>
  <label class="visually-hidden" for="admin-ticket-category">Category</label>
  <select name="category" id="admin-ticket-category" class="form-select" style="width:auto" onchange="this.form.submit()">
    <option value="">All categories</option>
    <?php foreach ($categories as $key => $label): ?><option value="<?= e($key) ?>" <?= $category === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
  </select>
  <noscript><button class="btn btn-outline-primary">Filter</button></noscript>
</form>
<div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table align-middle mb-0">
<thead><tr><th>Number</th><th>Subject</th><th>Category</th><th>Business</th><th>Plan</th><th>Priority</th><th>Status</th><th>Age</th></tr></thead><tbody>
<?php foreach ($tickets as $t): ?>
<tr>
  <td><?= e(\App\Services\SupportTicketService::number($t)) ?></td>
  <td><a href="/admin/tickets/<?= (int)$t['id'] ?>"><strong><?= e($t['subject']) ?></strong></a><div class="small text-muted"><?= e($t['user_name']) ?></div></td>
  <td><?= e(\App\Services\SupportTicketService::categoryLabel($t['category'] ?? 'general')) ?></td>
  <td><?= e($t['business_name'] ?? '—') ?></td>
  <td><?php if (($t['plan_slug'] ?? '') === 'premium'): ?><span class="badge text-bg-warning text-dark">PREMIUM</span><?php else: ?><?= e($t['plan_slug'] ?? '—') ?><?php endif; ?></td>
  <td><span class="badge text-bg-<?= in_array($t['priority'], ['urgent','high']) ? 'danger' : 'secondary' ?>"><?= e($t['priority']) ?></span></td>
  <td><span class="badge text-bg-<?= $t['status'] === 'closed' ? 'secondary' : 'success' ?>"><?= e($t['status']) ?></span></td>
  <td><?= e(time_ago($t['created_at'])) ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$tickets): ?><tr><td colspan="8" class="text-muted">No tickets. 🎉</td></tr><?php endif; ?>
</tbody></table>
</div></div>
