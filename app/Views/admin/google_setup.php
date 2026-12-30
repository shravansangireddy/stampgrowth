<?php
/**
 * Google & AI setup status (build 20261229a): the operator's readiness
 * checklist for turning on Google Business Profile review monitoring and
 * AI reply drafts.
 *
 * Google guards Business Profile API access behind two manual approvals
 * (API access application + OAuth scope verification), and the AI provider
 * needs a key and a model. This page shows exactly which checkboxes are
 * ticked and which aren't — booleans only, never values — so the operator
 * can see at a glance what's left before flipping GOOGLE_GBP_ENABLED.
 *
 * The live owner-facing flow is at /dashboard/review-monitoring; this page
 * is the operator-side mirror of what it will say when it's off versus on.
 */
$status = $status ?? [];
$aiConfigured = !empty($aiConfigured);
$aiModel = $aiModel ?? '';
$aiBaseUrl = $aiBaseUrl ?? '';
$cryptoReady = !empty($cryptoReady);
$migrationOk = !empty($migrationOk);
$connections = (int)($connections ?? 0);
$listings = (int)($listings ?? 0);
$syncing = (int)($syncing ?? 0);
$reviews = (int)($reviews ?? 0);

$configured = !empty($status['configured']);
$enabled = !empty($status['enabled']);
$clientIdSet = !empty($status['client_id_set']);
$clientSecretSet = !empty($status['client_secret_set']);
$encryptionKeySet = !empty($status['encryption_key_set']);
$pubsubTopicSet = !empty($status['pubsub_topic_set']);
$pubsubTokenSet = !empty($status['pubsub_token_set']);
$redirectUri = $status['redirect_uri'] ?? '';

// A check is either ✅ (done), ⚠️ (optional, not set), or ❌ (blocking).
function check(bool $done, string $label, string $why, string $optional = ''): string {
    $icon = $done ? '✅' : ($optional ? '⚠️' : '❌');
    $cls  = $done ? 'text-success' : ($optional ? 'text-warning' : 'text-danger');
    $note = $done ? '' : ($optional !== '' ? ' <span class="text-muted small">(optional — ' . e($optional) . ')</span>' : '');
    return '<tr><td class="' . $cls . '">' . $icon . '</td>'
         . '<td><strong>' . e($label) . '</strong>' . $note . '</td>'
         . '<td class="text-muted small">' . e($why) . '</td></tr>';
}
?>
<h1 class="h3 fw-bold"><span aria-hidden="true">🔗</span> Google &amp; AI setup</h1>
<p class="text-muted">
  This is the operator's checklist for switching on <strong>Google Business Profile review monitoring</strong>
  and <strong>AI reply drafts</strong>. Both are coded and waiting — the gating work is Google's approvals
  and your <code>.env</code> credentials, not more code. Owner docs are in
  <code>docs/google-business-profile-setup.md</code>.
</p>

<!-- Overall readiness banner -->
<?php if ($configured && $cryptoReady && $migrationOk): ?>
<div class="alert alert-success">
  <strong>✅ Ready to connect shops.</strong> Google Business Profile monitoring is fully configured.
  Owners can now see the Connect button on <a href="/dashboard/review-monitoring">their monitoring page</a>.
  <?= $aiConfigured ? 'AI reply drafts are also configured.' : 'AI reply drafts are not configured yet (see below).' ?>
</div>
<?php else: ?>
<div class="alert alert-warning">
  <strong>⚠️ Not ready.</strong> Steps below show what's blocking. The owner dashboard will keep saying
  "monitoring isn't available yet" until every blocking check passes.
</div>
<?php endif; ?>

