<section class="container py-5" style="max-width:480px">
  <h1 class="fw-bold text-center">Choose a new password</h1>
  <form method="post" action="/reset-password" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token ?? '') ?>">
    <input type="hidden" name="email" value="<?= e($email ?? '') ?>">
    <div class="mb-3"><label class="form-label" for="reset-password">New password</label><input id="reset-password" name="password" type="password" class="form-control" required minlength="8" autocomplete="new-password" aria-describedby="reset-password-hint"></div>
    <button class="btn btn-primary w-100">Update password</button>
  </form>
</section>
