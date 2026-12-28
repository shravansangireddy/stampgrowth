<div class="mb-2"><label class="form-label small">Name</label><input name="name" class="form-control" value="<?= e($l['name'] ?? '') ?>" required aria-label="Name"></div>
<div class="mb-2"><label class="form-label small">Address</label><input name="address" class="form-control" value="<?= e($l['address'] ?? '') ?>" aria-label="Address"></div>
<div class="row">
  <div class="col-5 mb-2"><label class="form-label small">City</label><input name="city" class="form-control" value="<?= e($l['city'] ?? '') ?>" aria-label="City"></div>
  <div class="col-4 mb-2"><label class="form-label small">State</label><input name="state" class="form-control" value="<?= e($l['state'] ?? '') ?>" aria-label="State"></div>
  <div class="col-3 mb-2"><label class="form-label small">ZIP</label><input name="zip" class="form-control" value="<?= e($l['zip'] ?? '') ?>" aria-label="ZIP"></div>
</div>
<div class="row">
  <div class="col-4 mb-2"><label class="form-label small">Phone</label><input name="phone" class="form-control" value="<?= e($l['phone'] ?? '') ?>" aria-label="Phone"></div>
  <div class="col-4 mb-2"><label class="form-label small">Latitude</label><input name="lat" class="form-control" value="<?= e($l['lat'] ?? '') ?>" aria-label="Latitude"></div>
  <div class="col-4 mb-2"><label class="form-label small">Longitude</label><input name="lng" class="form-control" value="<?= e($l['lng'] ?? '') ?>" aria-label="Longitude"></div>
</div>
<div class="mb-2"><label class="form-label small">Google review link for this location (optional — overrides business link)</label>
<input name="google_review_url" class="form-control" value="<?= e($l['google_review_url'] ?? '') ?>" placeholder="https://g.page/r/…/review" aria-label="Google review link for this location (optional — overrides business link)">
<div class="form-text">Google links only. Customers stamped or redeemed here are sent to this location's Google listing.</div></div>
<div class="mb-2"><label class="form-label small">Google Place ID for this location (optional — preferred over the link above)</label>
<input name="google_place_id" class="form-control" value="<?= e($l['google_place_id'] ?? '') ?>" placeholder="ChIJ…" aria-label="Google Place ID for this location (optional — preferred over the link above)"></div>
<div class="mb-2"><label class="form-label small">Google Maps listing link <?= empty($mapsFeature) ? '<span class="badge text-bg-secondary">GROWTH+</span>' : '' ?></label>
<input name="google_maps_url" class="form-control" value="<?= e($l['google_maps_url'] ?? '') ?>" <?= empty($mapsFeature) ? 'disabled placeholder="Upgrade to GROWTH to add a Maps listing link"' : '' ?> aria-label="Google Maps listing link"></div>
<?php $h = isset($l['hours_json']) ? (json_decode($l['hours_json'], true) ?: []) : []; ?>
<div class="row">
  <div class="col-4 mb-2"><label class="form-label small">Mon–Fri</label><input name="hours_weekday" class="form-control" value="<?= e($h['mon_fri'] ?? '9:00–18:00') ?>" aria-label="Mon–Fri"></div>
  <div class="col-4 mb-2"><label class="form-label small">Saturday</label><input name="hours_saturday" class="form-control" value="<?= e($h['sat'] ?? '10:00–16:00') ?>" aria-label="Saturday"></div>
  <div class="col-4 mb-2"><label class="form-label small">Sunday</label><input name="hours_sunday" class="form-control" value="<?= e($h['sun'] ?? 'Closed') ?>" aria-label="Sunday"></div>
</div>
<div class="form-check mb-3"><input type="checkbox" name="is_active" value="1" class="form-check-input" id="loc-active-<?= (int)($l['id'] ?? 0) ?>" <?= !isset($l['is_active']) || $l['is_active'] ? 'checked' : '' ?>>
<label class="form-check-label" for="loc-active-<?= (int)($l['id'] ?? 0) ?>">Active</label></div>
