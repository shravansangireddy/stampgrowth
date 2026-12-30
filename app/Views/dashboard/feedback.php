<?php
use App\Services\ReviewAnalyticsService;

$stats = $reviewStats ?? ['recent' => []];
$recent = $stats['recent'] ?? [];
$a = $analytics ?? [];
$range = $range ?? '30';
$advanced = !empty($advanced);
$fb = $a['feedback'] ?? ['submitted' => 0, 'with_comment' => 0, 'avg_rating' => null,
                         'handled' => null, 'unhandled' => null, 'response' => null];
$pct = fn($v) => $v === null ? '—'
    : rtrim(rtrim(number_format((float)$v, 1, '.', ''), '0'), '.') . '%';
$rangeLinks = ['7' => '7 days', '30' => '30 days', '90' => '90 days', 'all' => 'All time'];
$statusBadge = function (array $r): string {
    if (!empty($r['clicked_at'])) return '<span class="badge text-bg-success">opened Google ' . e(date('M j', strtotime($r['clicked_at']))) . '</span>';
    if (!empty($r['dismissed_at'])) return '<span class="badge text-bg-secondary">dismissed ' . e(date('M j', strtotime($r['dismissed_at']))) . '</span>';
    if (!empty($r['shown_at'])) return '<span class="badge text-bg-light">shown in wallet</span>';
    return '<span class="badge text-bg-light">asked</span>';
};
// handled_at arrives with migration 012; before that the column simply
// isn't in the row, and a button that can't work shouldn't be offered.
$canHandle = $feedback && array_key_exists('handled_at', $feedback[0]);
$hasLoyalty = !isset($hasLoyalty) || !empty($hasLoyalty);
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">⭐</span> Reviews &amp; feedback</h1>
<?php if ($hasLoyalty): ?>
<p class="text-muted">StampGrowth asks your regulars for a Google review at the moments that make sense — after a
reward, and at stamp milestones — and asks <strong>everyone the same way, whatever rating they leave here</strong>.
We never screen out unhappy customers and nothing is offered in exchange for a review, because Google bans both
and customers can smell them. Private comments still come straight to you, and a 1–3★ rating still alerts you.</p>
<?php else: ?>
<p class="text-muted">Your review page, counter QR, posters and receipt link ask <strong>everyone the same way,
whatever rating they leave here</strong>. We never screen out unhappy customers and nothing is offered in exchange
for a review, because Google bans both and customers can smell them. Private comments come straight to you, and a
1–3★ rating alerts you. You're on REVIEWS, so there's no stamp card underneath this — the asks come from the
places you put the link, which is exactly what the breakdowns below measure.</p>
<?php endif; ?>

<div class="d-flex flex-wrap gap-2 mb-3">
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-materials">🖨️ Review materials (QR posters &amp; cards)</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-nfc">📲 NFC cards &amp; listing snapshots</a>
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-alerts">🔔 Review alerts</a>
  <?php if (!empty($publicReviewUrl)): ?>
  <a class="btn btn-outline-secondary btn-sm" href="<?= e($publicReviewUrl) ?>" target="_blank" rel="noopener">See your public review page</a>
  <?php endif; ?>
</div>

<?php if (!$googleReviewUrl): ?>
<div class="alert alert-warning"><strong>No Google review link yet, so nobody is being asked.</strong>
Add your Google Business Profile review link or Place ID in the settings below and the asks start on their own.</div>
<?php elseif (empty($business['review_enabled']) && isset($business['review_enabled'])): ?>
<div class="alert alert-light border">Review asks are <strong>switched off</strong> right now. Your link is saved; turn asks back on below whenever you like.</div>
<?php endif; ?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
  <h2 class="h5 fw-bold mb-0">How asks are doing — <?= e($a['range_label'] ?? 'the last 30 days') ?></h2>
  <div class="btn-group btn-group-sm" role="group" aria-label="Date range">
    <?php foreach ($rangeLinks as $key => $label): ?>
    <a class="btn btn-outline-secondary<?= $range === $key ? ' active' : '' ?>"
       href="/dashboard/feedback?range=<?= e($key) ?>"
       <?= $range === $key ? 'aria-current="true"' : '' ?>><?= e($label) ?></a>
    <?php endforeach; ?>
  </div>
