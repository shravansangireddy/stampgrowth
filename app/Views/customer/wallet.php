<?php use App\Services\CardDesignService; use App\Services\QrService; ?>
<h1 class="h3 fw-bold">Hi <?= e(explode(' ', $customer['name'])[0]) ?> <span aria-hidden="true">👋</span></h1>
<p class="text-muted">Show this QR at the counter to collect stamps. It refreshes every 60 seconds.</p>
<?php \App\Core\View::partial('partials/push_optin', ['vapidPublicKey' => $vapidPublicKey ?? '', 'pushShowOn' => true, 'pushTestButton' => true]); ?>
<div class="card border-0 shadow-sm text-center p-4 mb-4">
  <div id="wallet-qr"><?= QrService::img($qrToken, 240, 'My loyalty QR') ?></div>
  <div class="small text-muted mt-2">Your personal stamp QR · refreshes in <span id="qr-countdown">60</span>s</div>
  <div class="d-flex gap-2 justify-content-center mt-3 flex-wrap">
    <button class="btn btn-outline-secondary btn-sm" id="nearby-btn"><span aria-hidden="true">📍</span> Check nearby rewards</button>
  </div>
  <div id="nearby-result" class="mt-2"></div>
</div>

<?php if (!empty($pausedShops)): ?>
<div class="alert alert-light border">
  <strong>Paused for now:</strong>
  <?php foreach ($pausedShops as $i => $shop): ?><?= $i ? ', ' : '' ?><a href="/review/<?= e($shop['slug']) ?>"><?= e($shop['name']) ?></a><?php endforeach; ?>
  <?= count($pausedShops) === 1 ? 'isn\'t' : 'aren\'t' ?> running a stamp card here at the moment, so
  <?= count($pausedShops) === 1 ? 'that card isn\'t' : 'those cards aren\'t' ?> in the list below.
  Your stamps and rewards are kept rather than deleted, and they'd come back if the shop restarts its
  card. The link above still reaches the owner if you want to tell them how a visit went.
</div>
<?php endif; ?>

<?php foreach (($reviewPrompts ?? []) as $prompt): ?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <div class="d-flex justify-content-between align-items-start gap-2">
    <h2 class="h5 fw-bold mb-1"><span aria-hidden="true">⭐</span> How was your visit to <?= e($prompt['business_name'] ?? 'the shop') ?>?</h2>
    <form method="post" action="/wallet/review-dismiss" class="m-0">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($prompt['token']) ?>">
      <button class="btn btn-sm btn-link text-muted text-decoration-none p-0" aria-label="Dismiss this review ask" title="Not now">✕</button>
    </form>
  </div>
  <p class="text-muted small mb-3">A short Google review, in your own words, is how other people find them —
  whatever you thought of the visit. No pressure and nothing rides on it.</p>
  <div class="d-flex gap-2 flex-wrap align-items-center">
    <a class="btn btn-primary" href="/r/<?= e($prompt['token']) ?>" target="_blank" rel="noopener">Review on Google</a>
    <?php if (!empty($prompt['feedback_token'])): ?>
    <a class="btn btn-outline-secondary" href="/feedback/<?= e($prompt['feedback_token']) ?>">Tell the owner privately</a>
    <?php endif; ?>
    <form method="post" action="/wallet/review-dismiss" class="m-0">
      <?= csrf_field() ?>
      <input type="hidden" name="token" value="<?= e($prompt['token']) ?>">
      <button class="btn btn-link text-muted">Not now</button>
    </form>
  </div>
</div></div>
<?php endforeach; ?>

<?php if ($rewards): ?>
<h2 class="h5 fw-bold"><span aria-hidden="true">🎁</span> Rewards ready</h2>
<?php foreach ($rewards as $reward): ?>
<div class="alert alert-success d-flex justify-content-between align-items-center">
  <span><strong><?= e($reward['business_name']) ?></strong> — <?= e($reward['description']) ?><br>
  <span class="small">To redeem, show this code at the counter — staff enter it to redeem your reward: <code class="fs-6"><?= e($reward['code']) ?></code> · expires <?= e($reward['expires_at'] ? date('M j, Y', strtotime($reward['expires_at'])) : 'never') ?></span></span>
  <span class="fs-2" aria-hidden="true">🎉</span>
</div>
<?php endforeach; ?>
<?php endif; ?>

