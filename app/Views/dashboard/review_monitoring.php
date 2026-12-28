<?php
/**
 * Google review monitoring (20261220d, GROWTH+): the connection page.
 *
 * The state this page will actually be in at launch is "not switched on",
 * because Google approves Business Profile API access by hand and hasn't
 * approved StampGrowth yet. That state gets the most careful copy on the
 * page, not the least: no connect button that can't connect, no date
 * promised that Google hasn't promised us, a plain pointer to the interim
 * review alerts that do work today, and a warning to LITE owners not to
 * upgrade for this alone. When approval lands, the same page becomes the
 * real thing — connect, map each listing, sync — without the honesty
 * changing shape.
 */
$locked = !empty($locked);
$configured = !empty($configured);
$aiConfigured = !empty($aiConfigured);
$connection = $connection ?? null;
$gbpLocations = $gbpLocations ?? [];
$sgLocations = $sgLocations ?? [];
$unavailable = !empty($unavailable);
$when = fn($dt) => $dt && strtotime((string)$dt) ? date('M j, Y g:ia', strtotime((string)$dt)) : null;
$syncing = count(array_filter($gbpLocations, fn($l) => !empty($l['sync'])));
$revoked = $connection !== null && strtolower((string)($connection['status'] ?? '')) === 'revoked';
// The backend stores only Google's status word (invalid_grant, HTTP_500),
// never a message that might echo request details. Translate the common
// ones; anything else shows as-is rather than dressed up.
$errorLabel = function ($error): string {
    $error = trim((string)$error);
    $map = [
        'invalid_grant' => 'Google no longer accepts our access — it was revoked, or the sign-in expired',
        'unauthorized' => 'Google refused the access we hold',
        'forbidden' => 'Google refused that listing, usually because the connected account no longer manages it',
        'not_found' => 'Google couldn\'t find that listing anymore',
        'quota' => 'Google\'s request limit for now',
        'rate_limited' => 'Google\'s request limit for now',
    ];
    if (isset($map[strtolower($error)])) return $map[strtolower($error)];
    if (preg_match('/^HTTP_5\d\d$/i', $error)) return 'Google\'s side had a temporary problem (' . $error . ')';
    if (preg_match('/^HTTP_429$/i', $error)) return 'Google\'s request limit for now';
    return $error;
};
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">🔗</span> Google review monitoring</h1>
<p class="text-muted">This is the real review feed: connect the Google account that manages your Business
Profile, and StampGrowth brings the reviews themselves into your dashboard — stars, text, and whether you've
answered — so you can reply without living in Google's own interface. It's a different thing from
<a href="/dashboard/review-alerts">review alerts</a>, which watch your listings' public totals and can't see
individual reviews at all. Google guards the real feed behind a manual approval, which is why the alerts exist
first.</p>

<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/google-reviews">💬 Google reviews inbox</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-alerts">🔔 Review alerts</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/feedback">⭐ Reviews &amp; feedback</a>
</div>

<?php if (!$configured): ?>
<div class="alert alert-light border">
  <h2 class="h5 fw-bold">Google review monitoring isn't switched on yet</h2>
  <p class="text-muted">Google doesn't hand out Business Profile access to anyone who asks nicely — there's an
  application, a human review, and a wait with no published length. StampGrowth's approval hasn't come through
  yet, so there's no Google sign-in to offer you today, and a Connect button here would be decoration. We won't
  promise a date either, because Google hasn't promised us one.</p>
  <p class="text-muted mb-2"><strong>What works right now:</strong> your
  <a href="/dashboard/review-alerts">review alerts</a> keep checking each listing's public review count and
  average rating every few hours and put every change in one inbox with your private feedback. Counts only —
  an alert can say "three more reviews than last check" and link you to Google to read them, but it can't show
  you the text. The day approval lands, this page grows a real Connect button and the inbox fills with the
  reviews themselves.</p>
  <?php if ($locked): ?>
  <p class="text-muted mb-0"><strong>So don't upgrade for this alone.</strong> Monitoring sits on GROWTH, PREMIUM and the reviews-only REVIEWS plan, but today you'd be paying for a feature Google hasn't let us switch on. Upgrade when the alerts,
  win-back or the rest of GROWTH earns it — monitoring will simply be waiting here when it's real.</p>
  <?php endif; ?>