</div>

<div class="row g-3 mb-2">
  <?php foreach ([
      ['Review asks', (int)($a['asks'] ?? 0)],
      ['Google link clicks', (int)($a['clicks'] ?? 0)],
      ['Click rate', $pct($a['click_rate'] ?? null)],
      ['Dismissed', (int)($a['dismissed'] ?? 0)],
      ['Private feedback', (int)$fb['submitted']],
      ['Average rating', $fb['avg_rating'] === null ? '—' : $fb['avg_rating'] . ' ★'],
  ] as [$label, $value]): ?>
  <div class="col-6 col-lg-2"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= e($label) ?></div>
    <div class="fs-3 fw-bold"><?= e($value) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>
<p class="text-muted small"><strong>Clicks are not reviews.</strong> We count the moment someone opens your Google
review link, and that is where our knowledge stops — Google does not tell StampGrowth, or anyone else, who
actually finished writing one. Your Google Business Profile is the only place the real reviews show up.
Asks are counted on the day we asked, so the click rate always describes one group of people rather than
mixing this week's clicks into last month's asks.</p>

<?php if (!$advanced): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">The deeper numbers are on GROWTH and PREMIUM</h2>
  <p class="text-muted small">REVIEWS has them too, but that plan is reviews only and has no stamp card, so GROWTH is the one that keeps your card.</p>
  <p class="text-muted">Everything above stays yours on every plan, and so does the asking itself — we won't
  charge you to find out whether the thing works. What advanced statistics add is the <em>where</em> and the
  <em>why</em>: which trigger earns the clicks, whether the counter QR code beats the NFC card, how each
  location is doing, how fast you answer private comments, whether people who opened the Google link tend to
  come back, who joined after the review page, and a CSV of everyone you asked.</p>
  <p class="text-muted small">No blurred-out fake numbers here. If those breakdowns would change a decision
  you'd actually make, the upgrade is probably worth it; if you're a single shop with one QR code, the numbers
  above may honestly be all you need.</p>
  <a class="btn btn-primary btn-sm" href="/dashboard/upgrade?feature=review_analytics">See what GROWTH includes</a>
</div></div>
<?php else: ?>

