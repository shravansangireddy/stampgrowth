<?php
use App\Core\Auth;
$user = Auth::user();
$biz = $business ?? Auth::business();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$nav = [
  '/my-stores' => '🏪 My Stores',
  '/dashboard' => '📊 Dashboard',
  '/dashboard/locations' => '📍 Locations',
  '/dashboard/staff' => '🧑‍🤝‍🧑 Staff',
  '/dashboard/programs' => '🎴 Programs',
  '/dashboard/customers' => '👥 Customers',
  '/dashboard/rewards' => '🎁 Rewards',
  '/dashboard/campaigns' => '✉️ Campaigns',
  '/dashboard/checklist' => '🚀 Getting started',
  '/dashboard/automations' => '🤖 Automations',
  '/dashboard/automations/winback' => '↩️ Win-back',
  '/dashboard/tiers' => '🥇 Tiers',
  '/dashboard/retention' => '📈 Retention',
  '/dashboard/stats' => '📈 Advanced stats',
  '/dashboard/referrals' => '🎁 Referrals',
  '/dashboard/feedback' => '⭐ Reviews & feedback',
  '/dashboard/review-materials' => '🖨️ Review QR & materials',
  '/dashboard/review-nfc' => '📲 NFC & listing snapshots',
  '/dashboard/review-kits' => '🛒 Order a review kit',
  '/dashboard/review-alerts' => '🔔 Review alerts',
  '/dashboard/google-reviews' => '💬 Google reviews',
  '/dashboard/geofence' => '📍 Nearby push',
  '/dashboard/case-study' => '📖 Results story',
  '/dashboard/designer' => '🪪 Card designer',
  '/dashboard/qr' => '🔳 QR code & stand',
  '/dashboard/branding' => '🎨 Branding',
  '/dashboard/api-keys' => '🔑 API & webhooks',
  '/dashboard/site-audit' => '🔎 Site Audit',
  '/dashboard/billing' => '💳 Billing',
  '/dashboard/support' => '🛟 Support',
  '/dashboard/settings' => '⚙️ Settings',
];
// REVIEWS gets its own nav (20261220f): the review areas it paid for, then
// one quiet locked section. A dozen padlocks mixed into the working menu
// reads as nagging, and hiding them entirely would hide the upgrade path.
$hasLoyalty = true;
if ($biz) {
    try { $hasLoyalty = \App\Services\PlanService::hasLoyalty((int)$biz['id']); }
    catch (\Throwable $e) { $hasLoyalty = true; }
}
if (!$hasLoyalty) {
    $nav = [
      '/my-stores' => '🏪 My Stores',
      '/dashboard' => '📊 Dashboard',
      '/dashboard/starter-kit' => '🧰 Starter kit',
      '/dashboard/feedback' => '⭐ Reviews & feedback',
      '/dashboard/review-materials' => '🖨️ Review QR & materials',
      '/dashboard/review-nfc' => '📲 NFC & listing snapshots',
      '/dashboard/review-kits' => '🛒 Order a review kit',
      '/dashboard/review-alerts' => '🔔 Review alerts',
      '/dashboard/google-reviews' => '💬 Google reviews',
      '/dashboard/locations' => '📍 Location',
      '/dashboard/branding' => '🎨 Branding',
      '/dashboard/site-audit' => '🔎 Site Audit',
  '/dashboard/billing' => '💳 Billing',
      '/dashboard/support' => '🛟 Support',
      '/dashboard/settings' => '⚙️ Settings',
    ];
}
// New review alerts, badged in the nav (20261220c). Fail-soft by design:
// this layout wraps every dashboard page, so a missing migration, a shop
// without the feature or a slow table must cost a badge, never a page.
$reviewAlertsNew = 0;
if ($biz && class_exists(\App\Services\ReviewAlertService::class)) {
    try {
        // Only for shops that can open the inbox: a badge counting alerts
        // a LITE owner can't read would be a tease, not information.
        if (\App\Services\PlanService::hasFeature((int)$biz['id'], \App\Services\ReviewAlertService::FEATURE)) {
            // open_new, not the 30-day 'new': an alert from six weeks ago
            // is still waiting, and the badge shouldn't forget it.
            $alertSummary = \App\Services\ReviewAlertService::summary((int)$biz['id'], 30);
            $reviewAlertsNew = (int)($alertSummary['open_new'] ?? $alertSummary['new'] ?? 0);
        }
    } catch (\Throwable $e) { $reviewAlertsNew = 0; }
}
?><!doctype html>
<html lang="en">
<head>
<?php \App\Core\View::partial('partials/analytics'); ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Dashboard') ?> — StampGrowth</title>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="<?= e($biz['primary_color'] ?? '#6d28d9') ?>">
<link rel="icon" href="/assets/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css?v=20261228d" rel="stylesheet">
</head>
<body class="bg-light">
<a class="skip-link" href="#main">Skip to main content</a>
<?php if (!empty($_SESSION['impersonator_id'])): ?>
<div class="alert alert-warning text-center mb-0 rounded-0">
  Impersonation mode — actions are audited.
  <form method="post" action="/admin/stop-impersonate" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-dark">Stop impersonating</button></form>
