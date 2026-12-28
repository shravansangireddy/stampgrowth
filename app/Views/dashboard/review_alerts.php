<?php
/**
 * Review alerts (20261220c, GROWTH+), plus the in-place upsell for LITE.
 *
 * The limits are the product description here, not fine print: Google's
 * Places API gives us a listing's public review count and average rating,
 * checked every few hours. It doesn't give us review text, the stars on any
 * individual review, or who wrote one, and the real review feed is still
 * waiting on Google's approval — with no date promised, because Google
 * hasn't promised us one. A count going up by three is "three more reviews
 * than last check", never "three new 5-star reviews".
 */
$pollHours = (int)($pollHours ?? 6);
$placesConfigured = !empty($placesConfigured);

/** First non-empty value among several plausible keys. */
$pick = function (array $row, array $keys) {
    foreach ($keys as $key) {
        if (isset($row[$key]) && $row[$key] !== '' && $row[$key] !== null) return $row[$key];
    }
    return null;
};
/** A stored quiet-hours time ("21:00:00", "21:00", or a bare hour) for <input type="time">. */
$clock = function ($value, string $fallback): string {
    if ($value === null || $value === '') return $fallback;
    if (is_numeric($value) && !str_contains((string)$value, ':')) {
        $hour = (int)$value;
        return $hour >= 0 && $hour <= 23 ? sprintf('%02d:00', $hour) : $fallback;
    }
    return preg_match('/^(\d{1,2}):(\d{2})/', trim((string)$value), $m)
        ? sprintf('%02d:%02d', (int)$m[1], (int)$m[2]) : $fallback;
};
$human = fn($slug) => ucfirst(str_replace('_', ' ', (string)$slug));
$when = fn($dt) => $dt ? date('M j, Y g:ia', strtotime((string)$dt)) : null;
$typeLabels = [
    'count_increase' => 'More Google reviews', 'new_reviews' => 'More Google reviews',
    'count_decrease' => 'Fewer Google reviews', 'count_drop' => 'Fewer Google reviews',
    'rating_change' => 'Average rating moved', 'rating_drop' => 'Average rating fell',
    'rating_increase' => 'Average rating rose',
    'private_feedback' => 'Private feedback', 'low_feedback' => 'Low private feedback',
    'feedback' => 'Private feedback',
];
$typeLabel = fn($type) => $typeLabels[(string)$type] ?? $human($type ?: 'alert');
$sourceLabels = [
    'google_places' => 'Google listing check', 'places' => 'Google listing check',
    'places_api' => 'Google listing check', 'manual' => 'Manual snapshot',
    'feedback' => 'Private feedback here', 'private_feedback' => 'Private feedback here',
    'snapshot' => 'Listing snapshot',
];
$sourceLabel = fn($source) => $sourceLabels[(string)$source] ?? $human($source ?: 'listing check');
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">🔔</span> Review alerts</h1>
<p class="text-muted">StampGrowth checks your connected Google listings' public totals about every
<?= $pollHours ?> hours and tells you when the review count or the average rating moves, so a bad week
doesn't sit unnoticed until you happen to open Google. Be clear on what that is, though:
<strong>counts and the average rating only</strong>. Google doesn't send us the text of a review, the stars
on any individual review, or who wrote one, so no alert here can honestly say "new 5-star review" — it says
"three more reviews than last check" and links you to the listing to read them. The real review feed, with
the actual reviews in it, is pending Google's approval for Business Profile access, and we won't promise a
date Google hasn't promised us. Low private feedback (1–3★) is different: that part is ours, so it arrives
in the same inbox with its stars.</p>

<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/feedback">⭐ Reviews &amp; feedback</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-nfc">📲 NFC cards &amp; listing snapshots</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-materials">🖨️ Review materials</a>
</div>

