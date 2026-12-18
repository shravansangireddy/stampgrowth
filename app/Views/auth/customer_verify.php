<section class="container py-5" style="max-width:420px">
  <h1 class="fw-bold text-center">Enter your code</h1>
  <p class="text-muted text-center">We emailed a 6-digit code to <strong><?= e($email) ?></strong><?php if (!empty($from)): ?> from <?= e($from) ?><?php endif; ?>. It works for 15 minutes.</p>
  <form method="post" action="/customer/login/verify" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <input type="hidden" name="email" value="<?= e($email) ?>">
    <div class="mb-3"><label class="visually-hidden" for="otp-code">6-digit code</label><input id="otp-code" name="code" inputmode="numeric" autocomplete="one-time-code" pattern="[0-9]{6}" maxlength="6" class="form-control form-control-lg text-center fs-3" required placeholder="000000" autofocus></div>
    <button class="btn btn-primary w-100 btn-lg">Open my cards</button>
  </form>
  <div class="card border-0 shadow-sm p-4 mt-3 text-center">
    <p class="small text-muted mb-2">Didn't get it? Check Spam or Promotions first<?php if (!empty($from)): ?>, and search for <?= e($from) ?><?php endif; ?>. Codes from the last 15 minutes all work, so an older email is fine too.</p>
    <form method="post" action="/customer/login/resend" class="mb-2">
      <?= csrf_field() ?>
      <input type="hidden" name="email" value="<?= e($email) ?>">
      <button class="btn btn-outline-primary w-100" id="otp-resend" <?= !empty($cooldown) ? 'disabled' : '' ?>>Resend code</button>
    </form>
    <p class="small text-muted mb-0" id="otp-cooldown"><?= !empty($cooldown) ? 'You can ask for another code in ' . (int)$cooldown . ' seconds.' : '' ?></p>
    <div class="small mt-2"><a href="/customer/login">Use a different email</a></div>
  </div>
</section>
<?php if (!empty($cooldown)): ?>
<script>
(function () {
  var left = <?= (int)$cooldown ?>, btn = document.getElementById('otp-resend'), note = document.getElementById('otp-cooldown');
  var t = setInterval(function () {
    left--;
    if (left <= 0) { clearInterval(t); btn.disabled = false; note.textContent = ''; return; }
    note.textContent = 'You can ask for another code in ' + left + ' seconds.';
  }, 1000);
})();
</script>
<?php endif; ?>
