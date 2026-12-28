<?php
use App\Services\QrService;

/**
 * Everything an owner prints, pastes or taps to get people to their review
 * page. Each card names the listing its QR actually reaches, because the
 * moment before printing is exactly when "this location has no listing
 * yet" is useful rather than embarrassing.
 */
$listingNote = function (array $card) use ($business, $hasLoyalty): array {
    $state = $card['state'];
    $location = $card['location'];
    if ($state['mode'] === 'location') {
        return ['success', 'Opens ' . ($location['name'] ?? 'this shop') . "'s own Google listing."];
    }
    if ($state['mode'] === 'business') {
        return !empty($state['location_without_listing']) && $location
            ? ['warning', $location['name'] . ' has no listing of its own yet, so this opens your main '
                . $business['name'] . ' listing and says so. Add the location\'s Place ID in Locations to fix it.']
            : ['success', 'Opens your main ' . $business['name'] . ' Google listing.'];
    }
    if ($state['mode'] === 'picker') {
        return !empty($state['location_without_listing']) && $location
            ? ['warning', $location['name'] . ' has no Google listing connected, so its page offers private '
                . 'feedback and asks whether they visited another location. It never borrows another shop\'s listing.']
            : ['info', 'Asks which location they visited first, then opens that shop\'s own listing. '
                . 'Good for a website or a receipt that serves every shop.'];
    }
    return ['danger', 'No Google listing is connected here yet, so this page can only take private feedback'
        . ($hasLoyalty ? ' and stamp-card joins' : '') . '. Connect a listing before printing anything.'];
};
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 fw-bold mb-1"><span aria-hidden="true">⭐</span> Review QR &amp; materials</h1>
    <p class="text-muted mb-0">One page behind every counter poster, NFC tag and receipt. Customers choose a Google
    review or a private note to you — the same choice for everyone, with nothing offered in exchange for a review.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <?php if (!empty($kitEligible)): ?><a class="btn btn-primary" href="/dashboard/starter-kit">🧰 Starter kit</a><?php endif; ?>
    <a class="btn btn-outline-primary" href="/dashboard/feedback">Reviews &amp; feedback</a>
    <a class="btn btn-outline-secondary" href="/dashboard/review-nfc">NFC tags</a>
    <a class="btn btn-outline-primary" href="/dashboard/review-kits">📲 Order a review kit</a>
  </div>
</div>

<?php if (empty($hasListing)): ?>
<div class="alert alert-warning"><strong>No Google listing is connected yet.</strong>
Your review page already takes private feedback<?= !empty($hasLoyalty) ? ' and stamp-card joins' : '' ?>, but there's no Google button on it until you
add a review link or Place ID in <a href="/dashboard/feedback">Reviews &amp; feedback</a> (per location, in
<a href="/dashboard/locations">Locations</a>). It's worth doing that before you print anything.</div>
<?php endif; ?>

<div class="alert alert-light border small">
  <strong>What the numbers will mean.</strong> A scan counts when the page shows a Google button, and a click counts
  when someone opens Google. Google never tells us who finished a review or what they wrote, so we won't pretend
  otherwise. Refreshes reuse the same visit for an hour, and one browser can only mint a handful of new visits a
  day, which keeps a bored regular from looking like a crowd. We store a salted hash to do that — never an IP address.
</div>

<?php foreach ($cards as $i => $card): $location = $card['location']; [$tone, $note] = $listingNote($card); ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="row g-3">
    <div class="col-md-3 text-center">
      <?= QrService::imgStyled($card['urls']['qr'], 190, $qr['color'], $qr['bg'],
            $qr['center_logo'] ? ($logoFile ?? null) : null,
            'Review QR for ' . ($location['name'] ?? $business['name']), $qr['module_style'] ?? 'classic') ?>
      <div class="small text-muted mt-1">Scan it yourself before you print it</div>
      <div class="d-flex gap-1 justify-content-center flex-wrap mt-2">
        <a class="btn btn-sm btn-primary" href="/dashboard/review-poster<?= $location ? '?loc=' . (int)$location['id'] : '' ?>">🖨️ Poster</a>
        <a class="btn btn-sm btn-outline-primary" href="/dashboard/review-poster.pdf<?= $location ? '?loc=' . (int)$location['id'] : '' ?>">PDF</a>
        <a class="btn btn-sm btn-outline-secondary" href="<?= e($card['urls']['qr']) ?>" target="_blank" rel="noopener">Preview page</a>
      </div>
    </div>
    <div class="col-md-9">
      <h2 class="h5 fw-bold mb-1"><?= $location ? e($location['name']) : 'All locations (general page)' ?></h2>
      <?php if ($location): $where = trim(implode(', ', array_filter([$location['address'] ?? '', $location['city'] ?? '', $location['state'] ?? '']))); ?>
      <?php if ($where !== ''): ?><p class="small text-muted mb-2"><?= e($where) ?></p><?php endif; ?>
      <?php endif; ?>
      <div class="alert alert-<?= e($tone) ?> small py-2"><?= e($note) ?></div>

      <?php foreach ([
          'qr' => ['Counter QR / poster', 'What the poster and this QR code use.'],
          'nfc' => ['NFC tag', 'Write this address to a tag; the NFC page walks you through it.'],
          'receipt' => ['Receipt', 'For your POS receipt footer.'],
          'link' => ['Plain link', 'Instagram bio, email signature, Google profile, anywhere else.'],
      ] as $src => [$label, $hint]): $fieldId = 'review-url-' . $i . '-' . $src; ?>
      <label class="form-label small fw-bold mb-1" for="<?= e($fieldId) ?>"><?= e($label) ?>
        <span class="text-muted fw-normal">— <?= e($hint) ?></span></label>
      <div class="input-group input-group-sm mb-2">
        <input class="form-control" readonly id="<?= e($fieldId) ?>" value="<?= e($card['urls'][$src]) ?>">
        <button class="btn btn-outline-secondary" type="button" data-copy="<?= e($fieldId) ?>">Copy</button>
      </div>
      <?php endforeach; ?>

      <label class="form-label small fw-bold mb-1" for="review-receipt-<?= $i ?>">Receipt text, ready to paste</label>
      <div class="input-group">
        <textarea class="form-control small" readonly rows="3" id="review-receipt-<?= $i ?>"><?= e($card['receipt_text']) ?></textarea>
        <button class="btn btn-outline-secondary" type="button" data-copy="review-receipt-<?= $i ?>">Copy</button>
      </div>
      <p class="small text-muted mt-2 mb-0">Each address carries where it was used (<code>?src=qr</code>,
      <code>nfc</code>, <code>receipt</code>), so you'll be able to tell which one people actually scan.
      Keep the wording neutral wherever you put it: ask how the visit went, not for five stars, and never tie a
      discount or a stamp to a review — Google's policy forbids it and customers can smell it.</p>
    </div>
  </div>
</div></div>
<?php endforeach; ?>

<script>
// Inline, like the rest of the dashboard: the CSP allows 'unsafe-inline'
// scripts from our own pages, and a copy button isn't worth a new asset.
document.querySelectorAll('[data-copy]').forEach(function (button) {
  button.addEventListener('click', function () {
    var field = document.getElementById(button.dataset.copy);
    if (!field) return;
    var done = function () {
      var before = button.textContent;
      button.textContent = 'Copied!';
      setTimeout(function () { button.textContent = before; }, 1600);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(field.value).then(done, function () { field.select(); });
    } else {
      field.select();
      try { document.execCommand('copy'); done(); } catch (e) { /* selected is enough */ }
    }
  });
});
</script>
