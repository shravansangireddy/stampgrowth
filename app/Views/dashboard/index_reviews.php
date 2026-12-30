<?php
/** REVIEWS dashboard home (20261220e). Asks, clicks, notes, alerts, listing.
 *  Clicks are clicks throughout — Google doesn't tell us who reviewed. */
$clickRate30 = $last30['asks'] > 0 ? round($last30['clicks'] / $last30['asks'] * 100, 1) : 0.0;
?>
<?php if (!empty($announcement)): ?>
<div class="alert alert-info"><strong><?= e($announcement['title']) ?></strong> — <?= e($announcement['body']) ?></div>
<?php endif; ?>
<?php if ($subscription): ?>
<div class="alert <?= $subscription['status'] === 'past_due' ? 'alert-warning' : 'alert-light border' ?>">
  Plan: <strong><?= e($subscription['plan_name']) ?></strong> (reviews only, one location) · Status: <strong><?= e(ucfirst(str_replace('_',' ',$subscription['status']))) ?></strong>
  <?php if ($subscription['status'] === 'trialing'): ?>· Trial ends <?= e(date('M j, Y', strtotime($subscription['trial_ends_at']))) ?>
    <?php if (!empty($subscription['card_last4'])): ?>· <?= e($subscription['card_brand'] ?? 'Card') ?> •••• <?= e($subscription['card_last4']) ?> charged then — <a href="/dashboard/billing">billing</a>
    <?php else: ?>— <a href="/dashboard/billing/payment-method">add payment method</a> (charged only after trial)<?php endif; ?><?php endif; ?>
  <?php if ($subscription['status'] === 'past_due'): ?>· Payment failed, grace until <?= e($subscription['grace_ends_at']) ?> — <a href="/dashboard/billing">update billing</a><?php endif; ?>
  <span class="float-end text-muted small">Locations <?= (int)$usage['locations_used'] ?>/<?= (int)$usage['plan']['max_locations'] ?></span>
</div>
<?php endif; ?>
<h1 class="h3 fw-bold mb-3">Your reviews</h1>
<?php if (!empty($checklist) && !$checklist['complete']): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <strong><span aria-hidden="true">🧰</span> Starter kit — <?= (int)$checklist['done'] ?>/<?= (int)$checklist['total'] ?> done</strong>
    <a href="/dashboard/starter-kit">Finish setup</a>
  </div>
  <div class="progress mt-2" style="height:14px" role="progressbar" aria-label="Starter kit progress" aria-valuemin="0" aria-valuemax="<?= (int)$checklist['total'] ?>" aria-valuenow="<?= (int)$checklist['done'] ?>"><div class="progress-bar bg-success" style="width:<?= (int)$checklist['percent'] ?>%"></div></div>
  <div class="d-flex gap-3 flex-wrap mt-2 small">
    <?php foreach ($checklist['items'] as $item): ?>
    <span><span aria-hidden="true"><?= $item['done'] ? '✅' : '⬜' ?></span><span class="visually-hidden"><?= $item['done'] ? 'Done:' : 'Not done:' ?></span> <?php if (!$item['done']): ?><a href="<?= e($item['href']) ?>"><?= e($item['label']) ?></a><?php else: ?><?= e($item['label']) ?><?php endif; ?></span>
    <?php endforeach; ?>
  </div>
</div></div>
<?php endif; ?>

