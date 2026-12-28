<h1 class="h3 fw-bold"><span aria-hidden="true">🔒</span> Upgrade prompt funnel</h1>
<p class="text-muted">Prompts shown on plan-limit hits and locked features, through click to conversion (30-day attribution).</p>
<div class="card border-0 shadow-sm"><div class="card-body">
  <?php if ($funnel): ?><div class="table-responsive"><table class="table align-middle mb-0">
    <thead><tr><th>Feature</th><th>Shown</th><th>Clicked</th><th>Click rate</th><th>Converted</th><th>Conversion</th></tr></thead><tbody>
    <?php foreach ($funnel as $row): ?><tr>
      <td><strong><?= e($labels[$row['feature']] ?? $row['feature']) ?></strong><br><span class="text-muted small"><?= e($row['feature']) ?></span></td>
      <td><?= (int)$row['shown'] ?></td><td><?= (int)$row['clicked'] ?></td>
      <td><?= (int)$row['shown'] ? round(100 * $row['clicked'] / $row['shown'], 1) : 0 ?>%</td>
      <td><?= (int)$row['converted'] ?></td>
      <td><?= (int)$row['clicked'] ? round(100 * $row['converted'] / $row['clicked'], 1) : 0 ?>%</td>
    </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><p class="text-muted mb-0">No prompts logged yet.</p><?php endif; ?>
</div></div>
