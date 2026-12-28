<h1 class="h3 fw-bold"><span aria-hidden="true">📖</span> Your results story</h1>
<p class="text-muted">Auto-built from your real loyalty data. Edit it, approve it, and it can appear as a testimonial on our site.</p>
<div class="row g-3 mb-3">
  <?php foreach ([
    ['Repeat-visit rate (30d)', $metrics['last_30d']['repeat_rate'] . '%'],
    ['Change vs first 30d', ($metrics['repeat_rate_change'] >= 0 ? '+' : '') . $metrics['repeat_rate_change'] . ' pts'],
    ['Rewards redeemed', $metrics['rewards_redeemed']],
    ['Active customers (30d)', $metrics['active_customers_30d']],
    ['Total stamps', $metrics['stamps_total']],
    ['Avg visits / customer (30d)', $metrics['last_30d']['avg_visits']],
  ] as [$label, $value]): ?>
  <div class="col-6 col-lg-2"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= e($label) ?></div><div class="fs-4 fw-bold"><?= e($value) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>
<div class="card border-0 shadow-sm"><div class="card-body">
  <?php if ($caseStudy): ?>
  <p>Status: <span class="badge text-bg-<?= $caseStudy['status'] === 'published' ? 'success' : ($caseStudy['status'] === 'pending' ? 'warning' : 'secondary') ?>"><?= e($caseStudy['status']) ?></span>
  <?php if ($caseStudy['status'] === 'published'): ?> — live as a testimonial 🎉<?php endif; ?></p>
  <?php endif; ?>
  <form method="post" action="/dashboard/case-study">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Headline</label>
      <input name="title" class="form-control" value="<?= e($caseStudy['title'] ?? ('How ' . $business['name'] . ' grew repeat visits')) ?>" aria-label="Headline"></div>
    <div class="mb-3"><label class="form-label small">Your story</label>
      <textarea name="summary" class="form-control" rows="5" aria-label="Your story"><?= e($summary) ?></textarea></div>
    <div class="d-flex gap-2 flex-wrap">
      <button class="btn btn-outline-primary" name="approve" value="">Save draft</button>
      <button class="btn btn-primary" name="approve" value="1">Approve &amp; submit as testimonial</button>
    </div>
  </form>
</div></div>