</div>
<?php endif; ?>

<?php if ($locked): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">The real review feed is on GROWTH and PREMIUM</h2>
  <p class="text-muted">Your plan already includes the asking itself — review asks to every customer the same
  way, the public review page and counter QR, and private feedback with an email alert when someone leaves
  1–3★. We won't charge you for the parts that cost us nothing.</p>
  <p class="text-muted">What monitoring adds, once Google approves it, is the reviews themselves in one inbox
  across every listing: filter by stars or by location, see at a glance which reviews still need an answer,
  and reply from here. Replies can start from an AI draft in your own voice — 50 drafts a month on GROWTH (and on REVIEWS, which has no stamp card), 300
  on PREMIUM — and a draft is only ever a draft: it sits in the reply box until you read it, edit it, and press
  Post yourself.</p>
  <div class="row g-3">
    <div class="col-md-6">
      <h3 class="h6 fw-bold">It will do</h3>
      <ul class="small text-muted mb-0">
        <li>Bring in each connected listing's reviews, stars and text included, on a regular schedule.</li>
        <li>Show which reviews you've answered and which are still waiting, per location.</li>
        <li>Post the replies you write — or approve from a draft — back to Google.</li>
        <li>Tell you when a sync fails, instead of going quietly stale.</li>
      </ul>
    </div>
    <div class="col-md-6">
      <h3 class="h6 fw-bold">It won't do</h3>
      <ul class="small text-muted mb-0">
        <li>Keep review text forever. Google's terms cap cached review content at 30 days without a fresh sync; after that the inbox keeps the stars and date and sends you to Google for the words.</li>
        <li>Post anything on its own. No auto-replies, no "AI handled it" — every reply is one you approved.</li>
        <li>Remove bad reviews, argue with Google for you, or guarantee a rating. Nobody can honestly sell that.</li>
        <li>Work before Google approves us, whatever plan you're on. That's the box above.</li>
      </ul>
    </div>
  </div>
  <p class="text-muted small mt-3">If you open Google every morning anyway and answer reviews there, this may
  honestly be more dashboard than you need. It earns its keep with more than one listing, or when unanswered
  reviews pile up because replying means logging in somewhere else.</p>
  <a class="btn btn-primary btn-sm" href="/dashboard/upgrade?feature=review_alerts">See what GROWTH includes</a>
  <a class="btn btn-outline-secondary btn-sm" href="/dashboard/review-alerts">Look at review alerts instead</a>
  <p class="text-muted small mt-2 mb-0">That upgrade page talks about review alerts, because they're the part
  of GROWTH that's live today. Monitoring comes with the same plan when Google switches it on.</p>
</div></div>

<?php elseif ($configured): ?>

<?php if ($unavailable): ?>
<div class="alert alert-warning"><strong>Part of this page couldn't load.</strong> The database update for review
monitoring may not have run yet, or a lookup failed on our side. Your Google connection, if you made one, isn't
changed by a page that failed to read it — reload in a bit, and tell support if it stays like this.</div>
<?php endif; ?>

