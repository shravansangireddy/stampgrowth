<?php
$catalog = \App\Services\FeatureCatalog::categories();
$totalFeatures = \App\Services\FeatureCatalog::totalCount();
?>
<section class="container pt-5 pb-4 text-center">
  <span class="badge text-bg-warning mb-3"><?= (int)$totalFeatures ?> features included</span>
  <h1 class="display-5 fw-bold">Everything you need to keep regulars coming back</h1>
  <p class="lead text-muted mx-auto" style="max-width:760px">One platform for your stamp card, staff, customers, campaigns and billing —
  no app download for customers, no plastic cards, no spreadsheet.</p>
  <div class="d-flex gap-2 justify-content-center flex-wrap mt-4">
    <a href="/signup" class="btn btn-primary btn-lg">Start 14-day free trial</a>
    <a href="/pricing" class="btn btn-outline-secondary btn-lg">Compare plans</a>
  </div>
  <p class="text-muted small mt-3">$0 today · charged only after your trial ends · cancel anytime before then</p>
  <div class="mx-auto mt-4" style="max-width:560px">
    <label class="visually-hidden" for="feature-search">Search features</label>
    <input type="search" id="feature-search" class="form-control form-control-lg" placeholder="🔎 Search <?= (int)$totalFeatures ?> features… try “push”, “referral”, “QR”" autocomplete="off">
    <div id="feature-search-count" class="text-muted small mt-2" aria-live="polite"></div>
  </div>
</section>


<section class="container py-5" id="see-how-it-works">
  <h2 class="text-center fw-bold mb-3">See how it works</h2>
  <p class="text-center text-muted mb-4">From counter QR to free reward — in under a minute, no app download.</p>
  <div class="mx-auto shadow-lg rounded-4 overflow-hidden" style="max-width:880px">
    <video class="w-100 d-block" controls preload="metadata" playsinline poster="/assets/video/how-it-works-poster.jpg" aria-label="StampGrowth how it works video">
      <source src="/assets/video/how-it-works.mp4" type="video/mp4">
      Your browser does not support video. <a href="/assets/video/how-it-works.mp4">Watch the how-it-works video</a>.
    </video>
  </div>
  <p class="text-center fw-semibold mt-4 mb-0">Scan QR &rarr; join in 10 seconds, no app &rarr; stamps in Apple/Google Wallet &rarr; milestone alerts &rarr; free reward 🎁</p>
</section>

<nav class="sticky-top bg-white border-top border-bottom py-2" style="top:56px;z-index:1020" aria-label="Feature categories">
  <div class="container d-flex gap-2 flex-wrap justify-content-center">
    <?php foreach ($catalog as $cat): ?>
    <a class="btn btn-sm btn-outline-primary rounded-pill" href="#features-<?= e($cat['id']) ?>"><?= $cat['icon'] ?> <?= e($cat['label']) ?></a>
    <?php endforeach; ?>
  </div>
</nav>

<?php foreach ($catalog as $cat): ?>
<section class="container py-5 feature-category" id="features-<?= e($cat['id']) ?>">
  <h2 class="fw-bold"><?= $cat['icon'] ?> <?= e($cat['label']) ?></h2>
  <p class="text-muted mb-4"><?= e($cat['blurb']) ?></p>
  <div class="row g-3">
    <?php foreach ($cat['features'] as $feature): ?>
    <div class="col-md-6 col-lg-4 feature-item" data-search="<?= e(strtolower($feature['title'] . ' ' . $feature['benefit'] . ' ' . $cat['label'] . ' ' . ($feature['badge'] ?? ''))) ?>">
      <div class="card h-100 border-0 shadow-sm"><div class="card-body p-4">
        <div class="d-flex align-items-start justify-content-between">
          <div class="fs-2" aria-hidden="true"><?= $feature['icon'] ?></div>
          <?php if (!empty($feature['badge'])): ?>
          <span class="badge <?= $feature['badge'] === 'PREMIUM' ? 'text-bg-dark' : 'text-bg-primary' ?>"><?= e($feature['badge']) ?></span>
          <?php endif; ?>
        </div>
        <h3 class="h6 fw-bold mt-2"><?= e($feature['title']) ?></h3>
        <p class="text-muted small mb-0"><?= e($feature['benefit']) ?></p>
      </div></div>
    </div>
    <?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>

