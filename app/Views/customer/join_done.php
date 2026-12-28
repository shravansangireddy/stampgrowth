<?php use App\Core\View; ?>
<section class="container py-5" style="max-width:480px">
  <div class="text-center mb-4">
    <h1 class="h3 fw-bold">Your <?= e($business['name']) ?> card is ready</h1>
    <p class="text-muted">Your card lives in your browser wallet — open it here any time and show your QR at the counter. Native Apple/Google Wallet passes are in setup. No app to download.</p>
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
      'walletNote' => 'To redeem: show your card and reward code at the counter — staff enter the code to redeem it.',
  ]); ?>
  <?php else: ?>
  <p class="text-center"><a class="btn btn-primary btn-lg" href="/wallet">Continue to my wallet</a></p>
  <?php endif; ?>
  <?php
  // A quiet invitation, only when the shop has a listing to point at.
  // It comes after the card and says nothing about stamps, because the
  // card was never conditional on a review and shouldn't start looking
  // like it now.
  $hasListing = false;
  try { $hasListing = \App\Services\ReviewService::hasListing($business); } catch (\Throwable $e) {}
  if ($hasListing): ?>
  <div class="card border-0 shadow-sm mt-4"><div class="card-body text-center">
    <h2 class="h6 fw-bold"><span aria-hidden="true">⭐</span> Visited <?= e($business['name']) ?> recently?</h2>
    <p class="small text-muted">If you'd like to say how it went, you can leave a Google review or send the
    owner a private note. No pressure, and it doesn't change your card either way.</p>
    <a class="btn btn-outline-primary" href="/review/<?= e($business['slug']) ?>?src=wallet">Leave a Google review</a>
  </div></div>
  <?php endif; ?>
</section>