<?php if ($connection === null): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">Connect your Google Business Profile</h2>
  <p class="text-muted">You'll sign in at Google — StampGrowth never sees your Google password — and approve
  access to the Business Profile listings that account manages. Pick the Google login that actually manages the
  shop's listing; connecting a personal account that manages nothing is the most common way this goes sideways,
  and the page will tell you plainly if that's what happened.</p>
  <div class="row g-3 mb-3">
    <div class="col-md-6">
      <h3 class="h6 fw-bold">What the access lets us do</h3>
      <ul class="small text-muted mb-0">
        <li>List the Business Profile listings on the account, so you can map them below.</li>
        <li>Read reviews for the listings whose sync switch is on — only those.</li>
        <li>Post a reply when you press Post in the inbox. Never at any other moment.</li>
      </ul>
    </div>
    <div class="col-md-6">
      <h3 class="h6 fw-bold">What it doesn't</h3>
      <ul class="small text-muted mb-0">
        <li>We won't edit your listing, hours, photos or posts. This page is about reviews.</li>
        <li>We can't keep review text past 30 days without a fresh sync; Google's terms say so, and the inbox is honest about what's aged out.</li>
        <li>Listings arrive ready to sync, with a switch on each one. Turn off any you don't want watched — a listing that's off is never fetched.</li>
      </ul>
    </div>
  </div>
  <a class="btn btn-primary" href="/dashboard/review-monitoring/connect">Connect Google Business Profile</a>
  <p class="text-muted small mt-2 mb-0">You can disconnect here whenever you like, and you can also revoke
  StampGrowth from Google's own third-party access page — that cuts the access off at Google's end whatever our
  database thinks. Your <a href="/dashboard/review-alerts">review alerts</a> keep working either way.</p>
</div></div>

<?php else: ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
    <div>
      <h2 class="h5 fw-bold mb-1"><?= $revoked ? '⚠️ Google access was revoked' : '✅ Google is connected' ?></h2>
      <p class="text-muted small mb-0">
        <?php if (!empty($connection['email'])): ?>Account: <strong><?= e($connection['email']) ?></strong>. <?php endif; ?>
        <?php if ($when($connection['connected_at'] ?? null)): ?>Connected <?= e($when($connection['connected_at'])) ?>. <?php endif; ?>
        <?php if ($when($connection['last_synced_at'] ?? null)): ?>Last sync <?= e($when($connection['last_synced_at'])) ?>. <?php endif; ?>
        <?= (int)$syncing ?> of <?= count($gbpLocations) ?> listing<?= count($gbpLocations) === 1 ? '' : 's' ?> syncing.
      </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
      <form method="post" action="/dashboard/review-monitoring/discover"><?= csrf_field() ?>
        <button class="btn btn-outline-secondary btn-sm">Refresh Google listings</button></form>
      <form method="post" action="/dashboard/review-monitoring/sync"><?= csrf_field() ?>
        <button class="btn btn-primary btn-sm"<?= $syncing === 0 ? ' disabled title="Switch syncing on for a listing first"' : '' ?>>Sync now</button></form>
    </div>
  </div>
  <?php if ($revoked): ?>
  <div class="alert alert-warning small mt-3 mb-0"><strong>Syncing has stopped, because Google no longer accepts
  the access we hold.</strong> That usually means someone removed StampGrowth from the Google account's
  third-party access, or the sign-in simply expired — it isn't a billing problem and it isn't anything you broke.
  Reviews already synced stay in the inbox until their text ages out, and your review alerts keep watching the
  public totals. Reconnecting takes a minute and restarts everything.
  <div class="mt-2"><a class="btn btn-primary btn-sm" href="/dashboard/review-monitoring/connect">Reconnect Google Business Profile</a></div></div>
  <?php elseif (!empty($connection['last_error'])): ?>
  <div class="alert alert-warning small mt-3 mb-0"><strong>The last check hit a problem:</strong>
  <?= e($errorLabel($connection['last_error'])) ?>. Scheduled syncs keep retrying on their own. If this doesn't clear,
  Google may have revoked the access — disconnecting and reconnecting below is the usual fix.</div>
  <?php endif; ?>
  <p class="text-muted small mt-3 mb-0">Scheduled syncs run on their own, and Google also notifies us about new
  reviews when its notification channel is set up, so "Sync now" is for impatience rather than necessity. It has
  a one-minute cooldown, because Google limits how often anyone may ask and the schedule needs its share.</p>
