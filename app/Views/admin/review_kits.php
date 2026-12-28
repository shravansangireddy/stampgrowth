<?php
/**
 * Kit orders in the admin (20261220g). The summary keeps requests and
 * revenue in separate boxes with separate words, because a pipeline number
 * wearing revenue's clothes is how small businesses fool themselves.
 */
use App\Services\ReviewKitService;
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 fw-bold mb-1"><span aria-hidden="true">📲</span> Review kit orders</h1>
    <p class="text-muted mb-0">Order requests by default: confirm a real total before payment exists, then
    programme, ship with tracking, and the customer hears about each step.</p>
  </div>
  <a class="btn btn-outline-primary" href="/admin/review-kit-products">Products &amp; prices</a>
</div>

<?php if (empty($summary['available'])): ?>
<div class="alert alert-warning"><strong>Migration 017 hasn't run on this server yet.</strong> The kit tables
don't exist, the public page says the catalogue isn't listed, and no request can be placed. Run the migration,
then come back here.</div>
<?php endif; ?>

<?php if (!empty($unconfirmedPrices)): ?>
<div class="alert alert-warning"><strong><?= count($unconfirmedPrices) ?> price<?= count($unconfirmedPrices) === 1 ? '' : 's' ?>
still need your confirmation.</strong> The seeded numbers are proposals, not supplier quotes:
<?= e(implode(', ', array_map(fn($p) => $p['name'] . ' ' . ReviewKitService::cents((int)$p['price_cents']), $unconfirmedPrices))) ?>.
The public page shows them as order requests with the final total confirmed before payment, which keeps us
honest meanwhile — but <a href="/admin/review-kit-products">confirm them against a real quote</a> before you
treat any of them as settled.</div>
<?php endif; ?>

<div class="alert alert-light border small">
  Card payment for kits is <strong><?= !empty($stripeOn) ? 'ON' : 'off' ?></strong>
  (<code>REVIEW_KITS_STRIPE_ENABLED</code><?= !empty($stripeFlag) && empty($stripeOn) ? ' is set, but Stripe itself isn\'t configured, so it stays off' : '' ?>).
  <?php if (empty($stripeOn)): ?>Customers can't be charged for hardware, there are no payment buttons, and the
  server makes no Stripe calls for kits. The checklist for switching it on lives in
  <code>docs/review-kits-fulfillment.md</code> — supplier, shipping, tax and returns first.<?php else: ?>
  Customers may pay by card once you've confirmed an order's final total; unconfirmed totals still can't be charged.<?php endif; ?>
</div>

<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small text-uppercase fw-bold">Waiting on you</div>
    <div class="fs-2 fw-bold"><?= (int)$summary['open_requests'] ?></div>
    <p class="small text-muted mb-0">open requests to confirm ·
    <?= e(ReviewKitService::cents((int)$summary['requested_value_cents'])) ?> of pieces requested or confirmed.
    That's a pipeline, not revenue.</p>
  </div></div></div>
  <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small text-uppercase fw-bold">Kit revenue (paid only)</div>
    <div class="fs-2 fw-bold"><?= e(ReviewKitService::cents((int)$summary['paid_revenue_cents'])) ?></div>
    <p class="small text-muted mb-0"><?= (int)$summary['paid_orders'] ?> paid orders ·
    <?= (int)$summary['pieces_paid'] ?> lines. Refunds and cancellations come back out of this number.</p>
  </div></div></div>
  <div class="col-md-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small text-uppercase fw-bold">By status</div>
    <p class="small mb-0 mt-1">
    <?php foreach (ReviewKitService::STATUSES as $s): ?>
      <a class="badge rounded-pill text-bg-<?= $status === $s ? 'primary' : 'light text-dark border' ?> text-decoration-none"
         href="/admin/review-kits?status=<?= e($s) ?>"><?= e(ReviewKitService::STATUS_SHORT[$s]) ?> <?= (int)($summary['counts'][$s] ?? 0) ?></a>
    <?php endforeach; ?>
    </p>
  </div></div></div>
</div>

<form method="get" class="row g-2 mb-3">
  <div class="col-md-5"><input class="form-control" name="q" value="<?= e($q) ?>" placeholder="Order number, shop or email" aria-label="Order number, shop or email"></div>
  <div class="col-md-3">
    <select class="form-select" name="status" aria-label="Status">
      <option value="">Every status</option>
      <?php foreach (ReviewKitService::STATUSES as $s): ?>
      <option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ReviewKitService::STATUS_SHORT[$s]) ?></option>
      <?php endforeach; ?>
    </select>
  </div>
  <div class="col-md-2"><button class="btn btn-primary w-100">Filter</button></div>
  <?php if ($status !== '' || $q !== ''): ?><div class="col-md-2"><a class="btn btn-outline-secondary w-100" href="/admin/review-kits">Clear</a></div><?php endif; ?>
</form>

<div class="card border-0 shadow-sm"><div class="table-responsive">
<table class="table align-middle mb-0">
  <thead><tr><th>Order</th><th>Shop</th><th>Status</th><th>Listing</th><th class="text-end">Total</th><th></th></tr></thead>
  <tbody>
  <?php if (!$orders): ?><tr><td colspan="6" class="text-muted text-center py-4">No kit orders<?= $status || $q ? ' match that filter' : ' yet. The public page is taking requests; the first one will email you' ?>.</td></tr><?php endif; ?>
  <?php foreach ($orders as $o): ?>
    <tr>
      <td><strong><?= e($o['order_number']) ?></strong><br>
        <span class="text-muted small"><?= e(date('M j, Y g:ia', strtotime($o['created_at']))) ?> · <?= (int)$o['line_quantity'] ?> lines</span></td>
      <td><?= e($o['business_name']) ?><br><span class="text-muted small"><?= e($o['location_name'] ?: 'main page') ?> · <?= e($o['contact_email']) ?></span></td>
      <td><span class="badge text-bg-<?= $o['status'] === 'cancelled' ? 'secondary' : ($o['status'] === 'requested' ? 'warning' : 'success') ?>">
        <?= e(ReviewKitService::STATUS_SHORT[$o['status']]) ?></span>
        <?php if ($o['payment_status'] === 'refunded'): ?><span class="badge text-bg-dark">Refunded</span><?php endif; ?></td>
      <td><?= !empty($o['listing_connected'])
          ? '<span class="text-success small">connected at order</span>'
          : '<span class="badge text-bg-warning text-dark">no listing at order</span>' ?></td>
      <td class="text-end"><?= e(ReviewKitService::cents((int)$o['total_cents'])) ?>
        <?php if (empty($o['total_confirmed'])): ?><br><span class="text-muted small">pieces only</span><?php endif; ?></td>
      <td class="text-end"><a class="btn btn-sm btn-primary" href="/admin/review-kits/<?= (int)$o['id'] ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div></div>
