<?php
use App\Core\Csrf;
use App\Core\View;
use App\Services\CardDesignService;
$swatches = ['#ffffff','#fef3c7','#f59e0b','#db2777','#7c3aed','#2563eb','#0f766e','#111827','#1f2937','#6b4f35','#e5d3b3','#0ea5e9','#dc2626','#16a34a'];
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">Card designer</h1>
  <div>
    <a class="btn btn-outline-secondary btn-sm" href="/dashboard/branding">Branding</a>
    <a class="btn btn-outline-primary btn-sm" href="/dashboard/qr">QR code &amp; stand</a>
  </div>
</div>
<p class="text-muted">Design the card customers see on their phone (mobile web card today; native Apple/Google Wallet passes are still in setup), your join page and your printed poster. Pick a ready template or customize — changes preview instantly, press <strong>Apply Changes</strong> to save.</p>

<div class="row g-4">
  <div class="col-lg-7">
    <form method="post" action="/dashboard/designer" enctype="multipart/form-data" id="designer-form">
      <?= Csrf::field() ?>

      <div class="card mb-3"><div class="card-body">
        <h2 class="h5">1. Choose a template</h2>
        <div class="row g-2">
          <?php foreach ($templates as $slug => $t): ?>
          <div class="col-4 col-md-2">
            <label class="d-block text-center border rounded p-2 template-pick" style="cursor:pointer">
              <input type="radio" name="card_template" value="<?= e($slug) ?>" class="form-check-input d-block mx-auto mb-1"
                     <?= $design['template'] === $slug ? 'checked' : '' ?>>
              <span class="d-block rounded py-3" style="background:<?= e($t['bg']) ?>;color:<?= e($t['text']) ?>">
                <?= CardDesignService::iconSvg($t['stamp_icon'], 22) ?>
              </span>
              <span class="small fw-semibold"><?= e($t['label']) ?></span>
            </label>
          </div>
          <?php endforeach; ?>
        </div>
      </div></div>

      <div class="card mb-3"><div class="card-body">
        <h2 class="h5">2. Customize colors, icons &amp; images</h2>
        <?php
        $colorFields = [
            'card_bg_color' => ['Background', $design['bg']],
            'card_stamp_color' => ['Stamp', $design['stamp']],
            'card_reward_color' => ['Reward accent', $design['reward']],
            'card_text_color' => ['Text', $design['text']],
        ];
        foreach ($colorFields as $field => [$label, $value]): ?>
        <div class="row align-items-center mb-2">
          <label class="col-sm-3 col-form-label"><?= $label ?></label>
          <div class="col-sm-9 d-flex align-items-center gap-2 flex-wrap">
            <input type="color" class="form-control form-control-color color-input" data-target="<?= $field ?>" value="<?= e($value) ?>">
            <input type="text" name="<?= $field ?>" id="<?= $field ?>" class="form-control hex-input" style="max-width:110px"
                   value="<?= e($value) ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7">
            <?php foreach ($swatches as $s): ?>
            <button type="button" class="swatch" data-target="<?= $field ?>" data-color="<?= $s ?>" title="<?= $s ?>"
                    style="width:22px;height:22px;border-radius:50%;border:1px solid #ccc;background:<?= $s ?>"></button>
            <?php endforeach; ?>
          </div>
        </div>
        <?php endforeach; ?>

        <div class="row mt-3">
          <div class="col-md-6">
            <label class="form-label">Stamp icon</label>
            <div class="d-flex gap-2 flex-wrap">
              <?php foreach ($icons as $icon): ?>
              <label class="border rounded p-2 text-center icon-pick" style="cursor:pointer" title="<?= e(ucfirst($icon)) ?>">
                <input type="radio" name="card_stamp_icon" value="<?= e($icon) ?>" class="d-none" <?= $design['stamp_icon'] === $icon ? 'checked' : '' ?>>
                <?= CardDesignService::iconSvg($icon, 24) ?>
                <span class="d-block small"><?= e(ucfirst($icon)) ?></span>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Reward icon</label>
            <div class="d-flex gap-2 flex-wrap">
              <?php foreach ($icons as $icon): ?>
              <label class="border rounded p-2 text-center icon-pick" style="cursor:pointer" title="<?= e(ucfirst($icon)) ?>">
                <input type="radio" name="card_reward_icon" value="<?= e($icon) ?>" class="d-none" <?= $design['reward_icon'] === $icon ? 'checked' : '' ?>>
                <?= CardDesignService::iconSvg($icon, 24) ?>
                <span class="d-block small"><?= e(ucfirst($icon)) ?></span>
              </label>
              <?php endforeach; ?>
            </div>
          </div>
        </div>

        <div class="row mt-3">
          <div class="col-md-6">
            <label class="form-label">Logo</label>
            <?php if (!empty($business['logo_path'])): ?><div class="mb-1"><img src="<?= e($business['logo_path']) ?>" alt="" style="height:40px"></div><?php endif; ?>
            <input type="file" name="logo" id="logo-input" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif" aria-label="Logo">
            <div class="form-text">PNG/JPG/WEBP/GIF, max 2 MB. Also used in the centre of your QR code.</div>
          </div>
          <div class="col-md-6">
            <label class="form-label">Header image</label>
            <?php if (!empty($design['header_image'])): ?><div class="mb-1"><img src="<?= e($design['header_image']) ?>" alt="" style="height:40px"></div><?php endif; ?>
            <input type="file" name="header_image" id="header-input" class="form-control" accept="image/png,image/jpeg,image/webp,image/gif" aria-label="Header image">
            <div class="form-check mt-1">
              <input class="form-check-input" type="checkbox" name="remove_header" value="1" id="remove-header">
              <label class="form-check-label" for="remove-header">Remove header image</label>
            </div>
          </div>
        </div>
      </div></div>

      <div class="card mb-3"><div class="card-body">
        <h2 class="h5">3. Reward settings</h2>
        <label class="form-label">Stamps required for a reward</label>
        <div class="d-flex gap-2 align-items-center flex-wrap mb-2">
          <?php foreach ([5, 8, 10, 12] as $preset): ?>
          <button type="button" class="btn btn-outline-primary btn-sm stamps-preset" data-value="<?= $preset ?>"><?= $preset ?> stamps</button>
          <?php endforeach; ?>
          <input type="number" name="stamps_required" id="stamps-required" class="form-control" style="max-width:110px"
                 min="2" max="50" step="1" required value="<?= (int)($program['stamps_required'] ?? 10) ?>" aria-label="Stamps required for a reward">
          <span class="text-muted small">Any number from 2 to 50. Existing customers keep their progress; the reward triggers when the new count is reached.</span>
        </div>
        <label class="form-label">Reward</label>
        <input type="text" name="reward_description" id="reward-description" class="form-control" maxlength="190"
               value="<?= e($program['reward_description'] ?? 'Free item') ?>" aria-label="Reward">
        <div class="form-check form-switch mt-3">
          <input class="form-check-input" type="checkbox" name="milestone_push_enabled" value="1" id="milestone-push"
                 <?= !isset($program['milestone_push_enabled']) || $program['milestone_push_enabled'] ? 'checked' : '' ?>>
          <label class="form-check-label" for="milestone-push">
            Milestone push notifications — “1 stamp to your reward” at <span id="milestone-near"><?= max(1, (int)($program['stamps_required'] ?? 10) - 1) ?></span> of
            <span id="milestone-total"><?= (int)($program['stamps_required'] ?? 10) ?></span> stamps, and “Your reward is ready” when complete
            (web push + Wallet pass update, email/SMS fallback).
          </label>
        </div>
      </div></div>

      <div class="card mb-3"><div class="card-body">
        <h2 class="h5">4. Google reviews</h2>
        <div class="form-check form-switch">
          <input class="form-check-input" type="checkbox" name="review_enabled" value="1" id="designer-review-enabled"
                 <?= !empty($reviewEnabled) ? 'checked' : '' ?>>
          <label class="form-check-label" for="designer-review-enabled">Ask customers for Google reviews</label>
        </div>
        <p class="form-text mb-0">Every customer gets the same ask — a Google review and private feedback side by side, at most once every 90 days. Same switch as <a href="/dashboard/feedback">Reviews &amp; feedback</a> settings; link and timing live there.</p>
      </div></div>

      <button class="btn btn-primary btn-lg" type="submit">Apply Changes</button>
    </form>

    <form method="post" action="/dashboard/designer/reset" class="mt-3 d-flex gap-2 align-items-center">
      <?= Csrf::field() ?>
      <select name="card_template" id="reset-template" class="form-select" style="max-width:220px" aria-label="Card template">
        <?php foreach ($templates as $slug => $t): ?>
        <option value="<?= e($slug) ?>" <?= $design['template'] === $slug ? 'selected' : '' ?>><?= e($t['label']) ?> template</option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-outline-secondary" type="submit">Reset to Template</button>
    </form>
  </div>

  <div class="col-lg-5">
    <div class="card sticky-top" style="top:16px"><div class="card-body">
      <h2 class="h5">Live preview</h2>
      <div class="btn-group mb-3" role="group" aria-label="Wallet preview">
        <button type="button" class="btn btn-dark platform-toggle" data-platform="apple" aria-pressed="true">Apple Wallet preview</button>
        <button type="button" class="btn btn-outline-dark platform-toggle" data-platform="google" aria-pressed="false">Google Wallet preview</button>
      </div>
      <div id="preview-apple">
        <?php View::partial('partials/card_preview', ['business' => $business, 'program' => $program, 'design' => $design, 'filled' => 3, 'platform' => 'apple', 'previewId' => 'preview-card-apple']); ?>
      </div>
      <div id="preview-google" class="d-none">
        <?php View::partial('partials/card_preview', ['business' => $business, 'program' => $program, 'design' => $design, 'filled' => 3, 'platform' => 'google', 'previewId' => 'preview-card-google']); ?>
      </div>
      <div class="d-flex align-items-center justify-content-center gap-2 mt-3">
        <span class="small text-muted">Stamps on preview</span>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="filled-minus">−</button>
        <strong id="filled-count">3</strong>
        <button type="button" class="btn btn-outline-secondary btn-sm" id="filled-plus">+</button>
      </div>
      <p class="text-muted small mt-3 mb-0">This design is used on the customer mobile web card, your join page and poster/table tent. Apple/Google Wallet pass previews show how it will look once native passes finish setup.</p>
    </div></div>
  </div>