</div>
<?php endif; ?>
<header>
<nav class="navbar navbar-dark ls-nav-contrast" aria-label="Account" style="background:<?= e($biz['primary_color'] ?? '#6d28d9'); ?>;color:<?= e(\App\Services\CardDesignService::readableOn($biz['primary_color'] ?? '#6d28d9', '#ffffff')) ?>">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="/dashboard">★ <?= e($biz['name'] ?? 'StampGrowth') ?></a>
    <div class="d-flex align-items-center gap-2">
      <a class="btn btn-sm btn-outline-light" href="/my-stores">⇄ Switch store</a>
      <?php if ($biz): ?><a class="btn btn-sm btn-light" href="<?= $hasLoyalty ? '/b/' . e($biz['slug']) : '/review/' . e($biz['slug']) ?>" target="_blank" rel="noopener"><?= $hasLoyalty ? 'Public page' : 'Review page' ?> <span class="visually-hidden">(opens in new tab)</span></a>
      <?php if ($hasLoyalty): ?><a class="btn btn-sm btn-outline-light" href="/staff">Staff app</a><?php endif; ?><?php endif; ?>
      <span class="text-white small d-none d-md-inline"><?= e($user['name'] ?? '') ?></span>
      <form method="post" action="/logout" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-light">Log out</button></form>
    </div>
  </div>
</nav>
</header>
<div class="container-fluid">
  <div class="row">
    <aside class="col-md-3 col-lg-2 py-3" aria-label="Dashboard sections"><nav aria-label="Dashboard">
      <div class="list-group">
        <?php foreach ($nav as $href => $label): ?>
          <?php $navActive = $path === $href || ($href === '/dashboard/google-reviews' && $path === '/dashboard/review-monitoring'); ?>
          <a class="list-group-item list-group-item-action <?= $navActive ? 'active' : '' ?>" href="<?= e($href) ?>"<?= $navActive?' aria-current="page"':'' ?>><?php $lp = explode(' ', $label, 2); ?><span aria-hidden="true"><?= e($lp[0]) ?></span> <?= e($lp[1] ?? '') ?><?php if ($href === '/dashboard/review-alerts' && $reviewAlertsNew > 0): ?> <span class="badge rounded-pill text-bg-danger"><?= (int)$reviewAlertsNew ?><span class="visually-hidden"> new review alerts</span></span><?php endif; ?></a>
        <?php endforeach; ?>
      </div>
      <?php if (!$hasLoyalty): ?>
      <div class="text-muted small text-uppercase fw-bold mt-3 mb-1">Stamp card — not in REVIEWS</div>
      <div class="list-group">
        <?php foreach (\App\Services\PlanAccessService::LOCKED_NAV as $feature => $label): ?>
        <a class="list-group-item list-group-item-action text-muted" href="/dashboard/upgrade?feature=<?= e($feature) ?>"><?= e($label) ?> <span aria-hidden="true">🔒</span><span class="visually-hidden">(not included in REVIEWS)</span></a>
        <?php endforeach; ?>
      </div>
      <p class="small text-muted mt-2">GROWTH adds all of it and keeps your reviews. <a href="/dashboard/upgrade?feature=stamp_cards">Compare</a></p>
      <?php endif; ?>
      </nav>
      <?php if ($biz && $hasLoyalty): ?>
      <div class="card mt-3"><div class="card-body small">
        <div class="text-muted">Business code (staff PIN login)</div>
        <div class="fs-5 fw-bold"><?= e($biz['business_code']) ?></div>
      </div></div>
      <?php endif; ?>
    </aside>
    <main id="main" tabindex="-1" class="col-md-9 col-lg-10 py-3">
      <div id="ls-live-region" aria-live="polite" class="visually-hidden"></div>
      <?php foreach (flashes() as $flash): ?>
        <div role="<?= $flash['type']==='danger'?'alert':'status' ?>" class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
      <?php endforeach; ?>
      <?php
      // Existing trial without a payment method: prompt to connect a card.
      // Charged only when the trial ends; cancel before = no charge.
      if ($biz && ($user['role_slug'] ?? '') === 'owner'
          && !str_starts_with($path, '/dashboard/billing') && $path !== '/onboarding') {
          try {
              $trialSub = \App\Services\PlanService::subscription((int)$biz['id']);
          } catch (\Throwable $e) { $trialSub = null; }
          if ($trialSub && $trialSub['status'] === 'trialing'
              && !\App\Services\TrialBillingService::hasPaymentMethod($trialSub)) {
              echo '<div class="alert alert-warning">💳 <strong>Add a payment method</strong> — your trial ends '
                  . e(date('M j, Y', strtotime($trialSub['trial_ends_at'])))
                  . '. ' . \App\Services\PayPalService::paymentWording() . ' — connect now and you are charged only when the trial ends; cancel anytime before then and you pay nothing. '
                  . '<a class="btn btn-sm btn-primary ms-2" href="/dashboard/billing/payment-method">Add payment method</a></div>';
          }
      }
      ?>
      <?= $content ?>
    </main>
  </div>
</div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="/assets/js/app.js?v=20261228d"></script>
</body>
</html>
