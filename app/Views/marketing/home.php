<?php
// Homepage consolidated (build 20261224c, UX/WCAG audit): Hero -> Demo ->
// 3-Step Flow -> Comparison -> Proof -> Pricing Preview -> CTA. Removed
// the shop marquee, compare slider, customer-journey stepper, example
// dashboard counters, full feature catalog dump and separate referral
// band (deep specs live on /features). Testimonials render only when
// real published ones exist — no invented quotes.
$homePlans = [];
foreach (($plans ?? []) as $p) $homePlans[$p['slug']] = $p;
$planCard = function (string $slug, string $name, float $price, string $blurb) use ($homePlans): array {
    $row = $homePlans[$slug] ?? null;
    return [$row['name'] ?? $name, $row ? (float)$row['price_monthly'] : $price, $blurb];
};
$pricingPreview = [
    $planCard('lite', 'LITE', 9.99, 'Stamp card for one location.'),
    $planCard('growth', 'GROWTH', 29.99, 'Stamp card, campaigns and reviews.'),
    $planCard('premium', 'PREMIUM', 79.99, 'Unlimited locations, API and webhooks.'),
    $planCard('reviews', 'REVIEWS', 24.99, 'Google reviews only, no stamp card.'),
];
$pricingSlugs = ['lite', 'growth', 'premium', 'reviews'];
?>
<section class="hero">
  <div class="container py-5">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <span class="badge text-bg-warning mb-3">No app download for your customers</span>
        <h1 class="display-4 fw-bold">Turn every first visit into a regular — no app to download.</h1>
        <p class="lead text-muted">Customers scan your counter QR in about 10 seconds and keep a digital stamp card on their phone. Staff stamp with a quick scan, and reminders bring them back before their next free coffee, cut or wash.</p>
        <div class="d-flex gap-2 flex-wrap">
          <a href="/signup" class="btn btn-primary btn-lg" data-ga-event="signup_start" data-ga-location="hero">Start 14-day free trial</a>
          <a href="/pricing" class="btn btn-outline-secondary btn-lg">See pricing</a>
        </div>
        <p class="text-muted small mt-3">$0 today · Card charged only after 14-day trial · Cancel anytime before then</p>
        <div class="d-flex gap-2 flex-wrap mt-3">
          <a href="#try-it-live" class="btn btn-dark">Preview a customer card</a>
        </div>
        <p class="small text-muted mt-2 mb-0">See exactly what your customers get — a digital stamp card on their phone, no app, no account.</p>
      </div>
      <div class="col-lg-6">
        <div class="loyalty-card shadow-lg" style="background:linear-gradient(135deg,#6d28d9,#db2777)">
          <div class="d-flex justify-content-between text-white">
            <div><div class="small opacity-75">EXAMPLE · COFFEE SHOP</div><div class="fs-4 fw-bold">Free coffee card</div></div>
          </div>
          <div class="stamp-grid mt-4" aria-hidden="true">
            <?php for ($i = 0; $i < 8; $i++): ?>
              <span class="stamp-dot <?= $i < 6 ? 'filled' : '' ?>"><?= $i < 6 ? '★' : '' ?></span>
            <?php endfor; ?>
          </div>
          <div class="text-white mt-3">6 of 8 stamps — 2 more for a free coffee!</div>
          <div class="progress mt-2" style="height:10px"><div class="progress-bar bg-warning" style="width:75%"></div></div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="bg-dark text-white py-3">
  <div class="container text-center fw-semibold">No app. No account. Customers join in about 10 seconds with a QR scan.</div>
</section>

