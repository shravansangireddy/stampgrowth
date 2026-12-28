<?php
$setup = $data['setup'] ?? ((($data['plan'] ?? '') === 'reviews') ? 'reviews' : 'program');
$steps = ['Account', 'Business profile', 'First location', $setup === 'reviews' ? 'Google reviews' : 'Loyalty program', 'Choose plan', 'Payment'];
?>
<div class="row justify-content-center"><div class="col-lg-8">
  <h1 class="fw-bold">Set up your business</h1>
  <div class="d-flex gap-2 my-4 flex-wrap">
    <?php foreach ($steps as $i => $label): $n = $i + 1; ?>
      <span class="badge <?= $n < $step ? 'text-bg-success' : ($n === $step ? 'text-bg-primary' : 'text-bg-light') ?> p-2">
        <?= $n < $step ? '✓' : $n ?>. <?= e($label) ?>
      </span>
    <?php endforeach; ?>
  </div>

  <?php if ($step === 2): ?>
  <form method="post" action="/onboarding/business" enctype="multipart/form-data" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <h2 class="h4">Business profile</h2>
    <div class="mb-3"><label class="form-label">Business name *</label><input name="name" class="form-control" required placeholder="e.g. Scoop & Smile Ice Cream" aria-label="Business name"></div>
    <div class="row">
      <div class="col-md-6 mb-3"><label class="form-label">Category</label>
        <select name="category" class="form-select" aria-label="Category">
          <option>Cafe / Coffee</option><option>Ice cream / Dessert</option><option>Salon / Beauty</option>
          <option>Car wash</option><option>Restaurant</option><option>Retail</option><option>Other</option>
        </select></div>
      <div class="col-md-6 mb-3"><label class="form-label">Logo (PNG/JPG, max 2 MB)</label><input name="logo" type="file" accept="image/*" class="form-control" aria-label="Logo (PNG/JPG, max 2 MB)"></div>
    </div>
    <div class="mb-3"><label class="form-label">Description</label><textarea name="description" class="form-control" rows="2" placeholder="What makes your place special?" aria-label="Description"></textarea></div>
    <div class="row">
      <div class="col-md-6 mb-3"><label class="form-label">Primary colour</label><input name="primary_color" type="color" value="#6d28d9" class="form-control form-control-color w-100" aria-label="Primary colour"></div>
      <div class="col-md-6 mb-3"><label class="form-label">Accent colour</label><input name="secondary_color" type="color" value="#f59e0b" class="form-control form-control-color w-100" aria-label="Accent colour"></div>
    </div>
    <button class="btn btn-primary btn-lg">Continue →</button>
  </form>

  <?php elseif ($step === 3): ?>
  <form method="post" action="/onboarding/location" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <h2 class="h4">Your first location</h2>
    <div class="mb-3"><label class="form-label">Location name</label><input name="name" class="form-control" value="Main location" aria-label="Location name"></div>
    <div class="mb-3"><label class="form-label">Address</label><input name="address" class="form-control" placeholder="123 Main St" aria-label="Address"></div>
    <div class="row">
      <div class="col-md-5 mb-3"><label class="form-label">City</label><input name="city" class="form-control" aria-label="City"></div>
      <div class="col-md-4 mb-3"><label class="form-label">State</label><input name="state" class="form-control" aria-label="State"></div>
      <div class="col-md-3 mb-3"><label class="form-label">ZIP</label><input name="zip" class="form-control" aria-label="ZIP"></div>
    </div>
    <div class="row">
      <div class="col-md-4 mb-3"><label class="form-label">Phone</label><input name="phone" class="form-control" aria-label="Phone"></div>
      <div class="col-md-4 mb-3"><label class="form-label">Latitude</label><input name="lat" class="form-control" placeholder="35.2271" aria-label="Latitude"></div>
      <div class="col-md-4 mb-3"><label class="form-label">Longitude</label><input name="lng" class="form-control" placeholder="-80.8431" aria-label="Longitude"></div>
    </div>
    <div class="mb-3"><label class="form-label">Google Maps link (GROWTH+)</label><input name="google_maps_url" class="form-control" placeholder="https://maps.google.com/?q=..." aria-label="Google Maps link (GROWTH+)"></div>
    <div class="row">
      <div class="col-md-4 mb-3"><label class="form-label">Mon–Fri hours</label><input name="hours_weekday" class="form-control" value="9:00–18:00" aria-label="Mon–Fri hours"></div>
      <div class="col-md-4 mb-3"><label class="form-label">Saturday</label><input name="hours_saturday" class="form-control" value="10:00–16:00" aria-label="Saturday"></div>
      <div class="col-md-4 mb-3"><label class="form-label">Sunday</label><input name="hours_sunday" class="form-control" value="Closed" aria-label="Sunday"></div>
    </div>
    <button class="btn btn-primary btn-lg">Continue →</button>
  </form>

  <?php elseif ($step === 4 && $setup === 'reviews'): ?>
  <form method="post" action="/onboarding/review" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <h2 class="h4">Your Google review link</h2>
    <p class="text-muted">This is the one thing REVIEWS needs from you. In Google Maps or your Business
    Profile, open <strong>Get more reviews</strong> and copy the link — or enter your Place ID if you have it.
    Everyone who scans your QR sees this same link, whatever rating they leave with us.</p>
    <div class="mb-3"><label class="form-label" for="ob-review-url">Google review link</label>
      <input id="ob-review-url" name="google_review_url" class="form-control" placeholder="https://g.page/r/.../review"
             value="<?= e($business['google_review_url'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label" for="ob-place-id">…or Google Place ID</label>
      <input id="ob-place-id" name="google_place_id" class="form-control" placeholder="ChIJ..."
             value="<?= e($business['google_place_id'] ?? '') ?>">
      <div class="form-text">A Place ID also lets us check your listing's rating and count once automatic checks are switched on.</div></div>
    <?php if (!empty($reviewUrl)): ?>
    <div class="d-flex flex-wrap gap-3 align-items-center border rounded p-3 mb-3">
      <div><?= \App\Services\QrService::img($reviewUrl, 140, 'QR code for your review page') ?></div>
      <div class="small">
        <strong>Your review page is already live:</strong><br>
        <a href="<?= e($reviewUrl) ?>" target="_blank" rel="noopener"><?= e($reviewUrl) ?></a>
        <p class="text-muted mb-0 mt-1">After checkout you'll print the counter poster, cards and receipt
        copy from Review QR &amp; materials — each placement is tracked separately, so you'll see which one
        earns its spot. No hardware required — a programmed kit is there later if you want one.</p>
      </div>
    </div>
    <?php endif; ?>
    <div class="d-flex gap-2 flex-wrap">
      <button class="btn btn-primary btn-lg">Continue →</button>
      <button class="btn btn-outline-secondary btn-lg" name="skip" value="1" formnovalidate>I'll add it later</button>
    </div>
    <p class="text-muted small mt-2 mb-0">Skipping is fine. Your page can take private notes straight away,
    and your checklist will keep reminding you about the link.</p>
  </form>

  <?php elseif ($step === 4): ?>
  <form method="post" action="/onboarding/program" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <h2 class="h4">Your first loyalty program</h2>
    <div class="mb-3"><label class="form-label">Program name</label><input name="name" class="form-control" value="Loyalty card" aria-label="Program name"></div>
    <div class="mb-3"><label class="form-label">Type</label>
      <select name="type" class="form-select" id="program-type" aria-label="Type">
        <option value="stamp">Stamp card (e.g. 10 stamps = free item)</option>
        <option value="points">Points per $ spent</option>
        <option value="tiers">Visit-based tiers (Bronze → Platinum)</option>
      </select></div>
    <div class="row">
      <div class="col-md-4 mb-3"><label class="form-label">Stamps required</label><input name="stamps_required" type="number" min="2" value="10" class="form-control" aria-label="Stamps required"></div>
      <div class="col-md-4 mb-3"><label class="form-label">Points per $</label><input name="points_per_dollar" type="number" step="0.5" min="0" value="1" class="form-control" aria-label="Points per $"></div>
      <div class="col-md-4 mb-3"><label class="form-label">Points for reward</label><input name="points_required" type="number" min="10" value="100" class="form-control" aria-label="Points for reward"></div>
    </div>
    <div class="mb-3"><label class="form-label">Reward description</label><input name="reward_description" class="form-control" value="Free item" placeholder="e.g. Free coffee" aria-label="Reward description"></div>
    <div class="row">
      <div class="col-md-3 mb-3"><label class="form-label">Welcome bonus stamps</label><input name="welcome_bonus" type="number" min="0" value="1" class="form-control" aria-label="Welcome bonus stamps"></div>
      <div class="col-md-3 mb-3"><label class="form-label">Card expiry (days, 0=never)</label><input name="expiry_days" type="number" min="0" value="0" class="form-control" aria-label="Card expiry (days, 0=never)"></div>
      <div class="col-md-3 mb-3"><label class="form-label">Max stamps/day/customer</label><input name="max_stamps_per_day" type="number" min="0" value="3" class="form-control" aria-label="Max stamps/day/customer"></div>
      <div class="col-md-3 mb-3"><label class="form-label">Cooldown (minutes)</label><input name="cooldown_minutes" type="number" min="0" value="60" class="form-control" aria-label="Cooldown (minutes)"></div>
    </div>
    <div class="mb-3"><label class="form-label">Birthday reward</label><input name="birthday_reward" class="form-control" placeholder="e.g. Free dessert on your birthday" aria-label="Birthday reward"></div>
    <button class="btn btn-primary btn-lg">Continue →</button>
  </form>

  <?php elseif ($step === 6 && !empty($selectedPlan)): ?>
  <?php
    $interval = \App\Services\CardDesignService::normalizeInterval($data['interval'] ?? 'monthly');
    $chargeAmount = \App\Services\TrialBillingService::trialChargeAmount($selectedPlan, $interval, $couponRow ?? null);
  ?>
  <div class="card border-0 shadow-sm p-4">
    <h2 class="h4">Add your payment method</h2>
    <?php if (!empty($referralBonus)): ?>
    <div class="alert alert-success">🎉 <strong>Referral bonus: 1 month free</strong> — your trial is
    extended by 30 days to <strong><?= (int)($trialDays ?? 44) ?> days</strong>.
    First charge <?= e($trialEndDate) ?>.</div>
    <?php endif; ?>
    <p class="text-muted"><?= e(\App\Services\PayPalService::paymentWording()) ?> activates your <strong><?= (int)($trialDays ?? 14) ?>-day free trial</strong>.
    <strong>You won't be charged until <?= e($trialEndDate) ?>.</strong>
    Cancel anytime before then and you will not be charged.</p>
    <div class="border rounded p-3 mb-3">
      <div class="d-flex justify-content-between">
        <div><strong>StampGrowth <?= e($selectedPlan['name']) ?></strong>
          <div class="text-muted small">Billed <?= e($interval) ?> after your trial
          <?php if (!empty($couponRow)): ?>· coupon <code><?= e($couponRow['code']) ?></code> applied to your first payment<?php endif; ?></div></div>
        <div class="text-end">
          <div class="fs-4 fw-bold"><?= e(money($chargeAmount)) ?></div>
          <div class="text-muted small">due <?= e($trialEndDate) ?> · $0 today</div>
        </div>
      </div>
    </div>
    <?php if (!empty($stripeConfigured)): ?>
      <form method="post" action="/onboarding/payment">
        <?= csrf_field() ?><input type="hidden" name="provider" value="stripe">
        <button class="btn btn-primary btn-lg w-100">💳 Pay by card via Stripe — $0 today 🎉</button>
        <p class="text-muted small text-center mt-2 mb-0">🔒 Recommended. Your card is collected by Stripe on their
        secure page and never touches our server. First charge <?= e(money($chargeAmount)) ?> on <?= e($trialEndDate) ?>.</p>
      </form>
      <?php if (!empty($paypalConfigured)): ?>
      <div class="d-flex align-items-center gap-3 my-3"><hr class="flex-grow-1"><span class="text-muted small">or</span><hr class="flex-grow-1"></div>
      <?php \App\Core\View::partial('partials/paypal_checkout', [
          'ppAction' => '/onboarding/payment',
          'ppSubmit' => 'Start my free trial — $0 today with',
          'ppConfigured' => true,
          'ppMerchantEmail' => $paypalMerchantEmail ?? '',
          'ppAmount' => $chargeAmount,
          'ppTrialEndDate' => $trialEndDate,
          'ppHidden' => ['provider' => 'paypal'],
      ]); ?>
      <?php endif; ?>
    <?php elseif (!empty($paypalConfigured)): ?>
      <?php \App\Core\View::partial('partials/paypal_checkout', [
          'ppAction' => '/onboarding/payment',
          'ppSubmit' => 'Start my free trial — $0 today with',
          'ppConfigured' => true,
          'ppMerchantEmail' => $paypalMerchantEmail ?? '',
          'ppAmount' => $chargeAmount,
          'ppTrialEndDate' => $trialEndDate,
          'ppHidden' => ['provider' => 'paypal'],
      ]); ?>
    <?php else: ?>
      <div class="alert alert-info mb-0">Checkout is being connected — please contact support to activate your trial.</div>
    <?php endif; ?>
  </div>

  <?php else: ?>
  <form method="post" action="/onboarding/plan" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <h2 class="h4">Choose your plan</h2>
    <?php if (!empty($referralBonus)): ?>
    <div class="alert alert-success">🎉 <strong>Referral bonus: 1 month free</strong> — your trial is
    extended by 30 days (<?= (int)($trialDays ?? 44) ?> days total). First charge <?= e($trialEndDate) ?>.</div>
    <?php endif; ?>
    <p class="text-muted">Every plan starts with a <strong><?= (int)($trialDays ?? 14) ?>-day free trial</strong>. <?= e(\App\Services\PayPalService::paymentWording()) ?> is connected
    next, but <strong>you are charged only after the trial completes</strong> — cancel anytime
    before then and you pay nothing.</p>
    <?php
    $loyaltyPlans = array_values(array_filter($plans, fn($p) => $p['slug'] !== 'reviews'));
    $reviewsPlan = null;
    foreach ($plans as $p) if ($p['slug'] === 'reviews') $reviewsPlan = $p;
    ?>
    <div class="row g-3 mb-3">
      <?php foreach ($loyaltyPlans as $plan): ?>
      <div class="col-md-4">
        <label class="card h-100 p-3 plan-choice">
          <input type="radio" name="plan_id" value="<?= (int)$plan['id'] ?>" <?= $plan['slug'] === ($data['plan'] ?? 'growth') ? 'checked' : '' ?> class="form-check-input mb-2">
          <strong><?= e($plan['name']) ?></strong>
          <span class="fs-4 fw-bold">$<?= e(number_format((float)$plan['price_monthly'], 2)) ?><span class="fs-6 text-muted">/mo</span></span>
          <span class="text-muted small"><?= e($plan['description']) ?></span>
          <span class="small mt-2">
            <?= (int)$plan['max_locations'] < 0 ? 'Unlimited locations' : (int)$plan['max_locations'] . ' location(s)' ?> ·
            <?= (int)$plan['max_sellers'] < 0 ? 'unlimited staff' : (int)$plan['max_sellers'] . ' staff profiles, owner not counted' ?>
          </span>
        </label>
      </div>
      <?php endforeach; ?>
    </div>
    <?php if ($reviewsPlan): ?>
    <div class="row g-3 mb-3"><div class="col-12">
      <label class="card h-100 p-3 plan-choice border-primary">
        <span class="d-flex flex-wrap align-items-baseline gap-2">
          <input type="radio" name="plan_id" value="<?= (int)$reviewsPlan['id'] ?>" <?= ($data['plan'] ?? '') === 'reviews' ? 'checked' : '' ?> class="form-check-input">
          <strong>⭐ <?= e($reviewsPlan['name']) ?> — reviews only</strong>
          <span class="fs-4 fw-bold">$<?= e(number_format((float)$reviewsPlan['price_monthly'], 2)) ?><span class="fs-6 text-muted">/mo</span></span>
          <span class="badge text-bg-light">1 location</span>
        </span>
        <span class="text-muted small mt-1"><?= e($reviewsPlan['description']) ?></span>
        <span class="small mt-2"><strong>In:</strong> review QR, posters and receipt copy, NFC tag instructions,
        private feedback, review analytics with CSV, listing snapshots, alerts, and Google monitoring with
        50 AI reply drafts a month once Google approves our access.
        <strong>Not in:</strong> stamp cards, customers, wallet passes, campaigns, win-back, referrals, staff
        app, API. Move to GROWTH any time and your reviews come with you.</span>
      </label>
    </div></div>
    <?php endif; ?>
    <div class="row">
      <div class="col-md-6 mb-3">
        <label class="form-label">Billing interval (after trial)</label>
        <select name="interval" class="form-select" aria-label="Billing interval (after trial)">
          <option value="monthly" <?= ($data['interval'] ?? 'monthly') === 'monthly' ? 'selected' : '' ?>>Monthly</option>
          <option value="quarterly" <?= ($data['interval'] ?? 'monthly') === 'quarterly' ? 'selected' : '' ?>>Quarterly — save 10%</option>
          <option value="yearly" <?= ($data['interval'] ?? 'monthly') === 'yearly' ? 'selected' : '' ?>>Yearly — 2 months free</option>
        </select>
      </div>
      <div class="col-md-6 mb-3">
        <label class="form-label">Coupon (optional)</label>
        <input name="coupon" class="form-control" placeholder="Coupon code"
               value="<?= e($data['coupon'] ?? (!empty($founding) && ($founding['seats_left'] === null || $founding['seats_left'] > 0) ? $founding['code'] : '')) ?>" aria-label="Coupon (optional)">
        <?php if (!empty($founding) && ($founding['seats_left'] === null || $founding['seats_left'] > 0)): ?>
        <div class="form-text">🎉 Founding members: <?= (int)$founding['discount_percent'] ?>% off your first payment
        <?php if ($founding['seats_left'] !== null): ?>— <?= (int)$founding['seats_left'] ?> of <?= (int)$founding['seats_total'] ?> seats left<?php endif; ?>.</div>
        <?php endif; ?>
      </div>
    </div>
    <button class="btn btn-primary btn-lg">Continue to payment →</button>
    <p class="text-muted small mt-2 mb-0">$0 today. First charge only after your <?= (int)($trialDays ?? 14) ?>-day trial ends.</p>
  </form>
  <?php endif; ?>
</div></div>
