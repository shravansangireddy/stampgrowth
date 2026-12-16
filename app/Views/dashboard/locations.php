<div class="d-flex justify-content-between flex-wrap gap-2">
  <h1 class="h3 fw-bold">Locations</h1>
  <span class="text-muted">Using <?= $usage['locations_used'] ?> of <?= (int)$usage['plan']['max_locations'] < 0 ? 'unlimited' : (int)$usage['plan']['max_locations'] ?> on <?= e($usage['plan']['name']) ?></span>
</div>
<div class="row g-3">
  <div class="col-lg-7">
    <?php foreach ($locations as $loc): $hours = json_decode($loc['hours_json'] ?? '{}', true) ?: []; ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <div class="d-flex justify-content-between">
        <h2 class="h5"><?= e($loc['name']) ?> <?= $loc['is_active'] ? '' : '<span class="badge text-bg-secondary">inactive</span>' ?></h2>
        <form method="post" action="/dashboard/locations/<?= (int)$loc['id'] ?>/delete" onsubmit="return confirm('Delete this location?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Delete</button></form>
      </div>
      <p class="text-muted mb-1"><?= e(trim(($loc['address'] ?? '') . ', ' . ($loc['city'] ?? '') . ' ' . ($loc['state'] ?? '') . ' ' . ($loc['zip'] ?? ''), ', ')) ?></p>
      <p class="small mb-2">Mon–Fri <?= e($hours['mon_fri'] ?? '—') ?> · Sat <?= e($hours['sat'] ?? '—') ?> · Sun <?= e($hours['sun'] ?? '—') ?>
      <?php if ($loc['google_maps_url']): ?> · <a href="<?= e($loc['google_maps_url']) ?>" target="_blank" rel="noopener">Google Maps</a><?php endif; ?></p>
      <details><summary class="text-primary" role="button">Edit</summary>
      <form method="post" action="/dashboard/locations" class="mt-3">
        <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$loc['id'] ?>">
        <?php $l = $loc; include __DIR__ . '/_location_fields.php'; ?>
        <button class="btn btn-primary btn-sm">Save changes</button>
      </form></details>
    </div></div>
    <?php endforeach; ?>
    <?php if (!$locations): ?><div class="alert alert-light border">No locations yet — add your first one.</div><?php endif; ?>
  </div>
  <div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Add location</h2>
    <form method="post" action="/dashboard/locations">
      <?= csrf_field() ?>
      <?php $l = []; include __DIR__ . '/_location_fields.php'; ?>
      <button class="btn btn-primary w-100">Add location</button>
      <div class="form-text">Plan limits are enforced — you'll get an upgrade prompt if you're at capacity.</div>
    </form>
  </div></div></div>
</div>
