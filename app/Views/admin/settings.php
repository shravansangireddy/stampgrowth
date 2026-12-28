<h1 class="h3 fw-bold">System settings</h1>
<div class="card border-0 shadow-sm"><div class="card-body">
  <form method="post" action="/admin/settings">
    <?= csrf_field() ?>
    <?php
    $known = [
      'app_name' => 'Application name',
      'support_email' => 'Support email',
      'trial_days' => 'Trial length (days)',
      'grace_days' => 'Payment grace period (days)',
      'maintenance_mode' => 'Maintenance mode (0/1)',
      'signups_open' => 'Public sign-ups open (0/1)',
    ];
    foreach ($known as $key => $label): ?>
    <div class="mb-2"><label class="form-label small"><?= e($label) ?> <code><?= e($key) ?></code></label>
      <input name="settings[<?= e($key) ?>]" class="form-control" value="<?= e($settings[$key] ?? '') ?>" aria-label="Settings"></div>
    <?php endforeach; ?>
    <?php foreach ($settings as $key => $value): if (isset($known[$key])) continue; ?>
    <div class="mb-2"><label class="form-label small"><code><?= e($key) ?></code></label>
      <input name="settings[<?= e($key) ?>]" class="form-control" value="<?= e($value) ?>" aria-label="Settings"></div>
    <?php endforeach; ?>
    <button class="btn btn-primary">Save settings</button>
    <div class="form-text">Secrets (PayPal, Stripe, SMTP, VAPID) belong in <code>.env</code>, never here.</div>
  </form>
</div></div>