<?php if (!empty($locked)): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">Automatic listing checks are on GROWTH and PREMIUM</h2>
  <p class="text-muted small">They're also on REVIEWS, our reviews-only plan — but that plan has no stamp card, so it isn't an upgrade for a shop that runs one. GROWTH keeps your card and adds the watching.</p>
  <p class="text-muted">Your plan already includes the asking itself — review asks to every customer the same
  way, the public review page and counter QR, private feedback with an email alert when someone leaves
  1–3★, and listing snapshots you type in yourself. We won't charge you for the parts that cost us nothing.</p>
  <p class="text-muted">What GROWTH adds here is the watching: we check each connected listing's public review
  count and average rating about every <?= $pollHours ?> hours, put every change worth your attention in one
  inbox alongside your private feedback, and reach you the way you pick — right away or in a daily digest,
  with quiet hours, a minimum change worth bothering you about, snoozes, and an optional weekly report.</p>
  <div class="row g-3">
    <div class="col-md-6">
      <h3 class="h6 fw-bold">It will tell you</h3>
      <ul class="small text-muted mb-0">
        <li>Your count went from 128 to 131, or dropped — reviews do get removed, and that's worth knowing too.</li>
        <li>Your average rating moved, and in which direction.</li>
        <li>Which location's listing changed, with a link straight to it.</li>
        <li>Low private feedback (1–3★) as it arrives, stars included.</li>
      </ul>
    </div>
    <div class="col-md-6">
      <h3 class="h6 fw-bold">It can't tell you</h3>
      <ul class="small text-muted mb-0">
        <li>What any Google review says, or the stars on an individual review.</li>
        <li>Who reviewed you — Google doesn't tell anyone that through this API.</li>
        <li>Anything in real time. Checks run every few hours, so "new" means "since the last check".</li>
        <li>Anything by text message yet. SMS alerts arrive when SMS sending is live for everyone.</li>
      </ul>
    </div>
  </div>
  <?php if (!$placesConfigured): ?>
  <div class="alert alert-light border small mt-3 mb-0"><strong>One more thing before you pay for this:</strong>
  automatic Google checking isn't switched on for the platform yet, so today this inbox would fill with your
  private feedback while listing totals still come from snapshots you enter. We'd rather you knew that here
  than found it out after upgrading.</div>
  <?php endif; ?>
  <p class="text-muted small mt-3">If you check Google every morning anyway, manual snapshots may honestly be
  all you need. This earns its keep when you have more than one listing, or when weeks go by between looks.
  There's no rush either way: low private feedback alerts are being recorded for your shop already, so if you
  upgrade later your history is waiting rather than starting from an empty inbox.</p>
  <a class="btn btn-primary btn-sm" href="/dashboard/upgrade?feature=review_alerts">See what GROWTH includes</a>
  <a class="btn btn-outline-secondary btn-sm" href="/dashboard/review-nfc">Enter a snapshot by hand instead</a>
</div></div>
<?php else: ?>

<?php
$status = $status ?? 'new';
$alerts = $alerts ?? [];
$summary = $summary ?? [];
$monitoring = $monitoring ?? [];
$prefs = $prefs ?? [];
$tabs = ['new' => 'New', 'snoozed' => 'Snoozed', 'handled' => 'Handled', 'all' => 'All'];
$net = (int)($summary['net_count_change'] ?? 0);
// by_type may be a type => count map or a list of rows; read either.
$byType = [];
foreach ((array)($summary['by_type'] ?? []) as $key => $value) {
    if (is_array($value)) {
        $type = $value['alert_type'] ?? $value['type'] ?? null;
        if ($type !== null) $byType[(string)$type] = (int)($value['count'] ?? $value['total'] ?? 0);
    } else {
        $byType[(string)$key] = (int)$value;
    }
}
$byType = array_filter($byType);
?>

<?php if (!empty($unavailable)): ?>
<div class="alert alert-warning"><strong>Review alerts need a database update that hasn't run yet.</strong>
Nothing is being checked or stored until it does, so the inbox below is empty rather than reassuring. Your
review asks, private feedback and manual snapshots aren't affected.</div>
<?php endif; ?>

