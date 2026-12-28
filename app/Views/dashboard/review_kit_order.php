<?php
/**
 * One kit order, as the customer sees it (20261220g). Internal notes never
 * reach this page; the timeline shows status changes and only the note that
 * was written for the customer.
 */
use App\Services\ReviewKitMockup;
use App\Services\ReviewKitService;

$status = (string)$order['status'];
$steps = ['requested', 'confirmed', 'paid', 'programmed', 'shipped', 'delivered'];
$reached = array_search($status, $steps, true);
?>
<p class="mb-2"><a href="/dashboard/review-kits/orders">← Your kit orders</a></p>
<h1 class="h3 fw-bold mb-1">Review kit <?= e($order['order_number']) ?></h1>
<p class="text-muted">For <?= e($business['name']) ?><?= $order['location_name'] ? ' · ' . e($order['location_name']) : '' ?>
· requested <?= e(date('M j, Y', strtotime($order['created_at']))) ?></p>

<?php if (!empty($placed) && $status === 'requested'): ?>
<div class="alert alert-success"><strong>Your request is in, and nothing has been charged.</strong>
We've emailed you a copy. Next, a person confirms the final total — shipping and any tax included — and
payment only comes up once you've seen that number and said yes.</div>
<?php endif; ?>
<?php if (empty($order['listing_connected'])): ?>
<div class="alert alert-warning"><strong>Your Google listing wasn't connected when you ordered.</strong>
If it still isn't, connect it under <a href="/dashboard/feedback">Reviews &amp; feedback</a> — the kit's
address never changes, so the Google button switches on by itself, but the pieces are far more useful with it.</div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold"><?= e(ReviewKitService::STATUS_LABELS[$status] ?? $status) ?></h2>
  <?php if ($status !== 'cancelled'): ?>
  <ol class="list-unstyled d-flex flex-wrap gap-2 mb-2">
    <?php foreach ($steps as $i => $step): ?>
    <li class="badge rounded-pill <?= $reached !== false && $i <= $reached ? 'text-bg-success' : 'text-bg-light text-muted border' ?>">
      <?= $reached !== false && $i <= $reached ? '✓ ' : '' ?><?= e(ReviewKitService::STATUS_SHORT[$step]) ?></li>
    <?php endforeach; ?>
  </ol>
  <?php endif; ?>
  <p class="small text-muted mb-0">
    <?php if ($status === 'requested'): ?>We're checking supply and shipping for your address. You'll get an email with the final total before anything else happens, and you can cancel below any time until then.
    <?php elseif ($status === 'confirmed'): ?>The total below is final. <?= !empty($payable) ? 'You can pay by card now — Stripe hosts that page, so we never see your card.' : 'We\'ll arrange payment with you directly; reply to our email if we haven\'t already.' ?>
    <?php elseif ($status === 'paid'): ?>Payment's in. Programming every piece to your review page is next, and we'll tell you when it's done rather than guessing a date.
    <?php elseif ($status === 'programmed'): ?>Every tap and scan now opens your own review page. Packing is next; tracking follows when it actually ships.
    <?php elseif ($status === 'shipped'): ?>On its way with <?= e($order['carrier']) ?>, tracking <strong><?= e($order['tracking_number']) ?></strong>.<?php if (!empty($order['tracking_url'])): ?> <a href="<?= e($order['tracking_url']) ?>" target="_blank" rel="noopener">Track it</a>.<?php endif; ?>
    <?php elseif ($status === 'delivered'): ?>Test one tap and one scan yourself — both should open your review page with the Google link and the private note side by side. Kit taps and scans show up separately in your review analytics, so you can see what the hardware is earning.
    <?php else: ?>Nothing further will happen with this one<?= !empty($order['paid_at']) ? ', and we\'ll be in touch about the refund' : '' ?>. Your printable QR keeps working exactly as before.
    <?php endif; ?>
  </p>
  <?php if (!empty($payable)): ?>
  <form method="post" action="/dashboard/review-kits/orders/<?= (int)$order['id'] ?>/pay" class="mt-3">
    <?= csrf_field() ?>
    <button class="btn btn-primary btn-lg">Pay <?= e(ReviewKitService::cents((int)$order['total_cents'])) ?> by card</button>
    <div class="form-text">Stripe's hosted checkout. StampGrowth never sees or stores your card.</div>
  </form>
  <?php endif; ?>
