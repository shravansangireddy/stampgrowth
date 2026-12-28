<p><a href="/admin/crm">← Sales CRM</a></p>
<h1 class="h3 fw-bold"><?= e($lead['name']) ?></h1>
<p class="text-muted"><?= e($lead['business_name'] ?: '—') ?> · <?= e($lead['email']) ?> · <?= e($lead['phone'] ?: 'no phone') ?>
· Source: <?= e(str_replace('_', ' ', $lead['source'])) ?>
<?php if ($lead['linked_business']): ?>· Linked business: <a href="/b/<?= e($lead['linked_slug']) ?>" target="_blank"><?= e($lead['linked_business']) ?></a><?php endif; ?></p>
<div class="row g-3">
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Pipeline</h2>
  <form method="post" action="/admin/crm/<?= (int)$lead['id'] ?>">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Status</label>
      <select name="status" class="form-select" aria-label="Status">
        <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $lead['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
      </select></div>
    <div class="mb-2"><label class="form-label small">Business name</label>
      <input name="business_name" class="form-control" value="<?= e($lead['business_name']) ?>" aria-label="Business name"></div>
    <div class="mb-2"><label class="form-label small">Phone</label>
      <input name="phone" class="form-control" value="<?= e($lead['phone']) ?>" aria-label="Phone"></div>
    <div class="mb-2"><label class="form-label small">Assigned to</label>
      <select name="assigned_to" class="form-select" aria-label="Assigned to"><option value="">Unassigned</option>
        <?php foreach ($admins as $admin): ?><option value="<?= (int)$admin['id'] ?>" <?= (int)($lead['assigned_to'] ?? 0) === (int)$admin['id'] ? 'selected' : '' ?>><?= e($admin['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="mb-3"><label class="form-label small">Next follow-up</label>
      <input name="next_follow_up_at" type="datetime-local" class="form-control"
             value="<?= $lead['next_follow_up_at'] ? e(date('Y-m-d\TH:i', strtotime($lead['next_follow_up_at']))) : '' ?>" aria-label="Next follow-up"></div>
    <button class="btn btn-primary">Save</button>
  </form>
  <form method="post" action="/admin/crm/<?= (int)$lead['id'] ?>/delete" class="mt-3"
        onsubmit="return confirm('Delete this lead?')"><?= csrf_field() ?>
    <button class="btn btn-outline-danger btn-sm">Delete lead</button></form>
  <?php if (!empty($lead['notes'])): ?><hr><h3 class="h6">Original note</h3><p class="small"><?= nl2br(e($lead['notes'])) ?></p><?php endif; ?>
</div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Notes</h2>
  <form method="post" action="/admin/crm/<?= (int)$lead['id'] ?>/notes" class="mb-3">
    <?= csrf_field() ?>
    <textarea name="note" class="form-control" rows="3" placeholder="Call notes, objections, next steps…" required aria-label="Call notes, objections, next steps"></textarea>
    <button class="btn btn-primary btn-sm mt-2">Add note</button>
  </form>
  <?php if ($notes): ?><ul class="list-group list-group-flush">
    <?php foreach ($notes as $note): ?><li class="list-group-item px-0">
      <div><?= nl2br(e($note['note'])) ?></div>
      <div class="text-muted small"><?= e($note['user_name'] ?? 'Admin') ?> · <?= e(time_ago($note['created_at'])) ?></div>
    </li><?php endforeach; ?>
  </ul><?php else: ?><p class="text-muted mb-0">No notes yet.</p><?php endif; ?>
</div></div></div>
</div>