<?php if (!$placesConfigured): ?>
<div class="alert alert-warning"><strong>Automatic Google checking isn't switched on for the platform yet</strong>
— there's no Google Places key configured, so nobody is polling your listings and no count alert can arrive
until that changes. We're not going to pretend otherwise behind a green tick. What still works today:
low private feedback (1–3★) still lands in this inbox as customers leave it, and
<a href="/dashboard/review-nfc">manual snapshots</a> keep your rating and count trend honest in the meantime.
Your settings below save now and apply the moment checking turns on.</div>
<?php endif; ?>

<h2 class="h5 fw-bold">The last 30 days</h2>
<div class="row g-3 mb-2">
  <?php foreach ([
      ['Alerts', (int)($summary['total'] ?? 0), 'everything that landed here'],
      ['Still new', (int)($summary['new'] ?? 0), 'waiting on you'],
      ['Handled', (int)($summary['handled'] ?? 0), (int)($summary['snoozed'] ?? 0) . ' snoozed'],
      ['Net review-count change', ($net > 0 ? '+' : '') . $net, 'the change our checks detected'],
  ] as [$label, $value, $note]): ?>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= e($label) ?></div>
    <div class="fs-3 fw-bold"><?= e($value) ?></div>
    <div class="text-muted small"><?= e($note) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>
<?php if ($byType): ?>
<p class="text-muted small">By kind: <?php
  $parts = [];
  foreach ($byType as $type => $count) $parts[] = e($typeLabel($type)) . ' <strong>' . (int)$count . '</strong>';
  echo implode(' · ', $parts); ?>.
A net count change is arithmetic on public totals, not a count of happy customers — a week with five new
reviews and two removed ones nets three, and Google won't tell us which were which.</p>
<?php endif; ?>

