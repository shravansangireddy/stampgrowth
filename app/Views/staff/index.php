<?php if (!empty($result)): ?>
<div class="alert alert-<?= e($result['type']) ?> fs-5"><?= e($result['message']) ?></div>
<?php endif; ?>
<?php if ($readOnly): ?><div class="alert alert-danger">🔒 Account is read-only (payment grace period ended). Stamping is paused until the owner updates billing.</div><?php endif; ?>
<?php if (!$locations): ?><div class="alert alert-warning">You are not assigned to any location yet. Ask the owner to assign you in Dashboard → Staff.</div><?php endif; ?>

<div class="d-grid gap-3">
  <button class="btn btn-primary btn-xl" data-bs-toggle="collapse" data-bs-target="#scan-panel">📷 Scan customer QR</button>
  <a class="btn btn-success btn-xl" href="/staff/cards">🪪 Scan cards list</a>
  <a class="btn btn-success btn-xl" href="/staff/search">🔍 Search customer</a>
  <a class="btn btn-warning btn-xl" href="/staff/location-qr">🧾 Show counter QR</a>
  <button class="btn btn-dark btn-xl" data-bs-toggle="collapse" data-bs-target="#redeem-panel">🎁 Redeem reward</button>
</div>

<div class="collapse mt-3" id="scan-panel">
  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Scan the customer's card QR</h2>
    <div id="qr-reader" class="mb-3"></div>
    <button class="btn btn-outline-primary w-100 mb-3" id="start-scan" type="button">Start camera</button>
    <form method="post" action="/staff/stamp" id="scan-form">
      <?= csrf_field() ?>
      <input type="hidden" name="token" id="scan-token">
      <div class="row g-2">
        <div class="col-6"><label class="form-label small">Location</label>
          <select name="location_id" class="form-select" aria-label="Location"><?php foreach ($locations as $loc): ?><option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?></option><?php endforeach; ?></select></div>
        <div class="col-3"><label class="form-label small">Stamps</label><input name="quantity" type="number" min="1" max="20" value="1" class="form-control" aria-label="Stamps"></div>
        <div class="col-3"><label class="form-label small">Amount $ (points)</label><input name="amount" type="number" step="0.01" min="0" class="form-control" placeholder="0.00" aria-label="Amount $ (points)"></div>
      </div>
      <div class="form-text">The form submits automatically when a valid customer QR is scanned. QR codes expire after 60 seconds.</div>
    </form>
  </div></div>
</div>

<div class="collapse mt-3" id="redeem-panel">
  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Redeem a reward code</h2>
    <form method="post" action="/staff/redeem">
      <?= csrf_field() ?>
      <div class="row g-2">
        <div class="col-7"><input name="code" class="form-control form-control-lg text-uppercase" placeholder="Reward code" required aria-label="Reward code"></div>
        <div class="col-5">
          <select name="location_id" class="form-select form-select-lg" aria-label="Location id"><?php foreach ($locations as $loc): ?><option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?></option><?php endforeach; ?></select>
        </div>
      </div>
      <button class="btn btn-dark btn-lg w-100 mt-2">Redeem reward</button>
    </form>
  </div></div>
</div>

<div class="card border-0 shadow-sm mt-4"><div class="card-body">
  <h2 class="h5">Today's activity</h2>
  <p class="text-muted"><?= count($today) ?> stamp action<?= count($today) === 1 ? '' : 's' ?> · <?= (int)$redeemedToday ?> reward<?= (int)$redeemedToday === 1 ? '' : 's' ?> redeemed by you today.</p>
  <ul class="list-group list-group-flush">
    <?php foreach ($today as $s): ?>
    <li class="list-group-item d-flex justify-content-between px-0">
      <span><?= e($s['customer_name']) ?> <span class="badge text-bg-light"><?= e($s['source']) ?></span></span>
      <span>+<?= (int)$s['quantity'] ?> ★ <span class="text-muted small"><?= e(time_ago($s['created_at'])) ?></span></span>
    </li>
    <?php endforeach; ?>
    <?php if (!$today): ?><li class="list-group-item px-0 text-muted">Nothing yet today — scan your first customer!</li><?php endif; ?>
  </ul>
</div></div>
<script>
document.getElementById('start-scan').addEventListener('click', function () {
  if (typeof Html5Qrcode === 'undefined') { alert('Camera scanner failed to load. Use Search instead.'); return; }
  var scanner = new Html5Qrcode('qr-reader');
  scanner.start({ facingMode: 'environment' }, { fps: 10, qrbox: 250 }, function (decoded) {
    document.getElementById('scan-token').value = decoded.trim();
    scanner.stop().then(function () { document.getElementById('scan-form').submit(); });
  }, function () {}).catch(function (err) { alert('Camera error: ' + err); });
});
</script>
