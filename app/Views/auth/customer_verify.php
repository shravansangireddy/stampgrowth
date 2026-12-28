<?php $otpError = $otpError ?? null; ?>
<section class="container py-5" style="max-width:420px">
  <h1 class="fw-bold text-center">Enter your code</h1>
  <p class="text-muted text-center" id="otp-instructions">We emailed a 6-digit code to <strong><?= e($email) ?></strong><?php if (!empty($from)): ?> from <?= e($from) ?><?php endif; ?>. It works for 15 minutes.</p>
  <form method="post" action="/customer/login/verify" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <input type="hidden" name="email" value="<?= e($email) ?>">
    <?php if ($otpError): ?>
    <div class="alert alert-danger" id="otp-error" tabindex="-1" data-focus-on-load><?= e($otpError) ?></div>
    <?php endif; ?>
    <?php /* No autofocus (20261224b): it skipped the heading and the
             "we emailed…" instructions for screen reader and magnifier
             users. The label is visible, and after an error focus goes
             to the error summary instead. */ ?>
    <div class="mb-3"><label class="form-label" for="otp-code">6-digit code</label>
      <input id="otp-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" title="Enter the 6 numbers from your email" class="form-control form-control-lg text-center fs-3" required placeholder="000000" aria-describedby="otp-code-hint<?= $otpError ? ' otp-error' : '' ?>"<?php if ($otpError): ?> aria-invalid="true"<?php endif; ?>>
      <div class="form-text text-center" id="otp-code-hint">6 numbers, from the email we just sent.</div>
    </div>
    <button class="btn btn-primary w-100 btn-lg">Open my cards</button>
  </form>
  <div class="card border-0 shadow-sm p-4 mt-3 text-center">
    <p class="small text-muted mb-2">Didn't get it? Check Spam or Promotions first<?php if (!empty($from)): ?>, and search for <?= e($from) ?><?php endif; ?>. Codes from the last 15 minutes all work, so an older email is fine too.</p>
    <form method="post" action="/customer/login/resend" class="mb-2">
      <?= csrf_field() ?>
      <input type="hidden" name="email" value="<?= e($email) ?>">
      <button class="btn btn-outline-primary w-100" id="otp-resend" aria-describedby="otp-cooldown" <?= !empty($cooldown) ? 'disabled' : '' ?>>Resend code</button>
    </form>
    <p class="small text-muted mb-0" id="otp-cooldown"><?= !empty($cooldown) ? 'You can ask for another code in ' . (int)$cooldown . ' seconds.' : '' ?></p>
    <?php /* Polite live region: announces once, when resend becomes
             available — never every second of the countdown. The button
             stays natively disabled meanwhile (it cannot be submitted by
             accident), with the countdown as its description. */ ?>
    <p class="visually-hidden" id="otp-resend-status" role="status" aria-live="polite"></p>
    <div class="small mt-2"><a class="ls-tap-link" href="/customer/login">Use a different email</a></div>
  </div>
</section>
<?php if (!empty($cooldown)): ?>
<script>
(function () {
  var left = <?= (int)$cooldown ?>, btn = document.getElementById('otp-resend'),
      note = document.getElementById('otp-cooldown'),
      status = document.getElementById('otp-resend-status');
  var t = setInterval(function () {
    left--;
    if (left <= 0) {
      clearInterval(t); btn.disabled = false;
      note.textContent = '';
      if (status) status.textContent = 'You can now ask for another code.';
      return;
    }
    note.textContent = 'You can ask for another code in ' + left + ' seconds.';
  }, 1000);
})();
</script>
<?php endif; ?>
