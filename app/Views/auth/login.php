<?php
// Build 20261224b: accessibility pass on the login screens (WCAG 2.2 AA).
// Errors return tied to their form (aria-invalid + aria-describedby, focus
// moved to the error summary by app.js), the email/business code is kept
// but the password/PIN never is, and the tab pattern is completed.
$loginError = $loginError ?? null;
$activeTab = ($loginError['tab'] ?? 'email') === 'pin' ? 'pin' : 'email';
$emailError = $activeTab === 'email' ? ($loginError['message'] ?? null) : null;
$pinError = $activeTab === 'pin' ? ($loginError['message'] ?? null) : null;
?>
<section class="container py-5" style="max-width:520px">
  <h1 class="fw-bold text-center">Welcome back</h1>
  <p class="text-muted text-center">Store owners and admins log in with email and password. Staff can use the Staff PIN tab.<br>
  Shopping here? <a class="ls-tap-link" href="/customer/login">Customer login — open your loyalty cards</a></p>
  <div class="card border-0 shadow-sm p-4">
    <ul class="nav nav-tabs mb-3" role="tablist" aria-label="Log in method">
      <li class="nav-item" role="presentation"><button class="nav-link<?= $activeTab === 'email' ? ' active' : '' ?>" id="tab-btn-email" data-bs-toggle="tab" data-bs-target="#tab-email" type="button" role="tab" aria-controls="tab-email" aria-selected="<?= $activeTab === 'email' ? 'true' : 'false' ?>" tabindex="<?= $activeTab === 'email' ? '0' : '-1' ?>">Email + password</button></li>
      <li class="nav-item" role="presentation"><button class="nav-link<?= $activeTab === 'pin' ? ' active' : '' ?>" id="tab-btn-pin" data-bs-toggle="tab" data-bs-target="#tab-pin" type="button" role="tab" aria-controls="tab-pin" aria-selected="<?= $activeTab === 'pin' ? 'true' : 'false' ?>" tabindex="<?= $activeTab === 'pin' ? '0' : '-1' ?>">Staff PIN</button></li>
    </ul>
    <div class="tab-content">
      <div class="tab-pane fade<?= $activeTab === 'email' ? ' show active' : '' ?>" id="tab-email" role="tabpanel" aria-labelledby="tab-btn-email" tabindex="0">
        <h2 class="h5">Store owner or admin login</h2>
        <p class="text-muted small">For store owners, admins, and staff who have a password.</p>
        <form method="post" action="/login">
          <?= csrf_field() ?>
          <?php if ($emailError): ?>
          <div class="alert alert-danger" id="login-email-error" tabindex="-1" data-focus-on-load><?= e($emailError) ?></div>
          <?php endif; ?>
          <div class="mb-3"><label class="form-label" for="login-email">Email</label><input id="login-email" name="email" type="email" class="form-control" required autocomplete="email" value="<?= e($loginError['email'] ?? '') ?>"<?php if ($emailError): ?> aria-invalid="true" aria-describedby="login-email-error"<?php endif; ?>></div>
          <div class="mb-3"><label class="form-label" for="login-password">Password</label>
            <div class="input-group">
              <input id="login-password" name="password" type="password" class="form-control" required autocomplete="current-password"<?php if ($emailError): ?> aria-invalid="true" aria-describedby="login-email-error"<?php endif; ?>>
              <button class="btn btn-outline-secondary" type="button" data-toggle-visibility="login-password" aria-controls="login-password" aria-pressed="false" aria-label="Show password">Show</button>
            </div>
          </div>
          <button class="btn btn-primary w-100">Log in</button>
          <div class="text-center mt-2 small"><a class="ls-tap-link" href="/forgot-password">Forgot password?</a> · <a class="ls-tap-link" href="/signup">Start free trial</a></div>
        </form>
      </div>
      <div class="tab-pane fade<?= $activeTab === 'pin' ? ' show active' : '' ?>" id="tab-pin" role="tabpanel" aria-labelledby="tab-btn-pin" tabindex="0">
        <h2 class="h5">Staff PIN login</h2>
        <p class="text-muted small">For staff at the counter — no email needed.</p>
        <form method="post" action="/login/pin">
          <?= csrf_field() ?>
          <?php if ($pinError): ?>
          <div class="alert alert-danger" id="login-pin-error" tabindex="-1" data-focus-on-load><?= e($pinError) ?></div>
          <?php endif; ?>
          <div class="mb-3"><label class="form-label" for="login-business_code">Business code</label>
            <input id="login-business_code" name="business_code" class="form-control text-uppercase" required placeholder="e.g. SCOOP" autocomplete="off" autocapitalize="characters" spellcheck="false" value="<?= e($loginError['business_code'] ?? '') ?>" aria-describedby="login-business-code-hint<?= $pinError ? ' login-pin-error' : '' ?>"<?php if ($pinError): ?> aria-invalid="true"<?php endif; ?>>
            <div class="form-text" id="login-business-code-hint">Your store's short code. The owner can see it in their dashboard under “Business code (staff PIN login)” — ask your manager if you don't know it.</div>
          </div>
          <div class="mb-3"><label class="form-label" for="login-pin">4-digit PIN</label>
            <div class="input-group">
              <input id="login-pin" name="pin" type="password" inputmode="numeric" autocomplete="off" pattern="[0-9]{4}" maxlength="4" title="Enter your 4-number PIN" class="form-control fs-4 text-center" required placeholder="••••" aria-describedby="login-pin-hint<?= $pinError ? ' login-pin-error' : '' ?>"<?php if ($pinError): ?> aria-invalid="true"<?php endif; ?>>
              <button class="btn btn-outline-secondary" type="button" data-toggle-visibility="login-pin" aria-controls="login-pin" aria-pressed="false" aria-label="Show PIN">Show</button>
            </div>
            <div class="form-text" id="login-pin-hint">4 numbers, the PIN your manager gave you.</div>
          </div>
          <button class="btn btn-primary w-100 btn-lg">Open staff app</button>
        </form>
      </div>
    </div>
  </div>
  <?php if (is_demo_mode()): ?>
  <div class="alert alert-info mt-3 small">
    <strong>Demo logins</strong> (change before production):<br>
    Super admin: admin@loyaltystamp.test / Admin123!<br>
    Owner: owner@scoop.test / Owner123!<br>
    Staff: staff@scoop.test / Staff123! — or code <strong>SCOOP</strong> + PIN <strong>1234</strong><br>
    Customer: customer@demo.test via <a class="ls-tap-link" href="/customer/login">one-time code</a>
  </div>
  <?php endif; ?>
</section>
