<section class="container py-5" style="max-width:480px">
  <h1 class="fw-bold text-center">Reset your password</h1>
  <form method="post" action="/forgot-password" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label" for="forgot-email">Email</label><input id="forgot-email" name="email" type="email" autocomplete="email" class="form-control" required></div>
    <button class="btn btn-primary w-100">Send reset link</button>
  </form>
</section>