</div></div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">Your Google listings</h2>
  <?php if (!$gbpLocations): ?>
  <p class="text-muted mb-2">Google shows no Business Profile listings on the connected account yet. Either the
  listing belongs to a different Google login — very common, especially when an agency or a former manager set
  it up — or the list simply hasn't loaded. Try "Refresh Google listings" above first; if it's still empty,
  disconnect and connect the account that manages the listing, or ask whoever owns it to add you as a manager
  in Google.</p>
  <p class="text-muted small mb-0">Nothing is broken in the meantime: review asks, private feedback and the
  totals-watching alerts don't depend on this connection at all.</p>
  <?php else: ?>
  <p class="text-muted">Check each listing's mapping and sync switch. We pre-filled a mapping only where the
  Google Place ID exactly matched a location you'd already saved — anything else is yours to say, because
  guessing which counter a listing belongs to is how reviews end up attributed to the wrong shop. A listing you
  leave unmapped can still sync, its reviews just won't belong to a location, and a listing whose switch is off
  is never fetched. The first sync of a listing brings in the reviews that were there all along without alerting
  you about any of them; only reviews that appear afterwards earn an alert.</p>
  <div class="vstack gap-3">
  <?php foreach ($gbpLocations as $listing): ?>
    <div class="border rounded p-3">
      <div class="d-flex flex-wrap justify-content-between gap-2">
        <div>
          <strong><?= e($listing['title']) ?></strong>
          <?php if (!empty($listing['sync'])): ?><span class="badge text-bg-success">syncing</span>
          <?php else: ?><span class="badge text-bg-secondary">sync off</span><?php endif; ?>
          <?php if (!empty($listing['address'])): ?><div class="text-muted small"><?= e($listing['address']) ?></div><?php endif; ?>
          <div class="text-muted small">
            <?php if ($when($listing['last_synced_at'] ?? null)): ?>Last synced <?= e($when($listing['last_synced_at'])) ?>.
            <?php elseif (!empty($listing['sync'])): ?>Hasn't synced yet — the next scheduled run will pick it up, or use Sync now.
            <?php else: ?>Never synced, because syncing is off.<?php endif; ?>
            <?php if (!empty($listing['maps_url']) && str_starts_with((string)$listing['maps_url'], 'https://')): ?>
            <a href="<?= e($listing['maps_url']) ?>" target="_blank" rel="noopener">See it on Google <span class="visually-hidden">(opens in new tab)</span></a>
            <?php endif; ?>
          </div>
          <?php if (!empty($listing['last_error'])): ?>
          <div class="small text-danger mt-1">Last sync problem: <?= e($errorLabel($listing['last_error'])) ?></div>
          <?php endif; ?>
        </div>
      </div>
      <form method="post" action="/dashboard/review-monitoring/map" class="row g-3 align-items-start mt-1">
        <?= csrf_field() ?>
        <input type="hidden" name="gbp_location_id" value="<?= e($listing['key']) ?>">
        <div class="col-md-5">
          <label class="form-label small mb-1" for="map-<?= e(md5((string)$listing['key'])) ?>">StampGrowth location</label>
          <select class="form-select form-select-sm" id="map-<?= e(md5((string)$listing['key'])) ?>" name="location_id">
            <option value="">Not mapped to a location</option>
            <?php foreach ($sgLocations as $loc): ?>
            <option value="<?= (int)$loc['id'] ?>"<?= (int)($listing['location_id'] ?? 0) === (int)$loc['id'] ? ' selected' : '' ?>><?= e($loc['name']) ?><?= !empty($loc['city']) ? ' — ' . e($loc['city']) . (!empty($loc['state']) ? ', ' . e($loc['state']) : '') : '' ?></option>
            <?php endforeach; ?>
          </select>
        </div>
        <div class="col-md-4">
          <span class="form-label small mb-1 d-none d-md-block invisible" aria-hidden="true">Sync</span>
          <div class="form-check">
            <input class="form-check-input" type="checkbox" name="sync" value="1"
                   id="sync-<?= e(md5((string)$listing['key'])) ?>"<?= !empty($listing['sync']) ? ' checked' : '' ?>>
            <label class="form-check-label small" for="sync-<?= e(md5((string)$listing['key'])) ?>">
              Sync this listing's reviews into the inbox</label>
          </div>
        </div>
        <div class="col-md-3">
          <span class="form-label small mb-1 d-none d-md-block invisible" aria-hidden="true">Save</span>
          <button class="btn btn-outline-primary btn-sm">Save</button>
        </div>
      </form>
      <?php if (!empty($listing['sync'])): ?>
      <form method="post" action="/dashboard/review-monitoring/sync" class="mt-2"><?= csrf_field() ?>
        <input type="hidden" name="gbp_location_id" value="<?= e($listing['key']) ?>">
        <button class="btn btn-link btn-sm p-0">Sync just this listing now</button>
      </form>
      <?php endif; ?>
    </div>
  <?php endforeach; ?>
  </div>
  <?php if (!$sgLocations): ?>
  <p class="text-muted small mt-3 mb-0">You haven't added StampGrowth locations yet, so there's nothing to map
  to. <a href="/dashboard/locations">Add your locations</a> and the selects above fill in; syncing works
  without a mapping in the meantime.</p>
  <?php endif; ?>
  <?php endif; ?>
