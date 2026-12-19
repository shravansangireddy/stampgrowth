<section class="hero">
  <div class="container py-5">
    <div class="row align-items-center g-5">
      <div class="col-lg-6">
        <span class="badge text-bg-warning mb-3">No app download for your customers</span>
        <h1 class="display-4 fw-bold">Paper punch cards, upgraded to a phone-friendly stamp card.</h1>
        <p class="lead text-muted">StampGrowth gives cafes, ice cream shops, salons and car washes a digital loyalty card customers keep in Apple Wallet, Google Wallet or their mobile browser. Staff stamp with a quick QR scan — rewards, campaigns and statistics included.</p>
        <div class="d-flex gap-2 flex-wrap">
          <a href="/signup" class="btn btn-primary btn-lg" data-ga-event="signup_start" data-ga-location="hero">Start 14-day free trial</a>
          <a href="/pricing" class="btn btn-outline-secondary btn-lg">See pricing</a>
        </div>
        <p class="text-muted small mt-3">$0 today · Card charged only after 14-day trial · Cancel anytime before then</p>
        <div class="d-flex gap-2 flex-wrap mt-3">
          <a href="/signup" class="btn btn-dark">Add to Apple Wallet</a>
          <a href="/signup" class="btn btn-outline-dark">Add to Google Wallet</a>
        </div>
        <p class="small text-muted mt-2 mb-0">Your customers' card lives in their phone wallet — or the browser. No app. No account.</p>
      </div>
      <div class="col-lg-6">
        <div class="loyalty-card shadow-lg" style="background:linear-gradient(135deg,#6d28d9,#db2777)">
          <div class="d-flex justify-content-between text-white">
            <div><div class="small opacity-75">SCOOP &amp; SMILE</div><div class="fs-4 fw-bold">Free scoop card</div></div>
            <div class="fs-2">🍦</div>
          </div>
          <div class="stamp-grid mt-4">
            <?php for ($i = 0; $i < 8; $i++): ?>
              <span class="stamp-dot <?= $i < 6 ? 'filled' : '' ?>"><?= $i < 6 ? '★' : '' ?></span>
            <?php endfor; ?>
          </div>
          <div class="text-white mt-3">6 of 8 stamps — 2 more for a free scoop!</div>
          <div class="progress mt-2" style="height:10px"><div class="progress-bar bg-warning" style="width:75%"></div></div>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="bg-dark text-white py-3">
  <div class="container text-center fw-semibold">No app. No account. Customers join in about 10 seconds with a QR scan and a text code.</div>
</section>


<section class="shop-marquee-section py-5" aria-labelledby="shop-marquee-heading">
  <div class="container text-center">
    <h2 class="fw-bold" id="shop-marquee-heading">Built for independent shops</h2>
    <p class="text-muted mb-4">From specialty coffee to nail bars to bookshops — if customers come back, stamps work.</p>
  </div>
  <?php
  $shopRows = [
    ['Coffee bars','Bakeries','Beauty salons','Bookshops','Juice bars','Wine bars','Tea houses','Barber shops','Specialty grocers','Florists','Boutique hotels','Bagel shops','Donut shops','Smoothie bars','Pizza places','Bistros','Cafés','Cocktail bars'],
    ['Yoga studios','Pilates studios','Boxing gyms','Climbing gyms','Massage spas','Day spas','Nail salons','Lash bars','Brow bars','Hair colorists','Med spas','Dance studios','Tattoo parlors','Pet groomers','Vet clinics','Bike shops','Surf shops','Eyewear shops'],
    ['Vegan cafés','Burger joints','Sushi spots','Ramen bars','Brunch spots','Patisseries','Chocolatiers','Cheese mongers','Butcher shops','Fishmongers','Ice cream shops','Car washes'],
  ];
  foreach ($shopRows as $rowIndex => $row): ?>
  <div class="shop-marquee" data-direction="<?= $rowIndex % 2 ? 'right' : 'left' ?>">
    <div class="shop-marquee-track">
      <?php for ($copy = 0; $copy < 2; $copy++): ?>
      <ul class="shop-marquee-list"<?= $copy ? ' aria-hidden="true"' : '' ?>>
        <?php foreach ($row as $category): ?><li class="shop-pill"><?= e($category) ?></li><?php endforeach; ?>
      </ul>
      <?php endfor; ?>
    </div>
  </div>
  <?php endforeach; ?>
