<?php $customerError = $customerError ?? null; ?>
<section class="container py-5" style="max-width:480px">
  <h1 class="fw-bold text-center">Customer login</h1>
  <p class="text-muted text-center">Open your loyalty cards — no password needed. We'll email you a 6-digit code and a magic link, valid for 15 minutes.</p>
  <form method="post" action="/customer/login" class="card border-0 shadow-sm p-4">
    <?= csrf_field() ?>
    <?php if (!empty($customerError['message'])): ?>
    <div class="alert alert-danger" id="customer-login-error" tabindex="-1" data-focus-on-load><?= e($customerError['message']) ?></div>
    <?php endif; ?>
    <div class="mb-3"><label class="form-label" for="customer_login-email">Email</label>
      <input id="customer_login-email" name="email" type="email" autocomplete="email" class="form-control form-control-lg" required placeholder="you@example.com" value="<?= e($email ?? '') ?>" aria-describedby="customer-login-hint<?= !empty($customerError['message']) ? ' customer-login-error' : '' ?>"<?php if (!empty($customerError['message'])): ?> aria-invalid="true"<?php endif; ?>>
      <div class="form-text" id="customer-login-hint">Use the email you joined the shop with.</div>
    </div>
    <button class="btn btn-primary w-100 btn-lg">Send my code</button>
    <?php if (is_demo_mode()): ?><div class="form-text mt-2">Demo customer: customer@demo.test (code shown on screen in demo mode)</div><?php endif; ?>
  </form>
  <p class="text-center small mt-3">Own a shop? <a class="ls-tap-link" href="/login">Store owner login</a></p>
  <p class="text-center small text-muted">Your cards are free — shops pay for StampGrowth, customers never do.</p>
</section>
