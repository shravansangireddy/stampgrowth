<section class="container py-5" style="max-width:420px">
  <h1 class="fw-bold text-center">Enter your code</h1>
  <p class="text-muted text-center">We sent a 6-digit code to <?= e($email) ?>.</p>
  <form method="post" action="/customer/login/verify" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <input type="hidden" name="email" value="<?= e($email) ?>">
    <div class="mb-3"><input name="code" inputmode="numeric" pattern="[0-9]{6}" maxlength="6" class="form-control form-control-lg text-center fs-3" required placeholder="000000" autofocus></div>
    <button class="btn btn-primary w-100 btn-lg">Open my cards</button>
    <div class="text-center mt-3 small"><a href="/customer/login">Send a new code</a></div>
  </form>
</section>
