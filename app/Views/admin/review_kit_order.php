<?php
/**
 * One kit order in the admin (20261220g): what was asked for, where it's
 * going, the next honest move, and the programming sheet. The status form
 * only offers transitions the service allows, and the service checks again
 * anyway — a form is a suggestion, not a gate.
 */
use App\Services\ReviewKitService;

$status = (string)$order['status'];
$next = ReviewKitService::TRANSITIONS[$status] ?? [];
?>
<p class="mb-2"><a href="/admin/review-kits">← Kit orders</a></p>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 fw-bold mb-1"><?= e($order['order_number']) ?>
      <span class="badge text-bg-<?= $status === 'cancelled' ? 'secondary' : ($status === 'requested' ? 'warning' : 'success') ?>">
      <?= e(ReviewKitService::STATUS_SHORT[$status]) ?></span>
      <?php if ($order['payment_status'] === 'refunded'): ?><span class="badge text-bg-dark">Refunded</span><?php endif; ?></h1>
    <p class="text-muted mb-0"><a href="/admin/businesses/<?= (int)$order['business_id'] ?>"><?= e($order['business_name']) ?></a>
    · <?= e($order['location_name'] ?: 'main review page') ?>
    · <?= e($order['contact_email']) ?><?= !empty($order['contact_phone']) ? ' · ' . e($order['contact_phone']) : '' ?>
    · requested <?= e(date('M j, Y g:ia', strtotime($order['created_at']))) ?></p>
  </div>
  <a class="btn btn-outline-primary" target="_blank" rel="noopener"
     href="/admin/review-kits/<?= (int)$order['id'] ?>/programming-sheet">🖨️ Programming sheet</a>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h2 class="h5 fw-bold">What they asked for</h2>
      <table class="table table-sm align-middle">
        <tbody>
        <?php foreach ($items as $item): ?>
          <tr><td><strong><?= (int)$item['quantity'] ?> × <?= e($item['product_name']) ?></strong>
            <span class="text-muted small">(<?= e($item['product_slug']) ?>, price as agreed at order time)</span></td>
            <td class="text-end"><?= e(ReviewKitService::cents((int)$item['unit_price_cents'] * (int)$item['quantity'])) ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table>
      <?php \App\Core\View::partial('partials/review_kit_totals', ['order' => $order]); ?>
      <?php if (!empty($order['paid_at'])): ?>
      <p class="small text-muted mt-2 mb-0">Paid <?= e(date('M j, Y g:ia', strtotime($order['paid_at']))) ?>
      via <?= e($order['payment_method'] ?: 'manual') ?>.
      <?php if (!empty($order['stripe_payment_intent_id'])): ?>Stripe payment <code><?= e($order['stripe_payment_intent_id']) ?></code>.<?php endif; ?></p>
      <?php endif; ?>
      <?php if (!empty($order['customer_notes'])): ?>
      <h3 class="h6 fw-bold mt-3">Customer's note</h3><p class="small mb-0"><?= nl2br(e($order['customer_notes'])) ?></p>
      <?php endif; ?>
    </div></div>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h2 class="h5 fw-bold">Programming sheet</h2>
      <?php \App\Core\View::partial('partials/review_kit_programming', [
          'order' => $order, 'pieces' => $pieces, 'urls' => $urls, 'state' => $state,
          'listingReady' => $listingReady, 'locationGone' => $locationGone,
      ]); ?>
    </div></div>

    <div class="card border-0 shadow-sm"><div class="card-body">
      <h2 class="h5 fw-bold">History</h2>
      <ul class="list-unstyled mb-0">
      <?php foreach ($events as $event): ?>
        <li class="border-bottom py-2">
          <strong><?= e($event['from_status'] ? ReviewKitService::STATUS_SHORT[$event['from_status']] . ' → ' : '') ?><?= e(ReviewKitService::STATUS_SHORT[$event['to_status']] ?? $event['to_status']) ?></strong>
          <span class="text-muted small">· <?= e($event['actor_type']) ?> · <?= e(date('M j, Y g:ia', strtotime($event['created_at']))) ?></span>
          <?php if (!empty($event['customer_note'])): ?><div class="small">Told the customer: <?= nl2br(e($event['customer_note'])) ?></div><?php endif; ?>
          <?php if (!empty($event['internal_note'])): ?><div class="small text-muted">Internal: <?= nl2br(e($event['internal_note'])) ?></div><?php endif; ?>
        </li>
      <?php endforeach; ?>
      </ul>
    </div></div>
  </div>

  <div class="col-lg-5">
    <?php if ($next): ?>
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h2 class="h5 fw-bold">Next step</h2>
      <p class="small text-muted">The customer gets an email for every move. Nothing goes backwards, and a
      shipped order can't be cancelled here — that's a returns conversation.</p>
      <form method="post" action="/admin/review-kits/<?= (int)$order['id'] ?>/status">
        <?= csrf_field() ?>
        <label class="form-label small fw-bold" for="to_status">Move to</label>
        <select class="form-select mb-2" id="to_status" name="to_status" required>
          <?php foreach ($next as $s): ?>
          <option value="<?= e($s) ?>"><?= e(ReviewKitService::STATUS_LABELS[$s]) ?></option>
          <?php endforeach; ?>
        </select>
        <?php if (array_intersect($next, ['confirmed', 'paid'])): ?>
        <div class="row g-2">
          <div class="col-6"><label class="form-label small fw-bold" for="shipping">Shipping $</label>
            <input class="form-control" id="shipping" name="shipping" inputmode="decimal"
                   value="<?= $order['shipping_cents'] === null ? '' : e(number_format((int)$order['shipping_cents'] / 100, 2, '.', '')) ?>"
                   placeholder="6.95">
            <div class="form-text">Required to confirm. 0.00 only if you're really covering it.</div></div>
          <div class="col-6"><label class="form-label small fw-bold" for="tax">Tax $ (optional)</label>
            <input class="form-control" id="tax" name="tax" inputmode="decimal"
                   value="<?= $order['tax_cents'] === null ? '' : e(number_format((int)$order['tax_cents'] / 100, 2, '.', '')) ?>"></div>
        </div>
        <?php endif; ?>
        <?php if (in_array('shipped', $next, true)): ?>
        <div class="row g-2 mt-1">
          <div class="col-5"><label class="form-label small fw-bold" for="carrier">Carrier</label>
            <input class="form-control" id="carrier" name="carrier" value="<?= e($order['carrier'] ?? '') ?>" placeholder="USPS"></div>
          <div class="col-7"><label class="form-label small fw-bold" for="tracking_number">Tracking number</label>
            <input class="form-control" id="tracking_number" name="tracking_number" value="<?= e($order['tracking_number'] ?? '') ?>"></div>
          <div class="col-12"><label class="form-label small fw-bold" for="tracking_url">Tracking link (optional, https)</label>
            <input class="form-control" id="tracking_url" name="tracking_url" type="url" value="<?= e($order['tracking_url'] ?? '') ?>"></div>
        </div>
        <?php endif; ?>
        <label class="form-label small fw-bold mt-2" for="customer_note">Line for the customer's email (optional)</label>
        <textarea class="form-control" id="customer_note" name="customer_note" rows="2" maxlength="2000"
                  placeholder="Supplier says the stands land with us next week — I'll confirm rather than guess."></textarea>
        <label class="form-label small fw-bold mt-2" for="internal_note">Internal note (never sent)</label>
        <textarea class="form-control" id="internal_note" name="internal_note" rows="2" maxlength="2000"></textarea>
        <button class="btn btn-primary mt-3 w-100">Save and email the customer</button>
      </form>
      <?php if (in_array('paid', $next, true)): ?>
      <p class="small text-muted mt-2 mb-0">Marking paid by hand means payment really arrived outside Stripe
      (invoice, transfer, whatever you arranged). <?= !empty($stripeOn)
          ? 'Card checkout is on, so the customer may also pay from their dashboard once the total is confirmed.'
          : 'Card checkout for kits is off, so this is the only way an order becomes paid.' ?></p>
      <?php endif; ?>
    </div></div>
    <?php endif; ?>

    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h2 class="h5 fw-bold">Ship to</h2>
      <address class="mb-0">
        <?= e($order['ship_name']) ?><br>
        <?php if (!empty($order['ship_company'])): ?><?= e($order['ship_company']) ?><br><?php endif; ?>
        <?= e($order['ship_address1']) ?><br>
        <?php if (!empty($order['ship_address2'])): ?><?= e($order['ship_address2']) ?><br><?php endif; ?>
        <?= e($order['ship_city']) ?>, <?= e($order['ship_state']) ?> <?= e($order['ship_postal_code']) ?><br>
        <?= e(ReviewKitService::COUNTRIES[$order['ship_country']] ?? $order['ship_country']) ?>
      </address>
    </div></div>

    <div class="card border-0 shadow-sm"><div class="card-body">
      <h2 class="h5 fw-bold">Internal notes</h2>
      <form method="post" action="/admin/review-kits/<?= (int)$order['id'] ?>/notes">
        <?= csrf_field() ?>
        <textarea class="form-control" name="admin_notes" rows="4" maxlength="4000"
                  placeholder="Supplier, batch, what you quoted and why…" aria-label="Supplier, batch, what you quoted and why"><?= e($order['admin_notes'] ?? '') ?></textarea>
        <button class="btn btn-outline-primary btn-sm mt-2">Save notes</button>
        <span class="form-text ms-2">The customer never sees these.</span>
      </form>
    </div></div>
  </div>
</div>
