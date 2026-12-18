<?php if (!empty($announcement)): ?>
<div class="alert alert-info"><strong><?= e($announcement['title']) ?></strong> — <?= e($announcement['body']) ?></div>
<?php endif; ?>
<?php if ($subscription): ?>
<div class="alert <?= $subscription['status'] === 'past_due' ? 'alert-warning' : 'alert-light border' ?>">
  Plan: <strong><?= e($subscription['plan_name']) ?></strong> · Status: <strong><?= e(ucfirst(str_replace('_',' ',$subscription['status']))) ?></strong>
  <?php if ($subscription['status'] === 'trialing'): ?>· Trial ends <?= e(date('M j, Y', strtotime($subscription['trial_ends_at']))) ?>
    <?php if (!empty($subscription['card_last4'])): ?>· <?= e($subscription['card_brand'] ?? 'Card') ?> •••• <?= e($subscription['card_last4']) ?> charged then — <a href="/dashboard/billing">billing</a>
    <?php else: ?>— <a href="/dashboard/billing/payment-method">add payment method</a> (charged only after trial)<?php endif; ?><?php endif; ?>
  <?php if ($subscription['status'] === 'past_due'): ?>· Payment failed, grace until <?= e($subscription['grace_ends_at']) ?> — <a href="/dashboard/billing">update billing</a><?php endif; ?>
  <span class="float-end text-muted small">Locations <?= $usage['locations_used'] ?>/<?= (int)$usage['plan']['max_locations'] < 0 ? '∞' : (int)$usage['plan']['max_locations'] ?> · Staff (excl. you) <?= $usage['sellers_used'] ?>/<?= (int)$usage['plan']['max_sellers'] < 0 ? '∞' : (int)$usage['plan']['max_sellers'] ?></span>
</div>
<?php endif; ?>
<h1 class="h3 fw-bold mb-3">Dashboard</h1>
<?php if (!empty($checklist) && !$checklist['complete'] && !$checklist['dismissed']): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <strong>🚀 Getting started — <?= (int)$checklist['done'] ?>/<?= (int)$checklist['total'] ?> done</strong>
    <a href="/dashboard/checklist">Open checklist</a>
  </div>
  <div class="progress mt-2" style="height:12px"><div class="progress-bar bg-success" style="width:<?= (int)$checklist['percent'] ?>%"></div></div>
  <div class="d-flex gap-3 flex-wrap mt-2 small">
    <?php foreach ($checklist['items'] as $item): ?>
    <span><?= $item['done'] ? '✅' : '⬜' ?> <?php if (!$item['done']): ?><a href="<?= e($item['href']) ?>"><?= e($item['label']) ?></a><?php else: ?><?= e($item['label']) ?><?php endif; ?></span>
    <?php endforeach; ?>
  </div>
</div></div>
<?php endif; ?>
<div class="row g-3">
  <?php
  $cards = [
    ['Total customers', $kpis['total_customers'], '👥'],
    ['Active (30 days)', $kpis['active_30'], '🔥'],
    ['Stamps today', $kpis['stamps_today'], '★'],
    ['Stamps this week', $kpis['stamps_week'], '📅'],
    ['Stamps (30 days)', $kpis['stamps_month'], '🗓️'],
    ['Rewards redeemed', $kpis['rewards_redeemed'], '🎁'],
    ['Rewards waiting', $kpis['rewards_available'], '⏳'],
    ['Repeat-visit rate', $kpis['repeat_rate'] . '%', '🔁'],
  ];
  foreach ($cards as [$label, $value, $icon]): ?>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= $icon ?> <?= e($label) ?></div>
    <div class="fs-3 fw-bold"><?= e($value) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<?php if (!empty($mapsCard)): ?>
<div class="card border-0 shadow-sm mt-3"><div class="card-body d-flex flex-wrap justify-content-between align-items-center gap-3">
  <div>
    <h2 class="h5 mb-1">Google Maps &amp; reviews</h2>
    <?php if (!empty($mapsCard['review_url'])): ?>
    <p class="mb-1"><span class="badge text-bg-success">Review link set</span>
      <span class="text-muted small">Happy customers (4–5 stars) are sent to Google after redeeming.</span></p>
    <?php else: ?>
    <p class="mb-1"><span class="badge text-bg-warning">No Google review link yet</span>
      <span class="text-muted small">Add your Google review URL in <a href="/dashboard/branding">Branding</a> to turn happy regulars into Google reviews.</span></p>
    <?php endif; ?>
    <p class="text-muted small mb-0">
      <?= (int)$mapsCard['feedback']['submitted'] ?> ratings collected ·
      average <?= number_format((float)$mapsCard['feedback']['avg_rating'], 1) ?> stars ·
      <?= (int)$mapsCard['feedback']['google_redirects'] ?> sent to Google
    </p>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-primary btn-sm" href="/dashboard/feedback">Feedback stats</a>
    <a class="btn btn-outline-secondary btn-sm" href="/google-maps" target="_blank" rel="noopener">How it works</a>
  </div>
