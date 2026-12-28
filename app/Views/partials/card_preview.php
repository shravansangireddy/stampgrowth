<?php
use App\Services\CardDesignService;
/**
 * Loyalty card preview in the business design.
 * Data: $business, $program, $design, $filled (int), $platform
 * ('apple'|'google'|'browser'), $memberName (optional), $previewId.
 */
$design = $design ?? CardDesignService::design($business);
$filled = (int)($filled ?? 0);
$required = max(1, (int)($program['stamps_required'] ?? 10));
$platform = $platform ?? 'browser';
$previewId = $previewId ?? 'card-preview';
$isPoints = ($program['type'] ?? 'stamp') === 'points';
?>
<div id="<?= e($previewId) ?>" class="ls-card-preview shadow-lg"
     data-platform="<?= e($platform) ?>"
     style="background:<?= e($design['bg']) ?>;color:<?= e($design['text']) ?>;font-family:<?= e($design['font']) ?>;border-radius:<?= $platform === 'apple' ? '18px' : '24px' ?>;padding:22px;max-width:420px;margin:0 auto;text-align:left;overflow:hidden">
  <?php if (!empty($design['header_image'])): ?>
  <div class="ls-card-header" style="height:72px;border-radius:12px;margin-bottom:14px;background:url('<?= e($design['header_image']) ?>') center/cover no-repeat"></div>
  <?php endif; ?>
  <div class="d-flex justify-content-between align-items-start">
    <div>
      <div class="small ls-card-business" style="letter-spacing:.06em"><?= e(strtoupper($business['name'])) ?></div>
      <div class="fs-5 fw-bold ls-card-program"><?= e($program['name'] ?? 'Loyalty card') ?></div>
      <?php if (!empty($memberName)): ?><div class="small ls-card-member"><?= e($memberName) ?></div><?php endif; ?>
    </div>
    <?php if (!empty($design['logo'])): ?>
    <img class="ls-card-logo" src="<?= e($design['logo']) ?>" alt="" style="height:44px;max-width:96px;object-fit:contain;border-radius:8px;background:rgba(255,255,255,.9);padding:3px">
    <?php endif; ?>
  </div>
  <?php if ($isPoints): ?>
  <div class="fs-3 fw-bold mt-3"><span class="ls-card-points"><?= $filled ?></span> pts</div>
  <div class="small"><?= (int)($program['points_required'] ?? 100) ?> pts = <strong class="ls-card-reward"><?= e($program['reward_description'] ?? 'Free item') ?></strong></div>
  <?php else: ?>
  <div class="stamp-grid ls-card-stamps mt-3" role="progressbar" aria-label="Loyalty stamps" aria-valuemin="0" aria-valuemax="<?= $required ?>" aria-valuenow="<?= min($filled, $required) ?>" aria-valuetext="<?= $filled ?> of <?= $required ?> stamps">
    <?php for ($i = 0; $i < $required; $i++): $isFilled = $i < $filled; ?>
    <span class="stamp-dot <?= $isFilled ? 'filled' : '' ?>"
          style="<?= $isFilled
              ? 'background:' . e($design['stamp']) . ';border:2px solid ' . e($design['stamp']) . ';color:' . e($design['stamp_text'] ?? $design['text'])
              : 'border:2px dashed ' . e($design['text']) . '99;color:transparent' ?>">
      <?= CardDesignService::iconSvg($design['stamp_icon'], 20) ?>
    </span>
    <?php endfor; ?>
  </div>
  <div class="mt-3 small">
    <span class="ls-card-count"><?= $filled ?> of <?= $required ?> stamps</span> —
    <span style="color:<?= e($design['reward']) ?>"><?= CardDesignService::iconSvg($design['reward_icon'], 16) ?></span>
    <strong class="ls-card-reward"><?= e($program['reward_description'] ?? 'Free item') ?></strong>
  </div>
  <?php endif; ?>
  <div class="small mt-2 ls-card-platform">
    <?= $platform === 'apple' ? 'Apple Wallet pass' : ($platform === 'google' ? 'Google Wallet pass' : 'Browser wallet card') ?>
  </div>
</div>
