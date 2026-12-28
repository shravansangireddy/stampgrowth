<?php
/**
 * NFC tags + Google listing snapshots (20261220b, Phase 4). All plans.
 *
 * The honesty rules this page has to keep, because both halves invite
 * overclaiming: the free blank-tag route stays honest next to the paid
 * kit, a tap is not a review, and a
 * listing count going up is a trend the owner can see rather than proof any
 * particular ask caused any particular review. Google doesn't report who
 * reviewed, and nothing here pretends otherwise.
 */
$labels = [];
foreach ($targets as $t) $labels[$t['key']] = $t['label'];
$fetchable = array_values(array_filter($targets, fn($t) => $t['place_id'] !== null));
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">📲</span> NFC tags &amp; listing snapshots</h1>
<p class="text-muted">A tap on the counter opens the same review page as your QR poster — a Google review or
private feedback, the customer's choice, with nothing offered in return for a review.
Below that, snapshots keep the one number Google won't send us: your listing's own public
rating and review count, over time.</p>
<p>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/feedback">⭐ Reviews &amp; feedback</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-materials">🖨️ QR posters &amp; cards</a>
</p>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">The exact address for each tag</h2>
  <p class="small text-muted">Write one address onto one tag, and put that tag in that shop.
  The <code>?src=nfc</code> on the end is how your reports tell a tap from a QR scan, so don't
  trim it off. If you have more than one location, use each location's own address on its own
  counter — the general link may have to ask the customer which shop they visited, and a tag
  that's already standing in the shop shouldn't need to ask.</p>

  <?php foreach ($targets as $t): ?>
  <div class="border rounded p-3 mb-2">
    <div class="d-flex flex-wrap justify-content-between align-items-baseline gap-2">
      <strong><?= e($t['key'] === 0 ? 'General link (no location)' : $t['label']) ?></strong>
      <?php if ($t['has_listing']): ?>
        <span class="badge text-bg-success">Google listing connected</span>
      <?php else: ?>
        <span class="badge text-bg-warning text-dark">No Google listing yet</span>
      <?php endif; ?>
    </div>
    <div class="small text-muted mb-2"><?= e($t['listing_note']) ?>
      <?php if (!$t['has_listing']): ?>
        <a href="/dashboard/feedback">Connect it under Reviews &amp; feedback</a> — until then the page can
        still take private feedback, but it has no Google button to offer.
      <?php endif; ?>
    </div>
    <label class="visually-hidden" for="nfc-url-<?= (int)$t['key'] ?>">NFC address for <?= e($t['label']) ?></label>
    <div class="input-group">
      <input id="nfc-url-<?= (int)$t['key'] ?>" class="form-control font-monospace small" readonly value="<?= e($t['nfc_url']) ?>">
      <button type="button" class="btn btn-outline-primary" data-copy="nfc-url-<?= (int)$t['key'] ?>">Copy</button>
      <a class="btn btn-outline-secondary" href="<?= e($t['nfc_url']) ?>" target="_blank" rel="noopener">Open<span class="visually-hidden"> (opens in new tab)</span></a>
    </div>
  </div>
  <?php endforeach; ?>
</div></div>

<div class="row g-3 mb-3">
<div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
  <h2 class="h5 fw-bold">Which tags to buy — or let us do it</h2>
  <p><strong>You don't need our hardware.</strong> Any generic blank tag that holds a web address will do,
  they're inexpensive in packs from the usual online sellers, and the address isn't locked to anything we
  supplied. If you'd rather skip the small job, <a href="/dashboard/review-kits">review kits</a> — cards,
  stands, stickers and plates programmed to this page — are open as order requests, with the final total
  confirmed before any payment. Doing it yourself? What to look for:</p>
  <ul class="small">
    <li><strong>NTAG215 or NTAG216.</strong> Both hold far more than this address needs, and every modern
      iPhone and Android reads them without an app. A listing that says "NFC 215" or "216 chip" is the right thing.</li>
    <li><strong>Blank and rewritable</strong> ("unlocked", "programmable"). Avoid tags sold pre-programmed
      for someone else's service.</li>
    <li><strong>Cards, stickers or a counter stand</strong> — whatever suits the shop. A credit-card-sized tag
      in a small acrylic holder reads well and doesn't wander off.</li>
    <li><strong>Metal needs special tags.</strong> A plain tag stuck straight onto a metal counter, till or
      fridge door usually won't read at all. Either put it on wood, acrylic or card, or buy tags
      marked "on-metal" / "anti-metal" for that spot.</li>
  </ul>
  <p class="small text-muted mb-0">Keep a QR poster beside the tag. Older phones, NFC switched off,
  a thick case — the QR catches everyone the tap misses, and both land on the same page.</p>
