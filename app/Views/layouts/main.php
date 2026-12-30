<?php
use App\Core\Auth;
use App\Core\Env;
$user = Auth::user();
$appName = Env::get('APP_NAME', 'StampGrowth');
?><!doctype html>
<html lang="en">
<head>
<?php \App\Core\View::partial('partials/analytics'); ?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title ?? $appName) ?></title>
<meta name="description" content="<?= e($metaDescription ?? 'Digital stamp cards for small businesses. No app download — customers collect stamps on a mobile web card.') ?>">
<?php \App\Core\View::partial('partials/seo', ['title' => $title ?? null, 'metaDescription' => $metaDescription ?? null, 'appName' => $appName, 'noindex' => $noindex ?? false]); ?>
<link rel="manifest" href="/manifest.json">
<meta name="theme-color" content="#6d28d9">
<link rel="icon" href="/assets/favicon-32.png" sizes="32x32" type="image/png">
<link rel="apple-touch-icon" href="/assets/apple-touch-icon.png">
<link rel="preconnect" href="https://cdn.jsdelivr.net" crossorigin>
<link rel="preconnect" href="https://www.googletagmanager.com">
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css?v=20261230a" rel="stylesheet">
</head>
<body>
<a class="skip-link" href="#main">Skip to main content</a>
<header class="sticky-top">
<nav aria-label="Main" class="navbar navbar-expand-lg bg-white border-bottom">
  <div class="container">
    <a class="navbar-brand fw-bold" href="/" aria-label="<?= e($appName) ?> home"><img src="/assets/brand/stampgrowth-logo.png" alt="" aria-hidden="true" class="brand-logo" width="150" height="50"></a>
    <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#nav" aria-controls="nav" aria-expanded="false" aria-label="Toggle navigation"><span class="navbar-toggler-icon"></span></button>
    <div class="collapse navbar-collapse" id="nav">
      <ul class="navbar-nav me-auto">
        <li class="nav-item"><a class="nav-link" href="/features"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/features')?' aria-current="page"':'' ?>>Features</a></li>
        <li class="nav-item"><a class="nav-link" href="/pricing"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/pricing')?' aria-current="page"':'' ?>>Pricing</a></li>
        <li class="nav-item"><a class="nav-link" href="/faq"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/faq')?' aria-current="page"':'' ?>>FAQ</a></li>
        <li class="nav-item"><a class="nav-link" href="/contact"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/contact')?' aria-current="page"':'' ?>>Contact</a></li>
        <li class="nav-item dropdown">
          <button class="nav-link dropdown-toggle" type="button" id="nav-more" data-bs-toggle="dropdown" aria-expanded="false">More</button>
          <ul class="dropdown-menu" aria-labelledby="nav-more">
            <li><a class="dropdown-item" href="/google-reviews"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/google-reviews')?' aria-current="page"':'' ?>>Reviews</a></li>
            <li><a class="dropdown-item" href="/review-kits"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/review-kits')?' aria-current="page"':'' ?>>Kits</a></li>
            <li><a class="dropdown-item" href="/reseller-program">Resellers</a></li>
            <li><a class="dropdown-item" href="/referral-program"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/referral-program')?' aria-current="page"':'' ?>>Referrals</a></li>
            <li><a class="dropdown-item" href="/site-audit"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/site-audit')?' aria-current="page"':'' ?>>Site Audit</a></li>
            <li><a class="dropdown-item" href="/about"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/about')?' aria-current="page"':'' ?>>About</a></li>
            <li><a class="dropdown-item" href="/api-docs"<?= (parse_url($_SERVER['REQUEST_URI']??'/',PHP_URL_PATH)==='/api-docs')?' aria-current="page"':'' ?>>API</a></li>
          </ul>
        </li>
      </ul>
      <?php if ($user): ?>
        <span class="me-3 text-muted small">Hi, <?= e($user['name']) ?></span>
        <?php if ($user['role_slug'] === 'super_admin'): ?><a class="btn btn-outline-primary btn-sm me-2" href="/my-stores">My Stores</a><a class="btn btn-primary btn-sm" href="/admin">Admin</a>
        <?php elseif ($user['role_slug'] === 'owner'): ?><a class="btn btn-outline-primary btn-sm me-2" href="/my-stores">My Stores</a><a class="btn btn-primary btn-sm" href="/dashboard">Dashboard</a>
        <?php elseif ($user['role_slug'] === 'staff'): ?><a class="btn btn-outline-primary btn-sm me-2" href="/my-stores">My Stores</a><a class="btn btn-primary btn-sm" href="/staff">Staff app</a>
        <?php else: ?><a class="btn btn-primary btn-sm" href="/wallet">My cards</a><?php endif; ?>
        <form method="post" action="/logout" class="d-inline ms-2"><?= csrf_field() ?><button class="btn btn-outline-secondary btn-sm">Log out</button></form>
      <?php else: ?>
        <div class="nav-actions">
          <a class="btn nav-btn nav-btn-outline" href="/customer/login">My cards</a>
          <a class="btn nav-btn nav-btn-dark" href="/login">Log in</a>
          <a class="btn nav-btn nav-btn-primary" href="/signup" data-ga-event="signup_start" data-ga-location="header">Start free trial</a>
        </div>
      <?php endif; ?>
    </div>
  </div>
