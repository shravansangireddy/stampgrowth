<?php
/**
 * Kit catalogue in the admin (20261220g). This table is the only place kit
 * prices live — the public page and the order form read it, so changing a
 * price here changes everywhere at once, and orders already placed keep the
 * snapshot they agreed to.
 */
use App\Services\ReviewKitMockup;
use App\Services\ReviewKitService;
?>
<p class="mb-2"><a href="/admin/review-kits">← Kit orders</a></p>
<h1 class="h3 fw-bold mb-1">Review kit products &amp; prices</h1>
<p class="text-muted">Seeded prices are proposals until you tick "price confirmed" against a real supplier
quote. Deactivating a product hides it from the public page and the order form without touching history.
Card payment is <strong><?= !empty($stripeOn) ? 'ON' : 'off' ?></strong> (<code>REVIEW_KITS_STRIPE_ENABLED</code>).</p>

<?php if (!$products): ?>
<div class="alert alert-warning"><strong>No products yet.</strong> Run migration 017 — it creates the tables
and seeds the proposed catalogue without overwriting anything on a rerun.</div>
<?php endif; ?>

<?php foreach ($products as $p): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <form method="post" action="/admin/review-kit-products/<?= (int)$p['id'] ?>">
    <?= csrf_field() ?>
    <div class="row g-3">
      <div class="col-md-3">
        <?= ReviewKitMockup::svg((string)$p['mockup'], (string)$p['name']) ?>
        <div class="small text-muted mt-1"><code><?= e($p['slug']) ?></code> ·
          <?= !empty($p['is_active']) ? 'listed' : 'hidden' ?> ·
          <?= !empty($p['price_confirmed']) ? '<span class="text-success">price confirmed</span>' : '<span class="badge text-bg-warning text-dark">price to confirm</span>' ?></div>
      </div>
      <div class="col-md-9">
        <div class="row g-2">
          <div class="col-md-5"><label class="form-label small fw-bold">Name</label>
            <input class="form-control" name="name" required maxlength="160" value="<?= e($p['name']) ?>" aria-label="Name"></div>
          <div class="col-md-3"><label class="form-label small fw-bold">Price $</label>
            <input class="form-control" name="price" required inputmode="decimal"
                   value="<?= e(number_format((int)$p['price_cents'] / 100, 2, '.', '')) ?>" aria-label="Price $"></div>
          <div class="col-md-2"><label class="form-label small fw-bold">Mockup</label>
            <select class="form-select" name="mockup" aria-label="Mockup">
              <?php foreach (['card', 'stand', 'sticker', 'plate', 'bundle'] as $m): ?>
              <option value="<?= e($m) ?>" <?= $p['mockup'] === $m ? 'selected' : '' ?>><?= e(ucfirst($m)) ?></option>
              <?php endforeach; ?>
            </select></div>
          <div class="col-md-2"><label class="form-label small fw-bold">Sort</label>
            <input class="form-control" name="sort_order" type="number" value="<?= (int)$p['sort_order'] ?>" aria-label="Sort"></div>
          <div class="col-12"><label class="form-label small fw-bold">Tagline</label>
            <input class="form-control" name="tagline" maxlength="255" value="<?= e($p['tagline']) ?>" aria-label="Tagline"></div>
          <div class="col-12"><label class="form-label small fw-bold">Description</label>
            <textarea class="form-control" name="description" rows="3" aria-label="Description"><?= e($p['description']) ?></textarea>
            <div class="form-text">Describe the job the piece does. Materials, sizes and durability belong here
            only once a supplier has confirmed them.</div></div>
          <div class="col-md-7"><label class="form-label small fw-bold">Bundle contents (blank for a single piece)</label>
            <input class="form-control font-monospace small" name="contents_json"
                   value="<?= e(is_string($p['contents_json'] ?? null) ? $p['contents_json'] : '') ?>"
                   placeholder='{"counter-stand":1,"sticker":2}' aria-label="Bundle contents (blank for a single piece)"></div>
          <div class="col-md-5 d-flex align-items-end gap-3 pb-1">
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="is_active" value="1"
                     id="active-<?= (int)$p['id'] ?>" <?= !empty($p['is_active']) ? 'checked' : '' ?>>
              <label class="form-check-label small" for="active-<?= (int)$p['id'] ?>">Listed</label>
            </div>
            <div class="form-check">
              <input class="form-check-input" type="checkbox" name="price_confirmed" value="1"
                     id="confirmed-<?= (int)$p['id'] ?>" <?= !empty($p['price_confirmed']) ? 'checked' : '' ?>>
              <label class="form-check-label small" for="confirmed-<?= (int)$p['id'] ?>">Price confirmed by me</label>
            </div>
            <button class="btn btn-primary btn-sm">Save</button>
          </div>
        </div>
      </div>
    </div>
  </form>
</div></div>
<?php endforeach; ?>