<div class="row g-3">
<div class="col-lg-7">
  <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
    <h2 class="h5 fw-bold mb-0">Inbox</h2>
    <div class="btn-group btn-group-sm" role="group" aria-label="Alert status">
      <?php foreach ($tabs as $key => $label): ?>
      <a class="btn btn-outline-secondary<?= $status === $key ? ' active' : '' ?>"
         href="/dashboard/review-alerts?status=<?= e($key) ?>"
         <?= $status === $key ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
  </div>

  <?php if (!$alerts): ?>
  <div class="card border-0 shadow-sm"><div class="card-body">
    <?php if ($status === 'new'): ?>
      <p class="mb-1"><strong>Nothing new.</strong></p>
      <p class="text-muted small mb-0"><?php if (!$placesConfigured): ?>
        Automatic checking isn't on yet, so the first things to appear here will be low private feedback alerts.
        <?php else: ?>
        Either your listings haven't moved since the last check, or the first check hasn't run yet — the first
        one only records a starting point, because a change needs something to change <em>from</em>. If a
        listing below has no Place ID, that one isn't being watched at all.
        <?php endif; ?></p>
    <?php elseif ($status === 'snoozed'): ?>
      <p class="text-muted small mb-0">Nothing snoozed. Snoozing hides an alert for a day, three days or a
      week; it doesn't touch anything on Google.</p>
    <?php elseif ($status === 'handled'): ?>
      <p class="text-muted small mb-0">Nothing marked handled yet. Handled alerts stay in your history
      here, so you can always look back at when a count moved.</p>
    <?php else: ?>
      <p class="text-muted small mb-0">No alerts at all yet. They start with the first change a check spots,
      or the first low private rating — whichever comes first.</p>
    <?php endif; ?>
  </div></div>
  <?php endif; ?>

  <?php foreach ($alerts as $alert): ?>
  <?php
    $alertStatus = (string)($alert['status'] ?? 'new');
    $delta = isset($alert['count_delta']) && $alert['count_delta'] !== null ? (int)$alert['count_delta'] : null;
    $stars = isset($alert['stars']) && $alert['stars'] !== null ? (int)$alert['stars'] : null;
    $type = (string)($alert['alert_type'] ?? '');
    $badge = 'text-bg-light';
    if ($stars !== null && $stars <= 3) $badge = 'text-bg-danger';
    elseif ($delta !== null && $delta < 0) $badge = 'text-bg-warning';
    elseif ($delta !== null && $delta > 0) $badge = 'text-bg-success';
    elseif (preg_match('/drop|decrease|low|removed/', $type)) $badge = 'text-bg-warning';
    elseif (preg_match('/increase|new|rose/', $type)) $badge = 'text-bg-success';
    $listingUrl = (string)($alert['listing_url'] ?? '');
    if (!preg_match('#^https?://#', $listingUrl)) $listingUrl = '';
  ?>
  <div class="card border-0 shadow-sm mb-2"><div class="card-body">
    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
      <strong><?= e($alert['_title'] ?? 'Review alert') ?></strong>
      <span class="text-nowrap">
        <span class="badge <?= $badge ?>"><?= e($typeLabel($type)) ?></span>
        <?php if ($alertStatus === 'handled'): ?>
          <span class="badge text-bg-light">handled<?= !empty($alert['handled_at']) ? ' ' . e(date('M j', strtotime((string)$alert['handled_at']))) : '' ?></span>
        <?php elseif ($alertStatus === 'snoozed'): ?>
          <span class="badge text-bg-secondary">snoozed<?= !empty($alert['snooze_until']) ? ' until ' . e(date('M j', strtotime((string)$alert['snooze_until']))) : '' ?></span>
        <?php endif; ?>
      </span>
    </div>
    <?php if (!empty($alert['_body'])): ?>
    <p class="small mb-2 mt-1"><?= e($alert['_body']) ?></p>
    <?php endif; ?>

    <div class="d-flex flex-wrap gap-3 small mb-2">
      <?php if ($delta !== null || isset($alert['current_count'])): ?>
      <span><span class="text-muted">Reviews</span>
        <strong><?php if (isset($alert['previous_count']) && $alert['previous_count'] !== null): ?><?= (int)$alert['previous_count'] ?> → <?php endif; ?><?= isset($alert['current_count']) && $alert['current_count'] !== null ? (int)$alert['current_count'] : '—' ?></strong>
        <?php if ($delta !== null && $delta !== 0): ?><span class="<?= $delta > 0 ? 'text-success' : 'text-danger' ?>">(<?= $delta > 0 ? '+' : '' ?><?= $delta ?>)</span><?php endif; ?></span>
      <?php endif; ?>
      <?php if (isset($alert['current_rating']) && $alert['current_rating'] !== null): ?>
      <span><span class="text-muted">Average rating</span>
        <strong><?php if (isset($alert['previous_rating']) && $alert['previous_rating'] !== null): ?><?= e(number_format((float)$alert['previous_rating'], 1)) ?> → <?php endif; ?><?= e(number_format((float)$alert['current_rating'], 1)) ?> ★</strong></span>
      <?php endif; ?>
      <?php if ($stars !== null): ?>
      <span><span class="text-muted">Private rating</span>
        <strong><?= str_repeat('★', max(0, min(5, $stars))) ?><?= str_repeat('☆', 5 - max(0, min(5, $stars))) ?></strong></span>
      <?php endif; ?>
    </div>

    <p class="text-muted small mb-2">
      <?= e($alert['location_name'] ?? 'Main listing') ?> ·
      <?= e($sourceLabel($alert['source'] ?? '')) ?><?php if (!empty($alert['created_at'])): ?> ·
      <span title="<?= e($when($alert['created_at'])) ?>"><?= e(time_ago($alert['created_at'])) ?></span><?php endif; ?>
    </p>

    <div class="d-flex flex-wrap gap-2 align-items-center">
      <?php if ($listingUrl): ?>
      <a class="btn btn-sm btn-outline-primary" href="<?= e($listingUrl) ?>" target="_blank" rel="noopener">Open the Google listing<span class="visually-hidden"> (opens in new tab)</span></a>
      <?php endif; ?>
      <?php if (!empty($alert['feedback_id'])): ?>
      <a class="btn btn-sm btn-outline-primary" href="/dashboard/feedback">Read it in private feedback</a>
      <?php endif; ?>
      <?php if ($alertStatus !== 'handled' && !empty($alert['id'])): ?>
        <form method="post" action="/dashboard/review-alerts/<?= (int)$alert['id'] ?>/handled" class="d-inline">
          <?= csrf_field() ?><input type="hidden" name="status" value="<?= e($status) ?>">
          <button class="btn btn-sm btn-outline-secondary">Mark handled</button>
        </form>
        <span class="text-muted small">Snooze</span>
        <?php foreach ([24 => '1 day', 72 => '3 days', 168 => '1 week'] as $hours => $label): ?>
        <form method="post" action="/dashboard/review-alerts/<?= (int)$alert['id'] ?>/snooze" class="d-inline">
          <?= csrf_field() ?><input type="hidden" name="status" value="<?= e($status) ?>">
          <input type="hidden" name="hours" value="<?= (int)$hours ?>">
          <button class="btn btn-sm btn-outline-secondary"><?= e($label) ?></button>
        </form>
        <?php endforeach; ?>
      <?php endif; ?>
    </div>
  </div></div>
  <?php endforeach; ?>
