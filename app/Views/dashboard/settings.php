<?php use App\Services\QrService; use App\Services\TotpService; ?>
<h1 class="h3 fw-bold">Settings</h1>
<div class="row g-3">
<div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Profile</h2>
  <form method="post" action="/dashboard/settings">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Name</label><input name="name" class="form-control" value="<?= e($user['name']) ?>" aria-label="Name"></div>
    <div class="mb-2"><label class="form-label small">Email</label><input class="form-control" value="<?= e($user['email']) ?>" disabled aria-label="Email"></div>
    <div class="mb-2"><label class="form-label small">Phone</label><input name="phone" class="form-control" value="<?= e($user['phone']) ?>" aria-label="Phone"></div>
    <div class="mb-2"><label class="form-label small">Business timezone</label>
      <select name="timezone" class="form-select" aria-label="Business timezone">
        <?php foreach (['America/New_York','America/Chicago','America/Denver','America/Phoenix','America/Los_Angeles','America/Anchorage','Pacific/Honolulu','Europe/London','Europe/Berlin','Asia/Kolkata','Australia/Sydney','UTC'] as $tz): ?>
        <option <?= $business['timezone'] === $tz ? 'selected' : '' ?>><?= e($tz) ?></option>
        <?php endforeach; ?>
      </select></div>
    <div class="mb-3"><label class="form-label small">New password</label><input name="password" type="password" class="form-control" minlength="8" placeholder="Leave blank to keep current" aria-label="New password"></div>
    <button class="btn btn-primary">Save settings</button>
  </form>
</div></div></div>
<div class="col-lg-6"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Two-factor authentication (TOTP)</h2>
  <?php if (!empty($user['totp_enabled'])): ?>
    <p class="text-success">✓ 2FA is enabled for your account.</p>
    <form method="post" action="/dashboard/settings/2fa/disable" onsubmit="return confirm('Disable two-factor authentication?')"><?= csrf_field() ?><button class="btn btn-outline-danger">Disable 2FA</button></form>
  <?php elseif (!empty($totpSecret)): ?>
    <p>Scan this QR with Google Authenticator / Authy, then enter the 6-digit code:</p>
    <div class="text-center my-3"><?= QrService::img(TotpService::otpauthUrl($totpSecret, $user['email']), 200, 'TOTP setup') ?></div>
    <p class="small text-muted text-center">Manual key: <code><?= e($totpSecret) ?></code></p>
    <form method="post" action="/dashboard/settings/2fa/enable" class="d-flex gap-2">
      <?= csrf_field() ?>
      <input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" class="form-control text-center fs-5" placeholder="000000" required aria-label="000000">
      <button class="btn btn-success">Enable 2FA</button>
    </form>
  <?php else: ?>
    <p class="text-muted">Add an authenticator-app code on top of your password. Recommended for owners and admins.</p>
    <form method="post" action="/dashboard/settings/2fa/setup"><?= csrf_field() ?><button class="btn btn-primary">Set up 2FA</button></form>
  <?php endif; ?>
</div></div></div>
</div>
