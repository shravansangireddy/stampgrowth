<?php
/**
 * Google reviews inbox (20261220d, GROWTH+): the reviews themselves, once
 * Google approves Business Profile access and a shop connects.
 *
 * Three lines this screen never crosses:
 *
 * - A draft is not a reply. AI suggestions land in the reply box labelled
 *   as unposted, the disclosure about review text going to an AI provider
 *   sits where the button is rather than in a policy page, and the only
 *   path to Google is the owner pressing Post.
 * - Purged text is explained, not hidden. Google lets us cache review
 *   content for 30 days; older rows keep stars and date, say why the words
 *   are gone, and link to Google. No AI draft is offered for a review
 *   nobody here can read.
 * - Private feedback isn't in this inbox and can't be answered from it.
 *   There's no reply address attached to that feedback, so drafts and
 *   replies here are for Google reviews only, and the page says so instead
 *   of letting owners hunt for a button that can't exist.
 */
$locked = !empty($locked);
$configured = !empty($configured);
$aiConfigured = !empty($aiConfigured);
$connection = $connection ?? null;
$listings = $listings ?? [];
$reviews = $reviews ?? [];
$stats = $stats ?? [];
$ai = $ai ?? ['configured' => $aiConfigured, 'settings' => [], 'used' => null, 'limit' => null, 'remaining' => null];
$replyText = $replyText ?? [];
$filters = $filters ?? ['rating' => 'all', 'status' => 'all', 'location' => ''];
$replyMax = (int)($replyMax ?? 4000);
$inboxLimit = (int)($inboxLimit ?? 200);
$unavailable = !empty($unavailable);
$syncing = count(array_filter($listings, fn($l) => !empty($l['sync'])));

$when = fn($dt) => $dt && strtotime((string)$dt) ? date('M j, Y', strtotime((string)$dt)) : null;
$starsHtml = function ($stars): string {
    if ($stars === null) return '<span class="text-muted">stars not recorded</span>';
    $stars = max(1, min(5, (int)$stars));
    return '<span role="img" aria-label="' . $stars . ' out of 5 stars" class="text-warning">'
        . str_repeat('★', $stars) . '<span class="text-muted">' . str_repeat('☆', 5 - $stars) . '</span></span>';
};
/** Inbox URL with one filter changed and the rest kept. */
$filterUrl = function (array $change) use ($filters): string {
    $f = array_merge($filters, $change);
    $query = array_filter([
        'rating' => $f['rating'] !== 'all' ? $f['rating'] : null,
        'status' => $f['status'] !== 'all' ? $f['status'] : null,
        'location' => $f['location'] !== '' ? $f['location'] : null,
    ], fn($v) => $v !== null);
    return '/dashboard/google-reviews' . ($query ? '?' . http_build_query($query) : '');
};
$hiddenFilters = function () use ($filters): string {
    return '<input type="hidden" name="rating" value="' . e($filters['rating']) . '">'
        . '<input type="hidden" name="status" value="' . e($filters['status']) . '">'
        . '<input type="hidden" name="location" value="' . e($filters['location']) . '">';
};
$replyStateLabel = function ($state): ?string {
    $map = [
        'pending' => 'reply sent, Google hasn\'t shown it yet',
        'approved' => 'live on Google', 'published' => 'live on Google',
        'posted' => 'posted', 'replied' => 'replied',
        'rejected' => 'Google rejected this reply', 'failed' => 'the last reply attempt failed',
    ];
    $state = strtolower(trim((string)$state));
    return $state === '' ? null : ($map[$state] ?? str_replace('_', ' ', $state));
};
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">💬</span> Google reviews</h1>
<p class="text-muted">Every review from your connected Google listings in one place, with the ones still waiting
for an answer easy to find. Replies you post here go back to Google; nothing posts itself, and an AI draft — when
drafts are switched on — is only ever a starting point in the reply box.</p>

<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-monitoring">🔗 Connection &amp; listings</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-alerts">🔔 Review alerts</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/feedback">⭐ Reviews &amp; private feedback</a>
</div>

