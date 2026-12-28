<?php
use App\Services\MyStoresService;
$ribbonColors = ['Owner' => '#dc2626', 'Manager' => '#2563eb', 'Staff' => '#059669', 'Super Admin' => '#7c3aed'];
?>
<div class="container py-4" style="max-width:1080px">
  <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-4">
    <h1 class="fw-bold mb-0">My Stores</h1>
    <?php if ($canCreate): ?>
      <?php if ($atLimit): ?>
        <span class="text-muted small">Store limit reached (<?= (int)$maxStores ?> per account)</span>
      <?php else: ?>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#add-store-modal">+ Add new store</button>
      <?php endif; ?>
    <?php endif; ?>
  </div>

  <?php if (!$stores): ?>
    <div class="card border-0 shadow-sm text-center p-5">
      <div class="fs-1 mb-2">★</div>
      <h2 class="h4">No stores yet</h2>
      <p class="text-muted">Create your first store to start collecting stamps — no app download for your customers.</p>
      <?php if ($canCreate): ?>
        <div><button class="btn btn-primary btn-lg" data-bs-toggle="modal" data-bs-target="#add-store-modal">Create your first store</button></div>
      <?php endif; ?>
    </div>
  <?php else: ?>
    <div class="row g-4">
      <?php foreach ($stores as $store):
        $label = MyStoresService::roleLabel($store, (int)$user['id'], $user['role_slug']);
        $isActive = (int)$store['id'] === (int)$activeId;
        $initial = strtoupper(substr(trim((string)$store['name']), 0, 1)) ?: '★';
      ?>
      <div class="col-md-6 col-lg-4">
        <form method="post" action="/my-stores/<?= (int)$store['id'] ?>/open" class="h-100">
          <?= csrf_field() ?>
          <button type="submit" class="card h-100 w-100 text-center position-relative p-4 store-card <?= $isActive ? 'border-primary border-2 shadow' : 'shadow-sm' ?>"
                  style="border-radius:1rem;background:#fff" title="Open <?= e($store['name']) ?>">
            <span class="position-absolute text-white fw-semibold small px-3 py-1"
                  style="top:14px;left:-8px;background:<?= e($ribbonColors[$label] ?? '#6b7280') ?>;transform:rotate(-6deg);border-radius:.35rem;box-shadow:0 2px 6px rgba(0,0,0,.25)">
              <?= e($label) ?>
            </span>
            <?php if ($isActive): ?>
              <span class="badge text-bg-primary position-absolute" style="top:14px;right:14px">Active</span>
            <?php endif; ?>
            <span class="d-flex align-items-center justify-content-center mx-auto mb-3 overflow-hidden"
                  style="width:104px;height:104px;border-radius:50%;border:1px solid #e5e7eb;background:<?= e($store['primary_color'] ?? '#6d28d9') ?>;color:#fff;font-size:2.4rem;font-weight:700">
              <?php if (!empty($store['logo_path'])): ?>
                <img src="<?= e($store['logo_path']) ?>" alt="<?= e($store['name']) ?> logo" style="width:100%;height:100%;object-fit:cover;background:#fff">
              <?php else: ?>
                <?= e($initial) ?>
              <?php endif; ?>
            </span>
            <span class="d-block h4 fw-bold text-dark mb-1"><?= e($store['name']) ?></span>
            <span class="d-block text-muted mb-2"><?= e(MyStoresService::existsSinceLabel($store['created_at'] ?? null)) ?></span>
            <span class="badge text-bg-light border mb-3"><?= e(MyStoresService::planBadge($store)) ?></span>
            <span class="d-flex justify-content-center gap-4 text-dark mt-auto">
              <span>
                <span class="d-block fw-bold fs-5"><?= number_format((int)($store['customers_count'] ?? 0)) ?></span>
                <span class="text-muted small">👥 customers</span>
              </span>
              <span>
                <span class="d-block fw-bold fs-5"><?= number_format((int)($store['stamps_given'] ?? 0)) ?></span>
                <span class="text-muted small">★ stamps given</span>
              </span>
              <span>
                <span class="d-block fw-bold fs-5"><?= number_format((int)($store['rewards_redeemed'] ?? 0)) ?></span>
                <span class="text-muted small">🎁 redeemed</span>
              </span>
            </span>
          </button>
        </form>
      </div>
      <?php endforeach; ?>
    </div>
    <p class="text-muted small mt-3">Click a store to open it. Switching stores changes the whole dashboard — designer, QR, customers, campaigns and billing all follow the active store.</p>
  <?php endif; ?>
</div>

<?php if ($canCreate && !$atLimit): ?>
<div class="modal fade" id="add-store-modal" tabindex="-1" aria-hidden="true">
  <div class="modal-dialog">
    <form method="post" action="/my-stores/create" class="modal-content">
      <?= csrf_field() ?>
      <div class="modal-header">
        <h2 class="modal-title h5">Add new store</h2>
        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
      </div>
      <div class="modal-body">
        <div class="mb-3">
          <label class="form-label">Store name *</label>
          <input name="name" class="form-control" required maxlength="160" placeholder="e.g. Mochascoops" aria-label="Store name">
        </div>
        <div class="mb-3">
          <label class="form-label">Category</label>
          <select name="category" class="form-select" aria-label="Category">
            <option>Cafe / Coffee</option><option>Ice cream / Dessert</option><option>Salon / Beauty</option>
            <option>Car wash</option><option>Restaurant</option><option>Retail</option><option>Other</option>
          </select>
        </div>
        <div class="row">
          <div class="col-md-5 mb-3">
            <label class="form-label">Stamps for a reward</label>
            <input name="stamps_required" type="number" min="2" max="50" step="1" value="10" class="form-control" id="stamps-required" aria-label="Stamps for a reward">
            <div class="btn-group btn-group-sm mt-2" role="group" aria-label="Stamp presets">
              <?php foreach ([5, 8, 10, 12] as $preset): ?>
                <button type="button" class="btn btn-outline-secondary" onclick="document.getElementById('stamps-required').value=<?= $preset ?>"><?= $preset ?></button>
              <?php endforeach; ?>
            </div>
          </div>
          <div class="col-md-7 mb-3">
            <label class="form-label">Reward</label>
            <input name="reward_description" class="form-control" maxlength="255" placeholder="e.g. Free single scoop" aria-label="Reward">
          </div>
        </div>
        <p class="text-muted small mb-0">Starts a 14-day free trial (GROWTH). Add a payment method in Billing — charged only after the trial ends, cancel anytime before then.</p>
      </div>
      <div class="modal-footer">
        <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
        <button class="btn btn-primary">Create store</button>
      </div>
    </form>
  </div>
</div>
<?php endif; ?>