<h2 class="h5 fw-bold mt-4">My cards</h2>
<?php foreach ($cards as $card): $design = CardDesignService::design($card + ['name' => $card['business_name']]); ?>
<div class="loyalty-card shadow mb-3" style="background:<?= e($design['bg']) ?>;color:<?= e($design['text']) ?>;font-family:<?= e($design['font']) ?>">
  <?php if (!empty($design['header_image'])): ?><div style="height:64px;border-radius:12px;margin-bottom:12px;background:url('<?= e($design['header_image']) ?>') center/cover no-repeat"></div><?php endif; ?>
  <div class="d-flex justify-content-between">
    <div><div class="small"><?= e(strtoupper($card['business_name'])) ?></div>
    <div class="fs-5 fw-bold"><?= e($card['program_name']) ?></div></div>
    <?php if ($card['logo_path']): ?><img src="<?= e($card['logo_path']) ?>" alt="" style="height:40px;border-radius:8px"><?php endif; ?>
  </div>
  <?php if ($card['type'] === 'stamp'): ?>
    <div class="stamp-grid mt-3" role="progressbar" aria-label="Loyalty stamps at <?= e($card['business_name']) ?>" aria-valuemin="0" aria-valuemax="<?= (int)$card['stamps_required'] ?>" aria-valuenow="<?= min((int)$card['stamps_count'], (int)$card['stamps_required']) ?>" aria-valuetext="<?= (int)$card['stamps_count'] ?> of <?= (int)$card['stamps_required'] ?> stamps">
      <?php for ($i = 0; $i < (int)$card['stamps_required']; $i++): ?>
      <span class="stamp-dot <?= $i < (int)$card['stamps_count'] ? 'filled' : '' ?>"
            style="<?= $i < (int)$card['stamps_count']
                ? 'background:' . e($design['stamp']) . ';border:2px solid ' . e($design['stamp']) . ';color:' . e($design['stamp_text'] ?? $design['text'])
                : 'border:2px dashed ' . e($design['text']) . '99;color:transparent' ?>"><?= CardDesignService::iconSvg($design['stamp_icon'], 20) ?></span>
      <?php endfor; ?>
    </div>
    <?php $remaining = max(0, (int)$card['stamps_required'] - (int)$card['stamps_count']); ?>
    <div class="mt-2"><?= (int)$card['stamps_count'] ?> of <?= (int)$card['stamps_required'] ?> stamps —
    <?php if ($remaining === 0): ?><strong>reward ready! 🎉</strong>
    <?php elseif ($remaining === 1): ?><span class="badge text-bg-warning">⭐ Just 1 stamp to your reward!</span>
    <?php else: ?><strong><?= $remaining ?> stamps to your reward</strong> (<?= e($card['reward_description']) ?>)<?php endif; ?></div>
    <div class="progress mt-2" style="height:10px" role="progressbar" aria-label="Stamp progress at <?= e($card['business_name']) ?>" aria-valuemin="0" aria-valuemax="<?= (int)$card['stamps_required'] ?>" aria-valuenow="<?= min((int)$card['stamps_count'], (int)$card['stamps_required']) ?>"><div class="progress-bar bg-warning" style="width:<?= (int)$card['stamps_required'] ? round(100 * $card['stamps_count'] / $card['stamps_required']) : 0 ?>%"></div></div>
  <?php elseif ($card['type'] === 'points'): ?>
    <div class="fs-3 fw-bold mt-2"><?= (int)$card['points_balance'] ?> pts</div>
    <?php $ptsLeft = max(0, (int)$card['points_required'] - (int)$card['points_balance']); ?>
    <div><?= (int)$card['points_required'] ?> pts = <?= e($card['reward_description']) ?>
    <?php if ($ptsLeft > 0): ?>— <strong><?= $ptsLeft ?> pts to your reward</strong><?php else: ?>— <strong>reward ready! 🎉</strong><?php endif; ?></div>
    <div class="progress mt-2" style="height:10px" role="progressbar" aria-label="Points progress at <?= e($card['business_name']) ?>" aria-valuemin="0" aria-valuemax="<?= (int)$card['points_required'] ?>" aria-valuenow="<?= min((int)$card['points_balance'], (int)$card['points_required']) ?>"><div class="progress-bar bg-warning" style="width:<?= (int)$card['points_required'] ? min(100, round(100 * $card['points_balance'] / $card['points_required'])) : 0 ?>%"></div></div>
  <?php else: ?>
    <div class="fs-4 fw-bold mt-2"><?= e($card['tier']) ?> member</div>
    <div><?= (int)$card['visits_count'] ?> visits · Reward: <?= e($card['reward_description']) ?></div>
  <?php endif; ?>
  <?php if ($card['expires_at']): ?><div class="small mt-2">Card expires <?= e(date('M j, Y', strtotime($card['expires_at']))) ?></div><?php endif; ?>
  <?php if (!empty($card['tier_progress'])): $tp = $card['tier_progress']; ?>
  <div class="small mt-3">
    <span class="badge text-bg-warning"><?= $tp['tier'] === 'Gold' ? '🥇' : ($tp['tier'] === 'Silver' ? '🥈' : '🥉') ?> <?= e($tp['tier']) ?> member</span>
    <?= (int)$tp['visits'] ?> visits in 90 days
    <?php if (!empty($tp['perk'])): ?>· <?= e($tp['perk']) ?><?php endif; ?>
    <?php if (!empty($tp['next_tier'])): ?>· <?= (int)$tp['visits_to_next'] ?> more visits to <?= e($tp['next_tier']) ?><?php endif; ?>
    <div class="progress mt-1" style="height:6px" role="progressbar" aria-label="Tier progress" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$tp['percent'] ?>"><div class="progress-bar bg-warning" style="width:<?= (int)$tp['percent'] ?>%"></div></div>
  </div>
  <?php endif; ?>
  <?php if (!empty($card['share_url'])): ?>
  <div class="small mt-2"><span aria-hidden="true">🎁</span> Give a friend a bonus stamp, get one too
    <?php if (!empty($card['referrals_rewarded'])): ?>· <strong><?= (int)$card['referrals_rewarded'] ?> referral<?= (int)$card['referrals_rewarded'] === 1 ? '' : 's' ?> rewarded</strong><?php endif; ?>
    <div class="input-group input-group-sm mt-1">
      <input class="form-control" readonly value="<?= e($card['share_url']) ?>" id="share-<?= (int)$card['id'] ?>" aria-label="Invite link for <?= e($card['business_name']) ?>">
      <button class="btn btn-light" onclick="navigator.clipboard.writeText(document.getElementById('share-<?= (int)$card['id'] ?>').value);this.textContent='Copied!'">Copy invite link</button>
    </div>
  </div>
  <?php endif; ?>
  <div class="d-flex gap-2 mt-3 flex-wrap">
    <a class="btn btn-sm btn-light" href="/b/<?= e($card['business_slug']) ?>">Visit page</a>
    <a class="btn btn-sm btn-dark" href="/wallet/pass/apple/<?= (int)$card['id'] ?>">Apple Wallet pass — in setup</a>
    <a class="btn btn-sm btn-light" href="/wallet/pass/google/<?= (int)$card['id'] ?>">Google Wallet pass — in setup</a>
  </div>
  <?php if (!empty($card['review_url'])): ?>
  <?php /* Always here, never a popup: the dismissible ask at the top is the
           one time we bring it up, this is just the door left open. */ ?>
  <div class="small mt-2"><span aria-hidden="true">⭐</span> Been in lately?
    <a href="<?= e($card['review_url']) ?>" style="color:inherit;text-decoration:underline">Leave a Google review</a>
    or tell the owner privately — whenever suits you.</div>
  <?php endif; ?>