<?php if ($locked): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">This inbox is on GROWTH and PREMIUM</h2>
  <?php if (!$configured): ?>
  <p class="text-muted"><strong>And it isn't switched on for anyone yet.</strong> Google approves Business
  Profile access by hand and StampGrowth's approval hasn't come through, so today this inbox would be empty on
  every plan. Don't upgrade for it alone — the <a href="/dashboard/review-monitoring">monitoring page</a>
  explains where things stand, and it will say so the day that changes.</p>
  <?php endif; ?>
  <p class="text-muted">When it's live, the inbox holds the reviews themselves across every listing — filter by
  stars, by location, or down to just the ones nobody has answered — and replies post back to Google from here,
  optionally starting from an AI draft you approve. Your plan already includes the asking, the public review
  page, and private feedback with alerts; we won't charge you for the parts that cost us nothing.</p>
  <a class="btn btn-primary btn-sm" href="/dashboard/review-monitoring">What monitoring includes, honestly</a>
  <a class="btn btn-outline-secondary btn-sm" href="/dashboard/feedback">Your reviews &amp; feedback today</a>
</div></div>

<?php elseif (!$configured): ?>
<div class="alert alert-light border">
  <h2 class="h5 fw-bold">Google review monitoring isn't switched on yet</h2>
  <p class="text-muted">Google approves Business Profile access by hand, and StampGrowth's approval hasn't come
  through yet — so there are no reviews to show here, on any plan, and we won't promise a date Google hasn't
  promised us. This page exists so you can see where the inbox will live, not to pretend it's already filling
  up.</p>
  <p class="text-muted mb-2"><strong>What works right now:</strong> your
  <a href="/dashboard/review-alerts">review alerts</a> check each listing's public review count and average
  rating every few hours and tell you when they move, alongside your private feedback. Counts only — reading the
  actual reviews still means opening Google, and the alert links you straight there.</p>
  <a class="btn btn-primary btn-sm" href="/dashboard/review-alerts">Open your review alerts</a>
  <a class="btn btn-outline-secondary btn-sm" href="/dashboard/review-monitoring">How monitoring will work</a>
</div>

<?php elseif ($connection === null): ?>
<?php if ($unavailable): ?>
<div class="alert alert-warning"><strong>This page couldn't check your connection.</strong> The database update
for review monitoring may not have run yet. Reload in a bit, and tell support if it stays like this — a connection
you already made isn't changed by a page that failed to read it.</div>
<?php endif; ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">No Google account connected yet</h2>
  <p class="text-muted">The inbox fills in once you connect the Google login that manages your Business Profile
  and switch syncing on for a listing. It takes a minute, you'll sign in at Google rather than giving us a
  password, and nothing syncs until you choose which listings to watch.</p>
  <a class="btn btn-primary btn-sm" href="/dashboard/review-monitoring">Connect Google Business Profile</a>
  <a class="btn btn-outline-secondary btn-sm" href="/dashboard/review-alerts">Review alerts meanwhile</a>
</div></div>

<?php else: ?>

<?php if (strtolower((string)($connection['status'] ?? '')) === 'revoked'): ?>
<div class="alert alert-warning"><strong>Syncing has stopped — Google no longer accepts the access we hold.</strong>
What's below is what had already synced, so treat it as a snapshot rather than your listing today, and replies
won't reach Google until you reconnect. It takes a minute at
<a href="/dashboard/review-monitoring">connection &amp; listings</a>, and your review alerts have kept watching the
public totals in the meantime.</div>
<?php endif; ?>
<?php if ($unavailable): ?>
<div class="alert alert-warning"><strong>Part of this inbox couldn't load.</strong> A lookup failed on our side,
or the database update for review monitoring hasn't run yet, so treat an empty list below as "we couldn't look"
rather than "there's nothing". Your reviews on Google are untouched either way.</div>
<?php endif; ?>