<section class="container py-5" id="try-it-live" aria-labelledby="ux-sim-heading">
  <div class="text-center mb-4">
    <span class="badge text-bg-warning mb-2">Interactive demo</span>
    <h2 class="fw-bold" id="ux-sim-heading">Try it: stamp a card yourself</h2>
    <p class="text-muted">This is an example coffee-shop card. Tap “Add stamp” like staff would at the counter.</p>
  </div>
  <div class="row g-4 align-items-center justify-content-center">
    <div class="col-md-5 col-lg-4">
      <div class="ux-phone mx-auto" role="img" aria-label="Phone showing an example StampGrowth stamp card for a coffee shop">
        <div class="ux-phone-notch" aria-hidden="true"></div>
        <div class="ux-toast" id="ux-toast" role="status" aria-live="polite" hidden></div>
        <div class="ux-wallet-card">
          <div class="d-flex justify-content-between align-items-start">
            <div><div class="small opacity-75">EXAMPLE · DAILY GRIND COFFEE</div><div class="fs-5 fw-bold">Free coffee card</div></div>
          </div>
          <div class="stamp-grid mt-3" id="ux-stamps" aria-label="Stamp progress"></div>
          <div class="mt-3 fw-semibold" id="ux-status" aria-live="polite">0 of 10 stamps — scan, join, start collecting.</div>
          <div class="progress mt-2" style="height:10px"><div class="progress-bar bg-warning" id="ux-progress" style="width:0%"></div></div>
          <div class="small opacity-75 mt-2">Digital card on their phone · No app</div>
        </div>
        <div class="ux-confetti" id="ux-confetti" aria-hidden="true"></div>
      </div>
    </div>
    <div class="col-md-6 col-lg-5">
      <h3 class="h4 fw-bold">What your customer feels</h3>
      <ul class="ux-benefits">
        <li><strong>No app, no account</strong> — the card lives on their phone.</li>
        <li><strong>Milestone nudge at 9/10</strong> — “1 stamp to your free coffee.”</li>
        <li><strong>Reward ready at 10/10</strong> — one tap to redeem, new card starts automatically.</li>
      </ul>
      <div class="d-flex gap-2 flex-wrap mt-3">
        <button type="button" class="btn btn-primary btn-lg" id="ux-add-stamp" data-ga-event="demo_simulator_stamp" data-ga-location="homepage">Add stamp</button>
        <button type="button" class="btn btn-outline-secondary btn-lg" id="ux-reset" hidden>Redeem &amp; start new card</button>
      </div>
      <p class="text-muted small mt-3 mb-0">Example only — your shop sets its own stamps, reward and colors.</p>
    </div>
  </div>
</section>
<script src="/assets/js/ux-demo.js?v=20261228d" defer></script>

<section class="container py-5">
  <h2 class="text-center fw-bold mb-4">How it works</h2>
  <div class="row g-4">
    <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
      <div class="display-5 fw-bold" aria-hidden="true">1</div><h3 class="h5 mt-3">Create your program</h3>
      <p class="text-muted">Pick stamps, points or tiers. Set the reward — “10 stamps = free coffee” — add your logo and colors.</p>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
      <div class="display-5 fw-bold" aria-hidden="true">2</div><h3 class="h5 mt-3">Customers join by QR</h3>
      <p class="text-muted">Print the counter poster. Customers scan, join in seconds, and their card lives on their phone — no app store, no password.</p>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
      <div class="display-5 fw-bold" aria-hidden="true">3</div><h3 class="h5 mt-3">Stamp, reward, repeat</h3>
      <p class="text-muted">Staff scan the customer's QR (or search by phone). Full cards auto-issue a reward code. You watch repeat visits grow.</p>
    </div></div></div>
  </div>
</section>

<section class="container py-5" id="see-how-it-works">
  <h2 class="text-center fw-bold mb-3">See how it works</h2>
  <p class="text-center text-muted mb-4">From counter QR to free reward — in under a minute, no app download.</p>
  <?php \App\Core\View::partial('partials/how_it_works_video'); ?>
  <p class="text-center fw-semibold mt-4 mb-0">Scan QR &rarr; join in 10 seconds, no app &rarr; digital stamp card on their phone &rarr; milestone reminders &rarr; free reward</p>
</section>

<section class="container py-5">
  <h2 class="text-center fw-bold mb-4">Paper cards vs loyalty apps vs StampGrowth</h2>
  <div class="table-responsive">
  <table class="table table-bordered align-middle text-center bg-white shadow-sm">
    <caption class="visually-hidden">Comparison of paper punch cards, loyalty apps and StampGrowth</caption>
    <thead><tr><th class="text-start" scope="col"><span class="visually-hidden">Feature</span></th><th scope="col">Paper cards</th><th scope="col">Loyalty apps</th><th class="table-primary" scope="col">StampGrowth</th></tr></thead>
    <tbody>
      <tr><th class="text-start" scope="row">Joining</th><td>Handed out at till</td><td>Download + account signup</td><td>QR scan, ~10 seconds</td></tr>
      <tr><th class="text-start" scope="row">Lost cards</th><td>Gone forever</td><td>Locked in the app</td><td>Digital card on their phone, no app</td></tr>
      <tr><th class="text-start" scope="row">Reminders</th><td>None</td><td>App notifications only</td><td>Automatic milestone and win-back reminders</td></tr>
      <tr><th class="text-start" scope="row">Customer data</th><td>None</td><td>Inside the app</td><td>Your dashboard, segments &amp; CSV export</td></tr>
      <tr><th class="text-start" scope="row">Fraud protection</th><td>Easy to fake</td><td>Varies</td><td>Signed QR tokens, caps &amp; audit log</td></tr>
      <tr><th class="text-start" scope="row">Google reviews</th><td>Ask and hope</td><td>Rarely built in</td><td>Every customer asked the same way, at most once every 90 days</td></tr>
    </tbody>
  </table>
  </div>
  <p class="text-center text-muted small">See how <a href="/google-maps">Google Maps positioning</a> works — no ranking guarantees, just the same honest ask for every customer.
  Deep specs: <a href="/features">all <?= (int)\App\Services\FeatureCatalog::merchantCount() ?> merchant features</a>.</p>
