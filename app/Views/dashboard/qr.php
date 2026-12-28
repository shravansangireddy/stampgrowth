<?php
use App\Core\Csrf;
use App\Services\QrService;
$patternCss = [
    'none' => '',
    'dots' => 'background-image:radial-gradient(#00000014 1.5px, transparent 1.5px);background-size:14px 14px;',
    'stripes' => 'background-image:repeating-linear-gradient(45deg,#00000008 0 8px,transparent 8px 16px);',
    'checks' => 'background-image:repeating-conic-gradient(#0000000d 0% 25%, transparent 0% 50%);background-size:22px 22px;',
    'waves' => 'background-image:radial-gradient(circle at 50% 120%, #00000012 40%, transparent 41%);background-size:36px 18px;',
];
$frameStyle = 'border:' . e($qr['style_def']['border']) . ';border-radius:' . e($qr['style_def']['radius'])
    . ';font-family:' . e($qr['style_def']['font']) . ';letter-spacing:' . e($qr['style_def']['letter_spacing'])
    . ';' . ($patternCss[$qr['style_def']['pattern']] ?? '');
$downloadUrl = '/dashboard/qr/download.png?style=' . urlencode($qr['style']) . '&module=' . urlencode($qr['module_style']) . '&color=' . urlencode($qr['color'])
    . '&bg=' . urlencode($qr['bg']) . '&logo=' . ($qr['center_logo'] ? '1' : '0');
$pdfUrl = str_replace('download.png', 'download.pdf', $downloadUrl);
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">QR code &amp; stand graphic</h1>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/designer">Card designer</a>
</div>
<p class="text-muted">Customers scan this code to join in about 10 seconds — the card lives on their phone as a mobile web card, no app to download (native Apple/Google Wallet passes are still in setup). Pick a frame style, module shape, colors and an optional center logo, then download the QR, poster or counter stand.</p>

