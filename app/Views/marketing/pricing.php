<?php
// REVIEWS isn't a fourth rung (20261220e): the three loyalty cards keep
// their layout and REVIEWS gets its own wide card underneath, where there's
// room to say plainly what's missing.
$loyaltyPlans = array_values(array_filter($plans ?? [], fn($p) => $p['slug'] !== 'reviews'));
$reviewsPlan = null;
foreach ($plans ?? [] as $p) if ($p['slug'] === 'reviews') $reviewsPlan = $p;
?>
<section class="container py-5">
  <h1 class="text-center fw-bold">Simple pricing</h1>
  <p class="text-center text-muted lead">14-day free trial on every plan. <?= e(\App\Services\PayPalService::paymentWording()) ?> connected at signup, <strong>charged only after your trial ends</strong> — cancel anytime before then and pay nothing.<br>
  Upgrades apply right away (prorated); downgrades and cancellations take effect at the next billing cycle.</p>

  <?php if (!empty($founding)): ?>
  <div class="alert alert-warning text-center shadow-sm" role="alert">
    <strong>Founding offer:</strong> <?= (int)$founding['discount_percent'] ?>% off your first payment
    (one time, after your 14-day trial; then the normal plan price) with code
    <code class="fs-6"><?= e($founding['code']) ?></code> — enter it during setup.
    <a href="/signup" class="alert-link">Start your trial →</a>
  </div>
  <?php endif; ?>
  <div class="d-flex justify-content-center my-4">
    <div class="btn-group" role="group" aria-label="Billing interval" id="billing-interval">
      <button type="button" class="btn btn-primary interval-btn" data-interval="monthly" aria-pressed="true">Monthly</button>
      <button type="button" class="btn btn-outline-primary interval-btn" data-interval="quarterly" aria-pressed="false">Quarterly <span class="badge text-bg-success">save 10%</span></button>
      <button type="button" class="btn btn-outline-primary interval-btn" data-interval="yearly" aria-pressed="false">Yearly <span class="badge text-bg-success">2 months free</span></button>
    </div>
  </div>

  <div class="row g-4 justify-content-center">
    <?php foreach ($loyaltyPlans as $plan): ?>
    <div class="col-md-4">
      <div class="card h-100 shadow-sm <?= $plan['slug'] === 'growth' ? 'border-primary border-2' : '' ?>">
        <div class="card-body p-4 d-flex flex-column">
          <?php if ($plan['slug'] === 'growth'): ?><span class="badge text-bg-primary align-self-start mb-2">Most popular</span><?php endif; ?>
          <h2 class="h4 fw-bold"><?= e($plan['name']) ?></h2>
          <p class="text-muted"><?= e($plan['description']) ?></p>
          <div class="display-6 fw-bold">
            $<span class="price" data-monthly="<?= e(number_format((float)$plan['price_monthly'], 2)) ?>" data-quarterly="<?= e(number_format(\App\Services\CardDesignService::monthlyEquivalent($plan, 'quarterly'), 2)) ?>" data-yearly="<?= e(number_format((float)$plan['price_yearly'] / 12, 2)) ?>"><?= e(number_format((float)$plan['price_monthly'], 2)) ?></span>
            <span class="fs-6 text-muted">/month</span>
          </div>
          <p class="text-muted small billing-note" data-monthly="Billed monthly" data-quarterly="Billed quarterly — $<?= e(number_format(\App\Services\CardDesignService::intervalPrice($plan, 'quarterly'), 2)) ?>/quarter (save 10%)" data-yearly="Billed yearly — $<?= e(number_format((float)$plan['price_yearly'], 2)) ?>/year (2 months free)">Billed monthly</p>
          <a href="/signup?plan=<?= e($plan['slug']) ?>&interval=monthly" data-plan-slug="<?= e($plan['slug']) ?>" class="signup-link btn <?= $plan['slug'] === 'growth' ? 'btn-primary' : 'btn-outline-primary' ?> w-100 mb-3">Start free trial</a>
          <ul class="list-unstyled flex-grow-1">
            <li>✓ Unlimited stamps</li>
            <li>✓ <?= (int)$plan['max_locations'] < 0 ? 'Unlimited locations' : (int)$plan['max_locations'] . ' location' . ((int)$plan['max_locations'] > 1 ? 's' : '') ?></li>
            <li>✓ <?= (int)$plan['max_sellers'] < 0 ? 'Unlimited staff profiles' : (int)$plan['max_sellers'] . ' staff profiles (owner not counted)' ?></li>
            <?php foreach ($plan['features'] as $feature): ?>
              <?php if ($feature['feature_key'] === 'unlimited_stamps') continue; ?>
              <li>✓ <?= e($feature['label'] ?: ucwords(str_replace('_', ' ', $feature['feature_key']))) ?><?php if ($feature['feature_key'] === 'ai_reply_drafts' && (int)($feature['feature_value'] ?? 0) > 0): ?>: <?= (int)$feature['feature_value'] ?> a month<?php endif; ?></li>
            <?php endforeach; ?>
          </ul>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
    <?php if (!$loyaltyPlans): ?><div class="col-12 text-center text-muted">Plans are loading from the database — import seed.sql to see them here.</div><?php endif; ?>
  </div>

  <div class="mt-5">
    <h2 class="h3 fw-bold text-center">Just want the reviews?</h2>
    <p class="text-center text-muted">Plenty of shops don't need a stamp card. They need more Google reviews,
    a private channel for the unhappy ones, and honest numbers about what's working. That's this plan, and
    it's the only one here without loyalty in it. <a href="/google-reviews">How the REVIEWS plan works →</a></p>
    <?php \App\Core\View::partial('partials/reviews_plan_card', ['reviewsPlan' => $reviewsPlan]); ?>
  </div>

  <div class="card border-0 shadow mt-5" id="roi-calculator">
    <div class="card-body p-4">
      <h2 class="h4 fw-bold">ROI calculator</h2>
      <p class="text-muted">What could a small repeat-visit lift be worth? Drag the slider — no reload, plan prices come straight from our database. This calculator covers the stamp-card plans only, because repeat visits are what a card is for; we won't dress REVIEWS up in loyalty math.</p>
      <div class="row g-3">
        <div class="col-md-3"><label class="form-label small" for="roi-avg-order">Average order ($)</label>
          <input id="roi-avg-order" type="number" min="1" step="0.5" class="form-control" value="12"></div>
        <div class="col-md-3"><label class="form-label small" for="roi-visits">Customer visits / month</label>
          <input id="roi-visits" type="number" min="1" step="10" class="form-control" value="800"></div>
        <div class="col-md-3"><label class="form-label small" for="roi-uplift">Repeat-visit uplift: <strong id="roi-uplift-label">10%</strong></label>
          <input id="roi-uplift" type="range" min="1" max="40" step="1" class="form-range" value="10"></div>
        <div class="col-md-3"><label class="form-label small" for="roi-plan">Plan</label>
          <select id="roi-plan" class="form-select">
            <?php foreach ($loyaltyPlans as $plan): ?>
            <option value="<?= e($plan['slug']) ?>" data-monthly="<?= e($plan['price_monthly']) ?>" data-quarterly="<?= e(\App\Services\CardDesignService::intervalPrice($plan, 'quarterly')) ?>" data-yearly="<?= e($plan['price_yearly']) ?>"
              <?= $plan['slug'] === 'growth' ? 'selected' : '' ?>><?= e($plan['name']) ?> — $<?= e(number_format((float)$plan['price_monthly'], 2)) ?>/mo</option>
            <?php endforeach; ?>
          </select></div>
      </div>
      <div class="row g-3 mt-2 text-center">
        <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="text-muted small">Extra visits / mo</div>
          <div class="fs-4 fw-bold" id="roi-extra-visits">—</div></div></div>
        <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="text-muted small">Extra revenue / mo</div>
          <div class="fs-4 fw-bold text-success" id="roi-extra-revenue">—</div></div></div>
        <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="text-muted small">Net gain after plan</div>
          <div class="fs-4 fw-bold text-success" id="roi-net-gain">—</div></div></div>
        <div class="col-6 col-md-3"><div class="border rounded p-3"><div class="text-muted small">Return on plan cost</div>
          <div class="fs-4 fw-bold" id="roi-multiple">—</div></div></div>
      </div>
      <p class="text-muted small mt-3 mb-0" id="roi-note"></p>
    </div>
  </div>
  <div class="card border-0 shadow mt-5" id="referral-bonus">
    <div class="card-body p-4 text-center">
      <h2 class="h4 fw-bold">Refer a business — get 6 months free</h2>
      <p class="lead mb-2">Refer a business: <strong>they get 1 month free</strong>,
      <strong>you get 6 months free</strong> after their first payment.</p>
      <p class="text-muted mb-3">The referral program comes with the stamp-card plans (LITE, GROWTH and PREMIUM — not REVIEWS). Your referral link is in Dashboard → Referrals, with full bonus
      tracking: signups, first payments, months earned, remaining and applied.</p>
      <a href="/signup" class="btn btn-primary">Start your free trial</a>
      <a href="/referral-program" class="btn btn-outline-primary">How the referral program works</a>
      <p class="text-muted small mt-3 mb-0">Terms: one 6-month bonus per referred business, earned after
      their first paid package (not at signup or during trial). Free months apply one at a time at
      renewal as $0 invoices and expire 24 months after earning. Referred businesses get 1 month free
      as a 30-day trial extension. Cancel/refund of the first payment within 30 days revokes unapplied months.</p>
    </div>
  </div>
  <?php \App\Core\View::partial('partials/live_vs_setup'); ?>
  <div class="text-center mt-5">
    <h2 class="h4 fw-bold">Questions?</h2>
    <p class="text-muted">See the <a href="/google-reviews">REVIEWS plan in detail</a>, how <a href="/google-maps">Google Maps positioning</a> works, the <a href="/faq">FAQ</a> or <a href="/contact">talk to us</a>. Every stamp-card plan includes customer notifications, program changes and unlimited stamps; REVIEWS includes none of those, by design.</p>
  </div>
