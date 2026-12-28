<a href="/staff">← Staff home</a>
<h1 class="h3 fw-bold mt-2">Find customer</h1>
<form method="get" action="/staff/search" class="d-flex gap-2 mb-3">
  <input name="q" value="<?= e($q) ?>" class="form-control form-control-lg" placeholder="Phone, email or name" autofocus aria-label="Phone, email or name">
  <button class="btn btn-success btn-lg">Search</button>
</form>
<?php foreach ($results as $c): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex justify-content-between">
    <div><strong class="fs-5"><?= e($c['name']) ?></strong>
      <div class="text-muted small"><?= e($c['phone']) ?> · <?= e($c['email']) ?> · <?= (int)$c['total_visits'] ?> visits</div>
      <?php if (!empty($c['tier_progress'])): $tp = $c['tier_progress']; ?>
      <div class="small mt-1"><span class="badge text-bg-warning"><?= $tp['tier'] === 'Gold' ? '🥇' : ($tp['tier'] === 'Silver' ? '🥈' : '🥉') ?> <?= e($tp['tier']) ?></span>
      <?= (int)$tp['visits'] ?> visits/90d<?php if (!empty($tp['perk'])): ?> · <?= e($tp['perk']) ?><?php endif; ?>
      <?php if (($tp['multiplier'] ?? 1) > 1): ?> · <strong><?= (int)$tp['multiplier'] ?>x stamps</strong><?php endif; ?></div>
      <?php endif; ?></div>
  </div>
  <?php foreach ($c['cards'] as $card): ?>
  <div class="mt-2">
    <span class="badge text-bg-primary"><?= e($card['program_name']) ?></span>
    <?php if ($card['type'] === 'stamp'): ?>
      <span class="stamp-grid inline-stamps">
      <?php for ($i = 0; $i < (int)$card['stamps_required']; $i++): ?><span class="stamp-dot small <?= $i < (int)$card['stamps_count'] ? 'filled' : '' ?>"><?= $i < (int)$card['stamps_count'] ? '★' : '' ?></span><?php endfor; ?>
      </span> <?= (int)$card['stamps_count'] ?>/<?= (int)$card['stamps_required'] ?> → <?= e($card['reward_description']) ?>
    <?php elseif ($card['type'] === 'points'): ?>
      <?= (int)$card['points_balance'] ?> points → <?= e($card['reward_description']) ?>
    <?php else: ?>
      Tier <strong><?= e($card['tier']) ?></strong> · <?= (int)$card['visits_count'] ?> visits
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php foreach ($c['rewards'] as $reward): ?>
  <form method="post" action="/staff/redeem" class="alert alert-success d-flex justify-content-between align-items-center mt-2 mb-0">
    <?= csrf_field() ?><input type="hidden" name="reward_id" value="<?= (int)$reward['id'] ?>">
    <span>🎁 <?= e($reward['description']) ?> <code><?= e($reward['code']) ?></code></span>
    <button class="btn btn-success">Redeem</button>
  </form>
  <?php endforeach; ?>
  <form method="post" action="/staff/stamp" class="row g-2 mt-3">
    <?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int)$c['id'] ?>">
    <div class="col-5"><select name="program_id" class="form-select" aria-label="Program id">
      <?php foreach ($programs as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-3"><select name="location_id" class="form-select" aria-label="Location id">
      <?php foreach ($locations as $loc): ?><option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?></option><?php endforeach; ?></select></div>
    <div class="col-2"><input name="quantity" type="number" min="1" max="20" value="1" class="form-control" aria-label="Stamps"></div>
    <div class="col-2"><input name="amount" type="number" step="0.01" min="0" class="form-control" placeholder="$ spent" aria-label="Amount spent"></div>
    <div class="col-12"><button class="btn btn-primary btn-lg w-100">★ Add stamp</button></div>
  </form>
</div></div>
<?php endforeach; ?>
<?php if ($q !== '' && !$results): ?>
<div class="alert alert-light border">No customer found for “<?= e($q) ?>” at <?= e($business['name']) ?>. Ask them to join at
<a href="/b/<?= e($business['slug']) ?>">/b/<?= e($business['slug']) ?></a> — it takes seconds.</div>
<?php endif; ?>