</div></div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">Disconnect</h2>
  <p class="text-muted">Disconnecting removes StampGrowth's Google access for this shop, stops every sync, and
  <strong>deletes the synced listings and reviews from StampGrowth</strong> — we don't keep a copy of your reviews
  after you've taken the access away. Reviews and replies already on Google stay exactly where they are, because
  nothing here can delete anything from your listing, and your review alerts go back to being the only watcher.
  Reconnecting later brings the reviews back from Google, though you'll check the mappings again.</p>
  <form method="post" action="/dashboard/review-monitoring/disconnect"
        onsubmit="return confirm('Disconnect Google? Syncing stops, and the synced listings and reviews are deleted from StampGrowth. Nothing on Google itself changes.')">
    <?= csrf_field() ?>
    <button class="btn btn-outline-danger btn-sm">Disconnect Google Business Profile</button>
  </form>
</div></div>
<?php endif; ?>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">The fine print, up front</h2>
  <ul class="text-muted small mb-0">
    <li><strong>Review text lives here on a 30-day clock.</strong> Google's terms cap how long anyone may cache it, so each sync refreshes the reviews Google returns again, and text that goes 30 days without a refresh — sync switched off, access revoked, a long outage — is erased here. Stars, dates and reply state stay, and the words stay on Google. That's a rule we follow, not data we lost.</li>
    <li><strong>Syncing isn't instant.</strong> Scheduled checks plus Google's own notifications keep the inbox close behind the listing, but "close behind" is the honest phrase. A review written a minute ago may not be here yet.</li>
    <li><strong>AI drafts never post themselves.</strong> <?= $aiConfigured
        ? 'When you ask for a draft, that review\'s text goes to our AI provider and a suggested reply comes back into the box. You read it, you edit it, you press Post — or you don\'t.'
        : 'AI drafts aren\'t switched on for the platform yet either, so the inbox reply box is a plain reply box for now. When drafts arrive, they\'ll still only ever be drafts.' ?></li>
    <li><strong>Private feedback has no reply channel.</strong> Customers who tell you something privately here didn't open a conversation we can answer — there's no address attached to that feedback — so AI drafts and replies are for Google reviews only. Low private feedback still alerts you straight away.</li>
  </ul>
</div></div>
<?php endif; ?>