<div class="text-center mt-3"><button type="button" class="btn btn-sm btn-outline-dark rounded-pill" id="marquee-pause" aria-pressed="false">Pause scrolling</button></div>
</section>

<section class="container py-5">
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
    </tbody>
  </table>
  </div>
  <p class="text-center text-muted small">See how <a href="/google-maps">Google Maps positioning</a> works — no ranking guarantees, just more genuine reviews.</p>
</section>

<section class="container py-5">
  <h2 class="text-center fw-bold mb-4">How it works</h2>
  <div class="row g-4">
    <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
      <div class="display-5">1️⃣</div><h3 class="h5 mt-3">Create your program</h3>
      <p class="text-muted">Pick stamps, points or tiers. Set the reward — “10 stamps = free coffee” — add your logo and colours.</p>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
      <div class="display-5">2️⃣</div><h3 class="h5 mt-3">Customers join by QR</h3>
      <p class="text-muted">Print the counter poster. Customers scan, join in seconds, and their card lives on their phone — no app store, no password.</p>
    </div></div></div>
    <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
      <div class="display-5">3️⃣</div><h3 class="h5 mt-3">Stamp, reward, repeat</h3>
      <p class="text-muted">Staff scan the customer's QR (or search by phone). Full cards auto-issue a reward code. You watch repeat visits grow.</p>
    </div></div></div>
  </div>
</section>


<section class="container py-5" id="see-how-it-works">
  <h2 class="text-center fw-bold mb-3">See how it works</h2>
  <p class="text-center text-muted mb-4">From counter QR to free reward — in under a minute, no app download.</p>
  <div class="mx-auto shadow-lg rounded-4 overflow-hidden" style="max-width:880px">
    <video class="w-100 d-block" width="1280" height="720" controls preload="metadata" playsinline poster="/assets/video/how-it-works-poster.jpg" aria-label="StampGrowth how it works video">
      <source src="/assets/video/how-it-works.mp4" type="video/mp4">
      Your browser does not support video. <a href="/assets/video/how-it-works.mp4">Watch the how-it-works video</a>.
    </video>
  </div>
  <p class="text-center fw-semibold mt-4 mb-0">Scan QR &rarr; join in 10 seconds, no app &rarr; stamps in Apple/Google Wallet &rarr; milestone alerts &rarr; free reward 🎁</p>
</section>


<section class="container py-5" id="try-it-live" aria-labelledby="ux-sim-heading">
  <div class="text-center mb-4">
    <span class="badge text-bg-warning mb-2">Interactive demo</span>
    <h2 class="fw-bold" id="ux-sim-heading">Try it: stamp a card yourself</h2>
    <p class="text-muted">This is an example coffee-shop card. Tap “Add stamp” like staff would at the counter.</p>
  </div>
  <div class="row g-4 align-items-center justify-content-center">
    <div class="col-md-5 col-lg-4">
      <div class="ux-phone mx-auto" role="img" aria-label="Phone showing an example StampGrowth wallet card for a coffee shop">
        <div class="ux-phone-notch" aria-hidden="true"></div>
        <div class="ux-toast" id="ux-toast" role="status" aria-live="polite" hidden></div>
        <div class="ux-wallet-card">
          <div class="d-flex justify-content-between align-items-start">
            <div><div class="small opacity-75">EXAMPLE · DAILY GRIND COFFEE</div><div class="fs-5 fw-bold">Free coffee card</div></div>
            <div class="fs-3" aria-hidden="true">☕</div>
          </div>
          <div class="stamp-grid mt-3" id="ux-stamps" aria-label="Stamp progress"></div>
          <div class="mt-3 fw-semibold" id="ux-status" aria-live="polite">0 of 10 stamps — scan, join, start collecting.</div>
          <div class="progress mt-2" style="height:10px"><div class="progress-bar bg-warning" id="ux-progress" style="width:0%"></div></div>
          <div class="small opacity-75 mt-2">Apple Wallet · Google Wallet · Browser</div>
        </div>
        <div class="ux-confetti" id="ux-confetti" aria-hidden="true"></div>
      </div>
    </div>
    <div class="col-md-6 col-lg-5">
      <h3 class="h4 fw-bold">What your customer feels</h3>
      <ul class="ux-benefits">
        <li><strong>No app, no account</strong> — card lives in their phone wallet.</li>
        <li><strong>Milestone nudge at 9/10</strong> — “1 stamp to your free coffee” lands on the lock screen.</li>
        <li><strong>Reward ready at 10/10</strong> — one tap to redeem, new card starts automatically.</li>
      </ul>
      <div class="d-flex gap-2 flex-wrap mt-3">
        <button type="button" class="btn btn-primary btn-lg" id="ux-add-stamp" data-ga-event="demo_simulator_stamp" data-ga-location="homepage">Add stamp ☕</button>
        <button type="button" class="btn btn-outline-secondary btn-lg" id="ux-reset" hidden>Redeem &amp; start new card</button>
      </div>
      <p class="text-muted small mt-3 mb-0">Example only — your shop sets its own stamps, reward and colours.</p>
    </div>
  </div>
