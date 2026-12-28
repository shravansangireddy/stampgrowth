<?php use App\Core\Auth; $user = Auth::user(); ?><!doctype html>
<html lang="en">
<head>
<?php \App\Core\View::partial('partials/analytics'); ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? 'My cards') ?> — StampGrowth</title>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#6d28d9">
<meta name="mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-capable" content="yes">
<link rel="icon" href="/assets/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css?v=20261228d" rel="stylesheet">
</head>
<body class="wallet-bg">
<a class="skip-link" href="#main">Skip to main content</a>
<header>
<nav class="navbar navbar-dark" aria-label="Account" style="background:#6d28d9">
  <div class="container" style="max-width:720px">
    <a class="navbar-brand fw-bold" href="/wallet">★ My cards</a>
    <div class="d-flex align-items-center gap-2">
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
<script src="/assets/js/app.js?v=20261228d"></script>
<script>if('serviceWorker' in navigator){navigator.serviceWorker.register('/sw.js').catch(function(){});}</script>
</body>
</html>
