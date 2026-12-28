<?php
use App\Services\QrService;

/**
 * The digital starter kit (20261220f). One page, six steps, and the honest
 * version of what each one does.
 *
 * Steps the server can detect say so and don't offer a tick box; steps
 * only the owner can know about get a button. The first click or private
 * note sits underneath as a milestone rather than a seventh step, because
 * setup should be finishable in one sitting.
 */
$steps = [];
foreach ($kit['steps'] as $step) $steps[$step['key']] = $step;
$locQuery = $location ? '?loc=' . (int)$location['id'] : '';
$tick = function (array $step, string $doneLabel) {
    if ($step['done'] && $step['done_via'] === 'manual') {
        return '<form method="post" action="/dashboard/starter-kit/step" class="d-inline">' . csrf_field()
            . '<input type="hidden" name="step" value="' . e($step['key']) . '">'
            . '<input type="hidden" name="done" value="0">'
            . '<button class="btn btn-sm btn-outline-secondary">Not done after all</button></form>';
    }
    if ($step['done']) return '';
    return '<form method="post" action="/dashboard/starter-kit/step" class="d-inline">' . csrf_field()
        . '<input type="hidden" name="step" value="' . e($step['key']) . '">'
        . '<input type="hidden" name="done" value="1">'
        . '<button class="btn btn-sm btn-success">' . e($doneLabel) . '</button></form>';
};
$badge = function (array $step) {
    if (!$step['done']) return '<span class="badge text-bg-light border">' . (int)$step['minutes'] . ' min</span>';
    return '<span class="badge text-bg-success">Done' . ($step['done_via'] === 'auto' ? ' · detected' : '') . '</span>';
};
?>
<div class="d-flex justify-content-between align-items-start flex-wrap gap-2 mb-3">
  <div>
    <h1 class="h3 fw-bold mb-1"><span aria-hidden="true">🧰</span> Your starter kit</h1>
    <p class="text-muted mb-0">This kit is digital, so there's no hardware to buy and nothing to wait for. Six steps, about fifteen minutes,
    and the kit ticks off what it can detect itself — you only confirm the physical bits.</p>
  </div>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary" href="/dashboard/starter-kit.pdf<?= e($locQuery) ?>">⬇️ Download the whole kit (PDF)</a>
    <a class="btn btn-outline-secondary" href="/dashboard?home=1">Dashboard</a>
  </div>
</div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <strong><?= $kit['complete'] ? '✅ Setup is done' : 'Setup progress' ?> — <?= (int)$kit['done'] ?>/<?= (int)$kit['total'] ?> steps</strong>
    <span class="text-muted small"><?= $kit['complete']
        ? 'Your card is up, staff know the line, and the Google button works.'
        : 'About ' . (int)$kit['minutes_left'] . ' minutes left · next: ' . e($kit['next']['label'] ?? '') ?></span>
  </div>
  <div class="progress mt-2" style="height:14px" role="progressbar" aria-label="Starter kit progress"
       aria-valuenow="<?= (int)$kit['percent'] ?>" aria-valuemin="0" aria-valuemax="100">
    <div class="progress-bar bg-success" style="width:<?= (int)$kit['percent'] ?>%"></div>
  </div>
  <div class="d-flex gap-3 flex-wrap mt-2 small">
    <?php foreach ($kit['steps'] as $i => $step): ?>
    <a class="text-decoration-none <?= $step['done'] ? 'text-muted' : '' ?>" href="#step-<?= e($step['key']) ?>">
      <?= $step['done'] ? '✅' : '⬜' ?> <?= $i + 1 ?>. <?= e($step['label']) ?></a>
    <?php endforeach; ?>
  </div>
  <?php if (count($locations) > 1): ?>
  <form method="get" action="/dashboard/starter-kit" class="row g-2 align-items-end mt-3">
    <div class="col-auto"><label class="form-label small fw-bold" for="kit-loc">Printed pieces point at</label>
      <select class="form-select form-select-sm" id="kit-loc" name="loc">
        <option value="">General page (asks which shop they visited)</option>
        <?php foreach ($locations as $l): ?>
        <option value="<?= (int)$l['id'] ?>" <?= $location && (int)$location['id'] === (int)$l['id'] ? 'selected' : '' ?>><?= e($l['name']) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="col-auto"><button class="btn btn-sm btn-outline-primary">Use this location</button></div>
    <div class="col-12 small text-muted">Each shop should print its own card, so a customer never lands on another location's listing.</div>
  </form>
  <?php endif; ?>
</div></div>

