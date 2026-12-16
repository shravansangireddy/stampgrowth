<h1 class="h3 fw-bold">⭐ Customer feedback</h1>
<p class="text-muted">After each reward redemption customers rate their visit. 4–5 stars are routed to your Google review page;
1–3 stars stay private here and alert you.
<?php if ($googleReviewUrl): ?>Google review link: <a href="<?= e($googleReviewUrl) ?>" target="_blank" rel="noopener"><?= e($googleReviewUrl) ?></a>
<?php else: ?><strong>No Google review link set</strong> — add one in <a href="/dashboard/branding">Branding</a>.<?php endif; ?></p>
<div class="card border-0 shadow-sm mb-3"><div class="card-body d-flex gap-4">
  <div><div class="text-muted small">Average rating</div><div class="fs-3 fw-bold"><?= $avgRating ? e($avgRating) . ' ★' : '—' ?></div></div>
  <div><div class="text-muted small">Responses</div><div class="fs-3 fw-bold"><?= count($feedback) ?></div></div>
  <div><div class="text-muted small">Private (1–3★)</div><div class="fs-3 fw-bold"><?= count(array_filter($feedback, fn($f) => $f['is_private'])) ?></div></div>
</div></div>
<div class="card border-0 shadow-sm"><div class="card-body">
  <?php if ($feedback): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>When</th><th>Customer</th><th>Rating</th><th>Comment</th><th>Routing</th></tr></thead><tbody>
    <?php foreach ($feedback as $f): ?><tr>
      <td><?= e(time_ago($f['submitted_at'])) ?></td>
      <td><?= e($f['customer_name'] ?? '—') ?></td>
      <td><?= str_repeat('★', (int)$f['rating']) ?><?= str_repeat('☆', 5 - (int)$f['rating']) ?></td>
      <td><?= e($f['comment'] ?: '—') ?></td>
      <td><?php if ($f['is_private']): ?><span class="badge text-bg-danger">private</span>
          <?php elseif ($f['redirected_to_google']): ?><span class="badge text-bg-success">sent to Google</span>
          <?php else: ?><span class="badge text-bg-light">public</span><?php endif; ?></td>
    </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><p class="text-muted mb-0">No feedback yet — it arrives after reward redemptions.</p><?php endif; ?>
</div></div>