<!-- Database migration check -->
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">1. Database</h2>
  <?php if ($migrationOk): ?>
  <p class="text-success mb-0">✅ Migration 014 tables exist (gbp_connections, gbp_locations, google_reviews, ai_draft_usage, review_ai_settings).</p>
  <?php else: ?>
  <div class="alert alert-danger mb-0">
    <strong>❌ Migration 014 hasn't run yet.</strong> The review monitoring tables don't exist.
    Run <code>database/migrations/014_gbp_monitoring.sql</code> on your database before anything else.
    <br><code class="small">mysql -u USER DATABASE &lt; database/migrations/014_gbp_monitoring.sql</code>
  </div>
  <?php endif; ?>
</div></div>

<!-- APP_KEY / encryption check -->
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">2. Encryption (APP_KEY)</h2>
  <?php if ($cryptoReady): ?>
  <p class="text-success mb-0">✅ <code>APP_KEY</code> is set and long enough to encrypt OAuth tokens. (Tokens are AES-256-GCM encrypted at rest.)</p>
  <?php else: ?>
  <div class="alert alert-danger mb-0">
    <strong>❌ <code>APP_KEY</code> is missing, too short, or a placeholder.</strong> Google OAuth tokens
    can't be stored safely without it. Set a long random string in <code>.env</code>:
    <br><code class="small">APP_KEY=<?= e(bin2hex(random_bytes(16))) ?>...</code>
    <br><span class="text-muted">Generate one with: <code>php -r "echo bin2hex(random_bytes(32));"</code></span>
  </div>
  <?php endif; ?>
</div></div>

<!-- Google Business Profile OAuth -->
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">3. Google Business Profile API (review monitoring)</h2>
  <table class="table table-sm align-middle mb-3">
    <thead><tr><th style="width:40px"></th><th>Setting</th><th>Why it matters</th></tr></thead>
    <tbody>
      <?= check($enabled, 'GOOGLE_GBP_ENABLED=true',
                'Master switch. Keep false until BOTH approvals land (API access + OAuth scope verification). Flipping it early sends owners into a consent screen that ends in a 403.') ?>
      <?= check($clientIdSet, 'GOOGLE_GBP_CLIENT_ID',
                'OAuth 2.0 Web Application client ID from the Google Cloud project. Registered redirect URI must be exactly: ' . $redirectUri) ?>
      <?= check($clientSecretSet, 'GOOGLE_GBP_CLIENT_SECRET',
                'OAuth 2.0 client secret. Server-side only; never reaches a browser or a log.') ?>
      <?= check($encryptionKeySet, 'CryptoService key',
                'Derived from APP_KEY. Required before any token can be stored.') ?>
      <?= check($pubsubTopicSet, 'GOOGLE_PUBSUB_TOPIC',
                'Full Pub/Sub topic name (projects/{project}/topics/{topic}) for instant review notifications. Without it, reviews sync on the 6-hour schedule instead.',
                'scheduled sync works without it') ?>
      <?= check($pubsubTokenSet, 'GOOGLE_PUBSUB_TOKEN',
                'Random string you invent; the push subscription sends it as ?token=... and the webhook refuses everything without it.',
                'scheduled sync works without it') ?>
    </tbody>
  </table>

  <?php if (!$enabled): ?>
  <div class="alert alert-light border">
    <strong>🔒 Why the switch is separate from the credentials:</strong> Google approves Business Profile API
    access <em>by application</em>, and <em>business.manage</em> scope verification is a separate review.
    You may have credentials weeks before Google says yes. Until then, leave
    <code>GOOGLE_GBP_ENABLED=false</code> — the dashboard will say "not available yet" rather than
    sending owners into a broken consent screen.
  </div>
  <?php endif; ?>

  <div class="alert alert-light border mb-0">
    <strong>Registered OAuth redirect URI:</strong><br>
    <code><?= e($redirectUri) ?></code><br>
    <span class="text-muted small">This exact string must be added to your OAuth client's "Authorized redirect URIs"</span>
  </div>
</div></div>