<div class="row g-3">
  <?php $cards = [
    ['Asks (30 days)', $last30['asks'], '⭐', 'Times someone was asked'],
    ['Google link clicks (30 days)', $last30['clicks'], '👆', 'Clicks, not reviews'],
    ['Click rate (30 days)', $clickRate30 . '%', '📈', 'Share who opened Google'],
    ['Private notes', (int)$feedback['submitted'], '💬', (int)$feedback['low'] . ' at 1–3★'],
    ['Open alerts', (int)$alerts['open_new'], '🔔', (int)$alerts['open_snoozed'] . ' snoozed'],
    ['Asks all time', (int)$stats['requests'], '🗓️', (int)$stats['clicks'] . ' clicks all time'],
  ];
  foreach ($cards as [$label, $value, $icon, $sub]): ?>
  <div class="col-6 col-lg-2"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= $icon ?> <?= e($label) ?></div>
    <div class="fs-3 fw-bold"><?= e($value) ?></div>
    <div class="text-muted small"><?= e($sub) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3 mt-1">
  <?php
  $ins = $insights ?? ['asks_this_month'=>0,'asks_trend'=>0,'clicks_this_month'=>0,'clicks_trend'=>0,'last_7d_asks'=>0,'last_7d_clicks'=>0];
  $ia = $intel ?? ['avg_rating_30d'=>0,'rating_trend'=>0,'five_star_rate'=>0,'response_rate'=>0,'response_rate_label'=>'0/0','best_day'=>'','best_day_pct'=>0,'peak_month'=>'','peak_month_asks'=>0,'total_feedback'=>0,'review_streak'=>0];
  ?>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small">📊 Asks this month</div>
    <div class="fs-4 fw-bold"><?= (int)$ins['asks_this_month'] ?></div>
    <div class="small <?= $ins['asks_trend'] >= 0 ? 'text-success' : 'text-danger' ?>">
      <?= $ins['asks_trend'] >= 0 ? '↗' : '↘' ?> <?= abs($ins['asks_trend']) ?>% vs last month
    </div>
  </div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small">👆 Clicks this month</div>
    <div class="fs-4 fw-bold"><?= (int)$ins['clicks_this_month'] ?></div>
    <div class="small <?= $ins['clicks_trend'] >= 0 ? 'text-success' : 'text-danger' ?>">
      <?= $ins['clicks_trend'] >= 0 ? '↗' : '↘' ?> <?= abs($ins['clicks_trend']) ?>% vs last month
    </div>
  </div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small">⭐ Avg rating (30d)</div>
    <div class="fs-4 fw-bold"><?= $ia['avg_rating_30d'] > 0 ? e(number_format($ia['avg_rating_30d'],1)) : '—' ?></div>
    <div class="small <?= $ia['rating_trend'] >= 0 ? 'text-success' : 'text-danger' ?>">
      <?= $ia['rating_trend'] != 0 ? ($ia['rating_trend'] > 0 ? '↗ +' : '↘ ') . e(number_format($ia['rating_trend'],1)) . ' from previous' : 'No change' ?>
    </div>
  </div></div></div>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small">🔥 Review streak</div>
    <div class="fs-4 fw-bold"><?= (int)$ia['review_streak'] ?> days</div>
    <div class="small text-muted">Consecutive days with activity</div>
  </div></div></div>
</div>

<?php if (!empty($lowAlert) && $lowAlert['unanswered'] > 0): ?>
<div class="row g-3 mt-1">
  <div class="col-12"><div class="card border-danger shadow-sm"><div class="card-body">
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
      <div>
        <h2 class="h5 fw-bold text-danger mb-1">⚠️ <?= (int)$lowAlert['unanswered'] ?> unanswered low rating<?= $lowAlert['unanswered'] !== 1 ? 's' : '' ?></h2>
        <p class="mb-1 small">Latest: <?= $lowAlert['latest_at'] ? e(date('M j, g:i a', strtotime($lowAlert['latest_at']))) : 'never' ?> ·
          <?= (int)$lowAlert['one_star'] ?> at 1★ · <?= $lowAlert['responded_pct'] ?>% responded overall</p>
        <p class="mb-0 small text-muted">
          <strong>Silence is a reply — and it's the wrong one.</strong>
          97% of prospects read your reply before deciding. ~1 in 3 upset reviewers update the score after a good reply.
          Every day this sits, you're paying for it.
        </p>
      </div>
      <a href="/dashboard/feedback?filter=low" class="btn btn-danger btn-sm">Reply now</a>
    </div>
  </div></div></div>
</div>
<?php endif; ?>