</div>

<script>
(function () {
  var TEMPLATES = <?= json_encode($templates) ?>;
  var ICONS = <?= json_encode(CardDesignService::ICONS) ?>;
  var filled = 3;

  function iconSvg(name, size) {
    var path = ICONS[name] || ICONS.star;
    return '<svg width="' + size + '" height="' + size + '" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true"><path d="' + path + '"/></svg>';
  }
  function val(id) { return document.getElementById(id).value; }
  function required() {
    var n = parseInt(val('stamps-required'), 10);
    return isNaN(n) ? 10 : Math.max(2, Math.min(50, n));
  }
  function update() {
    var req = required();
    filled = Math.max(0, Math.min(req, filled));
    document.getElementById('filled-count').textContent = filled;
    document.getElementById('milestone-near').textContent = Math.max(1, req - 1);
    document.getElementById('milestone-total').textContent = req;
    var stampIcon = document.querySelector('input[name=card_stamp_icon]:checked').value;
    var rewardIcon = document.querySelector('input[name=card_reward_icon]:checked').value;
    document.querySelectorAll('.ls-card-preview').forEach(function (card) {
      card.style.background = val('card_bg_color');
      card.style.color = val('card_text_color');
      var grid = card.querySelector('.ls-card-stamps');
      if (grid) {
        grid.innerHTML = '';
        for (var i = 0; i < req; i++) {
          var dot = document.createElement('span');
          dot.className = 'stamp-dot' + (i < filled ? ' filled' : '');
          dot.style.cssText = i < filled
            ? 'background:' + val('card_stamp_color') + ';border:2px solid ' + val('card_stamp_color') + ';color:' + val('card_text_color')
            : 'border:2px dashed ' + val('card_text_color') + '99;color:transparent';
          dot.innerHTML = iconSvg(stampIcon, 20);
          grid.appendChild(dot);
        }
      }
      var count = card.querySelector('.ls-card-count');
      if (count) count.textContent = filled + ' of ' + req + ' stamps';
      var reward = card.querySelector('.ls-card-reward');
      if (reward) reward.textContent = val('reward-description');
    });
  }
  function setColor(field, color) {
    document.getElementById(field).value = color;
    var picker = document.querySelector('.color-input[data-target="' + field + '"]');
    if (picker) picker.value = color;
  }

  document.querySelectorAll('input[name=card_template]').forEach(function (radio) {
    radio.addEventListener('change', function () {
      var t = TEMPLATES[radio.value];
      if (!t) return;
      setColor('card_bg_color', t.bg);
      setColor('card_stamp_color', t.stamp);
      setColor('card_reward_color', t.reward);
      setColor('card_text_color', t.text);
      document.querySelector('input[name=card_stamp_icon][value="' + t.stamp_icon + '"]').checked = true;
      document.querySelector('input[name=card_reward_icon][value="' + t.reward_icon + '"]').checked = true;
      document.getElementById('reset-template').value = radio.value;
      document.querySelectorAll('.ls-card-preview').forEach(function (c) { c.style.fontFamily = t.font; });
      update();
    });
  });
  document.querySelectorAll('.color-input').forEach(function (picker) {
    picker.addEventListener('input', function () { setColor(picker.dataset.target, picker.value); update(); });
  });
  document.querySelectorAll('.hex-input').forEach(function (input) {
    input.addEventListener('input', function () {
      if (/^#[0-9a-fA-F]{6}$/.test(input.value)) { setColor(input.id, input.value); update(); }
    });
  });
  document.querySelectorAll('.swatch').forEach(function (btn) {
    btn.addEventListener('click', function () { setColor(btn.dataset.target, btn.dataset.color); update(); });
  });
  document.querySelectorAll('input[name=card_stamp_icon], input[name=card_reward_icon]').forEach(function (r) {
    r.addEventListener('change', update);
  });
  document.querySelectorAll('.stamps-preset').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('stamps-required').value = btn.dataset.value;
      update();
    });
  });
  document.getElementById('stamps-required').addEventListener('input', update);
  document.getElementById('reward-description').addEventListener('input', update);
  document.getElementById('filled-minus').addEventListener('click', function () { filled--; update(); });
  document.getElementById('filled-plus').addEventListener('click', function () { filled++; update(); });
  document.querySelectorAll('.platform-toggle').forEach(function (btn) {
    btn.addEventListener('click', function () {
      document.getElementById('preview-apple').classList.toggle('d-none', btn.dataset.platform !== 'apple');
      document.getElementById('preview-google').classList.toggle('d-none', btn.dataset.platform !== 'google');
      document.querySelectorAll('.platform-toggle').forEach(function (b) {
        b.classList.toggle('btn-dark', b === btn);
        b.classList.toggle('btn-outline-dark', b !== btn);
        b.setAttribute('aria-pressed', b === btn ? 'true' : 'false');
      });
    });
  });
  [['logo-input', '.ls-card-logo'], ['header-input', '.ls-card-header']].forEach(function (pair) {
    var input = document.getElementById(pair[0]);
    if (!input) return;
    input.addEventListener('change', function () {
      if (!input.files || !input.files[0]) return;
      var reader = new FileReader();
      reader.onload = function (ev) {
        document.querySelectorAll('.ls-card-preview').forEach(function (card) {
          var el = card.querySelector(pair[1]);
          if (pair[0] === 'logo-input') {
            if (!el) {
              el = document.createElement('img');
              el.className = 'ls-card-logo';
              el.style.cssText = 'height:44px;max-width:96px;object-fit:contain;border-radius:8px;background:rgba(255,255,255,.9);padding:3px';
              card.querySelector('.d-flex').appendChild(el);
            }
            el.src = ev.target.result;
          } else {
            if (!el) {
              el = document.createElement('div');
              el.className = 'ls-card-header';
              el.style.cssText = 'height:72px;border-radius:12px;margin-bottom:14px;background-position:center;background-size:cover';
              card.insertBefore(el, card.firstChild);
            }
            el.style.backgroundImage = 'url(' + ev.target.result + ')';
          }
        });
      };
      reader.readAsDataURL(input.files[0]);
    });
  });
  update();
})();
</script>