</section>

<section class="bg-light py-5" aria-labelledby="ux-compare-heading">
  <div class="container">
    <h2 class="text-center fw-bold mb-2" id="ux-compare-heading">Paper card vs StampGrowth</h2>
    <p class="text-center text-muted mb-4">Drag the slider — or use the toggle buttons.</p>
    <div class="d-flex justify-content-center gap-2 mb-4" role="group" aria-label="Compare paper card and StampGrowth">
      <button type="button" class="btn btn-outline-dark ux-compare-btn" data-compare="0" aria-pressed="true">Paper card</button>
      <button type="button" class="btn btn-outline-dark ux-compare-btn" data-compare="100" aria-pressed="false">StampGrowth</button>
    </div>
    <div class="ux-compare mx-auto" id="ux-compare" style="--ux-split:0%">
      <div class="ux-compare-pane ux-compare-paper">
        <div class="fs-1" aria-hidden="true">🧻</div><h3 class="h5 fw-bold">The lost paper card</h3>
        <ul><li>Left in jeans, washed, forgotten</li><li>No reminders, no customer data</li><li>Easy to fake with a pen</li><li>Reprint costs every month</li></ul>
      </div>
      <div class="ux-compare-pane ux-compare-digital">
        <div class="fs-1" aria-hidden="true">📱</div><h3 class="h5 fw-bold">The wallet card</h3>
        <ul><li>Always on their phone lock screen</li><li>Milestone + win-back reminders</li><li>Signed QR, caps &amp; audit log</li><li>Dashboard: regulars, churn risk, CSV</li></ul>
      </div>
      <div class="ux-compare-handle" aria-hidden="true"></div>
    </div>
    <div class="mx-auto mt-3" style="max-width:760px">
      <label class="form-label fw-semibold" for="ux-compare-range">Slide to compare</label>
      <input type="range" class="form-range" id="ux-compare-range" min="0" max="100" value="0" step="1">
    </div>
  </div>
</section>

