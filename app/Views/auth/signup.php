<section class="container py-5" style="max-width:520px">
  <h1 class="fw-bold text-center">Start your 14-day free trial</h1>
  <p class="text-muted text-center">$0 today. We take your card at the end of setup and charge it only after your 14-day trial — cancel anytime before then.</p>
  <form method="post" action="/signup" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <input type="hidden" name="plan" value="<?= e($_GET['plan'] ?? 'growth') ?>">
    <div class="mb-3"><label class="form-label" for="signup-name">Your name</label><input id="signup-name" name="name" class="form-control" required autocomplete="name"></div>
    <div class="mb-3"><label class="form-label" for="signup-email">Work email</label><input id="signup-email" name="email" type="email" class="form-control" required autocomplete="email"></div>
    <div class="mb-3"><label class="form-label" for="signup-phone">Phone (optional)</label><input id="signup-phone" name="phone" type="tel" class="form-control" autocomplete="tel"></div>
    <div class="mb-3"><label class="form-label" for="signup-password">Password</label><input id="signup-password" name="password" type="password" class="form-control" required minlength="8" autocomplete="new-password" aria-describedby="signup-password-hint">
      <div class="form-text" id="signup-password-hint">At least 8 characters.</div></div>
    <button class="btn btn-primary w-100 btn-lg">Create account →</button>
    <div class="text-center mt-3 small">Already have an account? <a href="/login">Log in</a></div>
  </form>
</section>
