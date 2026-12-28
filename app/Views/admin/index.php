<h1 class="h3 fw-bold">Platform metrics</h1>
<div class="row g-3">
<?php
$cards = [
  ['MRR', money($metrics['mrr']), '💵'],
  ['ARR', money($metrics['arr']), '📈'],
  ['Businesses', $metrics['businesses'], '🏪'],
  ['Customers', $metrics['customers'], '👥'],
  ['Stamps this month', $metrics['stamps_month'], '★'],
  ['Trialing', $metrics['trialing'], '🧪'],
  ['Active subscriptions', $metrics['active_subs'], '✅'],
  ['Trial → paid conversion', $metrics['trial_conversion'] . '%', '🎯'],
  ['Churn rate', $metrics['churn_rate'] . '%', '📉'],
  ['Failed / overdue payments', $metrics['failed_payments'], '⚠️'],
  ['Open tickets', $metrics['open_tickets'], '🛟'],
];
foreach ($cards as [$label, $value, $icon]): ?>
<div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
  <div class="text-muted small"><?= $icon ?> <?= e($label) ?></div><div class="fs-3 fw-bold"><?= e($value) ?></div>
</div></div></div>
<?php endforeach; ?>
</div>
<?php if (!empty($planBreakdown)): ?>
<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5 fw-bold">Plans, REVIEWS included</h2>
    <a href="/admin/reviews">⭐ Reviews plans &amp; usage →</a>
  </div>
  <?php \App\Core\View::partial('partials/admin_plan_breakdown', ['breakdown' => $planBreakdown]); ?>
  <p class="small mt-2 mb-0">Plan moves recorded: <strong><?= (int)($transitions['reviews_upgrades']['total'] ?? 0) ?></strong>
  REVIEWS → stamp card, <strong><?= (int)($transitions['into_reviews']['total'] ?? 0) ?></strong> stamp card → REVIEWS
  <span class="text-muted">(tracking started with build 20261220e, so earlier moves aren't in here)</span>.
  Reviews in 30 days: <?= (int)($reviewTotals['asks_30'] ?? 0) ?> asks,
  <?= (int)($reviewTotals['clicks_30'] ?? 0) ?> Google-link clicks,
  <?= (int)($reviewTotals['places']['calls_30'] ?? 0) ?> Places calls,
  <?= (int)($reviewTotals['ai']['drafts_month'] ?? 0) ?> AI drafts this month.</p>
</div></div>
<?php endif; ?>
<div class="row g-3 mt-1">
  <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">New business sign-ups (30 days)</h2>
    <canvas id="signupsChart" height="110"></canvas>
  </div></div></div>
  <div class="col-lg-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Plan mix</h2>
    <canvas id="planChart" height="180"></canvas>
  </div></div></div>
</div>
<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Recent businesses</h2>
    <ul class="list-group list-group-flush">
    <?php foreach ($recentBusinesses as $b): ?>
      <li class="list-group-item d-flex justify-content-between px-0">
        <a href="/admin/businesses/<?= (int)$b['id'] ?>"><?= e($b['name']) ?></a>
        <span class="text-muted small"><?= e($b['owner_email']) ?> · <?= e(time_ago($b['created_at'])) ?></span>
      </li>
    <?php endforeach; ?>
    </ul>
  </div></div></div>
  <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Open / failed invoices</h2>
    <ul class="list-group list-group-flush">
    <?php foreach ($failedInvoices as $i): ?>
      <li class="list-group-item d-flex justify-content-between px-0">
        <span><?= e($i['business_name']) ?> <span class="badge text-bg-warning"><?= e($i['status']) ?></span></span>
        <strong><?= e(money($i['amount'], $i['currency'])) ?></strong>
      </li>
    <?php endforeach; ?>
    <?php if (!$failedInvoices): ?><li class="list-group-item px-0 text-muted">No open invoices. 🎉</li><?php endif; ?>
    </ul>
  </div></div></div>
</div>
<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5"><span aria-hidden="true">🧲</span> CRM follow-ups due</h2>
    <?php if (!empty($dueFollowUps)): ?><ul class="list-group list-group-flush">
      <?php foreach ($dueFollowUps as $lead): ?>
      <li class="list-group-item d-flex justify-content-between px-0">
        <a href="/admin/crm/<?= (int)$lead['id'] ?>"><?= e($lead['business_name'] ?: $lead['name']) ?></a>
        <span class="text-muted small"><?= e($lead['status']) ?> · due <?= e(date('M j', strtotime($lead['next_follow_up_at']))) ?></span>
      </li><?php endforeach; ?>
    </ul><?php else: ?><p class="text-muted mb-0">No follow-ups due. <a href="/admin/crm">Open sales CRM</a></p><?php endif; ?>
  </div></div></div>
  <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5"><span aria-hidden="true">🔒</span> Upgrade prompts</h2>
    <p class="mb-1">Shown <strong><?= (int)($promptSummary['shown'] ?? 0) ?></strong> ·
    Clicked <strong><?= (int)($promptSummary['clicked'] ?? 0) ?></strong> ·
    Converted <strong><?= (int)($promptSummary['converted'] ?? 0) ?></strong></p>
    <a href="/admin/prompt-funnel">View funnel by feature →</a>
  </div></div></div>
</div>
<script>
new Chart(document.getElementById('signupsChart'), { type: 'line',
  data: { labels: <?= json_encode(array_map(fn($d)=>date('M j', strtotime($d['day'])), $signups)) ?>,
    datasets: [{ label: 'Sign-ups', data: <?= json_encode(array_map(fn($d)=>(int)$d['count'], $signups)) ?>, borderColor: '#6d28d9', backgroundColor: 'rgba(109,40,217,.15)', fill: true, tension: .3 }] },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } } });
new Chart(document.getElementById('planChart'), { type: 'doughnut',
  data: { labels: <?= json_encode(array_column($planMix, 'name')) ?>,
    datasets: [{ data: <?= json_encode(array_map(fn($p)=>(int)$p['subs'], $planMix)) ?>, backgroundColor: ['#a78bfa','#6d28d9','#f59e0b','#0ea5e9','#22c55e'] }] } });
</script>