</div>

<div class="col-lg-5">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h5 fw-bold">Listings being watched</h2>
    <p class="text-muted small">A listing needs its own Google Place ID before a check can read its totals.
    We never borrow the main listing's numbers for a branch — that would invent a trend the branch never had.</p>
    <?php if (!$monitoring): ?>
      <p class="text-muted small mb-0">No listings on record yet. Add your Google Place ID under
      <a href="/dashboard/feedback">Reviews &amp; feedback</a> (and each location's own under
      <a href="/dashboard/locations">Locations</a>) and they'll appear here.</p>
    <?php else: ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($monitoring as $listing): ?>
      <?php
        $label = $pick($listing, ['label', 'location_name', 'name']) ?? 'Main listing';
        $locationId = (int)($listing['location_id'] ?? 0);
        $placeId = $pick($listing, ['place_id', 'google_place_id']);
        $monitored = $pick($listing, ['monitored', 'is_monitored', 'monitoring']);
        $invalidPlace = $placeId !== null && isset($listing['place_id_valid'])
            && !$listing['place_id_valid'];
        $hasPlace = !$invalidPlace && ($placeId !== null || !empty($listing['has_place_id'])
            || ($monitored !== null && (bool)$monitored));
        $lastChecked = $pick($listing, ['last_polled_at', 'last_checked_at', 'last_check_at', 'checked_at',
            'last_snapshot_at', 'last_fetched_at', 'captured_at', 'last_seen_at']);
        $nextCheck = $pick($listing, ['next_poll_at', 'next_check_at', 'next_check']);
        // Observed totals before the alert baseline: the baseline holds
        // still until a threshold is crossed, so it isn't "current".
        $count = $pick($listing, ['observed_count', 'review_count', 'current_count', 'count', 'last_count']);
        $rating = $pick($listing, ['observed_rating', 'rating', 'current_rating', 'last_rating']);
        $url = (string)($pick($listing, ['listing_url', 'google_review_url', 'url']) ?? '');
        if (!preg_match('#^https?://#', $url)) $url = '';
        $error = $pick($listing, ['last_error', 'error']);
      ?>
      <li class="list-group-item px-0">
        <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
          <strong><?= e($label) ?></strong>
          <?php if ($invalidPlace): ?>
            <span class="badge text-bg-warning text-dark">Place ID doesn't look right — not watched</span>
          <?php elseif (!$hasPlace): ?>
            <span class="badge text-bg-warning text-dark">No Place ID — not watched</span>
          <?php elseif (!$placesConfigured): ?>
            <span class="badge text-bg-light">Ready, checking not on yet</span>
          <?php elseif ($error): ?>
            <span class="badge text-bg-warning text-dark">Last check failed</span>
          <?php else: ?>
            <span class="badge text-bg-success">Being watched</span>
          <?php endif; ?>
        </div>
        <div class="text-muted small">
          <?php if ($count !== null): ?>
            Last known: <strong><?= (int)$count ?> reviews</strong><?php if ($rating !== null): ?>,
            <strong><?= e(number_format((float)$rating, 1)) ?> ★</strong> average<?php endif; ?>.
          <?php endif; ?>
          <?php if ($lastChecked): ?>Checked <?= e(time_ago((string)$lastChecked)) ?>
            (<?= e($when($lastChecked)) ?>).<?php elseif ($hasPlace && $placesConfigured): ?>
            Not checked yet — the first check only records a starting point.<?php endif; ?>
          <?php if ($nextCheck && $placesConfigured): ?> Next check around <?= e($when($nextCheck)) ?>.<?php endif; ?>
          <?php if (isset($listing['baseline_count']) && $listing['baseline_count'] !== null
              && $count !== null && (int)$listing['baseline_count'] !== (int)$count): ?>
            Alerts compare against <?= (int)$listing['baseline_count'] ?>, the last total you were alerted
            about, so moves below your threshold add up instead of vanishing.<?php endif; ?>
          <?php if ($error): ?><br>The last check didn't get an answer from Google, so the totals above are
            the previous ones. We'll try again on the normal schedule rather than hammering Google.<?php endif; ?>
          <?php if (!$hasPlace): ?><br>
            <?php if ($invalidPlace): ?>The saved ID isn't shaped like a Google Place ID, so checks won't
              send it to Google. Re-copy the <code>ChIJ…</code> ID from the listing. <?php endif; ?>
            <?php if ($locationId): ?>
              <a href="/dashboard/locations">Add this location's Place ID</a> and checks start on their own.
              Its review page still works without one — this is only about watching the totals.
            <?php else: ?>
              <a href="/dashboard/feedback">Add your Place ID under Reviews &amp; feedback</a> and checks start
              on their own. A review link alone isn't enough here, because the totals come from the Place ID.
            <?php endif; ?>
          <?php endif; ?>
          <?php if ($url): ?><br><a href="<?= e($url) ?>" target="_blank" rel="noopener">Open the Google listing<span class="visually-hidden"> (opens in new tab)</span></a><?php endif; ?>
        </div>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div></div>

  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5 fw-bold">How alerts reach you</h2>
    <p class="text-muted small">The inbox fills in either way. These settings only decide what leaves
    StampGrowth to find you.</p>
    <form method="post" action="/dashboard/review-alerts/preferences">
      <?= csrf_field() ?>
      <input type="hidden" name="status" value="<?= e($status) ?>">

      <div class="form-check form-switch mb-2">
        <input class="form-check-input" type="checkbox" name="email_enabled" value="1" id="ra-email"
               <?= !empty($prefs['email_enabled']) ? 'checked' : '' ?>>
        <label class="form-check-label" for="ra-email">Email me</label>
        <div class="form-text">To your owner address. The reliable channel today.</div>
      </div>
      <div class="form-check form-switch mb-2">
        <input class="form-check-input" type="checkbox" name="push_enabled" value="1" id="ra-push"
               <?= !empty($prefs['push_enabled']) ? 'checked' : '' ?>>
        <label class="form-check-label" for="ra-push">Browser push</label>
        <div class="form-text">Only reaches a device where this account has StampGrowth notifications turned
        on, and the dashboard doesn't offer owners that opt-in yet — so for most owners this won't reach a
        phone today. The setting saves, and email plus this inbox carry the load until it can.</div>
      </div>
      <div class="form-check form-switch mb-3">
        <input class="form-check-input" type="checkbox" id="ra-sms" disabled>
        <label class="form-check-label text-muted" for="ra-sms">Text messages — not available yet</label>
        <div class="form-text">SMS sending isn't live for everyone yet, so we won't show you a toggle that
        quietly does nothing. Text alerts will appear here when SMS is properly live.</div>
      </div>

      <div class="mb-3">
        <label class="form-label small" for="ra-delivery">When to send</label>
        <select name="delivery" id="ra-delivery" class="form-select">
          <option value="instant" <?= ($prefs['delivery'] ?? 'instant') !== 'daily_digest' ? 'selected' : '' ?>>As we spot each change</option>
          <option value="daily_digest" <?= ($prefs['delivery'] ?? '') === 'daily_digest' ? 'selected' : '' ?>>One daily digest</option>
        </select>
        <div class="form-text">"As we spot it" still means every few hours, because that's how often checks
        run. The digest gathers a day's changes into one message from 8am your time, which suits a busy
        listing better.</div>
      </div>

      <div class="mb-3">
        <label class="form-label small" for="ra-min">Only bother me when the count moves by at least</label>
        <div class="input-group">
          <input id="ra-min" name="min_count_change" type="number" min="1" max="100" class="form-control"
                 value="<?= max(1, (int)($prefs['min_count_change'] ?? 1)) ?>">
          <span class="input-group-text">reviews</span>
        </div>
        <div class="form-text">1 means every change. A higher number quiets a listing that gains a review a
        day, and the small moves aren't lost: they add up against the last alerted total, so three single
        reviews still trip a threshold of three.</div>
      </div>

      <div class="form-check form-switch mb-2">
        <input class="form-check-input" type="checkbox" name="quiet_hours_enabled" value="1" id="ra-quiet"
               <?= !empty($prefs['quiet_hours_enabled']) ? 'checked' : '' ?>>
        <label class="form-check-label" for="ra-quiet">Quiet hours</label>
        <div class="form-text">Messages wait until quiet hours end. The inbox still updates, so nothing is
        lost — it's just not waking you up.</div>
      </div>
      <div class="row g-2 mb-3">
        <div class="col-6">
          <label class="form-label small" for="ra-quiet-start">From</label>
          <input id="ra-quiet-start" name="quiet_start" type="time" class="form-control"
                 value="<?= e($clock($prefs['quiet_start'] ?? null, '21:00')) ?>">
        </div>
        <div class="col-6">
          <label class="form-label small" for="ra-quiet-end">Until</label>
          <input id="ra-quiet-end" name="quiet_end" type="time" class="form-control"
                 value="<?= e($clock($prefs['quiet_end'] ?? null, '08:00')) ?>">
        </div>
      </div>

      <div class="mb-3">
        <label class="form-label small" for="ra-timezone">Business timezone</label>
        <select name="timezone" id="ra-timezone" class="form-select">
          <?php foreach (($timezones ?? [$timezone ?? 'America/New_York']) as $tz): ?>
          <option value="<?= e($tz) ?>" <?= ($timezone ?? '') === $tz ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $tz)) ?></option>
          <?php endforeach; ?>
        </select>
        <div class="form-text">Quiet hours and digests run on this clock. It's the same timezone as
        <a href="/dashboard/settings">Settings</a>, so changing it here also moves win-back send windows and
        report days.</div>
      </div>

      <div class="form-check form-switch mb-3">
        <input class="form-check-input" type="checkbox" name="weekly_report_enabled" value="1" id="ra-weekly"
               <?= !empty($prefs['weekly_report_enabled']) ? 'checked' : '' ?>>
        <label class="form-check-label" for="ra-weekly">Weekly report</label>
        <div class="form-text">One summary on Monday mornings: how each listing's count and average rating
        moved, plus the low private feedback you received. Counts and averages again — never a claim about
        who reviewed.</div>
      </div>

      <button class="btn btn-primary">Save alert settings</button>
    </form>
  </div></div>
</div>
</div>

<p class="text-muted small mt-3"><strong>What this will never do:</strong> it won't scrape Google, guess at
review text, name a reviewer, or turn a count change into a star rating it doesn't know. When Google approves
real Business Profile access, the actual reviews can join this inbox — until then, the honest version is
totals, checked often, with a link to read the real thing.</p>
<?php endif; ?>