<!-- Step 1 -->
<?php $step = $steps['google_link']; ?>
<div class="card border-0 shadow-sm mb-3" id="step-google_link"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 fw-bold mb-0">1. Connect your Google listing</h2><?= $badge($step) ?>
  </div>
  <p class="text-muted small mt-2"><?= e($step['why']) ?></p>
  <?php if ($step['done']): ?>
  <p class="small mb-2"><span class="badge text-bg-success">Google button is live</span>
    Everyone sees the same Google link, whatever rating they leave here.
    <?php if (empty($business['google_place_id']) && empty($location['google_place_id'] ?? null)): ?>
    You saved a link rather than a Place ID, which is enough for collecting reviews today. Add the Place ID
    when you have a minute — monitoring will need it, and the instructions below still work.
    <?php endif; ?></p>
  <?php endif; ?>
  <div class="row g-3">
    <div class="col-lg-6">
      <h3 class="h6 fw-bold">The easy one: your review link</h3>
      <ol class="small">
        <li>Search your shop's name on Google while signed in to the account that manages it.</li>
        <li>In the profile panel, choose <strong>Ask for reviews</strong> (Google sometimes calls it <strong>Get more reviews</strong>).</li>
        <li>Copy the short link it gives you. It usually starts with <code>g.page/r/</code>.</li>
        <li>Paste it here. That's enough for the Google button to work.</li>
      </ol>
      <h3 class="h6 fw-bold">The better one: your Place ID</h3>
      <ol class="small mb-0">
        <li>Open Google's own <a href="https://developers.google.com/maps/documentation/places/web-service/place-id" target="_blank" rel="noopener">Place ID finder</a> and search your shop's name and town.</li>
        <li>Pick your exact listing — check the address, because chains and neighbours look alike in a list.</li>
        <li>Copy the code it shows. It starts with <code>ChIJ</code> and has no spaces in it.</li>
      </ol>
      <p class="small text-muted mt-2 mb-0">No listing at all yet? Create one free at
      <a href="https://business.google.com/" target="_blank" rel="noopener">Google Business Profile</a> first.
      Verification can take a few days, and your private feedback page works in the meantime — just don't print
      the card as a Google card until the listing exists.</p>
    </div>
    <div class="col-lg-6">
      <?php if (count($locations) > 1): ?>
      <div class="alert alert-light border small">You have several locations, so each one keeps its own listing in
      <a href="/dashboard/locations">Locations</a>. The form here saves your main listing, which the general page
      uses. A location without its own listing says so rather than borrowing another shop's.</div>
      <?php endif; ?>
      <form method="post" action="/dashboard/starter-kit/google-link"><?= csrf_field() ?>
        <label class="form-label small fw-bold" for="kit-place-id">Google Place ID <span class="text-muted fw-normal">(preferred)</span></label>
        <input class="form-control mb-2" id="kit-place-id" name="google_place_id"
               value="<?= e($business['google_place_id'] ?? '') ?>" placeholder="ChIJ…" autocomplete="off">
        <label class="form-label small fw-bold" for="kit-review-url">…or your Google review link</label>
        <input class="form-control mb-3" id="kit-review-url" name="google_review_url"
               value="<?= e($business['google_review_url'] ?? '') ?>" placeholder="https://g.page/r/…/review" autocomplete="off">
        <button class="btn btn-primary btn-sm"><?= $step['done'] ? 'Update my listing' : 'Connect my listing' ?></button>
        <span class="small text-muted ms-2">We check the shape of what you paste, not whether it's really your shop — step 6 is where you confirm that.</span>
      </form>
    </div>
  </div>
</div></div>

<!-- Step 2 -->
<?php $step = $steps['alert_preferences']; ?>
<div class="card border-0 shadow-sm mb-3" id="step-alert_preferences"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 fw-bold mb-0">2. Choose how we alert you</h2><?= $badge($step) ?>
  </div>
  <p class="text-muted small mt-2"><?= e($step['why']) ?>
  Private-note alerts work today. Automatic checks of your Google rating and review count are still waiting on
  Google's approval and our keys, and text-message alerts to owners aren't live, so this choice is about email
  and your dashboard inbox for now.</p>
  <?php if ($step['done']): ?>
  <p class="small mb-2">Saved: <strong><?= e(($prefs['delivery'] ?? 'instant') === 'instant' ? 'straight away' : 'daily digest') ?></strong>,
    email <?= !empty($prefs['email_enabled']) ? 'on' : 'off' ?>,
    weekly summary <?= !empty($prefs['weekly_report_enabled']) ? 'on' : 'off' ?>,
    quiet hours <?= !empty($prefs['quiet_hours_enabled']) ? 'on' : 'off' ?>.</p>
  <a class="btn btn-sm btn-outline-primary" href="/dashboard/review-alerts">Change my alert choices</a>
  <?php else: ?>
  <div class="d-flex gap-2 flex-wrap">
    <form method="post" action="/dashboard/starter-kit/alerts"><?= csrf_field() ?>
      <button class="btn btn-sm btn-primary">Use the recommended alerts</button></form>
    <a class="btn btn-sm btn-outline-primary" href="/dashboard/review-alerts">Choose quiet hours and digests myself</a>
  </div>
  <p class="small text-muted mt-2 mb-0">Recommended means private notes reach you straight away, plus one weekly summary. You can change it whenever you like.</p>
  <?php endif; ?>
