<?php /** Printable programming sheet (20261220g). */ ?>
<div class="d-flex justify-content-between align-items-start">
  <div>
    <h1 class="h4 fw-bold mb-1">Programming sheet — <?= e($order['order_number']) ?></h1>
    <p class="text-muted mb-3"><?= e($order['business_name']) ?><?= $order['location_name'] ? ' · ' . e($order['location_name']) : ' · main review page' ?>
    · <?= e(\App\Services\ReviewKitService::STATUS_SHORT[$order['status']]) ?> · printed <?= e(date('M j, Y g:ia')) ?></p>
  </div>
  <button class="btn btn-primary d-print-none" onclick="window.print()">Print</button>
</div>
<?php \App\Core\View::partial('partials/review_kit_programming', [
    'order' => $order, 'pieces' => $pieces, 'urls' => $urls, 'state' => $state,
    'listingReady' => $listingReady, 'locationGone' => $locationGone,
]); ?>
<hr>
<h2 class="h6 fw-bold">Ship to</h2>
<address>
  <?= e($order['ship_name']) ?><br>
  <?php if (!empty($order['ship_company'])): ?><?= e($order['ship_company']) ?><br><?php endif; ?>
  <?= e($order['ship_address1']) ?><br>
  <?php if (!empty($order['ship_address2'])): ?><?= e($order['ship_address2']) ?><br><?php endif; ?>
  <?= e($order['ship_city']) ?>, <?= e($order['ship_state']) ?> <?= e($order['ship_postal_code']) ?>
  <?= e($order['ship_country']) ?>
</address>
