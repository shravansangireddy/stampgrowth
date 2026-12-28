<?php
/** Reviews plans & usage (20261220e). Aggregates and owner-level fields only. */
$t = $totals; $pl = $t['places']; $g = $t['google']; $ai = $t['ai'];
$reviewsRow = null;
foreach ($breakdown as $p) if ($p['slug'] === 'reviews') $reviewsRow = $p;
$query = http_build_query(['plan' => $plan, 'q' => $q, 'status' => $status, 'sort' => $sort]);
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">⭐</span> Reviews plans &amp; usage</h1>
<p class="text-muted">REVIEWS alongside the stamp-card plans, plus what the review side costs to run.
Clicks are Google-link clicks throughout — Google doesn't tell anyone who actually reviewed, and this page
won't pretend otherwise. No customer names, no private feedback text, no review text.</p>

<div class="row g-3">
  <?php $cards = [
    ['REVIEWS shops', $reviewsRow['businesses'] ?? 0, '⭐', ($reviewsRow['trialing'] ?? 0) . ' trialing · ' . ($reviewsRow['paying'] ?? 0) . ' paying'],
    ['REVIEWS MRR', money($reviewsRow['mrr'] ?? 0), '💵', money($reviewsRow['trial_mrr'] ?? 0) . ' in trials'],
    ['REVIEWS → stamp card', $transitions['reviews_upgrades']['total'], '⬆️', $transitions['reviews_upgrades']['last30'] . ' in 30 days'],
    ['Stamp card → REVIEWS', $transitions['into_reviews']['total'], '⬇️', $transitions['into_reviews']['last30'] . ' in 30 days'],
    ['Asks (30 days)', $t['asks_30'], '📣', $t['asks_total'] . ' all time'],
    ['Google clicks (30 days)', $t['clicks_30'], '👆', $t['clicks_total'] . ' all time · clicks, not reviews'],
    ['Private notes (30 days)', $t['feedback_30'], '💬', $t['feedback_low_30'] . ' at 1–3★'],
    ['Alerts (30 days)', $t['alerts']['total_30'], '🔔', $t['alerts']['emailed_30'] . ' emailed · ' . $t['alerts']['open'] . ' still open'],
  ];
  foreach ($cards as [$label, $value, $icon, $sub]): ?>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= $icon ?> <?= e($label) ?></div>
    <div class="fs-3 fw-bold"><?= e($value) ?></div>
    <div class="text-muted small"><?= e($sub) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <h2 class="h5 fw-bold">Plan breakdown</h2>
  <?php \App\Core\View::partial('partials/admin_plan_breakdown', ['breakdown' => $breakdown]); ?>
</div></div>