</div></div>

<!-- Step 3 -->
<?php $step = $steps['materials_downloaded']; ?>
<div class="card border-0 shadow-sm mb-3" id="step-materials_downloaded"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 fw-bold mb-0">3. Download your starter kit</h2><?= $badge($step) ?>
  </div>
  <p class="text-muted small mt-2"><?= e($step['why']) ?></p>
  <?php if (empty($business['logo_path'])): ?>
  <div class="alert alert-light border small">You haven't uploaded a logo yet, so the card carries your shop's name
  in larger type instead of an empty box. <a href="/dashboard/branding">Add a logo in Branding</a> first if you'd
  rather it was on there — the download picks it up straight away.</div>
  <?php endif; ?>
  <div class="row g-3">
    <div class="col-md-3 text-center">
      <?= QrService::imgStyled($urls['qr'], 170, $qr['color'], $qr['bg'],
            $qr['center_logo'] ? ($logoFile ?? null) : null,
            'Review QR for ' . ($location['name'] ?? $business['name']), $qr['module_style'] ?? 'classic') ?>
      <div class="small text-muted mt-1"><?= e($location['name'] ?? 'General page') ?></div>
    </div>
    <div class="col-md-9">
      <div class="d-flex gap-2 flex-wrap mb-3">
        <a class="btn btn-primary btn-sm" href="/dashboard/starter-kit.pdf<?= e($locQuery) ?>">⬇️ Whole kit, 5 pages (PDF)</a>
        <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-counter-card.pdf<?= e($locQuery) ?>">Counter card only</a>
        <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-poster.pdf<?= e($locQuery) ?>">Poster only</a>
        <a class="btn btn-outline-secondary btn-sm" href="/dashboard/review-materials">All materials &amp; links</a>
        <a class="btn btn-outline-secondary btn-sm" href="/dashboard/review-nfc">NFC tag instructions</a>
        <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-kits">📲 Order a programmed kit</a>
      </div>
      <p class="small mb-2">The kit PDF holds the checklist, a counter card sized for a 5×7 holder, the full-page
      poster, what staff can say, and the rules with receipt copy. Print at 100% rather than "fit to page", or the
      card won't fit the holder.</p>
      <label class="form-label small fw-bold mb-1" for="kit-receipt">Receipt text, ready to paste into your POS</label>
      <div class="input-group">
        <textarea class="form-control small" readonly rows="3" id="kit-receipt"><?= e($urls['receipt_text']) ?></textarea>
        <button class="btn btn-outline-secondary" type="button" data-copy="kit-receipt">Copy</button>
      </div>
      <p class="small text-muted mt-2 mb-0">Your review page: <a href="<?= e($urls['link']) ?>" target="_blank" rel="noopener"><?= e($urls['link']) ?></a>.
      The address never changes, so a card you print today keeps working after any plan change.
      Rather not print and programme things yourself? <a href="/dashboard/review-kits">Request a review kit</a>
      — cards, stands, stickers and plates programmed to this same page, with the final total confirmed
      before any payment. Print first if you're not sure; the numbers will tell you.</p>
    </div>
  </div>
</div></div>

<!-- Step 4 -->
<?php $step = $steps['counter_placed']; ?>
<div class="card border-0 shadow-sm mb-3" id="step-counter_placed"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 fw-bold mb-0">4. Print the counter card and put it where people wait</h2><?= $badge($step) ?>
  </div>
  <p class="text-muted small mt-2"><?= e($step['why']) ?>
  Beside the till beats the door, because people at the door have already decided to leave. Keep it upright,
  uncluttered, and close enough that a phone camera doesn't have to hunt for it. If you print the poster too,
  put that where a queue forms.</p>
  <?= $tick($step, 'The card is on the counter') ?>
  <?php if ($step['done'] && $step['completed_at']): ?><span class="small text-muted ms-2">You ticked this <?= e(date('M j, Y', strtotime($step['completed_at']))) ?>.</span><?php endif; ?>
