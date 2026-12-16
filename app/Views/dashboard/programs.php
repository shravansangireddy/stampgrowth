<h1 class="h3 fw-bold">Loyalty programs</h1>
<p class="text-muted">Program changes are included on every plan and apply to new stamps immediately.</p>
<?php foreach ($programs as $program): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2">
    <h2 class="h5"><?= e($program['name']) ?>
      <span class="badge text-bg-primary"><?= e($program['type']) ?></span>
      <?= $program['is_active'] ? '<span class="badge text-bg-success">active</span>' : '<span class="badge text-bg-secondary">inactive</span>' ?></h2>
    <form method="post" action="/dashboard/programs/<?= (int)$program['id'] ?>/delete" onsubmit="return confirm('Delete this program and its cards?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Delete</button></form>
  </div>
  <p class="text-muted mb-2">
    <?php if ($program['type'] === 'stamp'): ?><?= (int)$program['stamps_required'] ?> stamps → <?= e($program['reward_description']) ?>
    <?php elseif ($program['type'] === 'points'): ?><?= e($program['points_per_dollar']) ?> pts/$ · <?= (int)$program['points_required'] ?> pts → <?= e($program['reward_description']) ?>
    <?php else: ?>Visit tiers → <?= e($program['reward_description']) ?><?php endif; ?>
    · Welcome bonus <?= (int)$program['welcome_bonus'] ?> · Max <?= (int)$program['max_stamps_per_day'] ?: '∞' ?>/day · Cooldown <?= (int)$program['cooldown_minutes'] ?>m
    · Expiry <?= (int)$program['expiry_days'] ? (int)$program['expiry_days'] . ' days' : 'never' ?>
    <?php if ($program['birthday_reward']): ?>· 🎂 <?= e($program['birthday_reward']) ?><?php endif; ?>
  </p>
  <details><summary class="text-primary" role="button">Edit program</summary>
    <form method="post" action="/dashboard/programs" class="mt-3">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$program['id'] ?>">
      <?php $p = $program; include __DIR__ . '/_program_fields.php'; ?>
      <button class="btn btn-primary btn-sm">Save changes</button>
    </form>
  </details>
</div></div>
<?php endforeach; ?>
<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">New program</h2>
  <form method="post" action="/dashboard/programs">
    <?= csrf_field() ?>
    <?php $p = []; include __DIR__ . '/_program_fields.php'; ?>
    <button class="btn btn-primary">Create program</button>
  </form>
</div></div>