<div class="row g-3 mb-3">
  <?php foreach ([
      ['Reviews synced', ($stats['total'] ?? null) === null ? '—' : number_format((int)$stats['total']),
       'Across the listings you sync. Google\'s own total can differ while a sync is behind.'],
      ['Average', ($stats['average'] ?? null) === null ? '—' : number_format((float)$stats['average'], 1) . ' ★',
       'Of the reviews synced here — the newest 500 a listing — so a very large listing won\'t match Google\'s all-time average exactly.'],
      ['Needs a response', ($stats['needs_response'] ?? null) === null ? '—' : number_format((int)$stats['needs_response']),
       'Reviews with no reply on Google yet. The filter below goes straight to them.'],
      ['Last 30 days', ($stats['last_30_days'] ?? null) === null ? '—' : number_format((int)$stats['last_30_days']),
       'Reviews from the last month, however long the listing has been connected.'],
  ] as [$label, $value, $note]): ?>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= e($label) ?></div>
    <div class="fs-3 fw-bold"><?= e($value) ?></div>
    <div class="text-muted small"><?= e($note) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<?php if (!empty($stats['by_stars']) && (int)($stats['total'] ?? 0) > 0): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body py-3">
  <div class="d-flex flex-wrap gap-3 align-items-center">
    <strong class="small">By stars</strong>
    <?php $max = max(1, max(array_values($stats['by_stars']))); ?>
    <?php for ($s = 5; $s >= 1; $s--): $count = (int)($stats['by_stars'][$s] ?? 0); ?>
    <a class="text-decoration-none small" href="<?= e($filterUrl(['rating' => (string)$s])) ?>"
       title="Show only <?= $s ?>-star reviews">
      <?= $s ?>★ <span class="d-inline-block align-middle bg-warning rounded"
        style="height:.6rem;width:<?= max(2, (int)round(72 * $count / $max)) ?>px"></span>
      <span class="text-muted"><?= number_format($count) ?></span></a>
    <?php endfor; ?>
    <span class="text-muted small">Tap a row to filter. Counts cover everything synced, including reviews whose text has aged out.<?php if (($stats['response_rate'] ?? null) !== null): ?> You've answered <?= e(rtrim(rtrim(number_format((float)$stats['response_rate'], 1), '0'), '.')) ?>% of them.<?php endif; ?></span>
  </div>
</div></div>
<?php endif; ?>

<?php if (count($stats['per_location'] ?? []) > 1): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body py-3">
  <h2 class="h6 fw-bold">By listing</h2>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Listing</th><th class="text-end">Reviews</th><th class="text-end">Average</th>
      <th class="text-end">Needs a response</th><th class="text-end">Last 30 days</th><th class="text-end">Last synced</th></tr></thead>
    <tbody>
    <?php foreach ($stats['per_location'] as $row): ?>
    <tr>
      <td><a href="<?= e($filterUrl(['location' => (string)($row['gbp_location_id'] ?? '')])) ?>"><?= e($row['title'] ?? 'Google listing') ?></a>
        <?php if (empty($row['sync_enabled'])): ?><span class="badge text-bg-secondary">sync off</span><?php endif; ?>
        <?php if (!empty($row['location_name'])): ?><div class="text-muted small"><?= e($row['location_name']) ?></div><?php endif; ?></td>
      <td class="text-end"><?= number_format((int)($row['total'] ?? 0)) ?></td>
      <td class="text-end"><?= ($row['average_rating'] ?? null) === null ? '—' : e(number_format((float)$row['average_rating'], 1)) . ' ★' ?></td>
      <td class="text-end"><?= number_format((int)($row['needs_response'] ?? 0)) ?></td>
      <td class="text-end"><?= number_format((int)($row['velocity_30d'] ?? 0)) ?></td>
      <td class="text-end text-muted small"><?= e($when($row['last_synced_at'] ?? null) ?? 'never') ?></td>
    </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <p class="text-muted small mb-0 mt-2">Listings with no reviews stay in the table at zero rather than vanishing,
  and the totals add up to the cards above.</p>
</div></div>
<?php endif; ?>

