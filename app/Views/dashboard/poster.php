<?php use App\Services\QrService;
$design = $design ?? \App\Services\CardDesignService::design($business);
$qr = $qr ?? \App\Services\CardDesignService::qrSettings($business);
$qrImg = fn(int $size) => QrService::imgStyled($joinUrl, $size, $qr['color'], $qr['bg'], $qr['center_logo'] ? ($logoFile ?? null) : null, 'Join ' . $business['name'], $qr['module_style'] ?? 'classic');
$frame = 'border:' . e($qr['style_def']['border']) . ';border-radius:' . e($qr['style_def']['radius']) . ';font-family:' . e($qr['style_def']['font']);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><title><?= e($title) ?> — <?= e($business['name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css?v=20261220a" rel="stylesheet">
<style>@media print { .no-print { display:none !important; } body { background:#fff !important; } }</style>
</head><body class="bg-light">
<div class="container py-4 text-center" style="max-width:640px">
  <div class="no-print mb-3 d-flex gap-2 justify-content-center flex-wrap">
    <button class="btn btn-primary" onclick="window.print()">🖨️ Print <?= ($format ?? 'a4') === 'tent' ? 'table tent' : 'poster' ?></button>
    <a class="btn btn-outline-primary" href="/dashboard/poster.pdf?format=<?= e($format ?? 'a4') ?>">Download PDF</a>
    <a class="btn btn-outline-secondary" href="/dashboard/poster?format=<?= ($format ?? 'a4') === 'tent' ? 'a4' : 'tent' ?>">
      <?= ($format ?? 'a4') === 'tent' ? 'A4 poster' : 'Table tent' ?></a>
    <a class="btn btn-outline-secondary" href="/dashboard/branding">Back to branding</a>
  </div>
  <?php if (($format ?? 'a4') === 'tent'): ?>
  <div class="card border-0 shadow p-4 mb-0" style="transform:rotate(180deg);<?= $frame ?>">
    <h2 class="fw-bold" style="color:<?= e(\App\Services\CardDesignService::readableOn('#ffffff', $design['bg'])) ?>"><?= e($business['name']) ?> rewards</h2>
    <?php if ($program): ?><p class="fs-5">Collect <strong><?= (int)$program['stamps_required'] ?> stamps</strong> → <strong><?= e($program['reward_description']) ?></strong> 🎉</p><?php endif; ?>
    <div class="my-2"><?= $qrImg(200) ?></div>
    <p class="text-muted mb-0">Scan to join in 10 seconds · No app download<br><?= e($joinUrl) ?></p>
  </div>
  <div class="text-muted small my-2" style="border-top:2px dashed #999;padding-top:4px">✂ fold here</div>
  <?php endif; ?>
  <div class="card border-0 shadow p-5" style="<?= $frame ?>">
    <?php if ($business['logo_path']): ?><img src="<?= e($business['logo_path']) ?>" alt="" style="max-height:80px" class="mx-auto mb-3"><?php endif; ?>
    <h1 class="fw-bold" style="color:<?= e(\App\Services\CardDesignService::readableOn('#ffffff', $design['bg'])) ?>"><?= e($business['name']) ?></h1>
    <p class="lead">Join our loyalty program!</p>
    <?php if ($program): ?>
    <p class="fs-5">Collect <strong><?= (int)$program['stamps_required'] ?> stamps</strong> and get<br><strong><?= e($program['reward_description']) ?></strong> 🎉</p>
    <?php endif; ?>
    <div class="my-4"><?= $qrImg(280) ?></div>
    <p class="fs-5">Scan with your phone camera</p>
    <p class="text-muted">Join in 10 seconds — no app, no account. Add your card to Apple Wallet or Google Wallet.<br><?= e($joinUrl) ?></p>
    <?php if ($location): ?><p class="small text-muted"><?= e($location['name']) ?><?= $location['address'] ? ' · ' . e($location['address']) : '' ?></p><?php endif; ?>
  </div>
</div>
</body></html>