<section class="container py-5" aria-labelledby="ux-journey-heading">
  <h2 class="text-center fw-bold mb-2" id="ux-journey-heading">The customer journey</h2>
  <p class="text-center text-muted mb-4">Tap each step — the phone shows what happens.</p>
  <div class="row g-4 align-items-center justify-content-center">
    <div class="col-lg-7">
      <ol class="ux-journey list-unstyled" id="ux-journey">
        <li><button type="button" class="ux-step is-active" data-title="📷 Scan QR — 10 seconds" data-body="Customer scans the counter poster, enters a text code, done. No app store, no password." aria-pressed="true"><strong>1. Scan QR</strong><span>Join in ~10 seconds</span></button></li>
        <li><button type="button" class="ux-step" data-title="👛 Card in wallet" data-body="The stamp card saves to Apple Wallet, Google Wallet or the browser — always one tap away." aria-pressed="false"><strong>2. Wallet</strong><span>Card on their phone</span></button></li>
        <li><button type="button" class="ux-step" data-title="★ Stamps add up" data-body="Staff scan the customer's QR or search by phone. Each visit fills a stamp in seconds." aria-pressed="false"><strong>3. Stamps</strong><span>Every visit counts</span></button></li>
        <li><button type="button" class="ux-step" data-title="🔔 Milestone alert" data-body="At 9 of 10, a lock-screen nudge: '1 stamp to your free coffee.' Near-reward customers come back." aria-pressed="false"><strong>4. Milestone alert</strong><span>9/10 nudge</span></button></li>
        <li><button type="button" class="ux-step" data-title="🎁 Reward redeemed" data-body="Full card auto-issues a one-time reward code. Redeem at the counter, new card starts instantly." aria-pressed="false"><strong>5. Reward</strong><span>Free coffee moment</span></button></li>
        <li><button type="button" class="ux-step" data-title="💌 Win-back if quiet" data-body="No visit in 30 days? The win-back sequence sends escalating offers — and stops the moment they return." aria-pressed="false"><strong>6. Win-back</strong><span>If they go quiet</span></button></li>
      </ol>
    </div>
    <div class="col-md-5 col-lg-4">
      <div class="ux-phone mx-auto">
        <div class="ux-phone-notch" aria-hidden="true"></div>
        <div class="ux-journey-screen">
          <div class="small text-muted">EXAMPLE PHONE</div>
          <h3 class="h5 fw-bold mt-2" id="ux-journey-title">📷 Scan QR — 10 seconds</h3>
          <p class="text-muted mb-0" id="ux-journey-body" aria-live="polite">Customer scans the counter poster, enters a text code, done. No app store, no password.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="bg-dark text-white py-5" aria-labelledby="ux-dash-heading">
  <div class="container">
    <div class="text-center mb-4">
      <span class="badge text-bg-warning mb-2">Example dashboard</span>
      <h2 class="fw-bold" id="ux-dash-heading">What the owner sees</h2>
      <p class="text-white-50">Illustrative numbers only — your dashboard shows your real customers, stamps and repeat rate.</p>
    </div>
    <div class="row g-3 text-center" id="ux-counters">
      <div class="col-6 col-lg-3"><div class="ux-stat"><div class="ux-stat-num" data-count="248">0</div><div>Customers</div></div></div>
      <div class="col-6 col-lg-3"><div class="ux-stat"><div class="ux-stat-num" data-count="37">0</div><div>Stamps today</div></div></div>
      <div class="col-6 col-lg-3"><div class="ux-stat"><div class="ux-stat-num" data-count="42" data-suffix="%">0</div><div>Repeat-visit rate</div></div></div>
      <div class="col-6 col-lg-3"><div class="ux-stat"><div class="ux-stat-num" data-count="19">0</div><div>Rewards redeemed</div></div></div>
    </div>
  </div>
</section>
<script src="/assets/js/ux-demo.js?v=20261218b" defer></script>

<section class="bg-light py-5">
  <div class="container">
    <h2 class="text-center fw-bold mb-4">Why businesses switch</h2>
    <div class="row g-4">
      <?php
      $benefits = [
        ['📱', 'Zero friction', 'No app download, no plastic cards to print or lose. A link and a QR code is all it takes.'],
        ['🛡️', 'Anti-fraud built in', 'Signed 60-second QR tokens, cooldowns, daily caps and a full audit log of every stamp.'],
        ['✉️', 'Bring them back', 'Email campaigns to inactive customers, near-reward nudges and birthday treats.'],
        ['📊', 'Know your regulars', 'Repeat-visit rate, busiest hours, top staff, churn-risk lists and CSV export.'],
        ['👥', 'Staff-friendly', 'Big-button staff app with PIN login, locked to each location. Train in a minute.'],
        ['🔌', 'API on PREMIUM', 'REST API + webhooks to connect your POS or website.'],
      ];
      foreach ($benefits as [$icon, $head, $text]): ?>
      <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body p-4">
        <div class="fs-2"><?= $icon ?></div><h3 class="h5 mt-2"><?= e($head) ?></h3><p class="text-muted mb-0"><?= e($text) ?></p>
      </div></div></div>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="container py-5">
  <h2 class="text-center fw-bold mb-4">Loved by local businesses</h2>
  <div class="row g-4">
    <?php
    $quotes = [];
    foreach (($testimonials ?? []) as $t) {
      $quotes[] = ['“' . $t['summary'] . '”', $t['business_name'], $t['title']];
    }
    if (!$quotes) $quotes = [
      ['“Our paper cards kept going through the wash. Now regulars just flash their phone — redemptions doubled in a month.”', 'Maya R.', 'Scoop & Smile Ice Cream'],
      ['“The near-reward campaign alone paid for a year. Customers one stamp away really do come back.”', 'Daniel K.', 'Daily Grind Coffee'],
      ['“Staff learned it in one shift. PIN login on the shop tablet, big buttons, done.”', 'Priya S.', 'Glow Studio Salon'],
    ];
    foreach ($quotes as [$quote, $name, $biz]): ?>
    <div class="col-md-4"><figure class="card h-100 border-0 shadow-sm"><div class="card-body p-4">
      <div class="text-warning fs-5">★★★★★</div>
      <blockquote class="mt-2"><?= e($quote) ?></blockquote>
      <figcaption class="text-muted small"><strong><?= e($name) ?></strong> · <?= e($biz) ?></figcaption>
    </div></figure></div>
    <?php endforeach; ?>
  </div>