<div class="row g-4">
  <div class="col-lg-7">
    <form method="post" action="/dashboard/qr" id="qr-form">
      <?= Csrf::field() ?>
      <div class="card mb-3"><div class="card-body">
        <h2 class="h5">QR style</h2>
        <div class="row g-2">
          <?php foreach ($styles as $slug => $s): ?>
          <div class="col-4 col-md-2">
            <label class="d-block text-center border rounded p-2" style="cursor:pointer">
              <input type="radio" name="qr_style" value="<?= e($slug) ?>" class="form-check-input d-block mx-auto mb-1"
                     <?= $qr['style'] === $slug ? 'checked' : '' ?>>
              <span class="d-block py-2 bg-white" style="border:<?= e($s['border']) ?>;border-radius:<?= e($s['radius']) ?>;font-family:<?= e($s['font']) ?>;<?= $patternCss[$s['pattern']] ?? '' ?>">
                <svg width="30" height="30" viewBox="0 0 24 24" fill="#111827" aria-hidden="true"><path d="M3 3h8v8H3zM5 5v4h4V5zM13 3h8v8h-8zM15 5v4h4V5zM3 13h8v8H3zM5 15v4h4v-4zM13 13h3v3h-3zM18 13h3v3h-3zM13 18h3v3h-3zM18 18h3v3h-3z"/></svg>
              </span>
              <span class="small fw-semibold"><?= e($s['label']) ?></span>
            </label>
          </div>
          <?php endforeach; ?>
        </div>
        <h2 class="h5 mt-4">Module shape</h2>
        <div class="row g-2" role="radiogroup" aria-label="QR module shape">
          <?php foreach ($moduleStyles as $slug => $label): ?>
          <div class="col-4 col-md-2">
            <label class="d-block text-center border rounded p-2" style="cursor:pointer">
              <input type="radio" name="qr_module_style" value="<?= e($slug) ?>" class="form-check-input d-block mx-auto mb-1"
                     <?= $qr['module_style'] === $slug ? 'checked' : '' ?>>
              <span class="d-block py-2" aria-hidden="true">
                <?php if ($slug === 'dots' || $slug === 'boho'): ?><span style="display:inline-block;width:26px;height:26px;border-radius:50%;background:#111827"></span>
                <?php elseif ($slug === 'rounded' || $slug === 'elegant'): ?><span style="display:inline-block;width:26px;height:26px;border-radius:9px;background:#111827"></span>
                <?php elseif ($slug === 'artistic'): ?><span style="display:inline-block;width:13px;height:26px;border-radius:13px 0 0 13px;background:#111827"></span><span style="display:inline-block;width:13px;height:26px;background:#111827"></span>
                <?php else: ?><span style="display:inline-block;width:26px;height:26px;background:#111827"></span><?php endif; ?>
              </span>
              <span class="small fw-semibold"><?= e($label) ?></span>
            </label>
          </div>
          <?php endforeach; ?>
        </div>
        <p class="form-text">Corner squares always stay solid so phone cameras can find the code.</p>
        <div class="row mt-3">
          <div class="col-md-4">
            <label class="form-label" for="qr_color">QR color</label>
            <div class="d-flex gap-2">
              <input type="color" class="form-control form-control-color" id="qr-color-picker" value="<?= e($qr['color']) ?>" aria-label="QR color">
              <input type="text" name="qr_color" id="qr_color" class="form-control" value="<?= e($qr['color']) ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7" aria-label="QR color">
            </div>
          </div>
          <div class="col-md-4">
            <label class="form-label" for="qr_bg_color">Background color</label>
            <div class="d-flex gap-2">
              <input type="color" class="form-control form-control-color" id="qr-bg-picker" value="<?= e($qr['bg']) ?>" aria-label="Background color">
              <input type="text" name="qr_bg_color" id="qr_bg_color" class="form-control" value="<?= e($qr['bg']) ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7" aria-label="Background color">
            </div>
          </div>
          <div class="col-md-4 d-flex align-items-end">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" name="qr_center_logo" value="1" id="qr-center-logo"
                     <?= $qr['center_logo'] ? 'checked' : '' ?> <?= $logoFile ? '' : 'disabled' ?>>
              <label class="form-check-label" for="qr-center-logo">Logo in center<?= $logoFile ? '' : ' (upload a logo in the designer first)' ?></label>
            </div>
          </div>
        </div>
        <div class="alert alert-warning mt-3 d-none" id="qr-contrast-warning" role="alert">Those colors would not scan reliably — the code must be clearly darker than its background (at least 4:1 contrast). Saving is blocked until you pick a darker code color or lighter background.</div>
        <button class="btn btn-primary mt-3" type="submit" id="qr-save">Save QR style</button>
        <span class="text-muted small ms-2">Preview updates as you change options; saving applies it to poster, tent and stand.</span>
      </div></div>
    </form>

    <div class="card mb-3"><div class="card-body">
      <h2 class="h5">Join link</h2>
      <label class="form-label small">Short link (printed on poster &amp; stand)</label>
      <div class="input-group mb-2">
        <input type="text" class="form-control" id="short-link" value="<?= e($shortUrl) ?>" readonly aria-label="Short link (printed on poster & stand)">
        <button class="btn btn-outline-secondary" type="button" id="copy-link">Copy Link</button>
      </div>
      <label class="form-label small">Full join link</label>
      <div class="input-group">
        <input type="text" class="form-control" value="<?= e($joinUrl) ?>" readonly aria-label="Full join link">
        <a class="btn btn-outline-secondary" href="<?= e($joinUrl) ?>" target="_blank" rel="noopener">Open</a>
      </div>
    </div></div>
  </div>

  <div class="col-lg-5">
    <div class="card sticky-top" style="top:16px"><div class="card-body text-center">
      <h2 class="h5">Preview</h2>
      <div id="qr-frame" class="p-4 bg-white d-inline-block" style="<?= $frameStyle ?>">
        <div class="fw-bold mb-1" style="color:<?= e(\App\Services\CardDesignService::readableOn('#ffffff', $design['bg'])) ?>"><?= e($business['name']) ?></div>
        <div class="small mb-2">Collect stamps — <?= e($program['reward_description'] ?? 'earn rewards') ?></div>
        <img id="qr-preview" src="<?= QrService::dataUriStyled($shortUrl, 260, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null, $qr['module_style']) ?>"
             width="260" height="260" alt="Join QR code">
        <div class="small mt-2">Scan to join · No app. No account.</div>
        <div class="small text-muted"><?= e($shortUrl) ?></div>
      </div>
      <div class="d-grid gap-2 mt-3">
        <a class="btn btn-primary" id="qr-download" href="<?= e($downloadUrl) ?>">Download QR PNG</a>
        <a class="btn btn-outline-primary" id="qr-download-pdf" href="<?= e($pdfUrl) ?>">Download QR PDF</a>
        <a class="btn btn-outline-primary" href="/dashboard/qr/stand" target="_blank" rel="noopener">Stand graphic (printable A5)</a>
        <a class="btn btn-outline-secondary" href="/dashboard/qr/stand.pdf">Stand graphic PDF</a>
        <a class="btn btn-outline-secondary" href="/dashboard/poster">Poster &amp; table tent</a>
      </div>
    </div></div>
  </div>
