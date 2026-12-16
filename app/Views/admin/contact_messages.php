<h1 class="h3 fw-bold">Contact messages</h1>
<?php foreach ($messages as $m): ?>
<div class="card border-0 shadow-sm mb-2"><div class="card-body">
  <div class="d-flex justify-content-between">
    <strong><?= e($m['subject'] ?: '(no subject)') ?></strong>
    <span class="badge text-bg-<?= $m['status'] === 'new' ? 'primary' : 'secondary' ?>"><?= e($m['status']) ?></span>
  </div>
  <div class="small text-muted"><?= e($m['name']) ?> · <?= e($m['email']) ?> · <?= e(time_ago($m['created_at'])) ?></div>
  <p class="mb-0 mt-2"><?= nl2br(e($m['message'])) ?></p>
</div></div>
<?php endforeach; ?>
<?php if (!$messages): ?><div class="alert alert-light border">No contact messages yet.</div><?php endif; ?>
