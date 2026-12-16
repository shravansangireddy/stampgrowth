<section class="container py-5" style="max-width:520px">
  <h1 class="fw-bold text-center">Welcome back</h1>
  <p class="text-muted text-center">Business owners, staff and admins log in here.<br>Customers: <a href="/customer/login">open your cards</a>.</p>
  <div class="card border-0 shadow-sm p-4">
    <ul class="nav nav-tabs mb-3" role="tablist">
      <li class="nav-item"><button class="nav-link active" data-bs-toggle="tab" data-bs-target="#tab-email" type="button" role="tab" aria-controls="tab-email" aria-selected="true">Email + password</button></li>
      <li class="nav-item"><button class="nav-link" data-bs-toggle="tab" data-bs-target="#tab-pin" type="button" role="tab" aria-controls="tab-pin" aria-selected="false">Staff PIN</button></li>
    </ul>
    <div class="tab-content">
      <div class="tab-pane fade show active" id="tab-email">
        <form method="post" action="/login">
          <?= csrf_field() ?>
          <div class="mb-3"><label class="form-label" for="login-email">Email</label><input id="login-email" name="email" type="email" class="form-control" required autocomplete="email"></div>
          <div class="mb-3"><label class="form-label" for="login-password">Password</label><input id="login-password" name="password" type="password" class="form-control" required autocomplete="current-password"></div>
          <button class="btn btn-primary w-100">Log in</button>
          <div class="text-center mt-3 small"><a href="/forgot-password">Forgot password?</a> · <a href="/signup">Start free trial</a></div>
        </form>
      </div>
      <div class="tab-pane fade" id="tab-pin">
        <form method="post" action="/login/pin">
          <?= csrf_field() ?>
          <div class="mb-3"><label class="form-label" for="login-business_code">Business code</label><input id="login-business_code" name="business_code" class="form-control text-uppercase" required placeholder="e.g. SCOOP"></div>
          <div class="mb-3"><label class="form-label" for="login-pin">4-digit PIN</label><input id="login-pin" name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="form-control fs-4 text-center" required placeholder="••••"></div>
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
    Customer: customer@demo.test via <a href="/customer/login">one-time code</a>
  </div>
  <?php endif; ?>
</section>