<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold">Plan moves</h2>
    <?php if ($transitions['counts']): ?>
    <table class="table table-sm align-middle">
      <thead><tr><th>Move</th><th>30 days</th><th>All time</th></tr></thead><tbody>
      <?php foreach ($transitions['counts'] as $type => $c): ?>
      <tr><td><?= e(\App\Services\AdminReviewsService::CHANGE_LABELS[$type] ?? $type) ?></td>
      <td><?= (int)$c['last30'] ?></td><td><?= (int)$c['total'] ?></td></tr>
      <?php endforeach; ?>
      </tbody></table>
    <?php else: ?><p class="text-muted">No plan moves recorded yet.</p><?php endif; ?>
    <p class="text-muted small mb-0">Subscriptions are updated in place, so the previous plan wasn't recorded
    anywhere before build 20261220e. This history starts
    <?= $transitions['tracking_since'] ? e(date('M j, Y', strtotime($transitions['tracking_since']))) : 'with the first move after this build ships' ?>
    — a zero here means "not tracked yet", not "never happened".</p>
    <?php if ($transitions['recent']): ?>
    <hr><h3 class="h6 fw-bold">Latest moves</h3>
    <ul class="list-group list-group-flush small">
      <?php foreach ($transitions['recent'] as $m): ?>
      <li class="list-group-item px-0">
        <a href="/admin/businesses/<?= (int)$m['business_id'] ?>"><?= e($m['business_name']) ?></a>
        <span class="text-muted"><?= e($m['from_slug'] ? strtoupper($m['from_slug']) : '—') ?> → <strong><?= e(strtoupper($m['to_slug'])) ?></strong>
        · <?= e($m['billing_interval'] ?? '') ?> · <?= e($m['source']) ?> · <?= e(date('M j, Y', strtotime($m['created_at']))) ?></span>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
  </div></div></div>

  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold">API cost exposure</h2>
    <table class="table table-sm align-middle mb-2"><tbody>
      <tr><th scope="row">Google Places</th><td><?= $pl['configured'] ? '<span class="badge text-bg-success">configured</span>' : '<span class="badge text-bg-secondary">not configured</span>' ?>
        <?= (int)$pl['calls_30'] ?> calls in 30 days (<?= (int)$pl['failures_30'] ?> failed), <?= (int)$pl['calls_month'] ?> this month</td></tr>
      <tr><th scope="row">Listings tracked</th><td><?= (int)$pl['listings_tracked'] ?> with polling state,
        <?= (int)$pl['listings_failing'] ?> currently failing</td></tr>
      <tr><th scope="row">Snapshots (30 days)</th><td><?= (int)$pl['snapshots_places_30'] ?> from Places,
        <?= (int)$pl['snapshots_manual_30'] ?> typed in by owners</td></tr>
      <tr><th scope="row">Guardrails</th><td>Alert polling caps at <?= (int)$pl['poll_cron_limit'] ?> listings a run
        (about every six hours a listing, with jitter and failure backoff), snapshot refresh at
        <?= (int)$pl['snapshot_cron_limit'] ?> a run, and an owner's "fetch now" is throttled to once every
        <?= (int)$pl['fetch_now_throttle_hours'] ?> hour(s) a listing.</td></tr>
      <tr><th scope="row">Business Profile</th><td><?= $g['configured'] ? '<span class="badge text-bg-success">configured</span>' : '<span class="badge text-bg-secondary">waiting on Google approval</span>' ?>
        <?= (int)$g['connected'] ?> shops connected, <?= (int)$g['revoked'] ?> revoked,
        <?= (int)$g['listings_syncing'] ?> listings syncing, <?= (int)$g['reviews_stored'] ?> Google reviews stored</td></tr>
      <tr><th scope="row">AI reply drafts</th><td><?= $ai['configured'] ? '<span class="badge text-bg-success">configured</span>' : '<span class="badge text-bg-secondary">no AI key</span>' ?>
        <?= (int)$ai['drafts_month'] ?> drafts in <?= e($ai['month']) ?> across <?= (int)$ai['shops_month'] ?> shops,
        <?= (int)$ai['drafts_total'] ?> all time. Allowances: REVIEWS and GROWTH 50 a month, PREMIUM 300.</td></tr>
      <tr><th scope="row">Alerts by type (30 days)</th><td>
        <?php if ($t['alerts']['by_type']): foreach ($t['alerts']['by_type'] as $type => $n): ?>
        <span class="badge text-bg-light"><?= e($type) ?> <?= (int)$n ?></span>
        <?php endforeach; else: ?>None yet.<?php endif; ?></td></tr>
    </tbody></table>
    <p class="text-muted small mb-0">Places calls are counted from build 20261220e
    <?= $pl['since'] ? '(' . e(date('M j, Y', strtotime($pl['since']))) . ' so far)' : '(nothing counted yet)' ?>,
    because nothing counted them before. The counter sits in the one method every Places call goes through —
    alert polling, weekly snapshots and an owner's "fetch now" — and it stores counts only, never Place IDs or
    responses. Google's own console stays the authority on billing.</p>
  </div></div></div>
</div>

