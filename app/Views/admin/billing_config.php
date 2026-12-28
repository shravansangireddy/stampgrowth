<h1 class="h3 fw-bold">Billing configuration</h1>
<p class="text-muted">Stripe card checkout is the <strong>primary payment provider</strong> when configured (build 20261215b);
PayPal Subscriptions is secondary when configured. Live mode only — no demo checkout.
Secrets live in <code>.env</code> and are never shown here.</p>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5"><span aria-hidden="true">💙</span> PayPal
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
    the PayPal option stays hidden and copy reads Stripe-only (build 20261216a).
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

<div class="card border-0 shadow-sm mt-3"><div class="card-body">
  <h2 class="h5"><span aria-hidden="true">📱</span> Twilio Verify (SMS join codes)
    <?php if (!empty($verify['configured'])): ?><span class="badge text-bg-success">configured</span>
    <?php else: ?><span class="badge text-bg-warning">not configured</span><?php endif; ?>
  </h2>
  <table class="table table-sm align-middle mb-3"><tbody>
    <tr><th style="width:260px">TWILIO_SID / TWILIO_TOKEN</th>
        <td><?= (!empty($verify['account_sid_set']) && !empty($verify['auth_token_set'])) ? '✅ set (hidden)' : '❌ missing' ?></td></tr>
    <tr><th>TWILIO_FROM</th><td><?= !empty($verify['from_set']) ? '✅ set' : '❌ missing — needed for win-back/campaign texts, not for Verify' ?></td></tr>
    <tr><th>TWILIO_VERIFY_SID</th><td><?= !empty($verify['verify_sid_set']) ? '✅ set' : '❌ missing' ?></td></tr>
  </tbody></table>
  <?php if (!empty($verify['configured'])): ?>
  <div class="alert alert-success mb-0">✅ Join codes go through Twilio Verify: Twilio generates, texts and
  checks the code (<?= (int)$verify['code_minutes'] ?>-minute expiry, guess cap on Twilio's side), and StampGrowth never stores it.
  On a trial account Twilio still only messages numbers verified in its console — customers see that
  refusal honestly and get pointed at email join. Win-back and campaign texts are custom bodies, so they
  stay blocked until Twilio is upgraded.</div>
  <?php else: ?>
  <div class="alert alert-warning mb-0">⚠️ <strong>Join codes are using the sms_queue fallback.</strong>
  A Twilio trial rejects custom SMS bodies with <code>572006</code>, so those codes will not arrive.
  Fix: in the <strong>Twilio Console → Verify → Services</strong>, create a service (e.g. “StampGrowth”),
  copy its <strong>Service SID</strong> (starts <code>VA</code>), and add <code>TWILIO_VERIFY_SID=VA…</code>
  to the server <code>.env</code> next to the other <code>TWILIO_*</code> lines. No deploy needed after that —
  the next join request picks it up.</div>
  <?php endif; ?>
</div></div>
