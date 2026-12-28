<?php use App\Core\View; ?>
<section class="container py-5" style="max-width:480px">
  <div class="text-center mb-4">
    <h1 class="h3 fw-bold"><?= e($business['name']) ?> rewards</h1>
    <p class="lead mb-1">No app. No account. 10 seconds.</p>
    <?php if ($program): ?>
    <p class="text-muted">Collect <?= (int)$program['stamps_required'] ?> stamps → <strong><?= e($program['reward_description']) ?></strong>
    <?php if ((int)$program['welcome_bonus'] > 0): ?><br>Join now and get <strong><?= (int)$program['welcome_bonus'] ?> welcome stamp<?= (int)$program['welcome_bonus'] === 1 ? '' : 's' ?></strong> free.<?php endif; ?></p>
    <?php endif; ?>
  </div>

  <?php if ($program): ?>
  <div class="mb-4">
    <?php View::partial('partials/card_preview', [
        'business' => $business, 'program' => $program,
        'design' => $design ?? null,
        'filled' => $card ? (int)$card['stamps_count'] : (int)($program['welcome_bonus'] ?? 0),
        'platform' => 'browser', 'previewId' => 'join-card-preview',
    ]); ?>
  </div>
  <div class="mb-4">
    <?php View::partial('partials/wallet_buttons', $card ? [
        'appleHref' => '/wallet/pass/apple/' . (int)$card['id'],
        'googleHref' => '/wallet/pass/google/' . (int)$card['id'],
        'browserHref' => '/wallet',
        'walletNote' => 'You already have a card — open it in your browser wallet. Native Apple/Google Wallet passes are in setup.',
    ] : [
        'appleHref' => '#join-form',
        'googleHref' => '#join-form',
        'walletNote' => 'Email sign-in is live today; SMS phone login is still in setup. Join below and your card lives in your browser wallet.',
    ]); ?>
  </div>
  <?php endif; ?>

  <div class="card border-0 shadow" id="join-form"><div class="card-body p-4">
    <?php if ($step === 'phone'): ?>
    <h2 class="h5 fw-bold">Verify your mobile to get your card</h2>
    <p class="text-muted small">Enter your mobile number — we text you a 6-digit code where SMS is connected. Email sign-in is live today if a text does not arrive. No app to download.</p>
    <form method="post" action="/join/<?= e($business['slug']) ?>/send">
      <?= csrf_field() ?>
      <input type="hidden" name="ref" value="<?= e($_SESSION['customer_ref_code'] ?? '') ?>">
      <label class="form-label" for="phone">Mobile number</label>
      <input id="phone" name="phone" type="tel" class="form-control form-control-lg" placeholder="+1 555 000 1234"
             value="<?= e($phone) ?>" autocomplete="tel" inputmode="tel" required>
      <div class="form-check mt-3">
        <input class="form-check-input" type="checkbox" name="consent" value="1" id="sms-consent" required>
        <label class="form-check-label small" for="sms-consent">Text me my code and loyalty updates from <?= e($business['name']) ?>. Reply STOP to opt out.</label>
      </div>
      <button class="btn btn-primary btn-lg w-100 mt-3">Text me the code</button>
    </form>
    <?php if ($smsDemo): ?><p class="text-muted small mt-2 mb-0">Demo mode: SMS is simulated until Twilio keys are added.</p><?php endif; ?>
    <?php else: ?>
    <h2 class="h5 fw-bold">Enter your code</h2>
    <p class="text-muted small">We sent a 6-digit code to <strong><?= e($phone) ?></strong>. It expires in <?= (int)($codeMinutes ?? 15) ?> minutes.</p>
    <form method="post" action="/join/<?= e($business['slug']) ?>/verify">
      <?= csrf_field() ?>
      <input type="hidden" name="phone" value="<?= e($phone) ?>">
      <label class="form-label" for="code">6-digit code</label>
      <input id="code" name="code" class="form-control form-control-lg text-center" style="letter-spacing:.4em"
             inputmode="numeric" autocomplete="one-time-code" maxlength="6" required autofocus>
      <button class="btn btn-primary btn-lg w-100 mt-3">Create my card</button>
    </form>
    <form method="post" action="/join/<?= e($business['slug']) ?>/send" class="mt-3"><?= csrf_field() ?><input type="hidden" name="phone" value="<?= e($phone) ?>"><input type="hidden" name="consent" value="1"><button class="btn btn-outline-secondary btn-sm">Text me a new code</button></form>
    <p class="text-muted small mt-3 mb-0">Wrong number? <a href="/join/<?= e($business['slug']) ?>">Start again</a></p>
    <?php endif; ?>
  </div></div>
  <p class="text-center text-muted small mt-3">Prefer email? <a href="/b/<?= e($business['slug']) ?>">Join with email instead</a></p>
</section>