<!-- AI reply drafts -->
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">4. AI reply drafts</h2>
  <?php if ($aiConfigured): ?>
  <table class="table table-sm align-middle mb-3">
    <tbody>
      <tr><td class="text-success">✅</td><td><strong>AI_API_KEY</strong></td><td class="text-muted small">Set (hidden)</td></tr>
      <tr><td class="text-success">✅</td><td><strong>AI_MODEL</strong></td><td class="text-muted small"><code><?= e($aiModel) ?></code></td></tr>
      <tr><td class="text-success">✅</td><td><strong>AI_BASE_URL</strong></td><td class="text-muted small"><code><?= e($aiBaseUrl ?: 'https://api.openai.com/v1 (default)') ?></code></td></tr>
    </tbody>
  </table>
  <p class="text-muted mb-0 small">
    Any OpenAI-compatible <code>/chat/completions</code> endpoint works: OpenAI, Azure OpenAI, or a local model server.
    Drafts are always owner-edited before posting; nothing posts itself.
    Plan allowances: GROWTH 50/mo, PREMIUM 300/mo.
  </p>
  <?php else: ?>
  <table class="table table-sm align-middle mb-3">
    <tbody>
      <tr><td class="<?= trim((string)\App\Core\Env::get('AI_API_KEY','')) !== '' ? 'text-success' : 'text-danger' ?>"><?= trim((string)\App\Core\Env::get('AI_API_KEY','')) !== '' ? '✅' : '❌' ?></td>
          <td><strong>AI_API_KEY</strong></td>
          <td class="text-muted small">Your OpenAI or compatible API key</td></tr>
      <tr><td class="<?= $aiModel !== '' ? 'text-success' : 'text-danger' ?>"><?= $aiModel !== '' ? '✅' : '❌' ?></td>
          <td><strong>AI_MODEL</strong></td>
          <td class="text-muted small">e.g. <code>gpt-4o-mini</code>, <code>gpt-4o</code>, or a local model name</td></tr>
    </tbody>
  </table>
  <div class="alert alert-light border mb-0">
    <strong>Without these, the reply box stays a plain reply box.</strong> The dashboard says "AI drafts aren't
    set up" rather than offering a button that fails. Failed drafts don't count against the shop's month.
  </div>
  <?php endif; ?>
</div></div>

<!-- Current connection stats (only meaningful once migration 014 runs) -->
<?php if ($migrationOk): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5 fw-bold">5. Live connection stats</h2>
  <div class="row text-center">
    <div class="col"><div class="h2 fw-bold"><?= $connections ?></div><div class="text-muted small">Connected shops</div></div>
    <div class="col"><div class="h2 fw-bold"><?= $listings ?></div><div class="text-muted small">Google listings</div></div>
    <div class="col"><div class="h2 fw-bold"><?= $syncing ?></div><div class="text-muted small">Syncing</div></div>
    <div class="col"><div class="h2 fw-bold"><?= $reviews ?></div><div class="text-muted small">Reviews stored</div></div>
  </div>
</div></div>
<?php endif; ?>

<!-- Quick reference -->
<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5 fw-bold">Quick reference</h2>
  <table class="table table-sm align-middle mb-0">
    <tbody>
      <tr><th style="width:220px">Owner connects at</th>
          <td><a href="/dashboard/review-monitoring">/dashboard/review-monitoring</a></td></tr>
      <tr><th>Owner replies inbox</th>
          <td><a href="/dashboard/google-reviews">/dashboard/google-reviews</a></td></tr>
      <tr><th>Pub/Sub webhook URL</th>
          <td><code><?= e(app_url('webhooks/google/pubsub')) ?></code></td></tr>
      <tr><th>Setup docs</th>
          <td><code>docs/google-business-profile-setup.md</code></td></tr>
      <tr><th>Required Google APIs</th>
          <td class="small">Business Profile — Account Management, Business Information, My Business v4 (reviews/replies), Places API (New) for snapshots. Enable each in the Google Cloud project.</td></tr>
    </tbody>
  </table>
</div></div>