</div></div>

<!-- Step 5 -->
<?php $step = $steps['staff_briefed']; ?>
<div class="card border-0 shadow-sm mb-3" id="step-staff_briefed"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 fw-bold mb-0">5. Brief your staff with the one-line ask</h2><?= $badge($step) ?>
  </div>
  <p class="text-muted small mt-2"><?= e($step['why']) ?>
  Two minutes is plenty: the first line, the unhappy-customer line, and the rules. Print page 4 of the kit and
  keep it by the till.</p>
  <div class="row g-3">
    <div class="col-lg-7">
      <?php foreach ($script['say'] as [$label, $line]): ?>
      <p class="small mb-2"><strong><?= e($label) ?></strong><br><?= e($line) ?></p>
      <?php endforeach; ?>
    </div>
    <div class="col-lg-5">
      <h3 class="h6 fw-bold">The rules behind it</h3>
      <ul class="small">
        <?php foreach ($script['rules'] as $rule): ?><li><?= e($rule) ?></li><?php endforeach; ?>
      </ul>
      <h3 class="h6 fw-bold">Lines to never use</h3>
      <ul class="small text-muted">
        <?php foreach ($script['never'] as $line): ?><li><?= e($line) ?></li><?php endforeach; ?>
      </ul>
      <p class="small text-muted">Google can remove reviews and penalise a listing for screening or incentives, so
      this protects the shop as much as the customer.</p>
    </div>
  </div>
  <?= $tick($step, 'Staff know the line') ?>
  <?php if ($step['done'] && $step['completed_at']): ?><span class="small text-muted ms-2">You ticked this <?= e(date('M j, Y', strtotime($step['completed_at']))) ?>.</span><?php endif; ?>
</div></div>

<!-- Step 6 -->
<?php $step = $steps['test_scan']; ?>
<div class="card border-0 shadow-sm mb-3" id="step-test_scan"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 fw-bold mb-0">6. Scan it yourself and check the Google button</h2><?= $badge($step) ?>
  </div>
  <p class="text-muted small mt-2"><?= e($step['why']) ?>
  Use the printed card rather than this screen, and check the listing that opens is really yours — right name,
  right address. Don't leave yourself a review while you're there.</p>
  <?php if ($step['done'] && $step['done_via'] === 'auto'): ?>
  <p class="small mb-2"><span class="badge text-bg-success">Someone's reached your page</span>
    We've recorded <?= (int)$kit['milestone']['asks'] ?> ask<?= $kit['milestone']['asks'] === 1 ? '' : 's' ?> with a
    Google button on the page. That might have been you, or a customer who found the card first. Either way the
    card works, though it's still worth checking the listing is yours.</p>
  <?php endif; ?>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <a class="btn btn-sm btn-outline-primary" href="<?= e($urls['qr']) ?>" target="_blank" rel="noopener">Open my review page</a>
    <?= $tick($step, 'I scanned it and the listing is mine') ?>
  </div>
</div></div>

<div class="row g-3">
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold"><?= $kit['milestone']['done'] ? '🎉' : '⏳' ?> First click or private note</h2>
    <p class="small text-muted">This one's a milestone rather than a setup step, because nobody can schedule a
    customer inside fifteen minutes.</p>
    <p class="small mb-0">
      <strong><?= (int)$kit['milestone']['asks'] ?></strong> asks ·
      <strong><?= (int)$kit['milestone']['clicks'] ?></strong> Google-link clicks ·
      <strong><?= (int)$kit['milestone']['feedback'] ?></strong> private notes<br>
      <span class="text-muted"><?= e($honesty['clicks']) ?></span></p>
  </div></div></div>
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold">What this does and doesn't do</h2>
    <p class="small"><?= e($honesty['today']) ?></p>
    <p class="small"><?= e($honesty['waiting']) ?></p>
    <p class="small mb-0"><?= e($honesty['promise']) ?></p>
  </div></div></div>
</div>

<?php if (!$hasLoyalty && !$kit['complete'] && !$dismissed): ?>
<form method="post" action="/dashboard/checklist/dismiss" class="mt-3"><?= csrf_field() ?>
  <button class="btn btn-sm btn-outline-secondary">Show my dashboard first instead</button>
  <span class="small text-muted ms-2">The kit stays in the menu, and your progress keeps saving.</span>
</form>
<?php endif; ?>

<script>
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