</section>

<?php if (!empty($nichePages)): ?>
<section class="container pb-5">
  <h2 class="text-center fw-bold mb-4">Built for your kind of business</h2>
  <div class="row g-3 justify-content-center">
    <?php foreach ($nichePages as $niche): ?>
    <div class="col-6 col-md-4 col-lg"><a class="text-decoration-none" href="/for/<?= e($niche['slug']) ?>">
      <div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-3">
        <div class="fw-bold"><?= e($niche['title']) ?></div>
        <div class="text-muted small"><?= e($niche['headline']) ?></div>
      </div></div></a></div>
    <?php endforeach; ?>
  </div>
</section>
<?php endif; ?>

<section class="bg-light py-5">
  <div class="container">
    <h2 class="text-center fw-bold">Everything included</h2>
    <p class="text-center text-muted mb-5"><?= (int)\App\Services\FeatureCatalog::totalCount() ?> features across customer experience, loyalty, staff, dashboard, growth, referrals, billing and security.</p>
    <?php foreach (\App\Services\FeatureCatalog::homeCategories() as $cat): ?>
    <h3 class="h5 fw-bold mt-4"><?= $cat['icon'] ?> <?= e($cat['label']) ?></h3>
    <div class="row g-3">
      <?php foreach ($cat['features'] as $feature): ?>
      <div class="col-md-6 col-lg-4">
        <div class="card h-100 border-0 shadow-sm"><div class="card-body p-3 d-flex gap-3">
          <div class="fs-3" aria-hidden="true"><?= $feature['icon'] ?></div>
          <div>
            <div class="fw-bold"><?= e($feature['title']) ?>
              <?php if (!empty($feature['badge'])): ?><span class="badge <?= $feature['badge'] === 'PREMIUM' ? 'text-bg-dark' : 'text-bg-primary' ?>"><?= e($feature['badge']) ?></span><?php endif; ?>
            </div>
            <div class="text-muted small"><?= e($feature['benefit']) ?></div>
          </div>
        </div></div>
      </div>
      <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
    <div class="text-center mt-5">
      <a href="/features" class="btn btn-primary btn-lg">See all <?= (int)\App\Services\FeatureCatalog::totalCount() ?> features</a>
    </div>
  </div>
</section>

<section class="container py-5">
  <div class="cta-band text-center text-white p-5 rounded-4">
    <div class="fs-1">🎁</div>
    <h2 class="fw-bold">Refer a business. Get 6 months free.</h2>
    <p class="lead">They get <strong>1 month free</strong> (44-day trial) — you get <strong>6 months free</strong>
    after their first package payment. Track every bonus in your dashboard.</p>
    <a href="/referral-program" class="btn btn-warning btn-lg fw-bold">See how referrals work</a>
  </div>
</section>

<section class="container pb-5">
  <div class="cta-band text-center text-white p-5 rounded-4">
    <h2 class="fw-bold">Ready to stamp smarter?</h2>
    <p class="lead">Start your 14-day free trial today. $0 today — your card is charged only after the trial ends.</p>
    <a href="/signup" class="btn btn-warning btn-lg fw-bold" data-ga-event="signup_start" data-ga-location="final_cta">Create my loyalty card</a>
  </div>
</section>
