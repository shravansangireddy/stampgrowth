<?php
// Build 20261224c: selected plan + interval + price recapped before the
// form (audit: /signup lacked a plan recap), show-password toggle reusing
// the login pattern. Prices come from the plans table when available;
// the fallback map mirrors seed/migration prices so the page still
// renders honestly without a database.
$planSlug = strtolower((string)($_GET['plan'] ?? 'growth'));
$interval = \App\Services\CardDesignService::normalizeInterval((string)($_GET['interval'] ?? 'monthly'));
$fallbackPlans = [
    'lite'    => ['name' => 'LITE',    'price_monthly' => 9.99,  'price_quarterly' => 26.99,  'price_yearly' => 99.90],
    'growth'  => ['name' => 'GROWTH',  'price_monthly' => 29.99, 'price_quarterly' => 80.99,  'price_yearly' => 299.90],
    'premium' => ['name' => 'PREMIUM', 'price_monthly' => 79.99, 'price_quarterly' => 215.99, 'price_yearly' => 799.90],
    'reviews' => ['name' => 'REVIEWS', 'price_monthly' => 24.99, 'price_quarterly' => 67.99,  'price_yearly' => 249.90],
];
$recapPlan = (!empty($selectedPlan) && ($selectedPlan['slug'] ?? '') === $planSlug)
    ? $selectedPlan
    : ($fallbackPlans[$planSlug] ?? $fallbackPlans['growth']);
if (!isset($fallbackPlans[$planSlug]) && empty($selectedPlan)) $planSlug = 'growth';
$recapPrice = \App\Services\CardDesignService::intervalPrice($recapPlan, $interval);
$intervalLabel = ['monthly' => 'month', 'quarterly' => 'quarter', 'yearly' => 'year'][$interval];
?>
<section class="container py-5" style="max-width:520px">
  <h1 class="fw-bold text-center">Start your 14-day free trial</h1>
  <p class="text-muted text-center">$0 today. We take your card at the end of setup and charge it only after your 14-day trial — cancel anytime before then.</p>
  <form method="post" action="/signup" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <input type="hidden" name="plan" value="<?= e($planSlug) ?>">
    <input type="hidden" name="interval" value="<?= e($interval) ?>">
    <div class="alert alert-light border" id="signup-plan-recap">
      <strong><?= e($recapPlan['name']) ?> plan — $<?= e(number_format($recapPrice, 2)) ?>/<?= e($intervalLabel) ?> after your 14-day free trial.</strong>
      <span class="d-block small text-muted">Billed <?= e($interval) ?>. $0 today; cancel anytime before the trial ends and pay nothing.
      <?php if ($planSlug === 'reviews'): ?>One location, review QR and posters, private feedback and review analytics. No stamp card on this plan; you can move to GROWTH later and keep everything.<?php elseif ($planSlug === 'growth' && empty($_GET['plan'])): ?>GROWTH is preselected because it is the plan most shops pick — campaigns, win-back and reviews included. Change it any time before you pay.<?php endif; ?>
      <a href="/pricing">Change plan</a></span>
    </div>
    <div class="mb-3"><label class="form-label" for="signup-name">Your name</label><input id="signup-name" name="name" class="form-control" required autocomplete="name"></div>
    <div class="mb-3"><label class="form-label" for="signup-email">Work email</label><input id="signup-email" name="email" type="email" class="form-control" required autocomplete="email"></div>
    <div class="mb-3"><label class="form-label" for="signup-phone">Phone (optional)</label><input id="signup-phone" name="phone" type="tel" class="form-control" autocomplete="tel"></div>
    <div class="mb-3"><label class="form-label" for="signup-password">Password</label>
      <div class="input-group">
        <input id="signup-password" name="password" type="password" class="form-control" required minlength="8" autocomplete="new-password" aria-describedby="signup-password-hint">
        <button class="btn btn-outline-secondary" type="button" data-toggle-visibility="signup-password" aria-controls="signup-password" aria-pressed="false" aria-label="Show password">Show</button>
      </div>
      <div class="form-text" id="signup-password-hint">At least 8 characters.</div></div>
    <p class="small text-muted">Have a promo code such as FOUNDING40 (40% off your first payment, one time)? You will enter it during setup, before checkout.</p>
    <button class="btn btn-primary w-100 btn-lg">Create account →</button>
    <p class="small text-muted text-center mt-3 mb-0">By creating an account, you agree to our
      <a href="/terms">Terms of Service</a> and <a href="/privacy">Privacy Policy</a>.
      Cancel anytime; customer CSV export is included on every stamp-card plan.</p>
    <div class="text-center mt-3 small">Already have an account? <a class="ls-tap-link" href="/login">Log in</a></div>
  </form>
</section>
