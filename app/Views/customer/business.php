<section class="container py-5" style="max-width:760px">
  <div class="text-center mb-4">
    <?php if ($business['logo_path']): ?><img src="<?= e($business['logo_path']) ?>" alt="" style="max-height:84px" class="mb-2"><?php endif; ?>
    <h1 class="fw-bold" style="color:<?= e($business['primary_color']) ?>"><?= e($business['name']) ?></h1>
    <?php if ($business['category']): ?><span class="badge text-bg-light"><?= e($business['category']) ?></span><?php endif; ?>
    <?php if ($business['description']): ?><p class="lead text-muted mt-2"><?= e($business['description']) ?></p><?php endif; ?>
  </div>

  <?php if ($program): ?>
  <div class="mb-4">
    <?php \App\Core\View::partial('partials/card_preview', [
        'business' => $business, 'program' => $program, 'design' => $design ?? null,
        'filled' => $card ? (int)$card['stamps_count'] : (int)($program['welcome_bonus'] ?? 0),
        'platform' => 'browser', 'previewId' => 'business-card-preview',
    ]); ?>
    <?php if ($program['type'] === 'tiers'): ?>
    <p class="text-center text-muted mt-2">Visit-based tiers: Bronze \u2192 Silver \u2192 Gold. Reward: <strong><?= e($program['reward_description']) ?></strong></p>
    <?php elseif ($program['type'] === 'points'): ?>
    <p class="text-center text-muted mt-2">Earn <?= e($program['points_per_dollar']) ?> points per $1.</p>
    <?php endif; ?>
    <?php if ((int)$program['welcome_bonus'] > 0 && !$joined): ?><p class="text-center">Join today and get <?= (int)$program['welcome_bonus'] ?> welcome <?= (int)$program['welcome_bonus'] === 1 ? 'stamp' : 'stamps' ?>!</p><?php endif; ?>
  </div>
  <div class="mb-4" style="max-width:420px;margin:0 auto">
    <?php \App\Core\View::partial('partials/wallet_buttons', $card ? [
        'appleHref' => '/wallet/pass/apple/' . (int)$card['id'],
        'googleHref' => '/wallet/pass/google/' . (int)$card['id'],
        'browserHref' => '/wallet',
    ] : [
        'appleHref' => '/join/' . $business['slug'],
        'googleHref' => '/join/' . $business['slug'],
        'walletNote' => 'No app. No account. Verify your mobile in 10 seconds and your card is ready for Apple or Google Wallet.',
    ]); ?>
  </div>
  <?php endif; ?>

  <?php if ($joined): ?>
  <div class="alert alert-success text-center">You're a member! <a href="/wallet" class="alert-link">Open your card</a> and show your QR at the counter.</div>
  <?php else: ?>
  <div class="card border-0 shadow-sm p-4 mb-3 text-center">
    <h2 class="h4 fw-bold">⚡ Join in 10 seconds</h2>
    <p class="text-muted">Just your mobile number — we text you a code, your card appears. No app. No account. 10 seconds.</p>
    <a class="btn btn-lg w-100 text-white" style="background:<?= e($business['primary_color']) ?>"
       href="/join/<?= e($business['slug']) ?><?= !empty($_SESSION['customer_ref_code']) ? '?ref=' . e($_SESSION['customer_ref_code']) : '' ?>">Join by text message</a>
  </div>
  <form method="post" action="/b/<?= e($business['slug']) ?>/join" class="card border-0 shadow-sm p-4 mb-4">
    <?= csrf_field() ?>
    <h2 class="h4 fw-bold text-center">Join free — no app download</h2>
    <div class="mb-2"><label class="form-label small">Your name</label><input name="name" class="form-control form-control-lg" required></div>
    <div class="mb-2"><label class="form-label small">Email</label><input name="email" type="email" class="form-control form-control-lg" required></div>
    <div class="row">
      <div class="col-md-6 mb-2"><label class="form-label small">Phone (for staff lookup)</label><input name="phone" class="form-control"></div>
      <div class="col-md-6 mb-2"><label class="form-label small">Birthday (for treats 🎂)</label><input name="birthday" type="date" class="form-control"></div>
    </div>
    <div class="form-check mb-3">
      <input type="checkbox" name="consent" value="1" class="form-check-input" id="consent" required>
      <label class="form-check-label" for="consent">I agree to receive stamp, reward and offer notifications from <?= e($business['name']) ?>. I can unsubscribe anytime.</label>
    </div>
    <button class="btn btn-lg w-100 text-white" style="background:<?= e($business['primary_color']) ?>">Join &amp; get my card ★</button>
    <div class="text-center small mt-2">Already a member? <a href="/customer/login">Log in with a one-time code</a></div>
  </form>
  <?php endif; ?>

  <?php foreach ($locations as $loc): $hours = json_decode($loc['hours_json'] ?? '{}', true) ?: [];
    $addressLine = trim(($loc['address'] ?? '') . ', ' . ($loc['city'] ?? '') . ' ' . ($loc['state'] ?? '') . ' ' . ($loc['zip'] ?? ''), ', '); ?>
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h3 class="h5">📍 <?= e($loc['name']) ?></h3>
    <p class="text-muted mb-1"><?= e(trim(($loc['address'] ?? '') . ', ' . ($loc['city'] ?? '') . ' ' . ($loc['state'] ?? '') . ' ' . ($loc['zip'] ?? ''), ', ')) ?></p>
    <p class="small mb-2">Mon–Fri <?= e($hours['mon_fri'] ?? '—') ?> · Sat <?= e($hours['sat'] ?? '—') ?> · Sun <?= e($hours['sun'] ?? '—') ?>
    <?php if ($loc['phone']): ?> · <?= e($loc['phone']) ?><?php endif; ?></p>
    <?php if ($mapsFeature && $loc['google_maps_url']): ?>
      <a class="btn btn-outline-primary btn-sm" href="<?= e($loc['google_maps_url']) ?>" target="_blank" rel="noopener">Open in Google Maps</a>
    <?php elseif ($loc['lat'] && $loc['lng']): ?>
      <a class="btn btn-outline-primary btn-sm" href="https://www.google.com/maps?q=<?= e($loc['lat']) ?>,<?= e($loc['lng']) ?>" target="_blank" rel="noopener">Get directions</a>
      <div class="ratio ratio-16x9 mt-3"><iframe loading="lazy" title="Map" src="https://maps.google.com/maps?q=<?= e($loc['lat']) ?>,<?= e($loc['lng']) ?>&z=15&output=embed" style="border:0"></iframe></div>
    <?php elseif ($addressLine !== ''): ?>
      <a class="btn btn-outline-primary btn-sm" href="https://www.google.com/maps/search/?api=1&amp;query=<?= e(urlencode($business['name'] . ', ' . $addressLine)) ?>" target="_blank" rel="noopener">Get directions</a>
    <?php endif; ?>
  </div></div>
  <?php endforeach; ?>
</section>