<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2 align-items-center">
    <h2 class="h5 fw-bold mb-0">Businesses <?= $plan === 'all' ? '(all plans)' : 'on ' . e(strtoupper($plan)) ?> — <?= count($rows) ?></h2>
    <a class="btn btn-sm btn-outline-primary" href="/admin/reviews.csv?<?= e($query) ?>">⬇️ CSV</a>
  </div>
  <form method="get" class="row g-2 my-3">
    <div class="col-md-3"><label class="form-label small" for="f-plan">Plan</label>
      <select id="f-plan" name="plan" class="form-select">
        <option value="all" <?= $plan === 'all' ? 'selected' : '' ?>>All plans</option>
        <?php foreach ($plans as $p): ?><option value="<?= e($p['slug']) ?>" <?= $plan === $p['slug'] ? 'selected' : '' ?>><?= e($p['name']) ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-md-2"><label class="form-label small" for="f-status">Subscription</label>
      <select id="f-status" name="status" class="form-select">
        <option value="">Any</option>
        <?php foreach (['trialing','active','past_due','read_only','canceled'] as $s): ?>
        <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(str_replace('_', ' ', $s)) ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-md-2"><label class="form-label small" for="f-sort">Sort</label>
      <select id="f-sort" name="sort" class="form-select">
        <?php foreach (['newest' => 'Newest', 'asks' => 'Most asks', 'clicks' => 'Most clicks', 'feedback' => 'Most private notes', 'trial_ends' => 'Trial ending soonest', 'last_activity' => 'Last activity', 'name' => 'Name'] as $k => $label): ?>
        <option value="<?= $k ?>" <?= $sort === $k ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div class="col-md-3"><label class="form-label small" for="f-q">Search</label>
      <input id="f-q" name="q" value="<?= e($q) ?>" class="form-control" placeholder="Name, slug, owner email…"></div>
    <div class="col-md-2 d-flex align-items-end"><button class="btn btn-outline-primary w-100">Apply</button></div>
  </form>
  <?php $stuck = array_filter($rows, fn($r) => ($r['starter_kit']['next']['key'] ?? '') === 'google_link');
        $kitDone = array_filter($rows, fn($r) => !empty($r['starter_kit']['complete'])); ?>
  <?php if ($rows): ?><p class="small text-muted mb-2">Starter kit: <strong><?= count($kitDone) ?> of <?= count($rows) ?></strong> finished setup<?php if ($stuck): ?>, and <strong class="text-danger"><?= count($stuck) ?> <?= count($stuck) === 1 ? 'is' : 'are' ?> still stuck on the Google listing</strong> — that's step one, and nothing else works properly until it's done<?php endif; ?>.</p><?php endif; ?>
  <div class="table-responsive">
  <table class="table table-sm align-middle mb-0">
    <thead><tr><th>Business</th><th>Plan / status</th><th>Location</th><th>Google link</th>
    <th>Asks 30d</th><th>Clicks 30d</th><th>Notes 30d</th><th>Alerts</th><th>Monitoring</th>
    <th>AI drafts</th><th>Starter kit</th><th>Last activity</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><a href="/admin/businesses/<?= (int)$r['id'] ?>"><strong><?= e($r['name']) ?></strong></a>
        <div class="small text-muted"><?= e($r['owner_email']) ?><br>/review/<?= e($r['slug']) ?>
        <?php if ((int)$r['customers_kept'] > 0 && $r['plan_slug'] === 'reviews'): ?><br><span class="badge text-bg-warning"><?= (int)$r['customers_kept'] ?> customers kept, locked</span><?php endif; ?></div></td>
      <td class="small"><strong><?= e($r['plan_name'] ?? '—') ?></strong>
        <span class="badge text-bg-<?= ($r['sub_status'] ?? '') === 'active' ? 'success' : (($r['sub_status'] ?? '') === 'trialing' ? 'info' : 'warning') ?>"><?= e($r['sub_status'] ?? 'none') ?></span>
        <div class="text-muted"><?= e($r['billing_interval'] ?? '') ?>
        <?php if (($r['sub_status'] ?? '') === 'trialing' && $r['trial_ends_at']): ?><br>trial ends <?= e(date('M j, Y', strtotime($r['trial_ends_at']))) ?>
        <?php elseif ($r['current_period_end']): ?><br>period ends <?= e(date('M j, Y', strtotime($r['current_period_end']))) ?><?php endif; ?>
        <?= !empty($r['cancel_at_period_end']) ? '<br><span class="badge text-bg-warning">canceling</span>' : '' ?></div></td>
      <td class="small"><?= (int)$r['locations'] ?><?= $r['location_names'] ? '<div class="text-muted">' . e($r['location_names']) . '</div>' : '' ?></td>
      <td class="small"><?= !empty($r['place_id_set']) ? '✅ Place ID' : (!empty($r['review_link_set']) ? '🔗 link only' : '<span class="text-danger">not set</span>') ?></td>
      <td><?= (int)$r['asks_30'] ?></td>
      <td><?= (int)$r['clicks_30'] ?><?= $r['click_rate_30'] !== null ? '<div class="small text-muted">' . e($r['click_rate_30']) . '%</div>' : '' ?></td>
      <td><?= (int)$r['feedback_30'] ?></td>
      <td class="small"><?= (int)$r['alerts_open'] ?> open<div class="text-muted"><?= $r['alerts_on'] ? e(str_replace('_', ' ', $r['alert_delivery'])) : 'email off' ?></div></td>
      <td class="small"><?= $r['google_status'] ? e($r['google_status']) : '<span class="text-muted">not connected</span>' ?>
        <?php if ($r['last_polled_at']): ?><div class="text-muted">polled <?= e(date('M j, g:i a', strtotime($r['last_polled_at']))) ?><?= (int)$r['poll_failures'] ? ' · ' . (int)$r['poll_failures'] . ' failures' : '' ?></div><?php endif; ?></td>
      <td><?= (int)$r['ai_limit'] > 0 ? (int)$r['ai_used'] . ' / ' . (int)$r['ai_limit'] : '<span class="text-muted">—</span>' ?></td>
      <td class="small"><?php $k = $r['starter_kit'] ?? null; if ($k): ?>
        <strong><?= (int)$k['done'] ?>/<?= (int)$k['total'] ?></strong>
        <div class="progress my-1" style="height:6px;min-width:90px"><div class="progress-bar <?= $k['complete'] ? 'bg-success' : (($k['next']['key'] ?? '') === 'google_link' ? 'bg-danger' : 'bg-warning') ?>" style="width:<?= (int)$k['percent'] ?>%"></div></div>
        <div class="text-muted"><?= $k['complete'] ? 'setup complete' : 'next: ' . e($k['next']['label']) ?>
        <?= !empty($r['kit_dismissed_at']) && !$k['complete'] ? '<br><span class="badge text-bg-secondary">kit dismissed</span>' : '' ?>
        <br><?= $k['milestone']['done'] ? '🎉 first click/note' : 'no click or note yet' ?></div>
        <?php else: ?><span class="text-muted">—</span><?php endif; ?></td>
      <td class="small"><?= $r['last_activity'] ? e(time_ago($r['last_activity'])) : '<span class="text-muted">nothing yet</span>' ?></td>
    </tr>
    <?php endforeach; ?>
    <?php if (!$rows): ?><tr><td colspan="12" class="text-muted">No businesses match. A REVIEWS shop appears here as soon as its trial subscription exists.</td></tr><?php endif; ?>
    </tbody>
  </table>
  </div>
  <p class="text-muted small mt-2 mb-0">"Link only" means the shop can ask for reviews but Places checks and
  listing matching need a Place ID. Alerts show the default (instant email) for shops that haven't saved
  preferences, because that's what they'd actually get. The starter-kit column reads the same state the owner
  sees, so a red bar stuck on "Connect your Google listing" is a shop whose printed card would have no Google
  button — worth a personal email before its trial runs down.</p>
</div></div>