</nav>
</header>
<?php if (!empty($_SESSION['impersonator_id'])): ?>
<div class="alert alert-warning text-center mb-0 rounded-0">
  Impersonation mode — actions are audited.
  <form method="post" action="/admin/stop-impersonate" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-dark">Stop impersonating</button></form>
</div>
<?php endif; ?>
<main id="main" tabindex="-1">
<?php foreach (flashes() as $flash): ?>
  <div class="container mt-3"><div role="<?= $flash['type']==='danger'?'alert':'status' ?>" class="alert alert-<?= e($flash['type'] === 'info' ? 'info' : $flash['type']) ?>"><?= e($flash['message']) ?></div></div>
<?php endforeach; ?>
<?= $content ?>
</main>
<footer class="ls-footer mt-5">
  <div class="container py-5">
    <div class="row g-4">
      <div class="col-lg-4 col-md-12">
        <a class="ls-footer-brand" href="/" aria-label="<?= e($appName) ?> home"><span class="ls-footer-logo-plate"><img src="/assets/brand/stampgrowth-logo.png" alt="" aria-hidden="true" class="brand-logo-footer" width="180" height="60"></span></a>
        <p class="ls-footer-tagline">Digital stamp cards for small businesses.<br>No app download — customers collect stamps<br>on their phone, no app to install.</p>
        <a class="btn btn-primary btn-sm" href="/signup" data-ga-event="signup_start" data-ga-location="footer">Start free trial</a>
        <div class="ls-footer-note">14 days free · <?= e(\App\Services\PayPalService::paymentWording()) ?> ·<br>charged only after your trial ends</div>
        <?php \App\Core\View::partial('partials/social_links', ['socialVariant' => 'footer']); ?>
      </div>
      <div class="col-lg-2 col-md-4 col-6">
        <h2 class="h6 ls-footer-heading">Product</h2>
        <ul class="ls-footer-links">
          <li><a href="/features">Features</a></li>
          <li><a href="/pricing">Pricing</a></li>
          <li><a href="/referral-program">Referral Program</a></li>
          <li><a href="/google-reviews">Reviews plan — $24.99/mo</a></li>
          <li><a href="/google-maps">Google Maps</a></li>
          <li><a href="/review-kits">NFC &amp; QR review kits</a></li>
          <li><a href="/site-audit">Website Site Audit</a></li>
          <li><a href="/compare/tapfive">StampGrowth vs TapFive</a></li>
          <li><a href="/compare">Compare</a></li>
          <li><a href="/api-docs">API</a></li>
          <li><a href="/signup" data-ga-event="signup_start" data-ga-location="footer">Start free trial</a></li>
        </ul>
      </div>
      <div class="col-lg-3 col-md-4 col-6">
        <h2 class="h6 ls-footer-heading">Industries</h2>
        <ul class="ls-footer-links">
          <?php foreach (\App\Services\GrowthData::nichePages() as $nichePage): ?>
          <li><a href="/for/<?= e($nichePage['slug']) ?>"><?= e(str_replace('Loyalty cards for ', '', $nichePage['title'])) ?></a></li>
          <?php endforeach; ?>
        </ul>
      </div>
      <div class="col-lg-3 col-md-4 col-6">
        <h2 class="h6 ls-footer-heading">Company</h2>
        <ul class="ls-footer-links">
          <li><a href="/about">About</a></li>
          <li><a href="/faq">FAQ</a></li>
          <li><a href="/contact">Contact</a></li>
          <li><a href="/login">Log in</a></li>
          <li><a href="/customer/login">My cards</a></li>
        </ul>
      </div>
    </div>
  </div>
  <div class="ls-footer-bottom">
    <div class="container d-flex flex-wrap gap-2 justify-content-between align-items-center py-3">
      <div>© <?= date('Y') ?> <?= e($appName) ?>. All rights reserved.</div>
      <div class="d-flex gap-3">
        <a href="/terms">Terms</a>
        <a href="/privacy">Privacy</a>
        <a href="/contact">Support</a>
      </div>
    </div>
  </div>
</footer>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/js/bootstrap.bundle.min.js" defer></script>
<script src="/assets/js/app.js?v=20261230a" defer></script>
<script src="/assets/js/webmcp.js?v=20261230a" defer></script>
</body>
</html>
