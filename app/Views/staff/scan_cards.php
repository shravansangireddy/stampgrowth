<?php /** Scan cards list (20261224i): search, recent cards, big Scan, phone link. */ ?>
<h1 class="h3 fw-bold">Scan cards</h1>
<p class="text-muted">Open this on your phone to scan cards and give stamps.</p>
<?php if (!empty($readOnly)): ?><div class="alert alert-danger">🔒 Account is read-only. Stamping is paused until the owner updates billing.</div><?php endif; ?>

<div class="d-grid gap-2 mb-3">
  <button class="btn btn-primary btn-xl" type="button" data-bs-toggle="collapse" data-bs-target="#scan-panel"
          aria-expanded="false" aria-controls="scan-panel">📷 SCAN CARD</button>
  <div class="input-group">
    <label class="visually-hidden" for="phone-link">Phone link for this page</label>
    <input class="form-control" id="phone-link" type="text" readonly value="<?= e($phoneLink) ?>">
    <button class="btn btn-outline-secondary" type="button" id="copy-phone-link">Copy link to send to your phone</button>
  </div>
  <div class="form-text" id="copy-status" role="status" aria-live="polite"></div>
</div>

<div class="collapse mb-3" id="scan-panel">
  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Scan the customer's card QR</h2>
    <div id="qr-reader" class="mb-3"></div>
    <button class="btn btn-outline-primary w-100 mb-3" id="start-scan" type="button">Start camera</button>
    <form method="post" action="/staff/stamp" id="scan-form">
      <?= csrf_field() ?>
      <div class="mb-2">
        <label class="form-label" for="scan-token-input">No camera? Paste the card code</label>
        <input class="form-control" name="token" id="scan-token-input" autocomplete="off"
               placeholder="Card code from the customer's phone">
      </div>
      <div class="row g-2">
        <div class="col-6"><label class="form-label small" for="scan-location">Location</label>
          <select name="location_id" id="scan-location" class="form-select"><?php foreach ($locations as $loc): ?><option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-3"><label class="form-label small" for="scan-qty">Stamps</label><input name="quantity" id="scan-qty" type="number" min="1" max="20" value="1" class="form-control"></div>
        <div class="col-3"><label class="form-label small" for="scan-amount">Amount $ (points)</label><input name="amount" id="scan-amount" type="number" step="0.01" min="0" class="form-control" placeholder="0.00"></div>
      </div>
      <button class="btn btn-primary w-100 mt-3" type="submit">Give stamp</button>
      <div class="form-text">Camera scans submit automatically. QR codes expire after 60 seconds — ask the customer to refresh their card if one is refused.</div>
    </form>
  </div></div>
</div>

<form method="get" action="/staff/cards" class="mb-3" role="search">
  <label class="form-label" for="card-search">Search by name, phone or email</label>
  <div class="input-group">
    <input class="form-control form-control-lg" type="search" name="q" id="card-search"
           value="<?= e($q) ?>" placeholder="Start typing a name or number" autocomplete="off">
    <button class="btn btn-primary btn-lg" type="submit">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-outline-secondary btn-lg" href="/staff/cards">Clear</a><?php endif; ?>
  </div>
</form>

<h2 class="h5"><?= $q !== '' ? 'Matching cards' : 'Recent cards' ?></h2>
<?php if (!$cards): ?>
  <p class="text-muted"><?= $q !== '' ? 'No cards match that search.' : 'No active cards yet — customers appear here after they join and collect a stamp.' ?></p>
<?php else: ?>
<div class="list-group mb-4">
  <?php foreach ($cards as $card):
    $required = max(1, (int)$card['stamps_required']);
    $have = min($required, (int)$card['stamps_count']);
  ?>
  <div class="list-group-item">
    <div class="d-flex justify-content-between align-items-start gap-2 flex-wrap">
      <div>
        <strong><?= e($card['customer_name']) ?></strong>
        <span class="text-muted small"><?= e($card['program_name']) ?></span>
        <div class="small text-muted">
          <?php if ($card['masked_phone']): ?><?= e($card['masked_phone']) ?><?php endif; ?>
          <?php if ($card['masked_email']): ?> · <?= e($card['masked_email']) ?><?php endif; ?>
          <?php if (!empty($card['last_visit_at'])): ?> · last visit <?= e(date('M j, Y', strtotime($card['last_visit_at']))) ?><?php endif; ?>
        </div>
      </div>
      <a class="btn btn-outline-primary" href="/staff/search?q=<?= urlencode($card['customer_name']) ?>"
         aria-label="Load card for <?= e($card['customer_name']) ?>">Load</a>
    </div>
    <div class="progress mt-2" role="progressbar" aria-valuemin="0" aria-valuemax="<?= $required ?>"
         aria-valuenow="<?= $have ?>"
         aria-valuetext="<?= $have ?> of <?= $required ?> stamps toward <?= e($card['reward_description']) ?>"
         aria-label="Stamps for <?= e($card['customer_name']) ?>" style="height:14px">
      <div class="progress-bar" style="width:<?= (int)round($have / $required * 100) ?>%"></div>
    </div>
    <div class="small text-muted mt-1"><?= $have ?> / <?= $required ?> stamps · <?= e($card['reward_description']) ?></div>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<script>
document.getElementById('copy-phone-link').addEventListener('click', function () {
  var input = document.getElementById('phone-link');
  var status = document.getElementById('copy-status');
  function done() { status.textContent = 'Link copied — text or email it to your phone.'; }
  if (navigator.clipboard && navigator.clipboard.writeText) {
    navigator.clipboard.writeText(input.value).then(done, function () { input.select(); document.execCommand('copy'); done(); });
  } else { input.select(); document.execCommand('copy'); done(); }
});
document.getElementById('start-scan').addEventListener('click', function () {
  if (typeof Html5Qrcode === 'undefined') { alert('Camera scanner failed to load. Paste the card code instead.'); return; }
  var scanner = new Html5Qrcode('qr-reader');
  scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: 250 }, function (decoded) {
    document.getElementById('scan-token-input').value = decoded.trim();
    scanner.stop().then(function () { document.getElementById('scan-form').submit(); });
  }, function () {}).catch(function (err) { alert('Camera error: ' + err + ' — paste the card code instead.'); });
});
</script>
