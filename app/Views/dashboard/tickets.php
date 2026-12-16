<h1 class="h3 fw-bold">Support <?= $prioritySupport ? '<span class="badge text-bg-warning text-dark">PREMIUM priority</span>' : '' ?></h1>
<div class="row g-3">
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Open a ticket</h2>
  <form method="post" action="/dashboard/support">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Subject</label><input name="subject" class="form-control" required></div>
    <div class="mb-3"><label class="form-label small">How can we help?</label><textarea name="body" rows="5" class="form-control" required></textarea></div>
    <button class="btn btn-primary w-100">Send to support</button>
  </form>
</div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Your tickets</h2>
  <?php foreach ($tickets as $t): ?>
  <div class="border-bottom py-2 d-flex justify-content-between">
    <div><a href="/dashboard/support/<?= (int)$t['id'] ?>"><strong><?= e($t['subject']) ?></strong></a>
      <div class="small text-muted">#<?= (int)$t['id'] ?> · <?= e(time_ago($t['created_at'])) ?> · priority <?= e($t['priority']) ?></div></div>
    <span class="badge text-bg-<?= $t['status'] === 'closed' ? 'secondary' : 'success' ?> align-self-start"><?= e($t['status']) ?></span>
  </div>
  <?php endforeach; ?>
  <?php if (!$tickets): ?><p class="text-muted">No tickets yet.</p><?php endif; ?>
</div></div></div>
</div>
