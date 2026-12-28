<?php
/**
 * Kit order money, in one place (20261220g) so the customer page, the admin
 * and the emails can't disagree. NULL shipping renders as "not confirmed
 * yet", never as $0.00 — those are different facts and the customer is
 * entitled to the true one.
 */
use App\Services\ReviewKitService;
?>
<table class="table table-sm align-middle mb-0">
  <tbody>
    <tr><td>Pieces</td><td class="text-end"><?= e(ReviewKitService::cents((int)$order['items_subtotal_cents'])) ?></td></tr>
    <tr><td>Shipping</td><td class="text-end"><?= $order['shipping_cents'] === null
        ? '<span class="text-muted">not confirmed yet</span>'
        : e(ReviewKitService::cents((int)$order['shipping_cents'])) ?></td></tr>
    <tr><td>Tax</td><td class="text-end"><?= $order['tax_cents'] === null
        ? '<span class="text-muted">' . (!empty($order['total_confirmed']) ? 'none charged' : 'not confirmed yet') . '</span>'
        : e(ReviewKitService::cents((int)$order['tax_cents'])) ?></td></tr>
    <tr class="fw-bold">
      <td><?= !empty($order['total_confirmed']) ? 'Final total' : 'Total so far' ?></td>
      <td class="text-end"><?= e(ReviewKitService::cents((int)$order['total_cents'])) ?></td>
    </tr>
  </tbody>
</table>
<?php if (empty($order['total_confirmed'])): ?>
<p class="small text-muted mt-2 mb-0">That last number is the pieces alone. The final total gets confirmed
in writing before any payment.</p>
<?php endif; ?>
