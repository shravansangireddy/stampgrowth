<h1 class="h3 fw-bold"><span aria-hidden="true">📈</span> Retention</h1>
<p class="text-muted">Are customers coming back — and what is each message worth?</p>
<div class="row g-3 mb-3">
  <?php foreach ([
    ['30-day return rate', $retention['return_rate_30d'] . '%', $retention['returned_30d'] . ' of ' . $retention['total_customers'] . ' customers returned'],
    ['Redemption rate', $retention['redemption_rate'] . '%', $retention['rewards_redeemed'] . ' of ' . $retention['rewards_issued'] . ' rewards redeemed'],
    ['Churn-risk customers', count($retention['churn_risk']), 'no visit in ' . (int)$churnDays . '+ days'],
    ['Total customers', $retention['total_customers'], 'members all time'],
  ] as [$label, $value, $sub]): ?>
  <div class="col-6 col-lg-3"><div class="card border-0 shadow-sm h-100"><div class="card-body">
    <div class="text-muted small"><?= e($label) ?></div><div class="fs-3 fw-bold"><?= e($value) ?></div>
    <div class="text-muted small"><?= e($sub) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>
<div class="row g-3">
  <div class="col-lg-7"><div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h5">Weekly active customers (12 weeks)</h2>
    <canvas id="retentionChart" height="120"></canvas>
  </div></div>
  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Campaign &amp; automation ROI</h2>
    <p class="text-muted small">Revenue from customers who returned within 7 days of a message
    (recorded spend, or visits × your average order of <?= e(money($business['avg_order_value'] ?? 12)) ?>).</p>
    <?php if ($retention['campaign_roi']): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0">
      <thead><tr><th>Source</th><th>Sent</th><th>Returned</th><th>Visits</th><th>Revenue</th></tr></thead><tbody>
      <?php foreach ($retention['campaign_roi'] as $row): ?><tr>
        <td><?= e($row['source']) ?></td><td><?= (int)$row['recipients'] ?></td>
        <td><?= (int)$row['returned_customers'] ?></td><td><?= (int)$row['return_visits'] ?></td>
        <td><strong><?= e(money($row['revenue'])) ?></strong></td>
      </tr><?php endforeach; ?>
      </tbody></table></div>
    <?php else: ?><p class="text-muted mb-0">Send a campaign or enable automations to see attributed revenue here.</p><?php endif; ?>
  </div></div></div>
  <div class="col-lg-5">
    <div class="card border-0 shadow-sm mb-3"><div class="card-body">
      <h2 class="h5">Cohorts</h2>
      <?php if ($retention['cohorts']): ?><table class="table table-sm mb-0">
        <thead><tr><th>Joined</th><th>Customers</th><th>Still active</th></tr></thead><tbody>
        <?php foreach ($retention['cohorts'] as $c): ?><tr>
          <td><?= e($c['cohort']) ?></td><td><?= (int)$c['joined'] ?></td>
          <td><?= (int)$c['still_active'] ?> (<?= (int)$c['joined'] ? round(100 * $c['still_active'] / $c['joined']) : 0 ?>%)</td>
        </tr><?php endforeach; ?>
        </tbody></table>
      <?php else: ?><p class="text-muted mb-0">No cohort data yet.</p><?php endif; ?>
    </div></div>
    <div class="card border-0 shadow-sm"><div class="card-body">
      <div class="d-flex justify-content-between align-items-center">
        <h2 class="h5 mb-0">Churn risk</h2>
        <a class="btn btn-sm btn-outline-primary" href="/dashboard/retention/export.csv?churn_days=<?= (int)$churnDays ?>">CSV</a>
      </div>
      <form method="get" class="d-flex gap-2 my-2">
        <input name="churn_days" type="number" min="7" class="form-control form-control-sm" value="<?= (int)$churnDays ?>" aria-label="Churn days">
        <button class="btn btn-sm btn-outline-secondary">Days quiet</button>
      </form>
      <?php if ($retention['churn_risk']): ?><ul class="list-group list-group-flush">
        <?php foreach (array_slice($retention['churn_risk'], 0, 15) as $c): ?>
        <li class="list-group-item d-flex justify-content-between px-0">
          <span><?= e($c['name']) ?><br><span class="text-muted small"><?= e($c['email'] ?: $c['phone']) ?></span></span>
          <span class="text-end"><span class="badge text-bg-danger"><?= (int)$c['days_quiet'] ?>d quiet</span><br>
          <span class="text-muted small"><?= (int)$c['total_visits'] ?> visits</span></span>
        </li><?php endforeach; ?>
      </ul><?php else: ?><p class="text-muted mb-0">Nobody at risk — nice work!</p><?php endif; ?>
    </div></div>
  </div>
</div>
<script>
new Chart(document.getElementById('retentionChart'), {
  type: 'line',
  data: {
    labels: <?= json_encode(array_map(fn($w) => (string)$w['yw'], $retention['weekly'])) ?>,
    datasets: [
      { label: 'Active customers', data: <?= json_encode(array_map(fn($w) => (int)$w['customers'], $retention['weekly'])) ?>, borderColor: '#6d28d9', tension: 0.3 },
      { label: 'Visits', data: <?= json_encode(array_map(fn($w) => (int)$w['visits'], $retention['weekly'])) ?>, borderColor: '#f59e0b', tension: 0.3 }
    ]
  },
  options: { scales: { y: { beginAtZero: true } } }
});
</script>
