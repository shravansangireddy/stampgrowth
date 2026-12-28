<div class="d-flex justify-content-between flex-wrap gap-2">
  <h1 class="h3 fw-bold">Activity / audit logs</h1>
  <form method="get" class="d-flex gap-2"><input name="action" value="<?= e($action) ?>" class="form-control" placeholder="Filter action, e.g. stamp" aria-label="Filter action, e.g. stamp"><button class="btn btn-outline-primary">Filter</button></form>
</div>
<div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table table-sm align-middle mb-0">
<thead><tr><th>When</th><th>Action</th><th>Business</th><th>User</th><th>Entity</th><th>IP</th><th>Details</th></tr></thead><tbody>
<?php foreach ($logs as $log): ?>
<tr>
  <td class="small"><?= e($log['created_at']) ?></td>
  <td><code><?= e($log['action']) ?></code></td>
  <td><?= e($log['business_name'] ?? '—') ?></td>
  <td><?= e($log['user_name'] ?? 'system') ?></td>
  <td class="small"><?= e(trim(($log['entity_type'] ?? '') . ' #' . ($log['entity_id'] ?? ''))) ?></td>
  <td class="small"><?= e($log['ip']) ?></td>
  <td class="small text-break" style="max-width:280px"><?= e($log['details_json']) ?></td>
</tr>
<?php endforeach; ?>
<?php if (!$logs): ?><tr><td colspan="7" class="text-muted">No log entries match.</td></tr><?php endif; ?>
</tbody></table>
</div></div>
