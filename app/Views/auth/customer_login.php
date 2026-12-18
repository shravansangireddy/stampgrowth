<section class="container py-5" style="max-width:480px">
  <h1 class="fw-bold text-center">Your loyalty cards</h1>
  <p class="text-muted text-center">No password needed. We'll email you a 6-digit code and a magic link, valid for 15 minutes.</p>
  <form method="post" action="/customer/login" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label" for="customer_login-email">Email</label><input id="customer_login-email" name="email" type="email" autocomplete="email" class="form-control form-control-lg" required placeholder="you@example.com" value="<?= e($email ?? '') ?>"></div>
    <button class="btn btn-primary w-100 btn-lg">Send my code</button>
    <?php if (is_demo_mode()): ?><div class="form-text mt-2">Demo customer: customer@demo.test (code shown on screen in demo mode)</div><?php endif; ?>
  </form>
</section>