</div></div>
<?php endif; ?>

<div class="row g-3 mt-1">
  <div class="col-lg-8"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Stamps — last 14 days</h2>
    <canvas id="stampsChart" height="110"></canvas>
  </div></div></div>
  <div class="col-lg-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Top staff (30 days)</h2>
    <?php if ($topStaff): ?><ul class="list-group list-group-flush">
      <?php foreach ($topStaff as $s): ?><li class="list-group-item d-flex justify-content-between px-0"><?= e($s['name']) ?><span class="badge text-bg-primary"><?= (int)$s['stamps'] ?> stamps</span></li><?php endforeach; ?>
    </ul><?php else: ?><p class="text-muted">No stamps yet. Share your <a href="/b/<?= e($business['slug']) ?>">public page</a> or print the <a href="/dashboard/poster">QR poster</a>.</p><?php endif; ?>
    <h2 class="h5 mt-4">Quick actions</h2>
    <div class="d-grid gap-2">
      <a class="btn btn-outline-primary" href="/dashboard/poster" target="_blank">🖨️ Print QR poster</a>
      <a class="btn btn-outline-primary" href="/staff">📷 Open staff app</a>
      <?php if ($advanced): ?><a class="btn btn-outline-primary" href="/dashboard/stats">📈 Advanced statistics</a>
      <?php else: ?><a class="btn btn-outline-secondary" href="/dashboard/upgrade?feature=advanced_stats">🔒 Advanced stats (GROWTH+)</a><?php endif; ?>
      <a class="btn btn-outline-primary" href="/dashboard/automations">🤖 Automations</a>
      <a class="btn btn-outline-primary" href="/dashboard/retention">📈 Retention</a>
      <a class="btn btn-outline-primary" href="/dashboard/referrals">🎁 Referrals</a>
    </div>
  </div></div></div>
</div>

<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <h2 class="h5">Busiest hours (last 90 days)</h2>
  <?php
  $grid = [];
  $max = 1;
  foreach ($heatmap as $h) { $grid[(int)$h['dow']][(int)$h['hour']] = (int)$h['visits']; $max = max($max, (int)$h['visits']); }
  $days = ['Mon','Tue','Wed','Thu','Fri','Sat','Sun'];
  ?>
  <div class="table-responsive"><table class="table table-sm heatmap text-center align-middle mb-0">
    <thead><tr><th></th><?php for ($h = 6; $h <= 22; $h++): ?><th class="small"><?= $h ?></th><?php endfor; ?></tr></thead>
    <tbody>
    <?php foreach ($days as $dow => $day): ?>
      <tr><th class="small"><?= $day ?></th>
      <?php for ($h = 6; $h <= 22; $h++): $v = $grid[$dow][$h] ?? 0; $alpha = $v ? round(0.15 + 0.85 * $v / $max, 2) : 0; ?>
        <td title="<?= $day ?> <?= $h ?>:00 — <?= $v ?> visits" style="background:rgba(109,40,217,<?= $alpha ?>);color:<?= $alpha > 0.55 ? '#fff' : '#666' ?>"><?= $v ?: '' ?></td>
      <?php endfor; ?></tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</div></div>

<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <h2 class="h5">Recent stamps</h2>
  <div class="table-responsive"><table class="table table-sm align-middle">
    <thead><tr><th>When</th><th>Customer</th><th>Stamps</th><th>Source</th><th>Staff</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($recent as $s): ?>
      <tr>
        <td><?= e(time_ago($s['created_at'])) ?></td>
        <td><?= e($s['customer_name']) ?></td>
        <td><?= $s['is_undone'] ? '<s>' . (int)$s['quantity'] . '</s> undone' : (int)$s['quantity'] ?></td>
        <td><span class="badge text-bg-light"><?= e($s['source']) ?></span></td>
        <td><?= e($s['staff_name'] ?? '—') ?></td>
        <td><?php if (!$s['is_undone'] && time() - strtotime($s['created_at']) <= 300): ?>
          <form method="post" action="/dashboard/stamps/<?= (int)$s['id'] ?>/undo" onsubmit="return confirm('Undo this stamp?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Undo</button></form>
        <?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    <?php if (!$recent): ?><tr><td colspan="6" class="text-muted">No stamps yet.</td></tr><?php endif; ?>
    </tbody>
  </table></div>
</div></div>
<script>
new Chart(document.getElementById('stampsChart'), {
  type: 'bar',
  data: {
    labels: <?= json_encode(array_map(fn($d) => date('M j', strtotime($d['day'])), $daily)) ?>,
    datasets: [{ label: 'Stamps', data: <?= json_encode(array_map(fn($d) => (int)$d['stamps'], $daily)) ?>, backgroundColor: '<?= e($business['primary_color']) ?>' }]
  },
  options: { plugins: { legend: { display: false } }, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});
</script>
