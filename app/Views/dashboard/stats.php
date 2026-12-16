<h1 class="h3 fw-bold">Advanced statistics <span class="badge text-bg-primary">GROWTH+</span></h1>
<div class="row g-3 mt-1">
  <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Cohort retention</h2>
    <p class="text-muted small">Customers grouped by join month; “still active” visited in the last 30 days.</p>
    <table class="table table-sm"><thead><tr><th>Cohort</th><th>Joined</th><th>Still active</th><th>Retention</th></tr></thead><tbody>
    <?php foreach ($cohorts as $c): ?>
      <tr><td><?= e($c['cohort']) ?></td><td><?= (int)$c['joined'] ?></td><td><?= (int)$c['still_active'] ?></td>
      <td><div class="progress" style="height:14px"><div class="progress-bar" style="width:<?= $c['joined'] ? round(100*$c['still_active']/$c['joined']) : 0 ?>%"><?= $c['joined'] ? round(100*$c['still_active']/$c['joined']) : 0 ?>%</div></div></td></tr>
    <?php endforeach; ?>
    <?php if (!$cohorts): ?><tr><td colspan="4" class="text-muted">No cohort data yet.</td></tr><?php endif; ?>
    </tbody></table>
  </div></div></div>
  <div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Per-location comparison (30 days)</h2>
    <canvas id="locChart" height="160"></canvas>
    <table class="table table-sm mt-3"><thead><tr><th>Location</th><th>Stamps</th><th>Customers</th></tr></thead><tbody>
    <?php foreach ($perLocation as $l): ?><tr><td><?= e($l['name']) ?></td><td><?= (int)$l['stamps'] ?></td><td><?= (int)$l['customers'] ?></td></tr><?php endforeach; ?>
    </tbody></table>
  </div></div></div>
</div>
<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5">Churn-risk customers</h2>
    <form method="get" class="d-flex gap-2">
      <label class="align-self-center small">No visit in</label>
      <input name="churn_days" type="number" min="7" value="<?= (int)$churnDays ?>" class="form-control" style="width:90px">
      <span class="align-self-center small">days</span>
      <button class="btn btn-outline-primary btn-sm">Apply</button>
      <a class="btn btn-success btn-sm" href="/dashboard/customers/export.csv">⬇ CSV export</a>
    </form>
  </div>
  <p class="text-muted small">Regulars (2+ visits) who have gone quiet — target them with an “inactive” campaign.</p>
  <div class="table-responsive"><table class="table table-sm">
    <thead><tr><th>Customer</th><th>Email</th><th>Phone</th><th>Visits</th><th>Last visit</th></tr></thead><tbody>
    <?php foreach ($churnRisk as $c): ?>
      <tr><td><?= e($c['name']) ?></td><td><?= e($c['email']) ?></td><td><?= e($c['phone']) ?></td><td><?= (int)$c['total_visits'] ?></td><td><?= e($c['last_visit_at'] ? time_ago($c['last_visit_at']) : 'never') ?></td></tr>
    <?php endforeach; ?>
    <?php if (!$churnRisk): ?><tr><td colspan="5" class="text-muted">No churn-risk customers. 🎉</td></tr><?php endif; ?>
    </tbody></table></div>
</div></div>
<script>
new Chart(document.getElementById('locChart'), {
  type: 'bar',
  data: { labels: <?= json_encode(array_column($perLocation, 'name')) ?>,
    datasets: [{ label: 'Stamps (30d)', data: <?= json_encode(array_map(fn($l)=>(int)$l['stamps'], $perLocation)) ?>, backgroundColor: '<?= e($business['primary_color']) ?>' }] },
  options: { indexAxis: 'y', plugins: { legend: { display: false } }, scales: { x: { beginAtZero: true, ticks: { precision: 0 } } } }
});
</script>