</section>
<script>
var billingInterval = 'monthly';
document.querySelectorAll('.interval-btn').forEach(function (btn) {
  btn.addEventListener('click', function () {
    billingInterval = btn.dataset.interval;
    document.querySelectorAll('.interval-btn').forEach(function (b) {
      b.classList.toggle('btn-primary', b === btn);
      b.classList.toggle('btn-outline-primary', b !== btn);
      b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
    });
    document.querySelectorAll('.price').forEach(function (el) { el.textContent = el.dataset[billingInterval]; });
    document.querySelectorAll('.billing-note').forEach(function (el) { el.textContent = el.dataset[billingInterval]; });
    document.querySelectorAll('.signup-link').forEach(function (el) {
      el.href = '/signup?plan=' + el.dataset.planSlug + '&interval=' + billingInterval;
    });
    document.dispatchEvent(new CustomEvent('billing-interval', {detail: billingInterval}));
  });
});
</script>
<script>
(function () {
  var avg = document.getElementById('roi-avg-order');
  var visits = document.getElementById('roi-visits');
  var uplift = document.getElementById('roi-uplift');
  var plan = document.getElementById('roi-plan');
  if (!avg || !plan) return;
  function money(n) { return '$' + n.toLocaleString(undefined, {maximumFractionDigits: 0}); }
  function compute() {
    var a = Math.max(0, parseFloat(avg.value) || 0);
    var v = Math.max(0, parseFloat(visits.value) || 0);
    var u = Math.min(100, Math.max(0, parseFloat(uplift.value) || 0));
    document.getElementById('roi-uplift-label').textContent = u + '%';
    var opt = plan.options[plan.selectedIndex];
    var interval = window.billingInterval || 'monthly';
    var cost = interval === 'yearly' ? (parseFloat(opt.dataset.yearly) || 0) / 12
      : interval === 'quarterly' ? (parseFloat(opt.dataset.quarterly) || 0) / 3
      : (parseFloat(opt.dataset.monthly) || 0);
    var extraVisits = v * u / 100;
    var extraRevenue = extraVisits * a;
    var net = extraRevenue - cost;
    var multiple = cost > 0 ? extraRevenue / cost : 0;
    var payback = a > 0 ? Math.ceil(cost / a) : 0;
    document.getElementById('roi-extra-visits').textContent = Math.round(extraVisits).toLocaleString();
    document.getElementById('roi-extra-revenue').textContent = money(extraRevenue);
    document.getElementById('roi-net-gain').textContent = money(net);
    document.getElementById('roi-multiple').textContent = multiple ? multiple.toFixed(1) + 'x' : '—';
    document.getElementById('roi-note').textContent =
      'Plan cost ' + money(cost) + '/month' + (interval !== 'monthly' ? ' (' + interval + ' billing)' : '') +
      ' — just ' + payback + ' extra visit' + (payback === 1 ? '' : 's') + ' a month pays for it. Estimate only; your mileage may vary.';
  }
  [avg, visits, uplift, plan].forEach(function (el) {
    el.addEventListener('input', compute);
    el.addEventListener('change', compute);
  });
  document.addEventListener('billing-interval', compute);
  compute();
})();
</script>
