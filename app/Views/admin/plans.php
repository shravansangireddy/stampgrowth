<h1 class="h3 fw-bold">Plans &amp; feature flags</h1>
<p class="text-muted">Changes apply immediately to pricing, limits and feature gates. Use -1 for unlimited locations/sellers.</p>
<?php foreach ($plans as $plan): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5"><?= e($plan['name']) ?> <span class="text-muted small">(<?= e($plan['slug']) ?>)</span></h2>
  <form method="post" action="/admin/plans/<?= (int)$plan['id'] ?>">
    <?= csrf_field() ?>
    <div class="row g-2">
      <div class="col-md-2"><label class="form-label small">Name</label><input name="name" class="form-control" value="<?= e($plan['name']) ?>" aria-label="Name"></div>
      <div class="col-md-2"><label class="form-label small">Monthly $</label><input name="price_monthly" type="number" step="0.01" class="form-control" value="<?= e($plan['price_monthly']) ?>" aria-label="Monthly $"></div>
      <div class="col-md-2"><label class="form-label small">Quarterly $ (save 10%)</label><input name="price_quarterly" type="number" step="0.01" class="form-control" value="<?= e($plan['price_quarterly'] ?? \App\Services\CardDesignService::quarterlyPrice((float)$plan['price_monthly'])) ?>" aria-label="Quarterly $ (save 10%)"></div>
      <div class="col-md-2"><label class="form-label small">Yearly $</label><input name="price_yearly" type="number" step="0.01" class="form-control" value="<?= e($plan['price_yearly']) ?>" aria-label="Yearly $"></div>
      <div class="col-md-2"><label class="form-label small">Max locations</label><input name="max_locations" type="number" class="form-control" value="<?= (int)$plan['max_locations'] ?>" aria-label="Max locations"></div>
      <div class="col-md-2"><label class="form-label small">Max sellers</label><input name="max_sellers" type="number" class="form-control" value="<?= (int)$plan['max_sellers'] ?>" aria-label="Max sellers"></div>
      <div class="col-md-2 form-check align-self-end pb-2">
        <input type="checkbox" name="is_active" value="1" class="form-check-input" id="plan-active-<?= (int)$plan['id'] ?>" <?= $plan['is_active'] ? 'checked' : '' ?>>
        <label class="form-check-label" for="plan-active-<?= (int)$plan['id'] ?>">Active</label></div>
      <div class="col-md-4"><label class="form-label small">Stripe price ID (monthly)</label><input name="stripe_price_monthly" class="form-control" value="<?= e($plan['stripe_price_monthly']) ?>" placeholder="price_… (optional; price_data used if empty)" aria-label="Stripe price ID (monthly)"></div>
      <div class="col-md-4"><label class="form-label small">Stripe price ID (quarterly)</label><input name="stripe_price_quarterly" class="form-control" value="<?= e($plan['stripe_price_quarterly'] ?? '') ?>" placeholder="price_…" aria-label="Stripe price ID (quarterly)"></div>
      <div class="col-md-4"><label class="form-label small">Stripe price ID (yearly)</label><input name="stripe_price_yearly" class="form-control" value="<?= e($plan['stripe_price_yearly']) ?>" placeholder="price_…" aria-label="Stripe price ID (yearly)"></div>
    </div>
    <div class="mt-3"><strong class="small">Feature flags</strong>
      <div class="d-flex flex-wrap gap-3 mt-1">
      <?php foreach ($plan['features'] as $f): if ($f['feature_key'] === 'ai_reply_drafts') continue; ?>
        <label class="form-check">
          <input type="checkbox" name="features[<?= e($f['feature_key']) ?>]" value="1" class="form-check-input" <?= $f['feature_value'] !== '0' ? 'checked' : '' ?>>
          <?= e($f['label'] ?: $f['feature_key']) ?> <code class="small"><?= e($f['feature_key']) ?></code>
        </label>
      <?php endforeach; ?>
      <?php $aiDrafts = null; foreach ($plan['features'] as $f) if ($f['feature_key'] === 'ai_reply_drafts') $aiDrafts = $f['feature_value']; ?>
      <label class="small">AI reply drafts / month
        <input type="number" min="0" name="ai_reply_drafts" class="form-control form-control-sm d-inline-block" style="width:90px"
               value="<?= e($aiDrafts ?? 0) ?>"> <code class="small">ai_reply_drafts</code>
        <span class="text-muted">(a count, not a checkbox — REVIEWS and GROWTH 50, PREMIUM 300)</span></label>
      </div>
    </div>
    <button class="btn btn-primary btn-sm mt-3">Save plan</button>
  </form>
</div></div>
<?php endforeach; ?>
