<h1 class="h3 fw-bold">Billing configuration</h1>
<p class="text-muted">Stripe card checkout is the <strong>primary payment provider</strong> when configured (build 20261215b);
PayPal Subscriptions is secondary when configured. Live mode only — no demo checkout.
Secrets live in <code>.env</code> and are never shown here.</p>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">💙 PayPal
    <?php if ($status['configured']): ?>
    <span class="badge text-bg-success">configured</span>
    <?php else: ?>
    <span class="badge text-bg-warning">not configured</span>
    <?php endif; ?>
    <span class="badge text-bg-<?= $status['mode'] === 'live' ? 'primary' : 'secondary' ?>"><?= e(strtoupper($status['mode'])) ?> mode</span>
    <?php if ($status['provider'] === 'paypal'): ?><span class="badge text-bg-info">default provider</span><?php endif; ?>
  </h2>
  <table class="table table-sm align-middle mb-3">
    <tbody>
      <tr><th style="width:260px">Merchant PayPal account</th>
          <td><strong><?= e($status['merchant_email']) ?></strong>
          <span class="text-muted small">(PAYPAL_MERCHANT_EMAIL — display/config only)</span></td></tr>
      <tr><th>PAYPAL_CLIENT_ID</th><td><?= $status['client_id_set'] ? '✅ set' : '❌ missing' ?></td></tr>
      <tr><th>PAYPAL_CLIENT_SECRET</th><td><?= $status['client_secret_set'] ? '✅ set (hidden)' : '❌ missing' ?></td></tr>
      <tr><th>PAYPAL_WEBHOOK_ID</th><td><?= $status['webhook_id_set'] ? '✅ set' : '❌ missing — webhook events will be rejected until set' ?></td></tr>
      <tr><th>PAYPAL_MODE</th><td><code><?= e($status['mode']) ?></code></td></tr>
      <tr><th>Webhook URL to register</th>
          <td><code><?= e($status['webhook_url']) ?></code></td></tr>
      <tr><th>Webhook events</th>
          <td><?php foreach ($status['webhook_events'] as $event): ?>
            <code class="d-inline-block me-1 mb-1"><?= e($event) ?></code><?php endforeach; ?></td></tr>
    </tbody>
  </table>
  <?php if ($status['missing']): ?>
  <div class="alert alert-warning mb-0">⚠️ <strong>Setup incomplete.</strong> Missing:
    <?php foreach ($status['missing'] as $name): ?><code><?= e($name) ?></code> <?php endforeach; ?>
    <br>Until <code>PAYPAL_CLIENT_ID</code> + <code>PAYPAL_CLIENT_SECRET</code> are set in <code>.env</code>,
    checkout shows “PayPal checkout is being connected — please contact support”.
    Get credentials at <strong>developer.paypal.com → Apps &amp; Credentials → Live → Create App</strong>
    (use the <?= e($status['merchant_email']) ?> account), create the webhook above with the listed
    events, then add all values to <code>.env</code> and purge cache.</div>
  <?php else: ?>
  <div class="alert alert-success mb-0">✅ PayPal is fully configured. New signups approve a PayPal
    subscription ($0 for the 14-day trial, first charge at trial end to <?= e($status['merchant_email']) ?>).</div>
  <?php endif; ?>
</div></div>

<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Stripe (optional secondary)
    <?php if ($status['stripe_configured']): ?><span class="badge text-bg-success">configured</span>
    <?php else: ?><span class="badge text-bg-secondary">not configured</span><?php endif; ?>
    <?php if ($status['provider'] === 'stripe'): ?><span class="badge text-bg-info">default provider</span><?php endif; ?>
  </h2>
  <p class="text-muted mb-0">Stripe is primary automatically when its key is set; set <code>PAYMENT_PROVIDER=paypal</code>
  only to force PayPal first. Existing subscriptions keep their own provider;
  legacy <code>demo</code> rows are grandfathered and labelled as such.</p>
</div></div>