<?php // ---- AI drafts: usage, disclosure, voice ---- ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between gap-2 align-items-start">
    <div>
      <h2 class="h5 fw-bold mb-1"><span aria-hidden="true">✍️</span> AI reply drafts</h2>
      <?php if (empty($ai['configured'])): ?>
      <p class="text-muted small mb-0">Drafts aren't switched on for the platform yet, so the reply boxes below
      are plain reply boxes and no review text goes anywhere near an AI provider. When drafts arrive they'll be
      included in your plan — 50 a month on REVIEWS and GROWTH, 300 on PREMIUM — and they'll still only ever be drafts.</p>
      <?php else: ?>
      <p class="text-muted small mb-0">Ask for a draft on any review below and a suggested reply lands in the box,
      in the voice you set here. <strong>The review's text and stars, your shop's name, and these voice settings
      go to our AI provider<?= !empty($ai['provider']) ? ' (' . e($ai['provider']) . ')' : '' ?> to make that
      draft</strong> — that's the trade, stated where the button is. The reviewer's name isn't sent, and neither
      is any customer record; the draft doesn't need to know who anyone is. Nothing reaches Google until you
      read the draft, edit whatever it got wrong, and press Post yourself. There's no auto-post setting anywhere
      in StampGrowth, on purpose.</p>
      <?php endif; ?>
    </div>
    <?php if (!empty($ai['configured']) && ($ai['limit'] ?? null) !== null): ?>
    <div class="text-end" style="min-width:180px">
      <div class="small text-muted">Drafts this month</div>
      <div class="fw-bold"><?= $ai['used'] === null ? '—' : (int)$ai['used'] ?> of <?= (int)$ai['limit'] ?></div>
      <?php if ($ai['used'] !== null && (int)$ai['limit'] > 0): ?>
      <div class="progress mt-1" role="progressbar" aria-label="AI drafts used this month"
           aria-valuenow="<?= (int)$ai['used'] ?>" aria-valuemin="0" aria-valuemax="<?= (int)$ai['limit'] ?>" style="height:.5rem">
        <div class="progress-bar<?= $ai['remaining'] === 0 ? ' bg-danger' : '' ?>"
             style="width:<?= min(100, (int)round(100 * (int)$ai['used'] / (int)$ai['limit'])) ?>%"></div>
      </div>
      <?php endif; ?>
      <div class="small text-muted mt-1"><?= $ai['remaining'] === null
          ? 'The allowance resets each month.'
          : ($ai['remaining'] === 0
              ? 'That\'s the month used up. Reply boxes still work by hand, and the allowance resets next month.'
              : (int)$ai['remaining'] . ' left; the allowance resets each month.') ?></div>
    </div>
    <?php endif; ?>
  </div>
  <?php if (!empty($ai['configured'])): ?>
  <details class="mt-3">
    <summary class="small fw-bold">Your voice — tone, sign-off, and where an unhappy customer can reach a human</summary>
    <form method="post" action="/dashboard/google-reviews/ai-settings" class="row g-3 mt-1">
      <?= csrf_field() ?><?= $hiddenFilters() ?>
      <div class="col-md-3">
        <label class="form-label small" for="ai-tone">Tone</label>
        <select class="form-select form-select-sm" id="ai-tone" name="tone">
          <?php foreach (['warm' => 'Warm', 'friendly' => 'Friendly', 'professional' => 'Professional',
                          'casual' => 'Casual, like the counter', 'playful' => 'Playful', 'formal' => 'Formal',
                          'concise' => 'Concise — two or three sentences'] as $value => $label): ?>
          <option value="<?= e($value) ?>"<?= ($ai['settings']['tone'] ?? 'warm') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select>
      </div>
      <div class="col-md-4">
        <label class="form-label small" for="ai-sign-off">Sign-off</label>
        <input class="form-control form-control-sm" id="ai-sign-off" name="sign_off" maxlength="200"
               value="<?= e($ai['settings']['sign_off'] ?? '') ?>" placeholder="— Priya, owner">
        <div class="form-text">A name reads better than a brand. Leave it empty and drafts won't sign off at all.</div>
      </div>
      <div class="col-md-5">
        <label class="form-label small" for="ai-contact">Where an unhappy customer can reach a human</label>
        <input class="form-control form-control-sm" id="ai-contact" name="low_rating_contact" maxlength="255"
               value="<?= e($ai['settings']['low_rating_contact'] ?? '') ?>"
               placeholder="call the shop and ask for Priya, or email hello@yourshop.com">
        <div class="form-text">Drafts offer this only on 1–3★ reviews — a five-star thank-you that recites a
        complaints line reads like a form letter. It goes to the AI provider with those draft requests, so use a
        number or address you'd happily see in a public reply, never a private one.</div>
      </div>
      <div class="col-12"><button class="btn btn-outline-primary btn-sm">Save voice settings</button></div>
    </form>
  </details>
  <p class="text-muted small mt-3 mb-0"><strong>Google reviews only.</strong> Private feedback customers leave
  here has no reply address attached to it, so there's no conversation to draft into — that feedback alerts you
  and waits in <a href="/dashboard/feedback">reviews &amp; feedback</a>, and the honest move is fixing the
  problem rather than answering a message nobody can receive.</p>
  <?php endif; ?>