</div>
<?php endforeach; ?>
<?php if (!$cards): ?>
<div class="alert alert-light border">No cards yet. Scan a QR poster at your favourite shop, or try the demo:
<a href="/b/scoop-smile">Scoop &amp; Smile</a> · <a href="/b/daily-grind">Daily Grind Coffee</a>.</div>
<?php endif; ?>

<?php if ($notifications): ?>
<h2 class="h5 fw-bold mt-4">Notifications</h2>
<ul class="list-group mb-3">
  <?php foreach ($notifications as $n): ?>
  <li class="list-group-item <?= $n['is_read'] ? '' : 'fw-bold' ?>"><?= e($n['title']) ?> <span class="text-muted fw-normal small"><?= e($n['body']) ?> · <?= e(time_ago($n['created_at'])) ?></span></li>
  <?php endforeach; ?>
</ul>
<?php endif; ?>

<h2 class="h5 fw-bold mt-4">Recent activity</h2>
<ul class="list-group mb-4">
  <?php foreach ($history as $s): ?>
  <li class="list-group-item d-flex justify-content-between">
    <span><?= e($s['business_name']) ?> <span class="badge text-bg-light"><?= e($s['source']) ?></span></span>
    <span>+<?= (int)$s['quantity'] ?> ★ <span class="text-muted small"><?= e(time_ago($s['created_at'])) ?></span></span>
  </li>
  <?php endforeach; ?>
  <?php if (!$history): ?><li class="list-group-item text-muted">No stamps yet.</li><?php endif; ?>
