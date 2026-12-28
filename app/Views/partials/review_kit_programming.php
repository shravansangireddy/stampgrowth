<?php
/**
 * The programming sheet (20261220g): the exact address for every NFC tag
 * and every printed QR in one order, so nobody reconstructs a URL by hand
 * at a packing table. Readiness is checked live when the page renders —
 * "no listing at order time" is history, but this sheet is about whether
 * the Google button will be there when the customer taps.
 *
 * The tap and the QR differ only in ?src= (kit_nfc / kit_qr), which is how
 * the owner's analytics separate them from each other and from the free
 * printed materials. Trimming that parameter would quietly erase the
 * evidence that the kit earned its keep.
 */
use App\Services\QrService;
?>
<?php if (empty($listingReady)): ?>
<div class="alert alert-danger"><strong>NOT READY: no Google listing is connected for this kit's page.</strong>
The address below is still the right one to programme — it never changes, and the Google button appears by
itself once the owner connects the listing — but today the page can only take private notes. Tell the customer
before this ships, and don't let them discover it at the counter.</div>
<?php else: ?>
<div class="alert alert-success py-2"><strong>Listing connected.</strong> The kit's page offers
<?= ($state['mode'] ?? '') === 'location' ? 'this location\'s own Google listing' : 'the business\'s main Google listing' ?>,
with private feedback beside it.</div>
<?php endif; ?>
<?php if (!empty($locationGone)): ?>
<div class="alert alert-warning"><strong>The location this kit was ordered for has been deleted</strong>
(<?= e($order['location_name']) ?>). The addresses below now point at the main review page. Check with the
customer before programming anything.</div>
<?php endif; ?>

<table class="table align-middle">
  <thead><tr><th>Physical piece</th><th>Write this to the NFC tag</th><th>Print this as the QR</th><th>Done</th></tr></thead>
  <tbody>
  <?php foreach ($pieces as $i => $piece): ?>
    <tr>
      <td><strong><?= (int)$piece['quantity'] ?> × <?= e($piece['name']) ?></strong><br>
        <span class="text-muted small"><?= e($piece['slug']) ?> · every one identical</span></td>
      <td>
        <code class="small" style="word-break:break-all" id="kit-nfc-<?= $i ?>"><?= e($urls['nfc']) ?></code>
        <button type="button" class="btn btn-sm btn-outline-primary d-print-none mt-1" data-copy-text="<?= e($urls['nfc']) ?>">Copy</button>
      </td>
      <td>
        <?= QrService::imgStyled($urls['qr'], 96, '#17112b', '#ffffff', null, 'QR for ' . $piece['name']) ?>
        <div><code class="small" style="word-break:break-all"><?= e($urls['qr']) ?></code></div>
      </td>
      <td class="fs-4">☐</td>
    </tr>
  <?php endforeach; ?>
  </tbody>
</table>

<h3 class="h6 fw-bold">Before it goes in the box</h3>
<ul class="list-unstyled small">
  <li>☐ Each NFC tag written with the kit_nfc address above, exactly as printed, <code>?src=kit_nfc</code> and all.</li>
  <li>☐ Each printed QR encodes the kit_qr address — scan one of each piece type to prove it.</li>
  <li>☐ One tap tested on a real phone: the shop's review page opened, with the Google link and the private note side by side.</li>
  <li>☐ Tag locking decided deliberately (locked tags can't be repointed if the shop ever needs it; unlocked tags can be overwritten by a stranger with an app).</li>
  <li>☐ Pieces counted against this sheet, bundles included, and the order number written on the packing slip.</li>
  <li>☐ Nothing in the box asks for a particular rating or offers anything in exchange for a review.</li>
</ul>
<script>
document.querySelectorAll('[data-copy-text]').forEach(function (b) {
  b.addEventListener('click', function () {
    navigator.clipboard && navigator.clipboard.writeText(b.getAttribute('data-copy-text'));
    b.textContent = 'Copied';
    setTimeout(function () { b.textContent = 'Copy'; }, 1500);
  });
});
</script>
