<?php use App\Core\View; ?>
<section class="container py-5" style="max-width:480px">
  <div class="text-center mb-4">
    <h1 class="h3 fw-bold">Your <?= e($business['name']) ?> card is ready</h1>
    <p class="text-muted">Add it to your phone wallet so it is always with you — stamp updates and reward alerts land right on the pass. No app. No account.</p>
  </div>
  <?php if ($program && $card): ?>
  <div class="mb-4">
    <?php View::partial('partials/card_preview', [
        'business' => $business, 'program' => $program, 'design' => $design ?? null,
        'filled' => (int)$card['stamps_count'],
        'memberName' => $customer['name'] ?? null,
        'platform' => 'browser', 'previewId' => 'join-done-card',
    ]); ?>
  </div>
  <?php View::partial('partials/push_optin', ['vapidPublicKey' => $vapidPublicKey ?? '']); ?>
  <?php View::partial('partials/wallet_buttons', [
      'appleHref' => '/wallet/pass/apple/' . (int)$card['id'],
      'googleHref' => '/wallet/pass/google/' . (int)$card['id'],
      'browserHref' => '/wallet',
      'walletNote' => 'Wallet passes update automatically when you earn stamps. Prefer not to? Your browser wallet works too.',
  ]); ?>
  <?php else: ?>
  <p class="text-center"><a class="btn btn-primary btn-lg" href="/wallet">Continue to my wallet</a></p>
  <?php endif; ?>
</section>
