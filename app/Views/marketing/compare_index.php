<section class="container py-5" style="max-width:920px">
  <h1 class="fw-bold">How StampGrowth compares with other loyalty tools</h1>
  <p class="lead text-muted">Three honest comparisons with the tools shop owners ask us about most. Each one lists what the other product does better, because a comparison that only flatters us is not worth your time.</p>
  <div class="row g-3 mt-3">
    <?php foreach ($comparisons as $slug => $c): ?>
    <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body d-flex flex-column">
      <h2 class="h5 fw-bold"><a href="/compare/<?= e($slug) ?>">StampGrowth vs <?= e($c['name']) ?></a></h2>
      <p class="text-muted"><?= e($c['tagline']) ?></p>
      <p class="small mb-3">Their pricing when we checked: <?= e($c['their_price']) ?>.</p>
      <a class="btn btn-outline-primary mt-auto" href="/compare/<?= e($slug) ?>">Read the comparison</a>
    </div></div></div>
    <?php endforeach; ?>
  </div>
  <h2 class="h4 fw-bold mt-5">The short version</h2>
  <p>StampGrowth starts at $9.99 a month and includes things the others charge more for or skip entirely: an automated 30-day win-back sequence, milestone push alerts, Google review routing and a six-months-free referral program. Where we are behind, we say so — native Apple and Google Wallet passes are still in setup, there is no point-of-sale sync, and SMS currently runs on a trial account that reaches verified numbers.</p>
  <p>If a mature wallet pass or POS integration matters more than price and automation, one of the tools above may suit you better today. If you want regulars coming back without enterprise pricing, <a href="/features">see the features</a> or <a href="/pricing">check the plans</a>.</p>
  <p><a class="btn btn-primary btn-lg" href="/signup" data-ga-event="signup_start" data-ga-location="compare">Start the free trial</a></p>
</section>
