<section class="container py-5" style="max-width:420px">
  <h1 class="fw-bold text-center">Two-factor authentication</h1>
  <p class="text-muted text-center">Enter the 6-digit code from your authenticator app.</p>
  <form method="post" action="/login/2fa" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <div class="mb-3"><input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" class="form-control form-control-lg text-center fs-3" required placeholder="000000" autofocus aria-label="000000"></div>
    <button class="btn btn-primary w-100 btn-lg">Verify</button>
  </form>
</section>
