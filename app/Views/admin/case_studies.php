<h1 class="h3 fw-bold"><span aria-hidden="true">📖</span> Case studies</h1>
<p class="text-muted">Owner-approved results stories. Publish to show them as testimonials on the home page.</p>
<?php foreach ($studies as $study): $metrics = json_decode($study['metrics_json'] ?? '', true) ?: []; ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 mb-1"><?= e($study['title']) ?></h2>
    <span class="badge text-bg-<?= $study['status'] === 'published' ? 'success' : ($study['status'] === 'pending' ? 'warning' : 'secondary') ?>"><?= e($study['status']) ?></span>
  </div>
  <p class="text-muted small mb-2"><?= e($study['business_name']) ?>
    <?php if ($metrics): ?>· Repeat rate <?= e($metrics['last_30d']['repeat_rate'] ?? '—') ?>%
    · <?= e($metrics['rewards_redeemed'] ?? 0) ?> rewards redeemed
    · <?= e($metrics['active_customers_30d'] ?? 0) ?> active customers<?php endif; ?></p>
  <p><?= e($study['summary']) ?></p>
  <form method="post" action="/admin/case-studies/<?= (int)$study['id'] ?>" class="d-flex gap-2">
    <?= csrf_field() ?>
    <?php if ($study['status'] !== 'published'): ?>
    <button class="btn btn-success btn-sm" name="action" value="approve">Approve &amp; publish</button>
    <?php else: ?>
    <button class="btn btn-outline-warning btn-sm" name="action" value="unpublish">Unpublish</button>
    <?php endif; ?>
    <button class="btn btn-outline-danger btn-sm" name="action" value="reject">Reject</button>
  </form>
</div></div>
<?php endforeach; ?>
<?php if (!$studies): ?><p class="text-muted">No case studies yet — owners generate them from Dashboard → Results story.</p><?php endif; ?>
