<h1 class="h3 fw-bold">API keys &amp; webhooks <span class="badge text-bg-warning text-dark">PREMIUM</span></h1>
<?php if (!empty($newKey)): ?>
<div class="alert alert-success">Your new API key (shown once — copy it now):<br><code class="fs-6"><?= e($newKey) ?></code></div>
<?php endif; ?>
<p class="text-muted">Base URL <code><?= e(app_url('api/v1')) ?></code> · Bearer auth · 120 requests/min/key · <a href="/api-docs">API documentation</a></p>
<div class="row g-3">
<div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">API keys</h2>
  <table class="table table-sm align-middle"><thead><tr><th>Name</th><th>Key</th><th>Scopes</th><th>Last used</th><th>Status</th><th></th></tr></thead><tbody>
  <?php foreach ($keys as $key): ?>
  <tr><td><?= e($key['name']) ?></td><td><code><?= e($key['key_prefix']) ?>…</code></td>
  <td class="small"><?php foreach (\App\Services\ApiKeyService::parseScopes($key['scopes'] ?? 'full') ?: ['full'] as $sc): ?><span class="badge text-bg-light border me-1"><?= e($sc) ?></span><?php endforeach; ?></td>
  <td><?= e($key['last_used_at'] ? time_ago($key['last_used_at']) : 'never') ?></td>
  <td><?= $key['is_active'] ? '<span class="badge text-bg-success">active</span>' : '<span class="badge text-bg-secondary">revoked</span>' ?></td>
  <td class="text-end"><?php if ($key['is_active']): ?><form method="post" action="/dashboard/api-keys/<?= (int)$key['id'] ?>/revoke" onsubmit="return confirm('Revoke this key?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Revoke</button></form><?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$keys): ?><tr><td colspan="6" class="text-muted">No keys yet.</td></tr><?php endif; ?>
  </tbody></table>
  <form method="post" action="/dashboard/api-keys">
    <?= csrf_field() ?>
    <div class="mb-2"><input name="name" class="form-control" placeholder="Key name, e.g. Claude analytics" required aria-label="Key name, e.g. Claude analytics"></div>
    <div class="mb-2 small">
      <?php foreach (\App\Services\ApiKeyService::SCOPES as $sc => $label): ?>
      <label class="form-check"><input type="checkbox" name="scopes[]" value="<?= e($sc) ?>" class="form-check-input"<?= $sc === 'analytics' ? ' checked' : '' ?>>
        <code><?= e($sc) ?></code> — <?= e($label) ?></label>
      <?php endforeach; ?>
      <div class="form-text">Give an AI assistant <code>analytics</code> only. It can answer questions but can't stamp, redeem or see full emails and phones. Keys created before scopes existed are <code>full</code>.</div>
    </div>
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
    <div class="mb-2"><input name="url" type="url" class="form-control" placeholder="https://your-pos.example.com/hooks/loyalty" required aria-label="https://your-pos.example.com/hooks/loyalty"></div>
    <div class="mb-2 small">
      <?php foreach (\App\Services\WebhookService::EVENTS as $event => $label): ?>
      <label class="form-check"><input type="checkbox" name="events[]" value="<?= e($event) ?>" class="form-check-input"<?= in_array($event, \App\Services\WebhookService::DEFAULT_EVENTS, true) ? ' checked' : '' ?>>
        <code><?= e($event) ?></code> — <?= e($label) ?></label>
      <?php endforeach; ?>
    </div>
    <button class="btn btn-primary">Add webhook</button>
    <div class="form-text">Payloads are HMAC-signed; failures retry with exponential backoff.
    Review events carry ids and timestamps only — never a customer's name, email or phone,
    and never the words they left you privately. A click means someone opened the Google
    review page; Google doesn't tell anyone who actually reviewed.</div>
  </form>
</div></div></div>
</div>

<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <h2 class="h5"><span aria-hidden="true">🤖</span> Ask an AI assistant about your shop (MCP)</h2>
  <p class="text-muted small mb-2">StampGrowth runs a read-only <a href="/mcp-docs">MCP server</a> at
  <code><?= e(app_url('mcp')) ?></code>. Create a key above with the <code>analytics</code> scope, then connect:</p>
  <ul class="small">
    <li><strong>Claude:</strong> Customize → Connectors → Add custom connector. URL <code><?= e(app_url('mcp')) ?></code>,
      then under request headers add <code>Authorization: Bearer YOUR_KEY</code>.</li>
    <li><strong>Muse:</strong> ask Muse to connect the StampGrowth MCP server at <code><?= e(app_url('mcp')) ?></code> —
      it will open a secure page for the key, so the key never goes in chat.</li>
    <li><strong>ChatGPT:</strong> not yet. ChatGPT's custom servers need OAuth sign-in rather than an API key, and that's a later phase.</li>
  </ul>
  <p class="small mb-0">Try: <em>“Who hasn't visited in 30 days?” · “Which hours are slowest?” ·
  “How many customers are one stamp from a reward?”</em> The assistant can't change anything —
  stamps, redemptions and campaigns stay in this dashboard.</p>
</div></div>