</div></div></div>

<div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
  <h2 class="h5 fw-bold">Writing a tag, step by step</h2>
  <ol class="small">
    <li>Install a free NFC writing app on your own phone — <strong>NFC Tools</strong> is the usual one, on
      both Android and iPhone, and the free version is enough.</li>
    <li>Copy the address for that location from the box above.</li>
    <li>In the app choose <strong>Write</strong>, then <strong>Add a record</strong>, then <strong>URL / URI</strong>,
      and paste the address exactly as copied, <code>?src=nfc</code> and all.</li>
    <li>Tap <strong>Write</strong> and hold the blank tag flat against the back of your phone until the app
      confirms. It takes a second or two; keep other tags and bank cards away while you do it.</li>
    <li><strong>Test it like a customer.</strong> Lock your phone, wake it, and tap the tag. A notification
      should offer to open your review page. Check the page names the right shop before the tag
      goes on the counter — that's the mistake that's hard to spot later.</li>
    <li>Label the back of each tag with the location if you're writing several at once. They all
      look identical afterwards.</li>
  </ol>
  <p class="small text-muted mb-0"><strong>About locking:</strong> the app can lock a tag so nobody can
  rewrite it. That's worth considering for a tag left unsupervised in public, but locking is
  permanent — if you move shop, rename a location or just wrote the wrong address, a locked tag
  is rubbish. Test first, live with it for a week, then decide.</p>
</div></div></div>
</div>

