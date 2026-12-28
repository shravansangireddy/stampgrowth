<?php
use App\Services\ReviewKitService;
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 fw-bold mb-1"><span aria-hidden="true">📲</span> Your review kit orders</h1>
    <p class="text-muted mb-0">Requests and orders for <?= e($business['name']) ?>, newest first. A request
    isn't a charge — the status says exactly where each one stands.</p>
  </div>
  <a class="btn btn-primary" href="/dashboard/review-kits">Request another kit</a>
</div>

<?php if (!$orders): ?>
<div class="card border-0 shadow-sm"><div class="card-body p-4 text-center">
  <h2 class="h5 fw-bold">No kit requests yet</h2>
  <p class="text-muted">Your printable QR may be all you need. If you'd rather have pieces that tap as well as
  scan, programmed for you, they're one request away.</p>
  <a class="btn btn-primary" href="/dashboard/review-kits">See the kits</a>
</div></div>
<?php else: ?>
<div class="card border-0 shadow-sm"><div class="table-responsive">
<table class="table align-middle mb-0">
  <thead><tr><th>Order</th><th>Location</th><th>Pieces</th><th>Status</th><th class="text-end">Total</th><th></th></tr></thead>
  <tbody>
  <?php foreach ($orders as $o): ?>
    <tr>
      <td><strong><?= e($o['order_number']) ?></strong><br>
        <span class="text-muted small"><?= e(date('M j, Y', strtotime($o['created_at']))) ?></span></td>
      <td><?= e($o['location_name'] ?: 'Main review page') ?></td>
      <td><?= (int)$o['line_quantity'] ?></td>
      <td><span class="badge text-bg-<?= $o['status'] === 'cancelled' ? 'secondary' : ($o['status'] === 'requested' ? 'warning' : 'success') ?>">
        <?= e(ReviewKitService::STATUS_SHORT[$o['status']] ?? $o['status']) ?></span>
        <?php if ($o['payment_status'] === 'refunded'): ?><span class="badge text-bg-dark">Refunded</span><?php endif; ?></td>
      <td class="text-end"><?= e(ReviewKitService::cents((int)$o['total_cents'])) ?>
        <?php if (empty($o['total_confirmed'])): ?><br><span class="text-muted small">pieces only</span><?php endif; ?></td>
      <td class="text-end"><a class="btn btn-sm btn-outline-primary" href="/dashboard/review-kits/orders/<?= (int)$o['id'] ?>">Open</a></td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>
</div></div>
<?php endif; ?>
