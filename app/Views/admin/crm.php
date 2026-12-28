<h1 class="h3 fw-bold"><span aria-hidden="true">🧲</span> Sales CRM</h1>
<div class="row g-3 mb-3">
  <?php foreach ($statuses as $s): ?>
  <div class="col"><a class="text-decoration-none" href="/admin/crm?status=<?= e($s) ?>">
    <div class="card border-0 shadow-sm h-100 <?= $status === $s ? 'border border-primary' : '' ?>"><div class="card-body text-center">
      <div class="text-muted small text-capitalize"><?= e($s) ?></div>
      <div class="fs-3 fw-bold"><?= (int)($reports['funnel'][$s] ?? 0) ?></div>
    </div></div></a></div>
  <?php endforeach; ?>
</div>
<div class="row g-3 mb-3">
  <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <div class="text-muted small">Trial → paid conversion</div>
    <div class="fs-3 fw-bold"><?= e($reports['trial_to_paid_percent']) ?>%</div>
    <div class="text-muted small"><?= (int)$reports['paid'] ?> paid subscriptions</div></div></div></div>
  <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <div class="text-muted small">Churn</div>
    <div class="fs-3 fw-bold"><?= (int)$reports['churned'] ?></div>
    <div class="text-muted small"><?= e($reports['churn_rate_percent']) ?>% of subscriptions</div></div></div></div>
  <div class="col-md-4"><div class="card border-0 shadow-sm"><div class="card-body">
    <div class="text-muted small">Follow-ups due</div>
    <div class="fs-3 fw-bold"><?= count($reports['due_follow_ups']) ?></div>
    <?php foreach (array_slice($reports['due_follow_ups'], 0, 3) as $due): ?>
    <div class="small"><a href="/admin/crm/<?= (int)$due['id'] ?>"><?= e($due['business_name'] ?: $due['name']) ?></a>
      · <?= e(date('M j', strtotime($due['next_follow_up_at']))) ?></div>
    <?php endforeach; ?>
  </div></div></div>
</div>
<canvas id="funnelChart" height="70" class="mb-3"></canvas>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <form method="get" class="d-flex gap-2 flex-wrap">
    <input name="q" class="form-control" style="max-width:320px" placeholder="Search name, business, email" value="<?= e($q) ?>" aria-label="Search name, business, email">
    <select name="status" class="form-select" style="max-width:180px" aria-label="Status">
      <option value="">All statuses</option>
      <?php foreach ($statuses as $s): ?><option value="<?= e($s) ?>" <?= $status === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option><?php endforeach; ?>
    </select>
    <button class="btn btn-primary">Filter</button>
    <a class="btn btn-outline-secondary" href="/admin/crm">Reset</a>
  </form>
  <div class="table-responsive mt-3"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Lead</th><th>Business</th><th>Source</th><th>Status</th><th>Follow-up</th><th>Assignee</th></tr></thead><tbody>
    <?php foreach ($leads as $lead): ?><tr>
      <td><a href="/admin/crm/<?= (int)$lead['id'] ?>"><?= e($lead['name']) ?></a><br>
          <span class="text-muted small"><?= e($lead['email']) ?></span></td>
      <td><?= e($lead['business_name'] ?: $lead['linked_business'] ?: '—') ?></td>
      <td><?= e(str_replace('_', ' ', $lead['source'])) ?></td>
      <td><span class="badge text-bg-<?= ['lead' => 'secondary', 'demo' => 'info', 'trial' => 'warning', 'paid' => 'success', 'churned' => 'danger'][$lead['status']] ?>"><?= e($lead['status']) ?></span></td>
      <td><?= $lead['next_follow_up_at'] ? e(date('M j, Y', strtotime($lead['next_follow_up_at']))) : '—' ?></td>
      <td><?= e($lead['assignee_name'] ?? '—') ?></td>
    </tr><?php endforeach; ?>
    <?php if (!$leads): ?><tr><td colspan="6" class="text-muted">No leads match. Contact-form submissions and signups land here automatically.</td></tr><?php endif; ?>
    </tbody></table></div>
</div></div>
<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Add lead manually</h2>
  <form method="post" action="/admin/crm" class="row g-2">
    <?= csrf_field() ?>
    <div class="col-md-3"><input name="name" class="form-control" placeholder="Name" required aria-label="Name"></div>
    <div class="col-md-3"><input name="business_name" class="form-control" placeholder="Business" aria-label="Business"></div>
    <div class="col-md-3"><input name="email" type="email" class="form-control" placeholder="Email" aria-label="Email"></div>
    <div class="col-md-2"><input name="phone" class="form-control" placeholder="Phone" aria-label="Phone"></div>
    <div class="col-md-1"><button class="btn btn-primary w-100">Add</button></div>
  </form>
</div></div>
<script>
new Chart(document.getElementById('funnelChart'), {
  type: 'bar',
  data: { labels: <?= json_encode(array_map('ucfirst', $statuses)) ?>,
    datasets: [{ label: 'Leads by status',
      data: <?= json_encode(array_map(fn($s) => (int)($reports['funnel'][$s] ?? 0), $statuses)) ?>,
      backgroundColor: '#6d28d9' }] },
  options: { scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
});
</script>