</div>

<script>
(function () {
  var STYLES = <?= json_encode($styles) ?>;
  var PATTERNS = <?= json_encode($patternCss) ?>;
  var timer = null;
  function luminance(hex) {
    var lin = function (v) { var c = v / 255; return c <= 0.03928 ? c / 12.92 : Math.pow((c + 0.055) / 1.055, 2.4); };
    return 0.2126 * lin(parseInt(hex.substr(1, 2), 16)) + 0.7152 * lin(parseInt(hex.substr(3, 2), 16)) + 0.0722 * lin(parseInt(hex.substr(5, 2), 16));
  }
  function refresh() {
    var style = document.querySelector('input[name=qr_style]:checked').value;
    var module = document.querySelector('input[name=qr_module_style]:checked').value;
    var color = document.getElementById('qr_color').value;
    var bg = document.getElementById('qr_bg_color').value;
    var logo = document.getElementById('qr-center-logo').checked ? '1' : '0';
    if (!/^#[0-9a-fA-F]{6}$/.test(color) || !/^#[0-9a-fA-F]{6}$/.test(bg)) return;
    var lf = luminance(color), lb = luminance(bg);
    var ratio = (Math.max(lf, lb) + 0.05) / (Math.min(lf, lb) + 0.05);
    var ok = lf < lb && ratio >= 4;
    document.getElementById('qr-contrast-warning').classList.toggle('d-none', ok);
    document.getElementById('qr-save').disabled = !ok;
    if (!ok) return;
    var def = STYLES[style];
    var frame = document.getElementById('qr-frame');
    frame.style.border = def.border;
    frame.style.borderRadius = def.radius;
    frame.style.fontFamily = def.font;
    frame.style.letterSpacing = def.letter_spacing;
    frame.style.backgroundImage = '';
    frame.style.backgroundSize = '';
    (PATTERNS[def.pattern] || '').split(';').forEach(function (rule) {
      var parts = rule.split(':');
      if (parts.length === 2) frame.style[parts[0].trim().replace(/-([a-z])/g, function (m, c) { return c.toUpperCase(); })] = parts[1].trim();
    });
    clearTimeout(timer);
    timer = setTimeout(function () {
      // Re-render the preview QR server-side with the chosen colours/logo.
      var qs = '?style=' + encodeURIComponent(style) + '&module=' + encodeURIComponent(module) + '&color=' + encodeURIComponent(color) +
               '&bg=' + encodeURIComponent(bg) + '&logo=' + logo;
      document.getElementById('qr-preview').src = '/dashboard/qr/download.png' + qs + '&preview=1';
      document.getElementById('qr-download').href = '/dashboard/qr/download.png' + qs;
      document.getElementById('qr-download-pdf').href = '/dashboard/qr/download.pdf' + qs;
    }, 350);
  }
  document.querySelectorAll('input[name=qr_style], input[name=qr_module_style]').forEach(function (r) { r.addEventListener('change', refresh); });
  [['qr-color-picker', 'qr_color'], ['qr-bg-picker', 'qr_bg_color']].forEach(function (pair) {
    document.getElementById(pair[0]).addEventListener('input', function (ev) {
      document.getElementById(pair[1]).value = ev.target.value; refresh();
    });
    document.getElementById(pair[1]).addEventListener('input', function (ev) {
      if (/^#[0-9a-fA-F]{6}$/.test(ev.target.value)) document.getElementById(pair[0]).value = ev.target.value;
      refresh();
    });
  });
  document.getElementById('qr-center-logo').addEventListener('change', refresh);
  document.getElementById('copy-link').addEventListener('click', function () {
    var input = document.getElementById('short-link');
    var done = function () { document.getElementById('copy-link').textContent = 'Copied!'; };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(input.value).then(done);
    } else {
      input.select(); document.execCommand('copy'); done();
    }
  });
})();
</script>
