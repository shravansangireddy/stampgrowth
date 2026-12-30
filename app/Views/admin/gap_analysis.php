<?php
/**
 * Gap Analysis dashboard (build 20261229e): live status of all 11 gap items
 * from the StampGrowth vs TapFive competitive analysis.
 *
 * Read-only: checks env, database, and codebase state. Links to the admin
 * page where each item can be acted on.
 */
$items = $items ?? [];
$ready = (int)($ready ?? 0);
$inProgress = (int)($inProgress ?? 0);
$blocked = (int)($blocked ?? 0);
$total = (int)($total ?? 0);

$statusBadge = function(string $status): string {
    return match($status) {
        'ready' => '<span class="badge bg-success">✅ Ready</span>',
        'in_progress' => '<span class="badge bg-warning text-dark">⚠️ In progress</span>',
        'blocked' => '<span class="badge bg-danger">❌ Blocked</span>',
        default => '<span class="badge bg-secondary">Unknown</span>',
    };
};
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">📊</span> Gap Analysis — StampGrowth vs TapFive</h1>
<p class="text-muted">
  Live status of all gaps identified in the competitive analysis. Each item checks
  actual configuration, database state, and codebase presence — no manual updates.
</p>

<!-- Summary cards -->
<div class="row g-3 mb-4">
  <div class="col-md-3">
    <div class="card border-0 shadow-sm text-center h-100">
      <div class="card-body">
        <div class="h1 fw-bold text-success"><?= $ready ?></div>
        <div class="text-muted small">Ready</div>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card border-0 shadow-sm text-center h-100">
      <div class="card-body">
        <div class="h1 fw-bold text-warning"><?= $inProgress ?></div>
        <div class="text-muted small">In progress</div>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card border-0 shadow-sm text-center h-100">
      <div class="card-body">
        <div class="h1 fw-bold text-danger"><?= $blocked ?></div>
        <div class="text-muted small">Blocked</div>
      </div>
    </div>
  </div>
  <div class="col-md-3">
    <div class="card border-0 shadow-sm text-center h-100">
      <div class="card-body">
        <div class="h1 fw-bold text-primary"><?= $total ?></div>
        <div class="text-muted small">Total items</div>
      </div>
    </div>
  </div>
</div>

<!-- Progress bar -->
<div class="progress mb-4" style="height: 8px;">
  <div class="progress-bar bg-success" style="width: <?= $total > 0 ? round(100 * $ready / $total) : 0 ?>%"></div>
  <div class="progress-bar bg-warning" style="width: <?= $total > 0 ? round(100 * $inProgress / $total) : 0 ?>%"></div>
  <div class="progress-bar bg-danger" style="width: <?= $total > 0 ? round(100 * $blocked / $total) : 0 ?>%"></div>
</div>

<!-- Filter buttons -->
<div class="btn-group mb-3" role="group" id="gapFilter">
  <button class="btn btn-outline-dark active" data-filter="all">All (<?= $total ?>)</button>
  <button class="btn btn-outline-success" data-filter="ready">Ready (<?= $ready ?>)</button>
  <button class="btn btn-outline-warning" data-filter="in_progress">In progress (<?= $inProgress ?>)</button>
  <button class="btn btn-outline-danger" data-filter="blocked">Blocked (<?= $blocked ?>)</button>
</div>

<!-- Gap items -->
<div class="row g-3" id="gapItems">
  <?php foreach ($items as $item): ?>
  <div class="col-12 gap-item" data-status="<?= e($item['status']) ?>">
    <div class="card border-0 shadow-sm">
      <div class="card-body">
        <div class="d-flex justify-content-between align-items-start mb-2">
          <h2 class="h5 fw-bold mb-0">
            <span aria-hidden="true"><?= e($item['icon']) ?></span>
            <?= e($item['title']) ?>
          </h2>
          <?= $statusBadge($item['status']) ?>
        </div>

        <p class="text-muted small mb-2">
          <strong>Gap:</strong> <?= e($item['gap']) ?>
        </p>

        <p class="mb-2"><?= e($item['summary']) ?></p>

        <!-- Details table -->
        <table class="table table-sm table-borderless mb-2">
          <tbody>
            <?php foreach ($item['details'] as $label => $value): ?>
            <tr>
              <td style="width:200px" class="text-muted small"><?= e($label) ?></td>
              <td class="small"><?= e($value) ?></td>
            </tr>
            <?php endforeach; ?>
          </tbody>
        </table>

        <!-- TapFive context -->
        <div class="alert alert-light border small mb-2">
          <strong>TapFive context:</strong> <?= e($item['tapfive_advantage']) ?>
        </div>

        <!-- Action link -->
        <?php if (!empty($item['action_url'])): ?>
        <a href="<?= e($item['action_url']) ?>" class="btn btn-sm btn-outline-primary">
          <?= e($item['action_label'] ?? 'Open') ?> →
        </a>
        <?php endif; ?>
      </div>
    </div>
  </div>
  <?php endforeach; ?>
</div>

<!-- Filter script -->
<script>
(function() {
  const buttons = document.querySelectorAll('#gapFilter button');
  const items = document.querySelectorAll('.gap-item');
  buttons.forEach(function(btn) {
    btn.addEventListener('click', function() {
      buttons.forEach(function(b) { b.classList.remove('active'); });
      this.classList.add('active');
      const filter = this.dataset.filter;
      items.forEach(function(item) {
        if (filter === 'all' || item.dataset.status === filter) {
          item.style.display = '';
        } else {
          item.style.display = 'none';
        }
      });
    });
  });
})();
</script>
