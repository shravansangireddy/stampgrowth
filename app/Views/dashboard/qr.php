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
$downloadUrl = '/dashboard/qr/download.png?style=' . urlencode($qr['style']) . '&color=' . urlencode($qr['color'])
    . '&bg=' . urlencode($qr['bg']) . '&logo=' . ($qr['center_logo'] ? '1' : '0');
?>
<div class="d-flex flex-wrap justify-content-between align-items-center mb-3">
  <h1 class="h3 mb-0">QR code &amp; stand graphic</h1>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/designer">Card designer</a>
</div>
<p class="text-muted">Customers scan this code to join in about 10 seconds and add your card to Apple or Google Wallet. Pick a style, colours and an optional centre logo, then download the QR, poster or counter stand.</p>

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
        <div class="row mt-3">
          <div class="col-md-4">
            <label class="form-label">QR colour</label>
            <div class="d-flex gap-2">
              <input type="color" class="form-control form-control-color" id="qr-color-picker" value="<?= e($qr['color']) ?>">
              <input type="text" name="qr_color" id="qr_color" class="form-control" value="<?= e($qr['color']) ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7">
            </div>
          </div>
          <div class="col-md-4">
            <label class="form-label">Background colour</label>
            <div class="d-flex gap-2">
              <input type="color" class="form-control form-control-color" id="qr-bg-picker" value="<?= e($qr['bg']) ?>">
              <input type="text" name="qr_bg_color" id="qr_bg_color" class="form-control" value="<?= e($qr['bg']) ?>" pattern="#[0-9a-fA-F]{6}" maxlength="7">
            </div>
          </div>
          <div class="col-md-4 d-flex align-items-end">
            <div class="form-check form-switch">
              <input class="form-check-input" type="checkbox" name="qr_center_logo" value="1" id="qr-center-logo"
                     <?= $qr['center_logo'] ? 'checked' : '' ?> <?= $logoFile ? '' : 'disabled' ?>>
              <label class="form-check-label" for="qr-center-logo">Logo in centre<?= $logoFile ? '' : ' (upload a logo in the designer first)' ?></label>
            </div>
          </div>
        </div>
        <button class="btn btn-primary mt-3" type="submit">Save QR style</button>
        <span class="text-muted small ms-2">Preview updates as you change options; saving applies it to poster, tent and stand.</span>
      </div></div>
    </form>

    <div class="card mb-3"><div class="card-body">
      <h2 class="h5">Join link</h2>
      <label class="form-label small">Short link (printed on poster &amp; stand)</label>
      <div class="input-group mb-2">
        <input type="text" class="form-control" id="short-link" value="<?= e($shortUrl) ?>" readonly>
        <button class="btn btn-outline-secondary" type="button" id="copy-link">Copy Link</button>
      </div>
      <label class="form-label small">Full join link</label>
      <div class="input-group">
        <input type="text" class="form-control" value="<?= e($joinUrl) ?>" readonly>
        <a class="btn btn-outline-secondary" href="<?= e($joinUrl) ?>" target="_blank" rel="noopener">Open</a>
      </div>
    </div></div>
  </div>

  <div class="col-lg-5">
    <div class="card sticky-top" style="top:16px"><div class="card-body text-center">
      <h2 class="h5">Preview</h2>
      <div id="qr-frame" class="p-4 bg-white d-inline-block" style="<?= $frameStyle ?>">
        <div class="fw-bold mb-1" style="color:<?= e($design['bg']) ?>"><?= e($business['name']) ?></div>
        <div class="small mb-2">Collect stamps — <?= e($program['reward_description'] ?? 'earn rewards') ?></div>
        <img id="qr-preview" src="<?= QrService::dataUriStyled($shortUrl, 260, $qr['color'], $qr['bg'], $qr['center_logo'] ? $logoFile : null) ?>"
             width="260" height="260" alt="Join QR code">
        <div class="small mt-2">Scan to join · No app. No account.</div>
        <div class="small text-muted"><?= e($shortUrl) ?></div>
      </div>
      <div class="d-grid gap-2 mt-3">
        <a class="btn btn-primary" id="qr-download" href="<?= e($downloadUrl) ?>">Download QR PNG</a>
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
  function refresh() {
    var style = document.querySelector('input[name=qr_style]:checked').value;
    var color = document.getElementById('qr_color').value;
    var bg = document.getElementById('qr_bg_color').value;
    var logo = document.getElementById('qr-center-logo').checked ? '1' : '0';
    if (!/^#[0-9a-fA-F]{6}$/.test(color) || !/^#[0-9a-fA-F]{6}$/.test(bg)) return;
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
      var qs = '?style=' + encodeURIComponent(style) + '&color=' + encodeURIComponent(color) +
               '&bg=' + encodeURIComponent(bg) + '&logo=' + logo;
      document.getElementById('qr-preview').src = '/dashboard/qr/download.png' + qs + '&preview=1';
      document.getElementById('qr-download').href = '/dashboard/qr/download.png' + qs;
    }, 350);
  }
  document.querySelectorAll('input[name=qr_style]').forEach(function (r) { r.addEventListener('change', refresh); });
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