</div></div>

<?php // ---- Filters ---- ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body py-3">
  <div class="d-flex flex-wrap gap-3 align-items-center">
    <div class="btn-group btn-group-sm" role="group" aria-label="Reply status">
      <?php foreach (['all' => 'All', 'needs_response' => 'Needs a response', 'replied' => 'Replied'] as $value => $label): ?>
      <a class="btn btn-outline-secondary<?= $filters['status'] === $value ? ' active' : '' ?>"
         href="<?= e($filterUrl(['status' => $value])) ?>"<?= $filters['status'] === $value ? ' aria-current="true"' : '' ?>><?= e($label) ?><?php
         if ($value === 'needs_response' && ($stats['needs_response'] ?? null) !== null && (int)$stats['needs_response'] > 0):
         ?> <span class="badge text-bg-danger"><?= (int)$stats['needs_response'] ?></span><?php endif; ?></a>
      <?php endforeach; ?>
    </div>
    <div class="btn-group btn-group-sm flex-wrap" role="group" aria-label="Star rating">
      <?php foreach (['all' => 'Any stars', 'high' => '4–5★', 'low' => '1–3★',
                      '5' => '5★', '4' => '4★', '3' => '3★', '2' => '2★', '1' => '1★'] as $value => $label): ?>
      <a class="btn btn-outline-secondary<?= $filters['rating'] === (string)$value ? ' active' : '' ?>"
         href="<?= e($filterUrl(['rating' => (string)$value])) ?>"<?= $filters['rating'] === (string)$value ? ' aria-current="true"' : '' ?>><?= e($label) ?></a>
      <?php endforeach; ?>
    </div>
    <?php if (count($listings) > 1): ?>
    <form method="get" action="/dashboard/google-reviews" class="d-flex gap-2 align-items-center">
      <?php if ($filters['rating'] !== 'all'): ?><input type="hidden" name="rating" value="<?= e($filters['rating']) ?>"><?php endif; ?>
      <?php if ($filters['status'] !== 'all'): ?><input type="hidden" name="status" value="<?= e($filters['status']) ?>"><?php endif; ?>
      <label class="small text-muted" for="filter-location">Listing</label>
      <select class="form-select form-select-sm" id="filter-location" name="location">
        <option value="">Every listing</option>
        <?php foreach ($listings as $listing): ?>
        <option value="<?= e($listing['key']) ?>"<?= $filters['location'] === $listing['key'] ? ' selected' : '' ?>><?= e($listing['title']) ?><?= empty($listing['sync']) ? ' (sync off)' : '' ?></option>
        <?php endforeach; ?>
      </select>
      <button class="btn btn-outline-secondary btn-sm">Show</button>
    </form>
    <?php endif; ?>
  </div>
</div></div>