<section class="container pb-5" id="feature-no-results" hidden>
  <div class="alert alert-light border text-center">No features match your search. <button type="button" class="btn btn-link p-0 align-baseline" id="feature-search-clear">Clear search</button></div>
</section>

<section class="bg-light py-5">
  <div class="container">
    <h2 class="text-center fw-bold mb-4">Paper cards vs loyalty apps vs StampGrowth</h2>
    <div class="table-responsive">
    <table class="table table-bordered align-middle text-center bg-white shadow-sm">
      <thead><tr><th class="text-start"></th><th>Paper cards</th><th>Loyalty apps</th><th class="table-primary">StampGrowth</th></tr></thead>
      <tbody>
        <tr><th class="text-start">Joining</th><td>Handed out at till</td><td>Download + account signup</td><td>QR scan + text code, ~10 seconds</td></tr>
        <tr><th class="text-start">Lost cards</th><td>Gone forever</td><td>Locked in the app</td><td>In Apple/Google Wallet or browser</td></tr>
        <tr><th class="text-start">Reminders</th><td>None</td><td>App notifications only</td><td>Push, Wallet updates, email &amp; SMS</td></tr>
        <tr><th class="text-start">Customer data</th><td>None</td><td>Inside the app</td><td>Your dashboard, segments &amp; CSV export</td></tr>
        <tr><th class="text-start">Fraud protection</th><td>Easy to fake</td><td>Varies</td><td>Signed QR tokens, caps &amp; audit log</td></tr>
        <tr><th class="text-start">Google reviews</th><td>Ask and hope</td><td>Rarely built in</td><td>Happy customers routed to Google</td></tr>
        <tr><th class="text-start">Referral rewards</th><td>Word of mouth only</td><td>Rarely built in</td><td>6 months free / 1 month free, tracked</td></tr>
      </tbody>
    </table>
    </div>
    <p class="text-center text-muted small mb-0">Wallet passes need your Apple/Google developer accounts connected for live signing;
    live payments run through <?= e(\App\Services\PayPalService::providerWording()) ?>. Everything else works from day one.
    See how <a href="/google-maps">Google Maps positioning</a> works — no ranking guarantees, just more genuine reviews.</p>
  </div>
</section>

<?php if (!empty($nichePages)): ?>
<section class="container py-5 text-center">
  <h2 class="h4 fw-bold">Made for your business</h2>
  <div class="d-flex gap-2 justify-content-center flex-wrap">
    <?php foreach ($nichePages as $niche): ?>
    <a class="btn btn-outline-primary" href="/for/<?= e($niche['slug']) ?>"><?= e($niche['title']) ?></a>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="container pb-5">
  <div class="cta-band text-center text-white p-5 rounded-4">
    <h2 class="fw-bold">Ready to stamp smarter?</h2>
    <p class="lead">Start your 14-day free trial today. $0 today — charged only after the trial ends.</p>
    <div class="d-flex gap-2 justify-content-center flex-wrap">
      <a href="/signup" class="btn btn-warning btn-lg fw-bold">Create my loyalty card</a>
      <a href="/referral-program" class="btn btn-outline-light btn-lg">Refer a business, get 6 months free</a>
    </div>
  </div>
</section>

<script>
(function () {
  var input = document.getElementById('feature-search');
  var count = document.getElementById('feature-search-count');
  var noResults = document.getElementById('feature-no-results');
  var items = Array.prototype.slice.call(document.querySelectorAll('.feature-item'));
  var categories = Array.prototype.slice.call(document.querySelectorAll('.feature-category'));
  function filter() {
    var q = input.value.trim().toLowerCase();
    var shown = 0;
    items.forEach(function (item) {
      var match = !q || item.getAttribute('data-search').indexOf(q) !== -1;
      item.hidden = !match;
      if (match) shown++;
    });
    categories.forEach(function (cat) {
      cat.hidden = !cat.querySelector('.feature-item:not([hidden])');
    });
    noResults.hidden = shown !== 0;
    count.textContent = q ? shown + ' of ' + items.length + ' features match “' + input.value.trim() + '”' : '';
  }
  input.addEventListener('input', filter);
  document.getElementById('feature-search-clear').addEventListener('click', function () {
    input.value = ''; filter(); input.focus();
  });
})();
</script>