<?php
$panels = [
    ['title' => 'By trigger', 'rows' => $a['by_trigger'] ?? [], 'dismissed' => true,
     'blurb' => 'What caused the ask. Reward moments usually earn the most clicks, because the customer has just been handed something free.',
     'empty' => 'No asks in this range yet.'],
    ['title' => 'Review-page scans by source', 'rows' => $a['by_source'] ?? [], 'dismissed' => false,
     'blurb' => 'Visits to your public review page, grouped by what people scanned or tapped. Refreshes and repeat taps from the same phone are folded together, so this counts visits rather than raw scans, and they\'re usually anonymous — a counter card doesn\'t know who\'s holding the phone.',
     'empty' => 'No review-page visits in this range yet. Print a counter card or tap an NFC card to start this column.'],
    ['title' => 'By channel', 'rows' => $a['by_channel'] ?? [], 'dismissed' => false,
     'blurb' => 'Where the ask reached the customer.',
     'empty' => 'No asks in this range yet.'],
    ['title' => 'By location', 'rows' => $a['by_location'] ?? [], 'dismissed' => false,
     'blurb' => 'Asks sent to each location\'s Google listing. "No location recorded" covers your business-level listing and locations you\'ve since deleted — we keep the history rather than rewriting it.',
     'empty' => 'No asks in this range yet.'],
];
?>
<div class="row g-3 mb-3">
  <?php foreach ($panels as $panel): ?>
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h3 class="h6 fw-bold"><?= e($panel['title']) ?></h3>
    <p class="text-muted small"><?= e($panel['blurb']) ?></p>
    <?php if ($panel['rows']): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th></th><th class="text-end">Asks</th><th class="text-end">Clicks</th>
        <?php if ($panel['dismissed']): ?><th class="text-end">Dismissed</th><?php endif; ?>
        <th class="text-end">Click rate</th></tr></thead><tbody>
      <?php foreach ($panel['rows'] as $r): ?><tr>
        <td><?= e($r['label']) ?></td>
        <td class="text-end"><?= (int)$r['asks'] ?></td>
        <td class="text-end"><?= (int)$r['clicks'] ?></td>
        <?php if ($panel['dismissed']): ?><td class="text-end"><?= (int)($r['dismissed'] ?? 0) ?></td><?php endif; ?>
        <td class="text-end"><?= e($pct($r['click_rate'])) ?></td>
      </tr><?php endforeach; ?>
      </tbody></table></div>
    <?php else: ?><p class="text-muted small mb-0"><?= e($panel['empty']) ?></p><?php endif; ?>
  </div></div></div>
  <?php endforeach; ?>

  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h3 class="h6 fw-bold">Private feedback &amp; your response time</h3>
    <p class="text-muted small"><?= (int)$fb['submitted'] ?> private rating<?= (int)$fb['submitted'] === 1 ? '' : 's' ?>
      in this range, <?= (int)$fb['with_comment'] ?> with a written comment. Mark a comment handled below once
      you've dealt with it and this panel learns how long people actually wait.</p>
    <?php if ($fb['handled'] === null): ?>
      <p class="text-muted small mb-0">Response time needs a database update that hasn't run yet, so there's
      nothing honest to show here. The rest of this page is unaffected.</p>
    <?php elseif (empty($fb['response']['count'])): ?>
      <p class="text-muted small mb-0">Nothing marked handled in this range yet
      (<?= (int)$fb['unhandled'] ?> waiting). Handle one below and a real number appears — we'd rather show
      you a blank than a flattering guess.</p>
    <?php else: ?>
      <div class="row text-center">
        <div class="col-4"><div class="fs-4 fw-bold"><?= e($fb['response']['median_label']) ?></div>
          <div class="text-muted small">typical (median)</div></div>
        <div class="col-4"><div class="fs-4 fw-bold"><?= e($fb['response']['avg_label']) ?></div>
          <div class="text-muted small">average</div></div>
        <div class="col-4"><div class="fs-4 fw-bold"><?= (int)$fb['unhandled'] ?></div>
          <div class="text-muted small">still waiting</div></div>
      </div>
      <p class="text-muted small mt-2 mb-0">Based on <?= (int)$fb['response']['count'] ?> handled comment<?= (int)$fb['response']['count'] === 1 ? '' : 's' ?>.
      We lead with the median because one comment you got to three weeks later would make an average lie
      about your typical day.</p>
    <?php endif; ?>
  </div></div></div>

  <?php if ($hasLoyalty): ?>
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h3 class="h6 fw-bold">Joined after visiting the review page</h3>
    <?php $joins = $a['joins'] ?? ['total' => 0, 'by_source' => []]; ?>
    <div class="fs-3 fw-bold"><?= (int)$joins['total'] ?></div>
    <p class="text-muted small">That's the whole claim, and it's worth being precise about: these people opened
    your review page and then joined the stamp card. We don't know whether they left a review on the way, and
    anyone who tells you they can measure that is guessing.</p>
    <?php if ($joins['by_source']): ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($joins['by_source'] as $j): ?>
      <li class="list-group-item px-0 d-flex justify-content-between">
        <span><?= e($j['label']) ?></span><strong><?= (int)$j['joins'] ?></strong></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><p class="text-muted small mb-0">Nobody yet in this range. The review page offers the stamp
    card after the Google button, never instead of it and never in exchange for a review.</p><?php endif; ?>
  </div></div></div>
  <?php endif; ?>
</div>

