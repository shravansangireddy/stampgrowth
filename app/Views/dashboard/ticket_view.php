<a href="/dashboard/support">← All tickets</a>
<h1 class="h3 fw-bold mt-2"><?= e($ticket['subject']) ?></h1>
<p class="text-muted">Ticket <?= e(\App\Services\SupportTicketService::number($ticket)) ?> · <?= e(\App\Services\SupportTicketService::categoryLabel($ticket['category'] ?? 'general')) ?> · <?= e($ticket['status']) ?> · priority <?= e($ticket['priority']) ?></p>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <?php foreach ($messages as $m): ?>
  <div class="border-bottom py-2">
    <strong><?= e($m['name']) ?></strong> <span class="text-muted small"><?= e(time_ago($m['created_at'])) ?></span>
    <p class="mb-0"><?= nl2br(e($m['body'])) ?></p>
  </div>
  <?php endforeach; ?>
</div></div>
<?php if ($ticket['status'] !== 'closed'): ?>
<form method="post" action="/dashboard/support/<?= (int)$ticket['id'] ?>/reply" class="card border-0 shadow-sm p-3">
  <?= csrf_field() ?>
  <textarea name="body" rows="4" class="form-control mb-2" required placeholder="Write a reply…" aria-label="Write a reply"></textarea>
  <button class="btn btn-primary align-self-start">Send reply</button>
</form>
<?php endif; ?>
