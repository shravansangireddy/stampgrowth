<?php $loc0 = $locations[0] ?? null; $ld = array_filter([
  '@context' => 'https://schema.org', '@type' => 'LocalBusiness',
  'name' => $business['name'], 'description' => $business['description'] ?? null,
  'url' => $business['website_url'] ?? null,
  'sameAs' => !empty($business['website_url']) ? [$business['website_url']] : null,
  'telephone' => $loc0['phone'] ?? null,
  'address' => $loc0 && !empty($loc0['address']) ? array_filter(['@type' => 'PostalAddress',
    'streetAddress' => $loc0['address'], 'addressLocality' => $loc0['city'] ?? null,
    'addressRegion' => $loc0['state'] ?? null, 'postalCode' => $loc0['zip'] ?? null,
    'addressCountry' => $loc0['country'] ?? 'US']) : null,
]); ?>
<script type="application/ld+json"><?= json_encode($ld, JSON_UNESCAPED_SLASHES) ?></script>
<section class="container py-5" style="max-width:760px">
  <?php if (!empty($viewerRunsShop)): ?>
  <div class="alert alert-info text-center" role="status"><strong>Owner preview:</strong> this is your public page as customers see it. Joining here would create a customer card for your own shop.</div>
  <?php endif; ?>
  <div class="text-center mb-4">
    <?php if ($business['logo_path']): ?><img src="<?= e($business['logo_path']) ?>" alt="" style="max-height:84px" class="mb-2"><?php endif; ?>
    <h1 class="fw-bold" style="color:<?= e(\App\Services\CardDesignService::readableOn('#ffffff', $business['primary_color'] ?? '#6d28d9')) ?>"><?= e($business['name']) ?></h1>
    <?php if ($business['category']): ?><span class="badge text-bg-light"><?= e($business['category']) ?></span><?php endif; ?>
    <?php if ($business['description']): ?><p class="lead text-muted mt-2"><?= e($business['description']) ?></p><?php endif; ?>
    <?php if (!empty($business['website_url'])): ?><p class="mt-2"><a href="<?= e($business['website_url']) ?>" target="_blank" rel="noopener"><?= e(preg_replace('#^https?://#', '', rtrim($business['website_url'], '/'))) ?></a></p><?php endif; ?>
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
        'walletNote' => 'No app to download. Email sign-in is live today; SMS phone login is still in setup. Your card lives in your browser wallet — native Apple/Google Wallet passes are in setup.',
    ]); ?>
  </div>
  <?php endif; ?>

  <?php if ($joined): ?>
  <div class="alert alert-success text-center">You're a member! <a href="/wallet" class="alert-link">Open your card</a> and show your QR at the counter. To redeem a reward, show your card and reward code at the counter — staff enter the code to redeem it.</div>
  <?php else: ?>
  <div class="card border-0 shadow-sm p-4 mb-3 text-center">
    <h2 class="h4 fw-bold"><span aria-hidden="true">⚡</span> Join with email</h2>
    <p class="text-muted">Email sign-in is live today. SMS phone login is still in setup, so join with your email below — no app to download.</p>
    <a class="btn btn-lg w-100" style="background:<?= e($business['primary_color']); ?>;color:<?= e(\App\Services\CardDesignService::readableOn($business['primary_color'] ?? '#6d28d9', '#ffffff')) ?>"
       href="#join-email-form">Get your digital card</a>
    <p class="small text-muted mt-2 mb-0">Prefer text? <a href="/join/<?= e($business['slug']) ?><?= !empty($_SESSION['customer_ref_code']) ? '?ref=' . e($_SESSION['customer_ref_code']) : '' ?>">SMS join (in setup)</a></p>
  </div>
  <form method="post" id="join-email-form" action="/b/<?= e($business['slug']) ?>/join" class="card border-0 shadow-sm p-4 mb-4">
    <?= csrf_field() ?>
    <h2 class="h4 fw-bold text-center">Join free — no app download</h2>
    <div class="mb-2"><label class="form-label small" for="join-name">Your name</label><input id="join-name" name="name" autocomplete="name" class="form-control form-control-lg" required></div>
    <div class="mb-2"><label class="form-label small" for="join-email">Email</label><input id="join-email" name="email" type="email" autocomplete="email" class="form-control form-control-lg" required></div>
    <div class="row">
      <div class="col-md-6 mb-2"><label class="form-label small" for="join-phone">Phone (for staff lookup)</label><input id="join-phone" name="phone" type="tel" autocomplete="tel" class="form-control"></div>
      <div class="col-md-6 mb-2"><label class="form-label small" for="join-birthday">Birthday (for treats)</label><input id="join-birthday" name="birthday" type="date" autocomplete="bday" class="form-control"></div>
    </div>
    <div class="form-check mb-3">
      <input type="checkbox" name="consent" value="1" class="form-check-input" id="consent" required>
      <label class="form-check-label" for="consent">I agree to receive stamp, reward and offer notifications from <?= e($business['name']) ?>. I can unsubscribe anytime.</label>
    </div>
    <button class="btn btn-lg w-100" style="background:<?= e($business['primary_color']); ?>;color:<?= e(\App\Services\CardDesignService::readableOn($business['primary_color'] ?? '#6d28d9', '#ffffff')) ?>">Join &amp; get my card</button>
    <div class="text-center small mt-2">Already a member? <a href="/customer/login">Log in with a one-time code</a></div>
  </form>
  <?php endif; ?>

  <?php foreach ($locations as $loc): $hours = json_decode($loc['hours_json'] ?? '{}', true) ?: [];
    $addressLine = trim(($loc['address'] ?? '') . ', ' . ($loc['city'] ?? '') . ' ' . ($loc['state'] ?? '') . ' ' . ($loc['zip'] ?? ''), ', '); ?>
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h3 class="h5"><span aria-hidden="true">📍</span> <?= e($loc['name']) ?></h3>
    <p class="text-muted mb-1"><?= e(trim(($loc['address'] ?? '') . ', ' . ($loc['city'] ?? '') . ' ' . ($loc['state'] ?? '') . ' ' . ($loc['zip'] ?? ''), ', ')) ?></p>
    <?php $hoursText = \App\Services\BusinessSetupService::formatHours($hours); ?>
    <?php if ($hoursText !== '' || $loc['phone']): ?><p class="small mb-2"><?= e($hoursText) ?><?php if ($hoursText !== '' && $loc['phone']): ?> · <?php endif; ?><?= e($loc['phone'] ?? '') ?></p><?php endif; ?>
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
