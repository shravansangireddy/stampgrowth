<?php
/**
 * The owner's kit request (20261220g). No card fields, ever: a request is
 * confirmed by a person first, and if card payment is switched on later it
 * happens on Stripe's hosted page. Prices render from the database rows the
 * controller passed in; the little summary script only adds up what the
 * page already shows.
 */
use App\Services\ReviewKitMockup;
use App\Services\ReviewKitService;

$old = $old ?? [];
$val = fn(string $k, string $d = '') => e(is_array($old[$k] ?? null) ? $d : ($old[$k] ?? $d));
$oldQty = is_array($old['qty'] ?? null) ? $old['qty'] : [];
$names = array_column($products, 'name', 'slug');
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 fw-bold mb-1"><span aria-hidden="true">📲</span> Review kit for <?= e($business['name']) ?></h1>
    <p class="text-muted mb-0">Tap-or-scan pieces programmed to your own review page. This is an order
    request, not a checkout: we confirm the final total, shipping included, before any payment.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if (!empty($orders)): ?><a class="btn btn-outline-primary" href="/dashboard/review-kits/orders">Your orders (<?= count($orders) ?>)</a><?php endif; ?>
    <a class="btn btn-outline-secondary" href="/dashboard/review-materials">Free printable QR</a>
  </div>
</div>

<?php if (!$products): ?>
<div class="alert alert-warning"><strong>Kit ordering isn't open yet.</strong> The catalogue hasn't been set up
on this server, so there's nothing honest to price. Your <a href="/dashboard/review-materials">printable QR and
posters</a> and the <a href="/dashboard/review-nfc">blank-tag instructions</a> work today.</div>
<?php else: ?>

<?php if (empty($hasListing)): ?>
<div class="alert alert-warning"><strong>No Google listing is connected yet.</strong> You can still request a
kit — the address never changes, so connecting the listing later switches the Google button on without
touching the hardware — but until you do, your review page can only take private notes.
<a href="/dashboard/feedback">Connect it under Reviews &amp; feedback</a>; it's two minutes and it's the part
that matters most.</div>
<?php endif; ?>