</section>

<section class="bg-light py-5">
  <div class="container">
    <h2 class="text-center fw-bold mb-4">Why businesses switch</h2>
    <div class="row g-4">
      <?php
      $benefits = [
        ['Zero friction', 'No app download, no plastic cards to print or lose. A link and a QR code is all it takes.'],
        ['Anti-fraud built in', 'Signed QR tokens, cooldowns, daily caps and a full audit log of every stamp.'],
        ['Know your regulars', 'Repeat-visit rate, busiest hours, churn-risk lists and CSV export. Staff stamp from a big-button PIN app.'],
      ];
      foreach ($benefits as [$head, $text]): ?>
      <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body p-4">
        <h3 class="h5"><?= e($head) ?></h3><p class="text-muted mb-0"><?= e($text) ?></p>
      </div></div></div>
      <?php endforeach; ?>
    </div>
    <?php if (!empty($testimonials)): ?>
    <div class="row g-4 mt-2">
      <?php foreach ($testimonials as $t): ?>
      <div class="col-md-4"><figure class="card h-100 border-0 shadow-sm"><div class="card-body p-4">
        <div class="ls-stars fs-5" role="img" aria-label="Rated 5 out of 5 stars">★★★★★</div>
        <blockquote class="mt-2">“<?= e($t['summary']) ?>”</blockquote>
        <figcaption class="text-muted small"><strong><?= e($t['business_name']) ?></strong> · <?= e($t['title']) ?></figcaption>
      </div></figure></div>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
    <?php if (!empty($nichePages)): ?>
    <p class="text-center text-muted mt-5 mb-2">Built for your kind of business:</p>
    <div class="d-flex flex-wrap gap-2 justify-content-center">
      <?php foreach ($nichePages as $niche): ?>
      <a class="btn btn-sm btn-outline-primary rounded-pill" href="/for/<?= e($niche['slug']) ?>"><?= e(str_replace('Loyalty cards for ', '', $niche['title'])) ?></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div>
</section>

<section class="container py-5">
  <h2 class="text-center fw-bold">Simple pricing</h2>
  <p class="text-center text-muted mb-4">14-day free trial on every plan, $0 today. Quarterly saves 10%, yearly gives 2 months free.</p>
  <div class="row g-4 justify-content-center">
    <?php foreach ($pricingPreview as $i => [$name, $price, $blurb]): ?>
    <div class="col-6 col-lg-3">
      <div class="card h-100 shadow-sm text-center <?= $pricingSlugs[$i] === 'growth' ? 'border-primary border-2' : '' ?>">
        <div class="card-body p-4 d-flex flex-column">
          <h3 class="h5 fw-bold"><?= e($name) ?></h3>
          <p class="display-6 fw-bold mb-1">$<?= e(number_format($price, 2)) ?><span class="fs-6 text-muted">/month</span></p>
          <p class="text-muted small flex-grow-1"><?= e($blurb) ?></p>
          <a class="btn <?= $pricingSlugs[$i] === 'growth' ? 'btn-primary' : 'btn-outline-primary' ?> w-100" href="/signup?plan=<?= e($pricingSlugs[$i]) ?>&interval=monthly">Start free trial</a>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="text-center text-muted small mt-3">Don't need a stamp card? <a href="/google-reviews">REVIEWS is $24.99/month</a> for the review loop alone —
  monitoring and AI drafts switch on when Google approves our access; they aren't live today, and we'd rather say so here.
  Full comparison on the <a href="/pricing">pricing page</a>.</p>
</section>

<?php \App\Core\View::partial('partials/live_vs_setup'); ?>

<section class="container pb-5">
  <div class="cta-band text-center text-white p-5 rounded-4">
    <h2 class="fw-bold">Ready to stamp smarter?</h2>
    <p class="lead">Start your 14-day free trial today. $0 today — your card is charged only after the trial ends.</p>
    <a href="/signup" class="btn btn-warning btn-lg fw-bold" data-ga-event="signup_start" data-ga-location="final_cta">Create my loyalty card</a>
    <p class="mt-3 mb-0"><a class="text-white" href="/referral-program">Refer a business: they get 1 month free, you get 6 months free</a></p>
  </div>
</section>