<div class="alert alert-light border small">
  <strong>What a tap tells you, and what it doesn't.</strong> StampGrowth counts the tap, and whether
  someone then opened the Google review page. It can't tell you who wrote a review or what they
  said, because Google doesn't report that to anyone. Anyone who taps gets the same page whatever
  they thought of the visit, and nobody earns a stamp or a discount for reviewing.
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">Google listing snapshots</h2>
  <p class="small text-muted">Your public rating and review count, recorded every so often, so you can see
  whether the listing is actually growing. This is a trend, not attribution: if the count rises in
  a month when you asked a lot of people, you can see both facts side by side, but neither we nor
  Google can say which ask produced which review.</p>

  <?php if (!$placesConfigured): ?>
  <div class="alert alert-info small">Automatic fetching isn't configured on this platform yet, so
  <strong>snapshots are manual only</strong> for now: read the two numbers off your Google listing and
  type them in below. We don't scrape Google to fill the gap.</div>
  <?php else: ?>
  <p class="small text-muted">Listings with a Google Place ID are also fetched automatically from the
  official Google Places API (New), at most once a week each. Manual entry always works as well, and every
  row says which way it arrived.</p>
  <?php endif; ?>

  <?php /* Top-aligned grid (20261227a): labels share one baseline row and every
           input starts at the same height; helper text sits under its own field
           instead of pushing neighbours up (the old bottom-aligned stagger). */ ?>
  <form method="post" action="/dashboard/review-nfc/snapshots" class="row g-3 align-items-start mb-3">
    <?= csrf_field() ?>
    <div class="col-12 col-md-4">
      <label class="form-label small mb-1" for="snap-location">Listing</label>
      <select id="snap-location" name="location_id" class="form-select">
        <?php foreach ($targets as $t): ?>
        <option value="<?= (int)$t['key'] ?>"><?= e($t['key'] === 0 ? 'Main listing (whole business)' : $t['label']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1" for="snap-rating">Rating</label>
      <input id="snap-rating" name="rating" class="form-control" inputmode="decimal" placeholder="4.7" aria-describedby="snap-rating-help">
      <div class="form-text" id="snap-rating-help">Blank if there are no reviews yet.</div>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1" for="snap-count">Reviews</label>
      <input id="snap-count" name="review_count" class="form-control" inputmode="numeric" placeholder="128" required>
    </div>
    <div class="col-6 col-md-2">
      <label class="form-label small mb-1" for="snap-date">As of</label>
      <input id="snap-date" name="captured_on" type="date" class="form-control" value="<?= e($today) ?>" max="<?= e($today) ?>" aria-describedby="snap-date-help">
      <div class="form-text" id="snap-date-help">Backdate it to record a baseline you remember.</div>
    </div>
    <div class="col-6 col-md-2">
      <span class="form-label small mb-1 d-none d-md-block invisible" aria-hidden="true">Save</span>
      <button class="btn btn-primary w-100">Save snapshot</button>
    </div>
  </form>

  <?php if ($placesConfigured): ?>
    <?php if ($fetchable): ?>
    <div class="d-flex flex-wrap gap-2 align-items-center mb-3">
      <span class="small text-muted">Or ask Google now:</span>
      <?php foreach ($fetchable as $t): ?>
      <form method="post" action="/dashboard/review-nfc/snapshots/fetch" class="d-inline">
        <?= csrf_field() ?>
        <input type="hidden" name="location_id" value="<?= (int)$t['key'] ?>">
        <button class="btn btn-sm btn-outline-primary">Fetch now — <?= e($t['label']) ?></button>
      </form>
      <?php endforeach; ?>
      <span class="small text-muted">A listing Google answered for in the last hour won't be fetched again.</span>
    </div>
    <?php else: ?>
    <p class="small text-muted">No listing here has a Google Place ID saved, so there's nothing to fetch
    automatically yet. Add the ChIJ… ID under <a href="/dashboard/feedback">Reviews &amp; feedback</a>
    (and on each location that has its own listing), or just keep entering the numbers by hand.</p>
    <?php endif; ?>
  <?php endif; ?>

  <?php if (!$history): ?>
  <p class="text-muted mb-0">No snapshots yet. Save today's numbers above and the trend starts here —
  the first row is the baseline everything else gets compared with.</p>
  <?php endif; ?>

  <?php foreach ($history as $key => $rows): $latest = $rows[0]; ?>
  <h3 class="h6 fw-bold mt-4"><?= e($labels[$key] ?? ($latest['location_name'] ?? 'Location')) ?>
    <span class="text-muted fw-normal small">— latest:
      <?= $latest['rating'] === null ? 'no rating yet' : e(number_format($latest['rating'], 1)) . ' ★' ?>,
      <?= e(number_format($latest['review_count'])) ?> reviews
      <?php if ($latest['delta_count'] !== null): ?>
        (<?= $latest['delta_count'] > 0 ? '+' . e(number_format($latest['delta_count'])) : e(number_format($latest['delta_count'])) ?>
        since <?= e(date('M j, Y', strtotime($latest['previous_captured_at']))) ?>)
      <?php endif; ?>
    </span>
  </h3>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th>Date</th><th>Rating</th><th>Reviews</th><th>Change</th><th>Source</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $row): ?>
    <tr>
      <td><?= e(date('M j, Y', strtotime($row['captured_at']))) ?></td>
      <td><?= $row['rating'] === null ? '<span class="text-muted">—</span>' : e(number_format($row['rating'], 1)) . ' ★' ?></td>
      <td><?= e(number_format($row['review_count'])) ?></td>
      <td class="small">
        <?php if ($row['delta_count'] === null): ?>
          <span class="text-muted">first snapshot</span>
        <?php elseif ($row['delta_count'] === 0 && ($row['delta_rating'] === null || $row['delta_rating'] == 0.0)): ?>
          <span class="text-muted">no change</span>
        <?php else: ?>
          <span class="<?= $row['delta_count'] > 0 ? 'text-success' : ($row['delta_count'] < 0 ? 'text-danger' : 'text-muted') ?>">
            <?= $row['delta_count'] > 0 ? '+' : '' ?><?= e(number_format($row['delta_count'])) ?> reviews</span>
          <?php if ($row['delta_rating'] !== null && $row['delta_rating'] != 0.0): ?>
            <span class="text-muted">(<?= $row['delta_rating'] > 0 ? '+' : '' ?><?= e(number_format($row['delta_rating'], 1)) ?> ★)</span>
          <?php endif; ?>
        <?php endif; ?>
      </td>
      <td><?= $row['source'] === 'places_api'
            ? '<span class="badge text-bg-light border">Google Places</span>'
            : '<span class="badge text-bg-light border">Entered by you</span>' ?></td>
      <td class="text-end">
        <form method="post" action="/dashboard/review-nfc/snapshots/<?= (int)$row['id'] ?>/delete"
              onsubmit="return confirm('Delete this snapshot? The trend will skip it.')">
          <?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Delete</button>
        </form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endforeach; ?>
  <p class="small text-muted mb-0">A count can go down as well as up — Google removes reviews that break
  its rules, and that isn't something anyone here did wrong.</p>
</div></div>

<script>
document.querySelectorAll('[data-copy]').forEach(function (button) {
  button.addEventListener('click', function () {
    var input = document.getElementById(button.getAttribute('data-copy'));
    if (!input) return;
    input.select();
    var done = function () {
      button.textContent = 'Copied';
      setTimeout(function () { button.textContent = 'Copy'; }, 2000);
    };
    if (navigator.clipboard && navigator.clipboard.writeText) {
      navigator.clipboard.writeText(input.value).then(done, function () { document.execCommand('copy'); done(); });
    } else {
      document.execCommand('copy');
      done();
    }
  });
});
</script>