<?php if ($ia['total_feedback'] > 0 || $ins['asks_this_month'] > 0): ?>
<div class="row g-3 mt-1">
  <div class="col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small">⭐ 5-star rate</div>
    <div class="fs-3 fw-bold"><?= (int)$ia['five_star_rate'] ?>%</div>
    <div class="small text-success">Excellent — top tier performance</div>
  </div></div></div>
  <div class="col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small">💬 Response rate</div>
    <div class="fs-3 fw-bold"><?= (int)$ia['response_rate'] ?>%</div>
    <div class="small text-muted"><?= e($ia['response_rate_label']) ?> responded</div>
  </div></div></div>
  <div class="col-lg-4"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <?php if ($ia['best_day']): ?>
    <div class="text-muted small">📅 Best day for feedback</div>
    <div class="fs-5 fw-bold"><?= e($ia['best_day']) ?></div>
    <div class="small text-muted"><?= (int)$ia['best_day_pct'] ?>% of all private notes</div>
    <?php else: ?>
    <div class="text-muted small">📅 Peak month</div>
    <div class="fs-5 fw-bold"><?= e($ia['peak_month'] ?: '—') ?></div>
    <div class="small text-muted"><?= (int)$ia['peak_month_asks'] ?> asks<?= $ia['peak_month_avg'] > 0 ? ' (avg ' . e(number_format($ia['peak_month_avg'],1)) . '/mo)' : '' ?></div>
    <?php endif; ?>
  </div></div></div>
</div>
<?php endif; ?>

<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold">Your review page</h2>
    <?php if (!empty($reviewUrl)): ?>
    <p class="mb-2"><span class="badge text-bg-success">Google review link set</span>
      <span class="text-muted small">Everyone sees the same Google link, whatever rating they leave here.</span></p>
    <?php else: ?>
    <p class="mb-2"><span class="badge text-bg-warning">No Google review link yet</span>
      <span class="text-muted small">Add your Google review link or Place ID on <a href="/dashboard/feedback">Reviews &amp; feedback</a>. Until then the page can only take private notes.</span></p>
    <?php endif; ?>
    <p class="small mb-3"><a href="<?= e($publicUrl) ?>" target="_blank" rel="noopener"><?= e($publicUrl) ?></a></p>
    <div class="d-flex flex-wrap gap-2">
      <a class="btn btn-primary btn-sm" href="/dashboard/review-materials">🖨️ QR, posters &amp; receipt copy</a>
      <a class="btn btn-outline-primary btn-sm" href="/dashboard/review-nfc">📲 NFC tag instructions</a>
      <a class="btn btn-outline-secondary btn-sm" href="/dashboard/feedback">📊 Analytics &amp; private notes</a>
    </div>
  </div></div></div>

  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold">Your Google listing</h2>
    <?php if ($snapshots): ?>
      <?php foreach ($snapshots as $s): ?>
      <p class="mb-1"><strong><?= e($s['location_name'] ?? $business['name']) ?></strong> —
        <?= $s['rating'] !== null ? e(number_format((float)$s['rating'], 1)) . '★' : 'rating unknown' ?>,
        <?= $s['review_count'] !== null ? (int)$s['review_count'] . ' reviews' : 'count unknown' ?>
        <span class="text-muted small">(<?= e($s['source']) ?> snapshot, <?= e(date('M j, Y', strtotime($s['captured_at']))) ?>)</span></p>
      <?php endforeach; ?>
    <?php else: ?>
      <p class="text-muted small">No listing snapshot yet. <a href="/dashboard/review-nfc">Record today's rating and count</a> and you'll have a baseline to measure against.</p>
    <?php endif; ?>
    <hr>
    <p class="small mb-1"><strong>Watching it for you:</strong>
    <?php if ($monitoringConnected): ?>
      your Google listing is connected, so new reviews land in <a href="/dashboard/google-reviews">Google reviews</a>.
    <?php elseif ($monitoringConfigured): ?>
      monitoring is switched on at our end — <a href="/dashboard/review-monitoring">connect your Google listing</a> to get new reviews here.
    <?php else: ?>
      Google hasn't approved our Business Profile access yet, so review monitoring, replies from this dashboard and AI reply drafts aren't live. Your plan includes them, including 50 AI drafts a month, and they switch on when the approval and keys are in place. We're not going to pretend otherwise in the meantime.
    <?php endif; ?></p>
    <p class="small mb-0 text-muted">Automatic count checks are <?= $placesConfigured ? 'configured' : 'not configured yet at our end' ?>.
      Private-note alerts work either way, and <a href="/dashboard/review-alerts">your alert inbox</a> is where everything lands.</p>
  </div></div></div>
