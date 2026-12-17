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
  '/dashboard/feedback' => '⭐ Feedback',
  '/dashboard/geofence' => '📍 Nearby push',
  '/dashboard/case-study' => '📖 Results story',
  '/dashboard/designer' => '🪪 Card designer',
  '/dashboard/qr' => '🔳 QR code & stand',
  '/dashboard/branding' => '🎨 Branding',
  '/dashboard/api-keys' => '🔑 API & webhooks',
  '/dashboard/billing' => '💳 Billing',
  '/dashboard/support' => '🛟 Support',
  '/dashboard/settings' => '⚙️ Settings',
];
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
<link href="/assets/css/app.css?v=20261216b" rel="stylesheet">
</head>
<body class="bg-light">
<a class="skip-link" href="#main">Skip to main content</a>
<?php if (!empty($_SESSION['impersonator_id'])): ?>
<div class="alert alert-warning text-center mb-0 rounded-0">
  Impersonation mode — actions are audited.
  <form method="post" action="/admin/stop-impersonate" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-dark">Stop impersonating</button></form>
</div>
<?php endif; ?>
<nav class="navbar navbar-dark" style="background:<?= e($biz['primary_color'] ?? '#6d28d9') ?>">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="/dashboard">★ <?= e($biz['name'] ?? 'StampGrowth') ?></a>
    <div class="d-flex align-items-center gap-2">
      <a class="btn btn-sm btn-outline-light" href="/my-stores">⇄ Switch store</a>
      <?php if ($biz): ?><a class="btn btn-sm btn-light" href="/b/<?= e($biz['slug']) ?>" target="_blank" rel="noopener">Public page <span class="visually-hidden">(opens in new tab)</span></a>
      <a class="btn btn-sm btn-outline-light" href="/staff">Staff app</a><?php endif; ?>
      <span class="text-white small d-none d-md-inline"><?= e($user['name'] ?? '') ?></span>
      <form method="post" action="/logout" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-light">Log out</button></form>
    </div>
  </div>
</nav>
<div class="container-fluid">
  <div class="row">
    <aside class="col-md-3 col-lg-2 py-3"><nav aria-label="Dashboard">
      <div class="list-group">
        <?php foreach ($nav as $href => $label): ?>
          <a class="list-group-item list-group-item-action <?= $path === $href ? 'active' : '' ?>" href="<?= e($href) ?>"<?= $path===$href?' aria-current="page"':'' ?>><?= e($label) ?></a>
        <?php endforeach; ?>
      </div></nav>
      <?php if ($biz): ?>
      <div class="card mt-3"><div class="card-body small">
        <div class="text-muted">Business code (staff PIN login)</div>
        <div class="fs-5 fw-bold"><?= e($biz['business_code']) ?></div>
      </div></div>
      <?php endif; ?>
    </aside>
    <main id="main" tabindex="-1" class="col-md-9 col-lg-10 py-3">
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
<script src="/assets/js/app.js?v=20261216b"></script>
</body>
</html>