<form method="post" action="/dashboard/review-kits/order" id="kit-form">
  <?= csrf_field() ?>
  <input type="hidden" name="idempotency_key" value="<?= e($idempotencyKey) ?>">

  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h5 fw-bold">1. Which location is this kit for?</h2>
    <?php if (count($locations) > 1): ?>
    <p class="small text-muted">Every piece is programmed to this shop's own listing, so a stand never has to
    ask which shop somebody is standing in. Ordering for another location too? Send a second request.</p>
    <select class="form-select" name="location_id" required aria-label="Location id">
      <option value="">Choose a location…</option>
      <?php foreach ($locations as $l): ?>
      <option value="<?= (int)$l['id'] ?>" <?= (string)($old['location_id'] ?? '') === (string)$l['id'] ? 'selected' : '' ?>>
        <?= e($l['name']) ?><?= !empty($l['city']) ? ' — ' . e($l['city']) : '' ?></option>
      <?php endforeach; ?>
    </select>
    <?php elseif (count($locations) === 1): ?>
    <input type="hidden" name="location_id" value="<?= (int)$locations[0]['id'] ?>">
    <p class="mb-0"><strong><?= e($locations[0]['name']) ?></strong>
    <span class="text-muted small">— your one location, so there's nothing to choose. The pieces will open
    its review page directly.</span></p>
    <?php else: ?>
    <p class="mb-0 text-muted">You haven't added a location yet, so the kit will point at your main review
    page. <a href="/dashboard/locations">Adding the location first</a> is worth it if you'll ever have two.</p>
    <?php endif; ?>
  </div></div>

  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h5 fw-bold">2. Pick the pieces</h2>
    <p class="small text-muted">Pictures are design mockups, not photos of stock. Prices are per piece before
    shipping and any tax.</p>
    <div class="row g-3">
      <?php foreach ($products as $p):
        $slug = (string)$p['slug'];
        $qty = $oldQty[$slug] ?? (($preselect ?? '') === $slug ? 1 : 0);
        $contents = ReviewKitService::decodeContents($p['contents_json'] ?? null);
        $separate = ReviewKitService::bundleSeparateCents($p, $products);
      ?>
      <div class="col-md-6 col-xl-4">
        <div class="border rounded-3 h-100 overflow-hidden d-flex flex-column">
          <?= ReviewKitMockup::svg((string)$p['mockup'], (string)$p['name']) ?>
          <div class="p-3 d-flex flex-column flex-grow-1">
            <strong><?= e($p['name']) ?></strong>
            <span class="text-muted small"><?= e($p['tagline']) ?></span>
            <?php if ($contents): ?>
            <span class="small mt-1"><?= e(implode(' · ', array_map(
                fn($s, $q) => $q . ' × ' . ($names[$s] ?? $s), array_keys($contents), $contents))) ?>
              <?php if ($separate !== null && $separate > (int)$p['price_cents']): ?>
              <span class="text-muted">(<?= e(ReviewKitService::cents($separate)) ?> separately)</span><?php endif; ?></span>
            <?php endif; ?>
            <div class="d-flex justify-content-between align-items-center mt-auto pt-3">
              <span class="fw-bold fs-5"><?= e(ReviewKitService::cents((int)$p['price_cents'])) ?></span>
              <label class="d-flex align-items-center gap-2 small">Qty
                <input type="number" class="form-control" style="width:84px" min="0"
                       max="<?= ReviewKitService::MAX_QUANTITY ?>" step="1"
                       name="qty[<?= e($slug) ?>]" value="<?= e($qty) ?>"
                       data-kit-qty data-price="<?= (int)$p['price_cents'] ?>"
                       data-name="<?= e($p['name']) ?>"
                       aria-label="Quantity of <?= e($p['name']) ?>">
              </label>
            </div>
          </div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div></div>

  <div class="row g-3">
    <div class="col-lg-7">
      <div class="card border-0 shadow-sm h-100"><div class="card-body">
        <h2 class="h5 fw-bold">3. Where should it go?</h2>
        <div class="row g-2">
          <div class="col-md-6"><label class="form-label small fw-bold" for="ship_name">Name on the parcel *</label>
            <input class="form-control" id="ship_name" name="ship_name" required maxlength="160"
                   autocomplete="name" value="<?= $val('ship_name', (string)($user['name'] ?? '')) ?>"></div>
          <div class="col-md-6"><label class="form-label small fw-bold" for="ship_company">Business (optional)</label>
            <input class="form-control" id="ship_company" name="ship_company" maxlength="160"
                   autocomplete="organization" value="<?= $val('ship_company', (string)$business['name']) ?>"></div>
          <div class="col-12"><label class="form-label small fw-bold" for="ship_address1">Street address *</label>
            <input class="form-control" id="ship_address1" name="ship_address1" required maxlength="255"
                   autocomplete="address-line1" value="<?= $val('ship_address1') ?>"></div>
          <div class="col-12"><label class="form-label small fw-bold" for="ship_address2">Suite, unit, floor (optional)</label>
            <input class="form-control" id="ship_address2" name="ship_address2" maxlength="255"
                   autocomplete="address-line2" value="<?= $val('ship_address2') ?>"></div>
          <div class="col-md-5"><label class="form-label small fw-bold" for="ship_city">City *</label>
            <input class="form-control" id="ship_city" name="ship_city" required maxlength="100"
                   autocomplete="address-level2" value="<?= $val('ship_city') ?>"></div>
          <div class="col-md-3"><label class="form-label small fw-bold" for="ship_state">State / province *</label>
            <input class="form-control text-uppercase" id="ship_state" name="ship_state" required maxlength="2"
                   autocomplete="address-level1" placeholder="NC" value="<?= $val('ship_state') ?>"></div>
          <div class="col-md-4"><label class="form-label small fw-bold" for="ship_postal_code">ZIP / postal code *</label>
            <input class="form-control" id="ship_postal_code" name="ship_postal_code" required maxlength="20"
                   autocomplete="postal-code" value="<?= $val('ship_postal_code') ?>"></div>
          <div class="col-md-6"><label class="form-label small fw-bold" for="ship_country">Country *</label>
            <select class="form-select" id="ship_country" name="ship_country">
              <?php foreach (ReviewKitService::COUNTRIES as $code => $label): ?>
              <option value="<?= e($code) ?>" <?= ($old['ship_country'] ?? 'US') === $code ? 'selected' : '' ?>><?= e($label) ?></option>
              <?php endforeach; ?>
            </select>
            <div class="form-text">US and Canadian addresses for now. Anywhere else, contact us first.</div></div>
          <div class="col-md-6"><label class="form-label small fw-bold" for="contact_phone">Phone (optional)</label>
            <input class="form-control" id="contact_phone" name="contact_phone" maxlength="40" type="tel"
                   autocomplete="tel" value="<?= $val('contact_phone') ?>">
            <div class="form-text">Only for delivery questions. Updates go to <?= e($user['email'] ?? 'your account email') ?>.</div></div>
          <div class="col-12"><label class="form-label small fw-bold" for="customer_notes">Anything we should know? (optional)</label>
            <textarea class="form-control" id="customer_notes" name="customer_notes" rows="3" maxlength="2000"
                      placeholder="A second till, a market stall on Saturdays, a deadline you're hoping for…"><?= $val('customer_notes') ?></textarea></div>
        </div>
      </div></div>
    </div>
    <div class="col-lg-5">
      <div class="card border-0 shadow-sm h-100"><div class="card-body d-flex flex-column">
        <h2 class="h5 fw-bold">Your request</h2>
        <ul class="list-unstyled small mb-2" id="kit-summary"><li class="text-muted">Nothing picked yet.</li></ul>
        <div class="d-flex justify-content-between border-top pt-2">
          <span>Pieces</span><strong id="kit-subtotal">$0.00</strong>
        </div>
        <div class="d-flex justify-content-between text-muted small">
          <span>Shipping &amp; any tax</span><span>confirmed with you first</span>
        </div>
        <p class="small text-muted mt-3">Sending this doesn't charge anything and doesn't commit you. We'll
        reply with the final total, and payment only comes up once you've seen it and said yes. We won't quote
        a delivery date we haven't actually got, and your dashboard will show each step as it happens.</p>
        <p class="small text-muted">Prefer to make your own? <a href="/dashboard/review-nfc">The blank-tag
        instructions</a> are still there, and the address isn't locked to our hardware.</p>
        <button class="btn btn-primary btn-lg mt-auto" type="submit" id="kit-submit">Send the request</button>
        <div class="form-text text-center mt-2">No card details here, ever.</div>
      </div></div>
    </div>
  </div>
