<div class="d-flex justify-content-between flex-wrap gap-2">
  <h1 class="h3 fw-bold">Customers</h1>
  <form method="get" class="d-flex gap-2">
    <input name="q" value="<?= e($q) ?>" class="form-control" placeholder="Search name, email, phone, tag…">
    <button class="btn btn-outline-primary">Search</button>
  </form>
</div>
<div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table align-middle mb-0">
<thead><tr><th>Customer</th><th>Contact</th><th>Tags</th><th>Visits</th><th>Stamps</th><th>Rewards</th><th>Last visit</th><th></th></tr></thead><tbody>
<?php foreach ($customers as $c): ?>
<tr>
  <td><strong><?= e($c['name']) ?></strong><?php if ($c['birthday']): ?><div class="small text-muted">🎂 <?= e(date('M j', strtotime($c['birthday']))) ?></div><?php endif; ?></td>
  <td class="small"><?= e($c['email']) ?><br><?= e($c['phone']) ?></td>
  <td><?php foreach (array_filter(array_map('trim', explode(',', (string)$c['tags']))) as $tag): ?><span class="badge text-bg-light"><?= e($tag) ?></span> <?php endforeach; ?></td>
  <td><?= (int)$c['total_visits'] ?></td>
  <td><?= (int)$c['total_stamps'] ?></td>
  <td><?= (int)$c['available_rewards'] ?></td>
  <td><?= e($c['last_visit_at'] ? time_ago($c['last_visit_at']) : '—') ?></td>
  <td class="text-end"><button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#cust-<?= (int)$c['id'] ?>">Manage</button></td>
</tr>
<tr class="collapse" id="cust-<?= (int)$c['id'] ?>"><td colspan="8">
  <div class="row g-3">
    <div class="col-md-6">
      <form method="post" action="/dashboard/customers/<?= (int)$c['id'] ?>">
        <?= csrf_field() ?>
        <div class="mb-2"><label class="form-label small">Tags (comma separated)</label><input name="tags" class="form-control" value="<?= e($c['tags']) ?>" placeholder="vip, weekend"></div>
        <div class="mb-2"><label class="form-label small">Notes</label><textarea name="notes" class="form-control" rows="2"><?= e($c['notes']) ?></textarea></div>
        <button class="btn btn-primary btn-sm">Save tags &amp; notes</button>
      </form>
    </div>
    <div class="col-md-6">
      <form method="post" action="/dashboard/customers/<?= (int)$c['id'] ?>/adjust">
        <?= csrf_field() ?>
        <div class="row g-2">
          <div class="col-5"><label class="form-label small">Program</label>
            <select name="program_id" class="form-select"><?php foreach ($programs as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-3"><label class="form-label small">Stamps</label><input name="quantity" type="number" min="1" value="1" class="form-control"></div>
          <div class="col-4"><label class="form-label small">Reason *</label><input name="reason" class="form-control" required placeholder="e.g. Missed stamp yesterday"></div>
        </div>
        <button class="btn btn-warning btn-sm mt-2">Manual stamp adjust</button>
        <div class="form-text">Adjustments are audit-logged with your reason.</div>
      </form>
    </div>
  </div>
</td></tr>
<?php endforeach; ?>
<?php if (!$customers): ?><tr><td colspan="8" class="text-muted">No customers match. Share your join link: <a href="/b/<?= e($business['slug']) ?>">/b/<?= e($business['slug']) ?></a></td></tr><?php endif; ?>
</tbody></table>
</div></div>
