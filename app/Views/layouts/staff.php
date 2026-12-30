<?php use App\Core\Auth; $user = Auth::user(); ?><!doctype html>
<html lang="en">
<head>
<?php \App\Core\View::partial('partials/analytics'); ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'Staff') ?></title>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="<?= e($business['primary_color'] ?? '#6d28d9') ?>">
<link rel="icon" href="/assets/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css?v=20261230a" rel="stylesheet">
</head>
<body class="bg-light">
<a class="skip-link" href="#main">Skip to main content</a>
<header>
<nav class="navbar navbar-dark ls-nav-contrast" aria-label="Account" style="background:<?= e($business['primary_color'] ?? '#6d28d9'); ?>;color:<?= e(\App\Services\CardDesignService::readableOn($business['primary_color'] ?? '#6d28d9', '#ffffff')) ?>">
  <div class="container">
    <a class="navbar-brand fw-bold" href="/staff">★ <?= e($business['name'] ?? 'Staff') ?></a>
    <div class="d-flex align-items-center gap-2">
      <a class="btn btn-sm btn-outline-light" href="/staff/promo"><span aria-hidden="true">🎟️</span> Promo code</a>
      <a class="btn btn-sm btn-outline-light" href="/my-stores"><span aria-hidden="true">⇄</span> Switch store</a>
      <span class="text-white small"><?= e($user['name'] ?? '') ?></span>
      <form method="post" action="/logout" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-light">Log out</button></form>
    </div>
  </div>
</nav>
</header>
<main id="main" tabindex="-1" class="container py-3" style="max-width:720px">
  <?php foreach (flashes() as $flash): ?><div role="<?= $flash['type']==='danger'?'alert':'status' ?>" class="alert alert-<?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endforeach; ?>
  <?= $content ?>
</main>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js"></script>
<script src="https://unpkg.com/html5-qrcode@2.3.8/html5-qrcode.min.js"></script>
<script src="/assets/js/app.js?v=20261230a"></script>
</body>
</html>
