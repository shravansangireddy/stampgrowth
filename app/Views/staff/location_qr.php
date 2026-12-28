<?php use App\Services\QrService; ?>
<a href="/staff">← Staff home</a>
<h1 class="h3 fw-bold mt-2">Counter QR</h1>
<p class="text-muted">Customers scan this code, then you confirm with your PIN on their phone. The code rotates every 60 seconds.</p>
<form method="get" class="d-flex gap-2 mb-3">
  <select name="location_id" class="form-select form-select-lg" aria-label="Location id">
    <?php foreach ($locations as $loc): ?><option value="<?= (int)$loc['id'] ?>" <?= (int)$loc['id'] === (int)$locationId ? 'selected' : '' ?>><?= e($loc['name']) ?></option><?php endforeach; ?>
  </select>
  <button class="btn btn-outline-primary btn-lg">Switch</button>
</form>
<div class="card border-0 shadow-sm text-center p-4">
  <div class="fs-4 fw-bold" style="color:<?= e(\App\Services\CardDesignService::readableOn('#ffffff', $business['primary_color'] ?? '#6d28d9')) ?>"><?= e($business['name']) ?></div>
  <p class="lead">Scan to collect your stamp ★</p>
  <div><?= QrService::img($qrData, 300, 'Collect a stamp') ?></div>
  <p class="text-muted small mt-3">Refreshing in <span id="countdown">60</span>s…</p>
</div>
<script>
var seconds = 60;
setInterval(function () {
  seconds--;
  document.getElementById('countdown').textContent = seconds;
  if (seconds <= 0) location.reload();
}, 1000);
</script>