<?php if ($hasLoyalty): $c = $a['correlation'] ?? null; ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h3 class="h6 fw-bold">Do people who open the Google link come back more often?</h3>
  <?php if (!$c): ?>
    <p class="text-muted small mb-0">Not available yet — this needs review asks on record.</p>
  <?php elseif ($c['suppressed']): ?>
    <p class="text-muted small">So far in this range, <?= (int)$c['clicked']['sample'] ?> customer<?= (int)$c['clicked']['sample'] === 1 ? '' : 's' ?>
    opened the Google link and <?= (int)$c['asked_not_clicked']['sample'] ?> were asked and didn't.</p>
    <p class="text-muted small mb-0"><?= e($c['suppressed_reason']) ?> Try a longer range, or give it a few
    more weeks of asks.</p>
  <?php else: ?>
    <div class="table-responsive"><table class="table table-sm align-middle">
      <thead><tr><th></th><th class="text-end">Customers</th>
        <th class="text-end">Came back within <?= (int)$c['window_days'] ?> days</th>
        <th class="text-end">Return rate</th><th class="text-end">Visit stamps after, each</th></tr></thead><tbody>
      <?php foreach (['Opened the Google link' => $c['clicked'], 'Asked, didn\'t open it' => $c['asked_not_clicked']] as $label => $g): ?>
      <tr><td><?= e($label) ?></td>
        <td class="text-end"><?= (int)$g['sample'] ?></td>
        <td class="text-end"><?= (int)$g['returned'] ?></td>
        <td class="text-end"><?= e($pct($g['return_rate'])) ?></td>
        <td class="text-end"><?= e($g['avg_stamps_after'] ?? '—') ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <p class="small">That's a difference of <strong><?= e(abs((float)$c['difference_points'])) ?> percentage
    points</strong> <?= $c['difference_points'] >= 0 ? 'in favour of the people who opened the link' : 'against the people who opened the link' ?>.
    One row per customer, counted from their first ask in this range, and only real visit stamps count as
    coming back — welcome and birthday bonuses don't prove anyone walked in.
    <?php if ($c['window_incomplete']): ?>Some of these asks are recent enough that they haven't had their
    full <?= (int)$c['window_days'] ?> days yet, so both return rates will creep up as the window fills in.<?php endif; ?></p>
  <?php endif; ?>
  <?php if ($c): ?><p class="text-muted small mb-0"><strong>Correlation, not causation.</strong> <?= e($c['caveat']) ?></p><?php endif; ?>
</div></div>
<?php endif; ?>

<div class="d-flex flex-wrap align-items-center gap-2 mb-3">
  <a class="btn btn-outline-primary btn-sm" href="/dashboard/feedback/export.csv?range=<?= e($range) ?>">
    ⬇️ <?= $hasLoyalty ? 'Download the customers you asked (CSV)' : 'Download your review asks (CSV)' ?></a>
  <span class="text-muted small"><?php if ($hasLoyalty): ?>Name, email, phone, trigger, source, location, when we asked and when they
  opened the Google link, for <?= e($a['range_label'] ?? 'this range') ?>. Anonymous review-page scans aren't
  rows, because there's no customer behind them, and the file never calls anyone a reviewer.
  <?php else: ?>Every ask for <?= e($a['range_label'] ?? 'this range') ?> — trigger, source, location, when
  someone was asked, whether they opened the Google link, and whether a private note came with it. Nobody is
  named in the file, because your review page doesn't ask who anyone is, and it never calls anyone a reviewer.<?php endif; ?></span>
</div>
<?php endif; ?>

