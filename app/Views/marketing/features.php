<?php
$catalog = \App\Services\FeatureCatalog::publicCategories();
$totalFeatures = \App\Services\FeatureCatalog::merchantCount();
?>
<section class="container pt-5 pb-4 text-center">
  <span class="badge text-bg-warning mb-3"><?= (int)$totalFeatures ?> merchant &amp; customer features</span>
  <h1 class="display-5 fw-bold">Everything a shop needs to earn repeat visits</h1>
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
  <?php \App\Core\View::partial('partials/how_it_works_video'); ?>
  <p class="text-center fw-semibold mt-4 mb-0">Scan QR &rarr; join in 10 seconds, no app &rarr; digital stamp card on their phone &rarr; milestone reminders &rarr; free reward</p>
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
        <tr><th class="text-start">Joining</th><td>Handed out at till</td><td>Download + account signup</td><td>QR scan + email code, ~10 seconds</td></tr>
        <tr><th class="text-start">Lost cards</th><td>Gone forever</td><td>Locked in the app</td><td>On their phone as a mobile web card (native wallet passes in setup)</td></tr>
        <tr><th class="text-start">Reminders</th><td>None</td><td>App notifications only</td><td>Push and email today; text messages in setup</td></tr>
        <tr><th class="text-start">Customer data</th><td>None</td><td>Inside the app</td><td>Your dashboard and segments; customer CSV export on every stamp-card plan</td></tr>
        <tr><th class="text-start">Fraud protection</th><td>Easy to fake</td><td>Varies</td><td>Signed QR tokens, caps &amp; audit log</td></tr>
        <tr><th class="text-start">Google reviews</th><td>Ask and hope</td><td>Rarely built in</td><td>Every customer asked the same way, at most once every 90 days</td></tr>
        <tr><th class="text-start">Referral rewards</th><td>Word of mouth only</td><td>Rarely built in</td><td>6 months free / 1 month free, tracked</td></tr>
      </tbody>
    </table>
    </div>
    <p class="text-center text-muted small mb-0">Native Apple/Google Wallet passes are still in setup (demo signing) and
    text messages run on a trial account reaching verified numbers only; there is no point-of-sale sync.
    Everything else works from day one with a phone or tablet and a printed QR.
    See how <a href="/google-maps">Google Maps positioning</a> works — no ranking guarantees, just the same honest ask for every customer.</p>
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

<?php \App\Core\View::partial('partials/live_vs_setup'); ?>

<section class="container pb-5">
  <div class="card border-primary border-2 shadow-sm mb-5"><div class="card-body p-4">
    <div class="row g-3 align-items-center">
      <div class="col-lg-9">
        <h2 class="h4 fw-bold">Only want the review features?</h2>
        <p class="text-muted mb-0">REVIEWS ($24.99/month, one location) is the review part of this catalog on its
        own: the public review page, counter QR and posters, receipt copy, NFC instructions, private feedback,
        listing snapshots, alerts and review analytics with CSV. The stamp card, customers, campaigns and API
        aren't in it. Google monitoring and 50 AI reply drafts a month are included and switch on when Google
        approves our access. It's a plan, not an extra feature, so the count above stays honest — and that count covers merchant and customer features only, not our internal admin tools.</p>
      </div>
      <div class="col-lg-3"><a class="btn btn-primary w-100" href="/google-reviews">See REVIEWS</a></div>
    </div>
  </div></div>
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
