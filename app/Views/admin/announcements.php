<h1 class="h3 fw-bold">Announcements</h1>
<p class="text-muted">Active announcements appear as a banner in every owner dashboard.</p>
<div class="row g-3">
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">New announcement</h2>
  <form method="post" action="/admin/announcements">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Title</label><input name="title" class="form-control" required aria-label="Title"></div>
    <div class="mb-2"><label class="form-label small">Message</label><textarea name="body" rows="3" class="form-control" required aria-label="Message"></textarea></div>
    <div class="row">
      <div class="col-6 mb-2"><label class="form-label small">Starts</label><input name="starts_at" type="datetime-local" class="form-control" aria-label="Starts"></div>
      <div class="col-6 mb-2"><label class="form-label small">Ends</label><input name="ends_at" type="datetime-local" class="form-control" aria-label="Ends"></div>
    </div>
    <div class="form-check mb-3"><input type="checkbox" name="is_active" value="1" class="form-check-input" id="ann-active" checked><label class="form-check-label" for="ann-active">Active</label></div>
    <button class="btn btn-primary w-100">Publish</button>
  </form>
</div></div></div>
<div class="col-lg-7">
<?php foreach ($announcements as $a): ?>
<div class="card border-0 shadow-sm mb-2"><div class="card-body d-flex justify-content-between">
  <div><strong><?= e($a['title']) ?></strong> <?= $a['is_active'] ? '<span class="badge text-bg-success">active</span>' : '<span class="badge text-bg-secondary">inactive</span>' ?>
    <p class="mb-0 text-muted"><?= e($a['body']) ?></p>
    <span class="small text-muted"><?= e($a['starts_at'] ?? 'now') ?> → <?= e($a['ends_at'] ?? 'no end') ?></span></div>
  <form method="post" action="/admin/announcements/<?= (int)$a['id'] ?>/delete" onsubmit="return confirm('Delete this announcement?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Delete</button></form>
</div></div>
<?php endforeach; ?>
<?php if (!$announcements): ?><div class="alert alert-light border">No announcements yet.</div><?php endif; ?>
</div>
</div>
