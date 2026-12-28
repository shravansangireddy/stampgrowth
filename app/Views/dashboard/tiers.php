<h1 class="h3 fw-bold"><span aria-hidden="true">🥇</span> Customer tiers</h1>
<p class="text-muted">Bronze / Silver / Gold by visits in a rolling 90-day window. Gold members can earn double stamps.</p>
<div class="row g-3 mb-3">
  <?php foreach (['Bronze' => '🥉', 'Silver' => '🥈', 'Gold' => '🥇'] as $tier => $icon): ?>
  <div class="col-4"><div class="card border-0 shadow-sm h-100"><div class="card-body text-center">
    <div class="fs-2"><?= $icon ?></div><div class="fw-bold"><?= e($tier) ?></div>
    <div class="fs-4"><?= (int)($distribution[$tier] ?? 0) ?></div><div class="text-muted small">customers</div>
  </div></div></div>
  <?php endforeach; ?>
</div>
<div class="row g-3">
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <form method="post" action="/dashboard/tiers">
    <?= csrf_field() ?>
    <div class="form-check form-switch mb-3">
      <input class="form-check-input" type="checkbox" name="is_enabled" value="1" id="tiers-on" <?= !empty($settings['is_enabled']) ? 'checked' : '' ?>>
      <label class="form-check-label" for="tiers-on">Tiers enabled</label>
    </div>
    <div class="row g-2">
      <div class="col-md-3"><label class="form-label small">Silver from (visits/90d)</label>
        <input name="silver_visits" type="number" min="1" class="form-control" value="<?= (int)$settings['silver_visits'] ?>" aria-label="Silver from (visits/90d)"></div>
      <div class="col-md-3"><label class="form-label small">Gold from (visits/90d)</label>
        <input name="gold_visits" type="number" min="2" class="form-control" value="<?= (int)$settings['gold_visits'] ?>" aria-label="Gold from (visits/90d)"></div>
      <div class="col-md-3"><label class="form-label small">Silver stamp multiplier</label>
        <input name="silver_multiplier" type="number" min="1" max="3" class="form-control" value="<?= (int)$settings['silver_multiplier'] ?>" aria-label="Silver stamp multiplier"></div>
      <div class="col-md-3"><label class="form-label small">Gold stamp multiplier</label>
        <input name="gold_multiplier" type="number" min="1" max="3" class="form-control" value="<?= (int)$settings['gold_multiplier'] ?>" aria-label="Gold stamp multiplier"></div>
      <div class="col-md-4"><label class="form-label small">Bronze perk</label>
        <input name="bronze_perk" class="form-control" value="<?= e($settings['bronze_perk']) ?>" aria-label="Bronze perk"></div>
      <div class="col-md-4"><label class="form-label small">Silver perk</label>
        <input name="silver_perk" class="form-control" value="<?= e($settings['silver_perk']) ?>" aria-label="Silver perk"></div>
      <div class="col-md-4"><label class="form-label small">Gold perk</label>
        <input name="gold_perk" class="form-control" value="<?= e($settings['gold_perk']) ?>" aria-label="Gold perk"></div>
    </div>
    <button class="btn btn-primary mt-3">Save tier settings</button>
  </form>
</div></div></div>
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Top customers (90 days)</h2>
  <?php if ($topCustomers): ?><ul class="list-group list-group-flush">
    <?php foreach ($topCustomers as $c): ?><li class="list-group-item d-flex justify-content-between px-0">
      <span><?= e($c['name']) ?></span>
      <span><span class="badge text-bg-warning"><?= e($c['tier']) ?></span> <?= (int)$c['visits_90d'] ?> visits</span></li><?php endforeach; ?>
  </ul><?php else: ?><p class="text-muted mb-0">Tiers appear after customers collect stamps.</p><?php endif; ?>
</div></div></div>
</div>
