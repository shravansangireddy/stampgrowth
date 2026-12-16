<section class="container py-5 text-center" style="max-width:560px">
  <?php if ((int)$rating >= 4): ?>
  <div class="fs-1">🌟</div>
  <h1 class="h3 fw-bold">Thank you — <?= (int)$rating ?> stars!</h1>
  <p class="lead text-muted">Would you share that on Google? It helps <?= e($business['name']) ?> a lot.</p>
  <?php if ($googleUrl): ?>
  <a class="btn btn-primary btn-lg" href="<?= e($googleUrl) ?>" target="_blank" rel="noopener">Leave a Google review</a>
  <?php else: ?>
  <p class="text-muted">Your feedback has been saved — thank you!</p>
  <?php endif; ?>
  <?php else: ?>
  <div class="fs-1">💬</div>
  <h1 class="h3 fw-bold">Thank you for telling us</h1>
  <p class="lead text-muted">We have shared your feedback privately with <?= e($business['name']) ?> so they can make it right.</p>
  <?php endif; ?>
  <p class="mt-4"><a href="/wallet">Back to my wallet</a></p>
</section>
