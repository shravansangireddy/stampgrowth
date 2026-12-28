<h1 class="h3 fw-bold"><span aria-hidden="true">📍</span> Nearby notifications</h1>
<p class="text-muted">PREMIUM geofenced push: customers who opted in get a notification when they are near a location —
<strong>only during your slow hours</strong> and at most <strong>once per week</strong> each.
<?= (int)$pushes30d ?> pushes sent in the last 30 days.</p>
<?php $slow = $settings ? (json_decode($settings['slow_hours_json'] ?? '', true) ?: []) : []; ?>
<div class="card border-0 shadow-sm"><div class="card-body">
  <form method="post" action="/dashboard/geofence">
    <?= csrf_field() ?>
    <div class="form-check form-switch mb-3">
      <input class="form-check-input" type="checkbox" name="is_enabled" value="1" id="geo-on" <?= !empty($settings['is_enabled']) ? 'checked' : '' ?>>
      <label class="form-check-label" for="geo-on">Nearby notifications enabled</label>
    </div>
    <div class="row g-2">
      <div class="col-md-3"><label class="form-label small">Radius (metres)</label>
        <input name="radius_m" type="number" min="50" max="5000" step="50" class="form-control" value="<?= (int)($settings['radius_m'] ?? 500) ?>" aria-label="Radius (metres)"></div>
      <div class="col-md-9"><label class="form-label small">Message</label>
        <input name="message" class="form-control" value="<?= e($settings['message'] ?? 'You are nearby — pop in and collect a stamp!') ?>" aria-label="Message"></div>
    </div>
    <h2 class="h6 mt-4">Slow hours (pushes only go out in these windows)</h2>
    <div class="row g-2">
      <?php foreach (['mon' => 'Mon', 'tue' => 'Tue', 'wed' => 'Wed', 'thu' => 'Thu', 'fri' => 'Fri', 'sat' => 'Sat', 'sun' => 'Sun'] as $day => $label):
        $window = $slow[$day] ?? null; ?>
      <div class="col-md-3 col-6"><div class="border rounded p-2">
        <div class="form-check">
          <input class="form-check-input" type="checkbox" name="<?= $day ?>_enabled" value="1" id="<?= $day ?>-on" <?= $window ? 'checked' : '' ?>>
          <label class="form-check-label small fw-bold" for="<?= $day ?>-on"><?= $label ?></label>
        </div>
        <div class="d-flex gap-1 mt-1">
          <input name="<?= $day ?>_start" type="number" min="0" max="23" class="form-control form-control-sm" value="<?= (int)($window[0] ?? 14) ?>" aria-label="<?= $label ?> start hour">
          <span class="align-self-center">–</span>
          <input name="<?= $day ?>_end" type="number" min="0" max="23" class="form-control form-control-sm" value="<?= (int)($window[1] ?? 17) ?>" aria-label="<?= $label ?> end hour">
        </div>
      </div></div>
      <?php endforeach; ?>
    </div>
    <p class="text-muted small mt-2">Locations need latitude/longitude set (Locations page) for distance checks.
    <?php foreach ($locations as $loc): ?><br><?= e($loc['name']) ?>: <?= $loc['lat'] ? e($loc['lat'] . ', ' . $loc['lng']) : '<span class="text-danger">no coordinates</span>' ?><?php endforeach; ?></p>
    <button class="btn btn-primary">Save nearby settings</button>
  </form>
</div></div>