</form>
<script>
(function () {
  var inputs = Array.prototype.slice.call(document.querySelectorAll('[data-kit-qty]'));
  var summary = document.getElementById('kit-summary');
  var subtotal = document.getElementById('kit-subtotal');
  function money(cents) { return '$' + (cents / 100).toFixed(2); }
  function render() {
    var total = 0, rows = [];
    inputs.forEach(function (input) {
      var qty = parseInt(input.value, 10) || 0;
      if (qty < 1) return;
      var cents = qty * parseInt(input.getAttribute('data-price'), 10);
      total += cents;
      var li = document.createElement('li');
      li.className = 'd-flex justify-content-between gap-2';
      var left = document.createElement('span');
      left.textContent = qty + ' × ' + input.getAttribute('data-name');
      var right = document.createElement('span');
      right.textContent = money(cents);
      li.appendChild(left); li.appendChild(right); rows.push(li);
    });
    summary.innerHTML = '';
    if (!rows.length) {
      var li = document.createElement('li');
      li.className = 'text-muted'; li.textContent = 'Nothing picked yet.';
      summary.appendChild(li);
    } else { rows.forEach(function (r) { summary.appendChild(r); }); }
    subtotal.textContent = money(total);
  }
  inputs.forEach(function (i) { i.addEventListener('input', render); });
  render();
  // The server-side idempotency and duplicate checks are the real guards;
  // this just stops the double-click from looking like it did something twice.
  document.getElementById('kit-form').addEventListener('submit', function () {
    var b = document.getElementById('kit-submit');
    b.disabled = true; b.textContent = 'Sending…';
  });
})();
</script>
<?php endif; ?>
