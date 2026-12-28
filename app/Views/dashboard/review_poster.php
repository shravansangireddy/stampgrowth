<?php use App\Services\QrService;
$frame = 'border:' . e($qr['style_def']['border']) . ';border-radius:' . e($qr['style_def']['radius']) . ';font-family:' . e($qr['style_def']['font']);
// A general picker has listings behind it; a chosen shop in picker mode
// doesn't have one of its own or a business fallback, so warn like 'none'.
$noListing = $state['mode'] === 'none'
    || ($location && !empty($state['location_without_listing']) && empty($state['google_url']));
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><title><?= e($title) ?> — <?= e($business['name']) ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link href="/assets/css/app.css?v=20261220e" rel="stylesheet">
<style>@media print { .no-print { display:none !important; } body { background:#fff !important; } .card { box-shadow:none !important; } }</style>
</head><body class="bg-light">
<div class="container py-4 text-center" style="max-width:640px">
  <div class="no-print mb-3 d-flex gap-2 justify-content-center flex-wrap">
    <button class="btn btn-primary" onclick="window.print()">🖨️ Print poster</button>
    <a class="btn btn-outline-primary" href="/dashboard/review-poster.pdf<?= $location ? '?loc=' . (int)$location['id'] : '' ?>">Download PDF</a>
    <a class="btn btn-outline-secondary" href="/dashboard/review-materials">Back to materials</a>
  </div>
  <?php if ($noListing): ?>
  <div class="alert alert-warning no-print text-start small"><strong>Hold off printing this one.</strong>
  No Google listing is connected for <?= e($location['name'] ?? $business['name']) ?> yet, so the page behind this QR
  can only take private feedback. Add a review link or Place ID in <a href="/dashboard/feedback">Reviews &amp; feedback</a>
  first and the same QR starts offering Google too — the code itself never changes.</div>
  <?php elseif (!empty($state['location_without_listing']) && $location): ?>
  <div class="alert alert-light border no-print text-start small"><?= e($location['name']) ?> has no listing of its own yet,
  so this poster opens your main <?= e($business['name']) ?> listing and tells customers that's what it's doing.
  Add this location's Place ID in <a href="/dashboard/locations">Locations</a> when you have it; you won't need to reprint.</div>
  <?php endif; ?>

  <div class="card border-0 shadow p-5" style="<?= $frame ?>">
    <?php if (!empty($business['logo_path'])): ?><img src="<?= e($business['logo_path']) ?>" alt="" style="max-height:80px" class="mx-auto mb-3"><?php endif; ?>
    <h1 class="fw-bold" style="color:<?= e(\App\Services\CardDesignService::readableOn('#ffffff', $design['bg'])) ?>">How did we do?</h1>
    <p class="lead mb-1"><?= e($business['name']) ?><?= $location ? ' — ' . e($location['name']) : '' ?></p>
    <p class="text-muted">Scan to leave us a Google review,<br>or to tell the owner privately. Your choice, either way.</p>
    <div class="my-4"><?= QrService::imgStyled($reviewUrl, 300, $qr['color'], $qr['bg'],
        $qr['center_logo'] ? ($logoFile ?? null) : null, 'Review ' . $business['name'], $qr['module_style'] ?? 'classic') ?></div>
    <p class="fs-5 mb-1">Point your phone camera at the code</p>
    <p class="text-muted small">No app, no account, about half a minute.<br><?= e($reviewUrl) ?></p>
    <?php if ($location && !empty($location['address'])): ?>
    <p class="small text-muted mb-0"><?= e($location['address']) ?><?= !empty($location['city']) ? ', ' . e($location['city']) : '' ?></p>
    <?php endif; ?>
  </div>
  <p class="no-print small text-muted mt-3">The wording asks how the visit went rather than asking for a perfect score, and it
  doesn't promise anything in return. That's Google's policy, and it's also what makes the reviews you get worth reading.</p>
</div>
</body></html>