</div>

<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold">Latest private notes</h2>
    <?php if ($recentNotes): ?>
    <ul class="list-unstyled mb-0">
      <?php foreach ($recentNotes as $n): ?>
      <li class="border-bottom py-2"><strong><?= (int)$n['rating'] ?>★</strong>
        <span class="text-muted small"><?= e(date('M j, g:i a', strtotime($n['created_at']))) ?></span>
        <div class="small"><?= e(mb_strimwidth((string)($n['comment'] ?? ''), 0, 180, '…')) ?></div></li>
      <?php endforeach; ?>
    </ul>
    <?php else: ?><p class="text-muted mb-0">Nothing yet. Notes arrive when someone uses the private option on your review page.</p><?php endif; ?>
  </div></div></div>

  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold">Activity over time (30 days)</h2>
    <?php $cd = $chartData ?? ['labels'=>[],'asks'=>[],'clicks'=>[],'feedback'=>[]]; if (!empty($cd['labels'])): ?>
    <canvas id="activityChart" height="220"></canvas>
    <script src="https://cdn.jsdelivr.net/npm/chart.js@4/dist/chart.umd.min.js"></script>
    <script>
    (function() {
      const ctx = document.getElementById('activityChart').getContext('2d');
      new Chart(ctx, {
        type: 'line',
        data: {
          labels: <?= json_encode($cd['labels']) ?>,
          datasets: [
            { label: 'Asks', data: <?= json_encode($cd['asks']) ?>, borderColor: '#6366f1', backgroundColor: 'rgba(99,102,241,.1)', fill: true, tension: .3, yAxisID: 'y' },
            { label: 'Clicks', data: <?= json_encode($cd['clicks']) ?>, borderColor: '#f59e0b', backgroundColor: 'rgba(245,158,11,.1)', fill: true, tension: .3, yAxisID: 'y' },
            { label: 'Private notes', data: <?= json_encode($cd['feedback']) ?>, borderColor: '#10b981', backgroundColor: 'rgba(16,185,129,.1)', fill: true, tension: .3, yAxisID: 'y1' }
          ]
        },
        options: {
          responsive: true, maintainAspectRatio: false,
          plugins: { legend: { position: 'bottom', labels: { boxWidth: 12, padding: 14 } } },
          scales: {
            y: { type: 'linear', display: true, position: 'left', title: { display: true, text: 'Asks / Clicks' }, beginAtZero: true },
            y1: { type: 'linear', display: true, position: 'right', title: { display: true, text: 'Private notes' }, beginAtZero: true, grid: { drawOnChartArea: false } }
          }
        }
      });
    })();
    </script>
    <p class="small text-muted mt-2 mb-0">Clicks are opens of your Google review link, not finished reviews. Private notes are what people told you directly.</p>
    <?php else: ?>
    <p class="text-muted mb-0">No activity yet. Share your review page and QR code to start seeing data here.</p>
    <?php endif; ?>
  </div></div></div>
</div>

<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <h2 class="h5 fw-bold">Want the stamp card too?</h2>
    <p class="text-muted small">REVIEWS collects and watches reviews, and that's the whole plan. GROWTH adds the
    stamp card, customers, wallet passes, win-back and automations on top of everything here, and your review
    page, QR codes, private notes and history come with you. Nothing resets.</p>
    <a class="btn btn-outline-primary btn-sm" href="/dashboard/upgrade?feature=stamp_cards">See what GROWTH adds</a>
  </div></div></div>
</div>
