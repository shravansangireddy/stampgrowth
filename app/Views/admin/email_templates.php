<h1 class="h3 fw-bold">Email templates</h1>
<p class="text-muted">Placeholders like <code>{{name}}</code>, <code>{{business}}</code>, <code>{{code}}</code> are replaced when sending.</p>
<?php foreach ($templates as $t): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5"><?= e($t['name']) ?> <code class="small"><?= e($t['slug']) ?></code></h2>
  <form method="post" action="/admin/email-templates/<?= (int)$t['id'] ?>">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Subject</label><input name="subject" class="form-control" value="<?= e($t['subject']) ?>" aria-label="Subject"></div>
    <div class="mb-2"><label class="form-label small">Body (HTML)</label><textarea name="body_html" rows="5" class="form-control" aria-label="Body (HTML)"><?= e($t['body_html']) ?></textarea></div>
    <button class="btn btn-primary btn-sm">Save template</button>
  </form>
</div></div>
<?php endforeach; ?>