<?php if ($syncing === 0): ?>
<div class="alert alert-warning"><strong>Syncing is off for every listing,</strong> so this inbox won't fill in.
That's a choice we respect rather than override — switch a listing on at
<a href="/dashboard/review-monitoring">connection &amp; listings</a> whenever you're ready, and the next
scheduled sync brings its reviews in.</div>
<?php elseif (!$reviews): ?>
<div class="card border-0 shadow-sm"><div class="card-body">
  <?php if ($filters['rating'] !== 'all' || $filters['status'] !== 'all' || $filters['location'] !== ''): ?>
  <h2 class="h5 fw-bold">Nothing matches those filters</h2>
  <p class="text-muted mb-2"><?= $filters['status'] === 'needs_response'
      ? 'If you were looking for reviews that need an answer, the empty list is the good news — everything synced here has one.'
      : 'The reviews are probably fine; the filter combination is just narrower than what\'s synced.' ?></p>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/google-reviews">Clear the filters</a>
  <?php else: ?>
  <h2 class="h5 fw-bold">No reviews synced yet</h2>
  <p class="text-muted mb-2">Your listing is connected and syncing is on, but no reviews have arrived. A listing
  with no reviews looks exactly like this, and so does one whose first scheduled sync hasn't run — "Sync now" on
  the connection page tells the two apart in a few seconds. Meanwhile the asking keeps working: every customer
  gets the same Google review invitation, whatever they thought of their visit.</p>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-monitoring">Connection &amp; sync</a>
  <a class="btn btn-outline-secondary btn-sm" href="/dashboard/review-materials">Review QR &amp; materials</a>
  <?php endif; ?>
</div></div>
<?php else: ?>

<p class="text-muted small">Showing <?= count($reviews) ?> review<?= count($reviews) === 1 ? '' : 's' ?><?php
  if (count($reviews) >= $inboxLimit): ?> — that's the most one page loads, newest first, so narrow the filters
  rather than scrolling for something older<?php endif; ?>. Syncing runs on a schedule plus Google's own
notifications, so a review written minutes ago may not be here yet.</p>

<div class="vstack gap-3">
<?php foreach ($reviews as $review): ?>
<?php
  $id = (int)$review['id'];
  $purged = !empty($review['_purged']) || !empty($review['content_purged_at']);
  $replied = !empty($review['_replied']);
  $kept = $replyText[$id] ?? null;
  $boxText = $kept['text'] ?? ($review['reply_comment'] ?? '');
  $googleUrl = $review['google_url'] ?? $review['review_url'] ?? $review['maps_url'] ?? $review['google_maps_url'] ?? null;
  if ($googleUrl && !str_starts_with((string)$googleUrl, 'https://')) $googleUrl = null;
  $stateLabel = $replyStateLabel($review['reply_state'] ?? null);
