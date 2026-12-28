<section class="container py-5 text-center" style="max-width:560px">
  <div class="fs-1">🙏</div>
  <h1 class="h3 fw-bold">Thank you<?= !empty($rating) ? ' — ' . (int)$rating . ' star' . ((int)$rating === 1 ? '' : 's') . ' noted' : '' ?></h1>
  <?php if (!empty($hasComment)): ?>
  <p class="lead text-muted">Your comment went privately to the owner of <?= e($business['name']) ?>, and nowhere else.</p>
  <?php else: ?>
  <p class="lead text-muted">Your rating went privately to the owner of <?= e($business['name']) ?>.</p>
  <?php endif; ?>
  <?php if (!empty($googleUrl)): ?>
  <p class="text-muted">If you would also like to say it in public, a Google review in your own words helps
  other people decide — whatever you thought of the visit. Totally optional, and nothing rides on it.</p>
  <a class="btn btn-primary btn-lg" href="<?= e($googleUrl) ?>" target="_blank" rel="noopener">Leave a Google review</a>
  <?php endif; ?>
  <p class="mt-4"><a href="/wallet">Back to my wallet</a></p>
</section>