<div class="row g-3">
<div class="col-lg-7">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h5 fw-bold">Recent review asks</h2>
    <p class="text-muted small">The latest asks whatever range you've picked above.</p>
    <?php if ($recent): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Asked</th><th>Customer</th><th>Why</th><th>Location</th><th>What happened</th></tr></thead><tbody>
      <?php foreach ($recent as $r): ?><tr>
        <td><?= e(!empty($r['created_at']) ? time_ago($r['created_at']) : '—') ?></td>
        <td><?= e($r['customer_name'] ?? (($r['trigger_type'] ?? '') === 'public_page' ? 'Review-page visitor' : '—')) ?></td>
        <td><?= e(ReviewAnalyticsService::triggerLabel($r['trigger_type'] ?? null)) ?><?php
            if (!empty($r['source'])): ?> <span class="text-muted small">(<?= e(ReviewAnalyticsService::sourceLabel($r['source'])) ?>)</span><?php endif; ?></td>
        <td><?= e($r['location_name'] ?? '—') ?></td>
        <td><?= $statusBadge($r) ?></td>
      </tr><?php endforeach; ?>
      </tbody></table></div>
    <?php else: ?><p class="text-muted mb-0">No asks yet. The first one goes out when a customer redeems a reward
      or reaches a stamp milestone — as long as your Google link is set and asks are on.<?php if (!$hasLoyalty): ?> For your shop that means the first scan of a counter QR, poster or receipt link.<?php endif; ?></p><?php endif; ?>
  </div></div>

  <div class="card border-0 shadow-sm"><div class="card-body">
    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3">
      <h2 class="h5 fw-bold mb-0">Private feedback</h2>
      <?php
      $lowUnanswered = 0;
      try {
          $lr = \App\Services\ReviewInsightsService::lowRatingAlert((int)$business['id']);
          $lowUnanswered = $lr['unanswered'];
      } catch (\Throwable $e) {}
      if ($lowUnanswered > 0): ?>
      <span class="badge text-bg-danger fs-6"><?= $lowUnanswered ?> need<?= $lowUnanswered === 1 ? 's' : '' ?> reply</span>
      <?php endif; ?>
    </div>
    <p class="text-muted small">Ratings and comments customers left for you alone, latest first. The comment is
    private at every rating, and leaving one never took the Google option away from them.</p>
    <?php if ($feedback): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>When</th><th>Customer</th><th>Rating</th><th>Comment (private)</th>
        <?php if ($canHandle): ?><th></th><?php endif; ?></tr></thead><tbody>
      <?php foreach ($feedback as $f): ?><tr>
        <td class="text-nowrap"><?= e(time_ago($f['submitted_at'])) ?></td>
        <td><?= e($f['customer_name'] ?? '—') ?><?php if (!empty($f['location_name'])): ?>
          <br><span class="text-muted small"><?= e($f['location_name']) ?></span><?php endif; ?></td>
        <td class="text-nowrap"><?= str_repeat('★', (int)$f['rating']) ?><?= str_repeat('☆', 5 - (int)$f['rating']) ?>
          <?php if ((int)$f['rating'] <= 3 && !empty($f['handled_at'])): ?>
            <span class="badge text-bg-success">handled</span>
          <?php elseif ((int)$f['rating'] <= 3): ?>
            <div class="mt-1">
              <span class="badge text-bg-danger">needs reply</span>
              <div class="alert alert-danger p-2 mt-1 mb-0 small" style="max-width:280px">
                <strong>Silence is a reply.</strong> 97% of prospects read your reply before deciding. Every day this sits, you're paying for it.
              </div>
            </div>
          <?php endif; ?></td>
        <td><?= e($f['comment'] ?: '—') ?></td>
        <?php if ($canHandle): ?><td class="text-end text-nowrap">
          <?php if (!empty($f['handled_at'])): ?>
            <span class="badge text-bg-light">handled <?= e(date('M j', strtotime($f['handled_at']))) ?></span>
          <?php else: ?>
            <form method="post" action="/dashboard/feedback/<?= (int)$f['id'] ?>/handled" class="d-inline">
              <?= csrf_field() ?>
              <input type="hidden" name="range" value="<?= e($range) ?>">
              <button class="btn btn-sm btn-outline-secondary">Mark handled</button>
            </form>
          <?php endif; ?>
        </td><?php endif; ?>
      </tr><?php endforeach; ?>
      </tbody></table></div>
    <?php else: ?><p class="text-muted mb-0">No feedback yet — it arrives when someone leaves a private note on your review page<?= $hasLoyalty ? ' or after a reward redemption' : '' ?>.</p><?php endif; ?>
  </div></div>
</div>