?>
<article class="card border-0 shadow-sm" id="review-<?= $id ?>"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between gap-2">
    <div>
      <?= $starsHtml($review['stars'] ?? null) ?>
      <strong class="ms-1"><?= $purged ? 'Reviewer name aged out with the text' : e($review['reviewer_name'] ?? 'A Google reviewer') ?></strong>
      <?php if (!$replied): ?><span class="badge text-bg-warning">needs a response</span>
      <?php else: ?><span class="badge text-bg-success">replied</span><?php endif; ?>
    </div>
    <div class="text-muted small text-end">
      <?= e($when($review['review_created_at'] ?? $review['created_at'] ?? null) ?? 'Date not recorded') ?>
      <?php if (!empty($review['location_title'] ?? $review['location_name'] ?? null)): ?>
      <div><?= e($review['location_title'] ?? $review['location_name']) ?></div>
      <?php endif; ?>
    </div>
  </div>

  <?php if ($purged): ?>
  <p class="text-muted mt-2 mb-2"><strong>This review's text aged past 30 days here, so read it on Google.</strong>
  Google's terms cap cached review content at 30 days without a fresh sync, and this one went that long without
  one. The stars, date and reply state stay because those are the shop's own history, and the words stay where
  the customer wrote them. Nothing was lost — a new sync that returns this review brings the text back.
  <?php if ($googleUrl): ?><a href="<?= e($googleUrl) ?>" target="_blank" rel="noopener">Read it on Google <span class="visually-hidden">(opens in new tab)</span></a>
  <?php else: ?>You'll find it on the listing in Google Maps or your Business Profile.<?php endif; ?></p>
  <?php elseif (trim((string)($review['comment'] ?? '')) !== ''): ?>
  <p class="mt-2 mb-2" style="white-space:pre-line"><?= e($review['comment']) ?></p>
  <?php else: ?>
  <p class="text-muted mt-2 mb-2"><em>Stars without words.</em> Plenty of customers tap a rating and move on; a
  short thank-you still reads well to the next person choosing a shop.</p>
  <?php endif; ?>

  <?php if ($replied && trim((string)($review['reply_comment'] ?? '')) !== '' && !$kept): ?>
  <div class="bg-light border rounded p-3 mt-2">
    <div class="small text-muted">Your reply<?= $stateLabel ? ' — ' . e($stateLabel) : '' ?><?php
      if ($when($review['reply_updated_at'] ?? $review['replied_at'] ?? null)): ?> · <?= e($when($review['reply_updated_at'] ?? $review['replied_at'])) ?><?php endif; ?></div>
    <p class="mb-0" style="white-space:pre-line"><?= e($review['reply_comment']) ?></p>
  </div>
  <?php elseif ($replied && !$kept): ?>
  <p class="text-muted small mt-2 mb-0">This review has a reply on Google<?= $stateLabel ? ' (' . e($stateLabel) . ')' : '' ?>,
  but its text isn't cached here<?= $purged ? ' — it aged out with the review' : '' ?>. Editing below replaces
  whatever Google shows, so it's worth reading the current reply on Google first.</p>
  <?php endif; ?>

  <?php
    // Answered reviews keep their form folded away; unanswered ones — and
    // any box holding a draft or unsent words — stay open, because that's
    // the work the owner came here to do.
    $open = !$replied || $kept;
  ?>
  <?php if (!$open): ?><details class="mt-2"><summary class="small fw-bold">Edit your reply</summary><?php endif; ?>
  <form method="post" action="/dashboard/google-reviews/<?= $id ?>/reply" class="mt-2">
    <?= csrf_field() ?><?= $hiddenFilters() ?>
    <?php if ($kept && ($kept['source'] ?? '') === 'ai'): ?>
    <div class="alert alert-info small py-2"><strong>AI draft — not posted yet.</strong> It hasn't gone anywhere.
    Read it like a customer would, fix anything it got wrong about that day, and it only reaches Google when you
    press Post reply. Clearing the box and asking again spends another draft.</div>
    <?php elseif ($kept): ?>
    <div class="alert alert-light border small py-2">These are your unsent words, kept in the box so a hiccup
    didn't cost you the writing. Nothing has been posted yet.</div>
    <?php endif; ?>
    <label class="form-label small mb-1" for="reply-<?= $id ?>"><?= $replied ? 'Reply (posting replaces the current one)' : 'Your reply' ?></label>
    <textarea class="form-control" id="reply-<?= $id ?>" name="comment" rows="4" maxlength="<?= $replyMax ?>" required
              placeholder="<?= $purged ? 'Read the review on Google first, then reply here if you like.' : 'Thank them, be specific, and keep it human — the next customer reads replies too.' ?>"><?= e($boxText) ?></textarea>
    <div class="d-flex flex-wrap gap-2 align-items-center mt-2">
      <button class="btn btn-primary btn-sm" type="submit"><?= $replied ? 'Post updated reply' : 'Post reply to Google' ?></button>
      <?php if (!empty($ai['configured']) && !$purged): ?>
      <button class="btn btn-outline-secondary btn-sm" type="submit" formnovalidate
              formaction="/dashboard/google-reviews/<?= $id ?>/draft"
              <?= ($ai['remaining'] ?? null) === 0 ? 'disabled title="This month\'s drafts are used up"' : '' ?>>✍️ Draft it for me</button>
      <span class="text-muted small">Drafting sends this review's text to our AI provider and puts a suggestion in
      the box. It never posts.</span>
      <?php elseif (!empty($ai['configured']) && $purged): ?>
      <span class="text-muted small">No AI draft here: the text aged out, and a reply drafted blind could
      apologise for the wrong thing.</span>
      <?php endif; ?>
    </div>
  </form>
  <?php if (!$open): ?></details><?php endif; ?>
</div></article>
<?php endforeach; ?>
</div>
<?php endif; ?>
<?php endif; ?>
