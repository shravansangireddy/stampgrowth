<div class="d-flex justify-content-between flex-wrap gap-2">
  <h1 class="h3 fw-bold">Businesses</h1>
  <form method="get" class="d-flex gap-2"><input name="q" value="<?= e($q) ?>" class="form-control" placeholder="Search name, slug, owner email…"><button class="btn btn-outline-primary">Search</button></form>
</div>
<div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table align-middle mb-0">
<thead><tr><th>Business</th><th>Owner</th><th>Plan</th><th>Status</th><th>Customers</th><th>Locations</th><th>Joined</th></tr></thead><tbody>
<?php foreach ($businesses as $b): ?>
<tr>
  <td><a href="/admin/businesses/<?= (int)$b['id'] ?>"><strong><?= e($b['name']) ?></strong></a>
    <div class="small text-muted">/b/<?= e($b['slug']) ?> · code <?= e($b['business_code']) ?><?= $b['status'] === 'suspended' ? ' · <span class="badge text-bg-danger">suspended</span>' : '' ?></div></td>
  <td class="small"><?= e($b['owner_name']) ?><br><?= e($b['owner_email']) ?></td>
  <td><?= e($b['plan_name'] ?? '—') ?></td>
  <td><span class="badge text-bg-<?= ($b['sub_status'] ?? '') === 'active' ? 'success' : (($b['sub_status'] ?? '') === 'trialing' ? 'info' : 'warning') ?>"><?= e($b['sub_status'] ?? 'none') ?></span></td>
  <td><?= (int)$b['customers'] ?></td>
  <td><?= (int)$b['locations'] ?></td>
  <td><?= e(date('M j, Y', strtotime($b['created_at']))) ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$businesses): ?><tr><td colspan="7" class="text-muted">No businesses found.</td></tr><?php endif; ?>
</tbody></table>
</div></div>