</div></div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h2 class="h5 fw-bold">What's in it</h2>
      <?php foreach ($items as $item): ?>
      <div class="d-flex gap-3 align-items-center border-bottom py-2">
        <div style="width:110px;flex:0 0 110px"><?= ReviewKitMockup::svg((string)$item['mockup'], (string)$item['product_name']) ?></div>
        <div class="flex-grow-1"><strong><?= (int)$item['quantity'] ?> × <?= e($item['product_name']) ?></strong><br>
          <span class="text-muted small"><?= e(ReviewKitService::cents((int)$item['unit_price_cents'])) ?> each, as agreed when you ordered</span></div>
        <strong><?= e(ReviewKitService::cents((int)$item['unit_price_cents'] * (int)$item['quantity'])) ?></strong>
      </div>
      <?php endforeach; ?>
      <div class="mt-3"><?php \App\Core\View::partial('partials/review_kit_totals', ['order' => $order]); ?></div>
    </div></div>

    <div class="card border-0 shadow-sm"><div class="card-body">
      <h2 class="h5 fw-bold">History</h2>
      <ul class="list-unstyled mb-0">
      <?php foreach ($events as $event): ?>
        <li class="border-bottom py-2">
          <strong><?= e(ReviewKitService::STATUS_SHORT[$event['to_status']] ?? $event['to_status']) ?></strong>
          <span class="text-muted small">· <?= e(date('M j, Y g:ia', strtotime($event['created_at']))) ?></span>
          <?php if (!empty($event['customer_note'])): ?><div class="small"><?= nl2br(e($event['customer_note'])) ?></div><?php endif; ?>
        </li>
      <?php endforeach; ?>
      </ul>
    </div></div>
  </div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h2 class="h5 fw-bold">Delivery address</h2>
      <address class="mb-2">
        <?= e($order['ship_name']) ?><br>
        <?php if (!empty($order['ship_company'])): ?><?= e($order['ship_company']) ?><br><?php endif; ?>
        <?= e($order['ship_address1']) ?><br>
        <?php if (!empty($order['ship_address2'])): ?><?= e($order['ship_address2']) ?><br><?php endif; ?>
        <?= e($order['ship_city']) ?>, <?= e($order['ship_state']) ?> <?= e($order['ship_postal_code']) ?><br>
        <?= e(ReviewKitService::COUNTRIES[$order['ship_country']] ?? $order['ship_country']) ?>
      </address>
      <p class="small text-muted mb-0">Updates go to <?= e($order['contact_email']) ?>. Address wrong?
      Reply to any of our emails before it ships and we'll fix it.</p>
      <?php if (!empty($order['customer_notes'])): ?>
      <h3 class="h6 fw-bold mt-3">Your note</h3><p class="small mb-0"><?= nl2br(e($order['customer_notes'])) ?></p>
      <?php endif; ?>
    </div></div>
    <?php if (in_array($status, ['requested', 'confirmed'], true) && empty($order['paid_at'])): ?>
    <div class="card border-0 shadow-sm"><div class="card-body">
      <h2 class="h6 fw-bold">Changed your mind?</h2>
      <p class="small text-muted">Nothing has been charged, so cancelling costs nothing and needs no explanation.</p>
      <form method="post" action="/dashboard/review-kits/orders/<?= (int)$order['id'] ?>/cancel"
            onsubmit="return confirm('Cancel this kit request?')">
        <?= csrf_field() ?><button class="btn btn-outline-danger btn-sm">Cancel this request</button>
      </form>
    </div></div>
    <?php endif; ?>
  </div>
</div>