<div class="col-lg-5">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h5 fw-bold">Review ask settings</h2>
    <p class="text-muted small">Included on every plan.</p>
    <form method="post" action="/dashboard/feedback/settings">
      <?= csrf_field() ?>
      <div class="form-check form-switch mb-3">
        <input class="form-check-input" type="checkbox" name="review_enabled" value="1" id="review-enabled"
               <?= !isset($business['review_enabled']) || $business['review_enabled'] ? 'checked' : '' ?>>
        <label class="form-check-label" for="review-enabled">Ask customers for Google reviews</label>
      </div>
      <?php if ($hasLoyalty): ?>
      <div class="mb-3"><label class="form-label small" for="cooldown">Wait this many days before asking the same customer again</label>
        <input id="cooldown" name="review_cooldown_days" type="number" min="0" max="365" class="form-control"
               value="<?= (int)($business['review_cooldown_days'] ?? 90) ?>">
        <div class="form-text">90 days is a good default. Clicked, dismissed or ignored — every ask counts, so nobody gets nagged. 0 removes the wait entirely, which we don't recommend.</div></div>
      <div class="mb-3"><label class="form-label small" for="milestone">Also ask every this many lifetime stamps</label>
        <input id="milestone" name="review_milestone_stamps" type="number" min="0" max="100" class="form-control"
               value="<?= (int)($business['review_milestone_stamps'] ?? 5) ?>">
        <div class="form-text">5 means at 5, 10, 15 stamps and so on, still subject to the wait above. 0 turns milestone asks off; reward asks keep working.</div></div>
      <?php else: ?>
      <input type="hidden" name="review_cooldown_days" value="<?= (int)($business['review_cooldown_days'] ?? 90) ?>">
      <input type="hidden" name="review_milestone_stamps" value="<?= (int)($business['review_milestone_stamps'] ?? 5) ?>">
      <p class="text-muted small">The switch above governs asks to known members, which a reviews-only shop
      doesn't have. Your public review page stays open either way, and repeat taps from the same phone are
      folded together so the counts stay honest.</p>
      <?php endif; ?>
      <hr>
      <div class="mb-2"><label class="form-label small">Your Google review link</label>
        <input name="google_review_url" class="form-control" value="<?= e($business['google_review_url'] ?? '') ?>" placeholder="https://g.page/r/…/review" aria-label="Your Google review link">
        <div class="form-text">From Google Business Profile → “Ask for reviews”. Google links only, so a typo can't send customers somewhere odd.</div></div>
      <div class="mb-3"><label class="form-label small">Google Place ID (optional)</label>
        <input name="google_place_id" class="form-control" value="<?= e($business['google_place_id'] ?? '') ?>" placeholder="ChIJ…" aria-label="Google Place ID (optional)">
        <div class="form-text">When both are set we use the Place ID, because we can check its shape; the link above is the fallback.</div></div>
      <button class="btn btn-primary">Save review settings</button>
      <?php if ($googleReviewUrl): ?>
      <a class="btn btn-outline-secondary" href="<?= e($googleReviewUrl) ?>" target="_blank" rel="noopener">Test my Google link</a>
      <div class="form-text mt-2">The test opens Google directly and isn't counted as a customer click.</div>
      <?php endif; ?>
    </form>
  </div></div>

  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5 fw-bold">Link by location</h2>
    <p class="text-muted small">Customers are sent to the Google listing for the location they visited. Locations without their own link use the business link above.</p>
    <?php if (!empty($locations)): ?>
    <ul class="list-group list-group-flush">
      <?php foreach ($locations as $loc): ?>
      <li class="list-group-item px-0 d-flex justify-content-between align-items-start gap-2">
        <span><strong><?= e($loc['name']) ?></strong><br>
          <span class="text-muted small"><?php if (!empty($loc['google_review_url']) || !empty($loc['google_place_id'])): ?>Its own Google listing
          <?php elseif (!empty($loc['effective_review_url'])): ?>Using the business link
          <?php else: ?>No Google link yet<?php endif; ?></span></span>
        <?php if (!empty($loc['effective_review_url'])): ?>
        <a class="btn btn-sm btn-outline-secondary text-nowrap" href="<?= e($loc['effective_review_url']) ?>" target="_blank" rel="noopener">Test</a>
        <?php endif; ?>
      </li>
      <?php endforeach; ?>
    </ul>
    <?php endif; ?>
    <a class="btn btn-outline-primary btn-sm mt-2" href="/dashboard/locations">Edit location links</a>
  </div></div>
</div>
</div>
