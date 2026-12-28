<h1 class="h3 fw-bold"><span aria-hidden="true">🚀</span> Getting started</h1>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex justify-content-between"><strong>Setup progress</strong><span><?= (int)$checklist['done'] ?>/<?= (int)$checklist['total'] ?> · <?= (int)$checklist['percent'] ?>%</span></div>
  <div class="progress mt-2" style="height:14px" role="progressbar" aria-label="Setup progress" aria-valuemin="0" aria-valuemax="<?= (int)$checklist['total'] ?>" aria-valuenow="<?= (int)$checklist['done'] ?>"><div class="progress-bar bg-success" style="width:<?= (int)$checklist['percent'] ?>%"></div></div>
  <ul class="list-group list-group-flush mt-3">
    <?php foreach ($checklist['items'] as $item): ?>
    <li class="list-group-item d-flex justify-content-between align-items-center px-0">
      <span><span aria-hidden="true"><?= $item['done'] ? '✅' : '⬜' ?></span><span class="visually-hidden"><?= $item['done'] ? 'Done:' : 'Not done:' ?></span> <span class="<?= $item['done'] ? 'text-decoration-line-through text-muted' : '' ?>"><?= e($item['label']) ?></span></span>
      <?php if (!$item['done']): ?><a class="btn btn-sm btn-outline-primary" href="<?= e($item['href']) ?>">Do it</a><?php endif; ?>
    </li>
    <?php endforeach; ?>
  </ul>
  <?php if ($checklist['complete']): ?><div class="alert alert-success mt-3 mb-0"><span aria-hidden="true">🎉</span> All set — your loyalty program is fully launched.</div><?php endif; ?>
  <?php if (!$checklist['dismissed'] && !$checklist['complete']): ?>
  <form method="post" action="/dashboard/checklist/dismiss" class="mt-3"><?= csrf_field() ?>
    <button class="btn btn-sm btn-outline-secondary">Hide checklist from dashboard</button></form>
  <?php endif; ?>
</div></div>
<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Onboarding emails</h2>
  <p class="text-muted small">Helpful nudges on days 0, 1, 3, 7, 12 and 14 of your trial. They stop once you subscribe.</p>
  <?php if ($drip): ?><ul class="list-group list-group-flush">
    <?php foreach ($drip as $d): ?><li class="list-group-item d-flex justify-content-between px-0">
      <span>Day <?= (int)$d['day_offset'] ?> · <?= e($d['template_slug']) ?></span>
      <span class="badge text-bg-<?= $d['status'] === 'sent' ? 'success' : ($d['status'] === 'scheduled' ? 'warning' : 'secondary') ?>"><?= e($d['status']) ?></span>
    </li><?php endforeach; ?>
  </ul><?php else: ?><p class="text-muted mb-0">No drip emails scheduled for this business.</p><?php endif; ?>
</div></div>
