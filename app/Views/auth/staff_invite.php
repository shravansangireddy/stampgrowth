<?php /** Staff invitation accept page (20261224i). */ ?>
<div class="container py-5" style="max-width:520px">
  <h1 class="h3 mb-3">Accept staff invitation</h1>
  <?php if (!empty($error)): ?>
    <div class="alert alert-danger" role="alert"><?= e($error) ?></div>
  <?php endif; ?>
  <?php if (!$invite): ?>
    <div class="alert alert-warning" role="alert">
      This invitation link is no longer valid — it may have expired (links work for 7 days),
      been cancelled, or already been used. Ask the shop owner to resend it.
    </div>
    <a class="btn btn-outline-primary" href="/login">Go to log in</a>
  <?php else: ?>
    <p><strong><?= e($invite['business_name']) ?></strong> invited
       <strong><?= e($invite['email']) ?></strong> to join their StampGrowth team
       as <?= e($invite['role'] === 'manager' ? 'a manager' : 'staff') ?>.
       Choose your own password to finish.</p>
    <form method="post" action="/staff/invite/<?= e($token) ?>">
      <?= csrf_field() ?>
      <div class="mb-3">
        <label class="form-label" for="invite-password">Password</label>
        <input class="form-control" type="password" name="password" id="invite-password"
               autocomplete="new-password" required minlength="8"
               aria-describedby="invite-password-hint">
        <div class="form-text" id="invite-password-hint">At least 8 characters.</div>
      </div>
      <div class="mb-3">
        <label class="form-label" for="invite-pin">Counter PIN (optional)</label>
        <input class="form-control" type="password" name="pin" id="invite-pin"
               inputmode="numeric" pattern="[0-9]{4}" maxlength="4" autocomplete="off"
               aria-describedby="invite-pin-hint">
        <div class="form-text" id="invite-pin-hint">4 digits. With business code
          <strong><?= e($invite['business_code']) ?></strong> this signs you in at the counter.</div>
      </div>
      <button class="btn btn-primary w-100" type="submit">Accept and sign in</button>
    </form>
  <?php endif; ?>
</div>
