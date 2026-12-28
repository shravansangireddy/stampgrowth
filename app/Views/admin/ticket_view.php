<a href="/admin/tickets">← Ticket queue</a>
<h1 class="h3 fw-bold mt-2"><?= e($ticket['subject']) ?></h1>
<p class="text-muted">Ticket <?= e(\App\Services\SupportTicketService::number($ticket)) ?> · <?= e(\App\Services\SupportTicketService::categoryLabel($ticket['category'] ?? 'general')) ?> · <?= e($ticket['business_name'] ?? '') ?> · <?= e($ticket['user_name']) ?> (<?= e($ticket['user_email']) ?>) · <?= e($ticket['status']) ?> · priority <?= e($ticket['priority']) ?></p>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <?php foreach ($messages as $m): ?>
  <div class="border-bottom py-2 <?= $m['is_internal'] ? 'bg-warning-subtle px-2' : '' ?>">
    <strong><?= e($m['name']) ?></strong> <?= $m['is_internal'] ? '<span class="badge text-bg-warning">internal note</span>' : '' ?>
    <span class="text-muted small"><?= e(time_ago($m['created_at'])) ?></span>
    <p class="mb-0"><?= nl2br(e($m['body'])) ?></p>
  </div>
  <?php endforeach; ?>
</div></div>
<form method="post" action="/admin/tickets/<?= (int)$ticket['id'] ?>/reply" class="card border-0 shadow-sm p-3">
  <?= csrf_field() ?>
  <textarea name="body" rows="4" class="form-control mb-2" required placeholder="Reply to the customer (emailed automatically)…" aria-label="Reply to the customer (emailed automatically)"></textarea>
  <div class="d-flex gap-3 align-items-center flex-wrap">
    <select name="status" class="form-select" style="width:180px" aria-label="Status">
      <option value="pending">Pending (awaiting customer)</option>
      <option value="open">Open</option>
      <option value="closed">Closed</option>
    </select>
    <label class="form-check"><input type="checkbox" name="is_internal" value="1" class="form-check-input"> Internal note (not emailed)</label>
    <button class="btn btn-primary">Send reply</button>
  </div>
</form>
