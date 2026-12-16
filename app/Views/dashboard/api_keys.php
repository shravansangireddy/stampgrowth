<h1 class="h3 fw-bold">API keys &amp; webhooks <span class="badge text-bg-warning text-dark">PREMIUM</span></h1>
<?php if (!empty($newKey)): ?>
<div class="alert alert-success">Your new API key (shown once — copy it now):<br><code class="fs-6"><?= e($newKey) ?></code></div>
<?php endif; ?>
<p class="text-muted">Base URL <code><?= e(app_url('api/v1')) ?></code> · Bearer auth · 120 requests/min/key · <a href="/api-docs">API documentation</a></p>
<div class="row g-3">
<div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">API keys</h2>
  <table class="table table-sm align-middle"><thead><tr><th>Name</th><th>Key</th><th>Last used</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($keys as $key): ?>
  <tr><td><?= e($key['name']) ?></td><td><code><?= e($key['key_prefix']) ?>…</code></td>
  <td><?= e($key['last_used_at'] ? time_ago($key['last_used_at']) : 'never') ?></td>
  <td><?= $key['is_active'] ? '<span class="badge text-bg-success">active</span>' : '<span class="badge text-bg-secondary">revoked</span>' ?></td>
  <td class="text-end"><?php if ($key['is_active']): ?><form method="post" action="/dashboard/api-keys/<?= (int)$key['id'] ?>/revoke" onsubmit="return confirm('Revoke this key?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Revoke</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$keys): ?><tr><td colspan="5" class="text-muted">No keys yet.</td></tr><?php endif; ?>
  </tbody></table>
  <form method="post" action="/dashboard/api-keys" class="d-flex gap-2">
    <?= csrf_field() ?>
    <input name="name" class="form-control" placeholder="Key name, e.g. POS integration" required>
    <button class="btn btn-primary">Create key</button>
  </form>
</div></div></div>
<div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Webhooks</h2>
  <table class="table table-sm align-middle"><thead><tr><th>URL</th><th>Events</th><th></th></tr></thead><tbody>
  <?php foreach ($webhooks as $hook): ?>
  <tr><td class="small text-break"><?= e($hook['url']) ?></td><td class="small"><?= e($hook['events']) ?></td>
  <td class="text-end"><form method="post" action="/dashboard/webhooks/<?= (int)$hook['id'] ?>/delete" onsubmit="return confirm('Delete this webhook?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Delete</button></form></td></tr>
  <?php endforeach; ?>
  <?php if (!$webhooks): ?><tr><td colspan="3" class="text-muted">No webhooks yet.</td></tr><?php endif; ?>
  </tbody></table>
  <form method="post" action="/dashboard/webhooks">
    <?= csrf_field() ?>
    <div class="mb-2"><input name="url" type="url" class="form-control" placeholder="https://your-pos.example.com/hooks/loyalty" required></div>
    <div class="d-flex gap-3 mb-2">
      <label class="form-check"><input type="checkbox" name="events[]" value="stamp.created" class="form-check-input" checked> stamp.created</label>
      <label class="form-check"><input type="checkbox" name="events[]" value="reward.redeemed" class="form-check-input" checked> reward.redeemed</label>
    </div>
    <button class="btn btn-primary">Add webhook</button>
    <div class="form-text">Payloads are HMAC-signed; failures retry with exponential backoff.</div>
  </form>
</div></div></div>
</div>