</ul>

<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h6 fw-bold">Privacy</h2>
  <p class="small text-muted">Export or delete everything we hold about you (GDPR/CCPA).</p>
  <?php if (empty($customer['consent'])): ?>
  <div class="alert alert-light border small">
    <span aria-hidden="true">🔕</span> Notifications are <strong>off</strong> for your account because you unsubscribed, so stamp and reward alerts will not reach your phone.
    <form method="post" action="/wallet/notifications-consent" class="mt-2">
      <?= csrf_field() ?><input type="hidden" name="consent" value="1">
      <button class="btn btn-primary btn-sm">Turn notifications back on</button>
    </form>
  </div>
  <?php endif; ?>
  <form method="post" action="/wallet/geofence-consent" class="mb-3">
    <?= csrf_field() ?>
    <div class="form-check">
      <input class="form-check-input" type="checkbox" name="consent" value="1" id="geofence-consent"
             <?= !empty($customer['geofence_consent']) ? 'checked' : '' ?> onchange="this.form.submit()">
      <label class="form-check-label small" for="geofence-consent"><span aria-hidden="true">📍</span> Notify me when I am near a shop I belong to during its quiet hours (max once a week per shop)</label>
    </div>
  </form>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-outline-primary btn-sm" href="/wallet/export"><span aria-hidden="true">⬇</span> Export my data (JSON)</a>
    <a class="btn btn-outline-secondary btn-sm" href="/unsubscribe/<?= e($customer['unsubscribe_token']) ?>">Unsubscribe from emails</a>
    <form method="post" action="/wallet/delete" onsubmit="return confirm('Permanently delete your account and all cards? This cannot be undone.')">
      <?= csrf_field() ?><button class="btn btn-outline-danger btn-sm">Delete my data</button>
    </form>
  </div>
</div></div>
<script>
var seconds = 60;
setInterval(function () {
  seconds--;
  var el = document.getElementById('qr-countdown');
  if (el) el.textContent = Math.max(0, seconds);
  if (seconds <= 0) {
    seconds = 60;
    fetch('/wallet/qr-token').then(function(r){return r.json();}).then(function(d){
      if (d.token) {
        document.getElementById('wallet-qr').innerHTML =
          '<img src="https://api.qrserver.com/v1/create-qr-code/?size=240x240&data=' + encodeURIComponent(d.token) + '" width="240" height="240" alt="My loyalty QR" class="qr-img">';
      }
    }).catch(function(){});
  }
}, 1000);

document.getElementById('nearby-btn').addEventListener('click', function () {
  if (!navigator.geolocation) { alert('Geolocation is not available.'); return; }
  navigator.geolocation.getCurrentPosition(function (pos) {
    fetch('/wallet/nearby?lat=' + pos.coords.latitude + '&lng=' + pos.coords.longitude)
      .then(function(r){return r.json();})
      .then(function(d){
        var box = document.getElementById('nearby-result');
        if (!d.nearby || !d.nearby.length) { box.innerHTML = '<div class="alert alert-light border small">No participating shops nearby right now.</div>'; return; }
        box.innerHTML = d.nearby.map(function(n){
          var note = n.push_sent ? ' · notification sent 🔔' : '';
          return '<div class="alert alert-success small">📍 ' + n.message + ' (' + n.distance_km + ' km)' + note + '</div>';
        }).join('');
      });
  }, function () { alert('Location permission denied.'); });
});

// Nearby nudge without the button tap: browsers don't allow background
// geolocation, so the honest best is checking whenever an opted-in
// customer opens their wallet — only if location permission was already
// granted, never with a fresh prompt.
<?php if (!empty($customer['geofence_consent'])): ?>
if (navigator.geolocation && navigator.permissions) {
  navigator.permissions.query({name: 'geolocation'}).then(function (p) {
    if (p.state !== 'granted') return;
    navigator.geolocation.getCurrentPosition(function (pos) {
      fetch('/wallet/nearby?lat=' + pos.coords.latitude + '&lng=' + pos.coords.longitude).catch(function () {});
    }, function () {}, {maximumAge: 300000, timeout: 8000});
  }).catch(function () {});
}
<?php endif; ?>
</script>
