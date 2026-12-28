<?php
use App\Services\QrService;
$patternCss = [
    'none' => '',
    'dots' => 'background-image:radial-gradient(#00000014 1.5px, transparent 1.5px);background-size:14px 14px;',
    'stripes' => 'background-image:repeating-linear-gradient(45deg,#00000008 0 8px,transparent 8px 16px);',
    'checks' => 'background-image:repeating-conic-gradient(#0000000d 0% 25%, transparent 0% 50%);background-size:22px 22px;',
    'waves' => 'background-image:radial-gradient(circle at 50% 120%, #00000012 40%, transparent 41%);background-size:36px 18px;',
];
$def = $qr['style_def'];
?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>QR stand — <?= e($business['name']) ?></title>
<style>
  body { font-family: system-ui, sans-serif; margin: 0; background: #f3f4f6; }
  .toolbar { text-align: center; padding: 16px; }
  .toolbar a, .toolbar button { display: inline-block; margin: 0 6px; padding: 10px 18px; border-radius: 8px;
    border: 1px solid #111827; background: #111827; color: #fff; text-decoration: none; cursor: pointer; font-size: 15px; }
  .toolbar a { background: #fff; color: #111827; }
  .stand { width: 148mm; height: 210mm; margin: 0 auto 24px; background: #fff; box-sizing: border-box;
    border: <?= e($def['border']) ?>; border-radius: <?= e($def['radius']) ?>;
    font-family: <?= e($def['font']) ?>; letter-spacing: <?= e($def['letter_spacing']) ?>;
    <?= $patternCss[$def['pattern']] ?? '' ?>
    text-align: center; overflow: hidden; }
  .stand .head { background: <?= e($design['bg']) ?>; color: <?= e($design['text']) ?>; padding: 22px 16px; }
  .stand .head img { height: 54px; background: rgba(255,255,255,.92); border-radius: 10px; padding: 4px; }
  .stand h1 { margin: 8px 0 4px; font-size: 30px; }
  .stand .reward { font-size: 18px; margin: 14px 20px 4px; }
  .stand .qr { margin: 12px auto; }
  .stand .badges span { display: inline-block; border: 2px solid #111827; border-radius: 10px;
    padding: 8px 14px; margin: 4px; font-weight: 600; background: #111827; color: #fff; }
  .stand .badges span.google { background: #fff; color: #111827; }
  .stand .url { color: #6b7280; margin-top: 10px; font-size: 14px; }
  @media print {
    body { background: #fff; }
    .toolbar { display: none; }
    .stand { margin: 0; box-shadow: none; page-break-after: avoid; }
    @page { size: A5 portrait; margin: 0; }
  }
</style>
</head>
<body>
<div class="toolbar">
  <button onclick="window.print()">Print stand graphic</button>
  <a href="/dashboard/qr/stand.pdf">Download PDF</a>
  <a href="/dashboard/qr">Back to QR settings</a>
</div>
<div class="stand">
  <div class="head">
    <?php if (!empty($business['logo_path'])): ?><img src="<?= e($business['logo_path']) ?>" alt=""><?php endif; ?>
    <h1><?= e($business['name']) ?></h1>
    <div>Collect stamps</div>
  </div>
  <p class="reward">
    <?php if (($program['type'] ?? 'stamp') === 'points'): ?>
      Earn <?= (int)($program['points_required'] ?? 100) ?> points, get <?= e($program['reward_description'] ?? 'a reward') ?>
    <?php else: ?>
      Collect <?= (int)($program['stamps_required'] ?? 10) ?> stamps, get <?= e($program['reward_description'] ?? 'a reward') ?>
    <?php endif; ?>
  </p>
  <div class="qr">
    <img src="<?= QrService::dataUriStyled($joinUrl, 340, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null, $qr['module_style'] ?? 'classic') ?>"
         width="340" height="340" alt="Scan to join">
  </div>
  <p><strong>Scan to join in 10 seconds</strong><br>No app. No account.</p>
  <div class="badges">
    <span>Digital card on your phone</span>
    <span class="google">No app to download</span>
  </div>
  <p class="url"><?= e($joinUrl) ?></p>
</div>
</body>
</html>
