<div class="d-flex justify-content-between flex-wrap gap-2">
  <h1 class="h3 fw-bold">Businesses</h1>
  <form method="get" class="d-flex gap-2 flex-wrap">
    <select name="plan" class="form-select" style="width:auto" aria-label="Plan">
      <option value="">All plans</option>
      <?php foreach (($plans ?? []) as $p): ?><option value="<?= e($p['slug']) ?>" <?= ($plan ?? '') === $p['slug'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
    </select>
    <input name="q" value="<?= e($q) ?>" class="form-control" style="width:auto" placeholder="Search name, slug, owner email…" aria-label="Search name, slug, owner email">
    <button class="btn btn-outline-primary">Search</button>
    <a class="btn btn-outline-secondary" href="/admin/reviews">⭐ Reviews usage</a>
  </form>
</div>
<div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table align-middle mb-0">
<thead><tr><th>Business</th><th>Owner</th><th>Plan</th><th>Status</th><th>Site Audit</th><th>Customers</th><th>Locations</th><th>Joined</th></tr></thead><tbody>
<?php foreach ($businesses as $b): ?>
<tr>
  <td><a href="/admin/businesses/<?= (int)$b['id'] ?>"><strong><?= e($b['name']) ?></strong></a>
    <div class="small text-muted">/b/<?= e($b['slug']) ?> · code <?= e($b['business_code']) ?><?= $b['status'] === 'suspended' ? ' · <span class="badge text-bg-danger">suspended</span>' : '' ?></div></td>
  <td class="small"><?= e($b['owner_name']) ?><br><?= e($b['owner_email']) ?></td>
  <td><?= e($b['plan_name'] ?? '—') ?><?= ($b['plan_slug'] ?? '') === 'reviews' ? ' <span class="badge text-bg-primary">reviews only</span>' : '' ?></td>
  <td><span class="badge text-bg-<?= ($b['sub_status'] ?? '') === 'active' ? 'success' : (($b['sub_status'] ?? '') === 'trialing' ? 'info' : 'warning') ?>"><?= e($b['sub_status'] ?? 'none') ?></span></td>
  <td>
    <?php $saOn = !empty($b['site_audit_enabled']); ?>
    <span class="badge text-bg-<?= $saOn ? 'success' : 'secondary' ?>"><?= $saOn ? 'Enabled' : 'Off' ?></span>
    <form method="post" action="/admin/businesses/<?= (int)$b['id'] ?>/site-audit-toggle" class="d-inline">
      <?= csrf_field() ?><input type="hidden" name="enabled" value="<?= $saOn ? '0' : '1' ?>"><input type="hidden" name="return_to" value="list">
      <button class="btn btn-sm btn-outline-primary" style="min-height:44px" aria-label="<?= $saOn ? 'Disable' : 'Enable' ?> Site Audit for <?= e($b['name']) ?>"><?= $saOn ? 'Disable' : 'Enable' ?></button>
    </form>
  </td>
  <td><?= ($b['plan_slug'] ?? '') === 'reviews' ? ((int)$b['customers'] > 0 ? (int)$b['customers'] . ' <span class="text-muted small">kept, locked</span>' : '<span class="text-muted">—</span>') : (int)$b['customers'] ?></td>
  <td><?= (int)$b['locations'] ?></td>
  <td><?= e(date('M j, Y', strtotime($b['created_at']))) ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$businesses): ?><tr><td colspan="8" class="text-muted">No businesses found.</td></tr><?php endif; ?>
</tbody></table>
</div></div>
