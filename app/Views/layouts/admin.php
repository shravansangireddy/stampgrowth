<?php
use App\Core\Auth;
$user = Auth::user();
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$nav = [
  '/admin' => '📊 Metrics',
  '/admin/businesses' => '🏪 Businesses',
  '/admin/reviews' => '⭐ Reviews plans & usage',
  '/admin/review-kits' => '📲 Review kit orders',
  '/admin/plans' => '💎 Plans & flags',
  '/admin/coupons' => '🎟️ Coupons',
  '/admin/crm' => '🧲 Sales CRM',
  '/admin/niche-pages' => '🎯 Niche pages',
  '/admin/case-studies' => '📖 Case studies',
  '/admin/prompt-funnel' => '🔒 Upgrade funnel',
  '/admin/referrals' => '🎁 Referral bonuses',
  '/admin/resellers' => '🤝 Resellers',
  '/admin/tickets' => '🛟 Support tickets',
  '/admin/announcements' => '📣 Announcements',
  '/admin/email-templates' => '✉️ Email templates',
  '/admin/contact-messages' => '📬 Contact messages',
  '/admin/billing-config' => '💳 Billing providers',
  '/admin/google-setup' => '🔗 Google & AI',
  '/admin/gap-analysis' => '📊 Gap analysis',
  '/admin/settings' => '⚙️ System settings',
  '/admin/logs' => '🧾 Activity logs',
];
?><!doctype html>
<html lang="en">
<head>
<?php \App\Core\View::partial('partials/analytics'); ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Super Admin') ?> — StampGrowth</title>
<link rel="icon" href="/assets/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css?v=20261228d" rel="stylesheet">
</head>
<body class="bg-light">
<a class="skip-link" href="#main">Skip to main content</a>
<header>
<nav class="navbar navbar-dark bg-dark" aria-label="Account">
  <div class="container-fluid">
    <a class="navbar-brand fw-bold" href="/admin">StampGrowth Super Admin</a>
    <div class="d-flex align-items-center gap-2">
      <span class="text-white small"><?= e($user['name'] ?? '') ?></span>
      <form method="post" action="/logout" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-light">Log out</button></form>
    </div>
  </div>
</nav>
</header>
<div class="container-fluid"><div class="row">
  <aside class="col-md-3 col-lg-2 py-3" aria-label="Admin sections">
    <nav aria-label="Admin"><div class="list-group">
      <?php foreach ($nav as $href => $label): $navActive = $path === $href || ($href !== '/admin' && str_starts_with($path, $href . '/')); ?>
        <a class="list-group-item list-group-item-action <?= $navActive ? 'active' : '' ?>" href="<?= e($href) ?>"<?= $navActive ? ' aria-current="page"' : '' ?>><?php $lp = explode(' ', $label, 2); ?><span aria-hidden="true"><?= e($lp[0]) ?></span> <?= e($lp[1] ?? '') ?></a>
      <?php endforeach; ?>
    </div></nav>
  </aside>
  <main id="main" tabindex="-1" class="col-md-9 col-lg-10 py-3">
    <?php foreach (flashes() as $flash): ?><div role="<?= $flash['type']==='danger'?'alert':'status' ?>" class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endforeach; ?>
    <?= $content ?>
  </main>
</div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script src="/assets/js/app.js?v=20261228d"></script>
</body>
</html>
