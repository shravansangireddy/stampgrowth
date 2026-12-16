<?php use App\Services\CardDesignService; use App\Services\QrService; ?>
<h1 class="h3 fw-bold">Hi <?= e(explode(' ', $customer['name'])[0]) ?> 👋</h1>
<p class="text-muted">Show this QR at the counter to collect stamps. It refreshes every 60 seconds.</p>
<div class="card border-0 shadow-sm text-center p-4 mb-4">
  <div id="wallet-qr"><?= QrService::img($qrToken, 240, 'My loyalty QR') ?></div>
  <div class="small text-muted mt-2">Your personal stamp QR · refreshes in <span id="qr-countdown">60</span>s</div>
  <div class="d-flex gap-2 justify-content-center mt-3 flex-wrap">
    <button class="btn btn-outline-primary btn-sm" id="install-btn" hidden>📲 Install app</button>
    <button class="btn btn-primary btn-sm" id="push-btn">🔔 Enable lock-screen notifications</button>
    <button class="btn btn-outline-secondary btn-sm" id="nearby-btn">📍 Check nearby rewards</button>
  </div>
  <p class="small text-muted mt-3 mb-0" id="push-help">
    Get a lock-screen alert at <strong>1 stamp to your reward</strong> and when <strong>your reward is ready</strong>.<br>
    <strong>Android:</strong> tap Enable notifications and allow.<br>
    <strong>iPhone:</strong> add this page to your Home Screen first (Share → Add to Home Screen), open it from there, then tap Enable —
    or add your card to Apple Wallet below and pass updates will alert you.
  </p>
  <div id="nearby-result" class="mt-2"></div>
</div>

<?php if ($rewards): ?>
<h2 class="h5 fw-bold">🎁 Rewards ready</h2>
<?php foreach ($rewards as $reward): ?>
<div class="alert alert-success d-flex justify-content-between align-items-center">
  <span><strong><?= e($reward['business_name']) ?></strong> — <?= e($reward['description']) ?><br>
  <span class="small">Show code <code class="fs-6"><?= e($reward['code']) ?></code> · expires <?= e($reward['expires_at'] ? date('M j, Y', strtotime($reward['expires_at'])) : 'never') ?></span></span>
  <span class="fs-2">🎉</span>
</div>
<?php endforeach; ?>
<?php endif; ?>

<h2 class="h5 fw-bold mt-4">My cards</h2>
<?php foreach ($cards as $card): $design = CardDesignService::design($card + ['name' => $card['business_name']]); ?>
<div class="loyalty-card shadow mb-3" style="background:<?= e($design['bg']) ?>;color:<?= e($design['text']) ?>;font-family:<?= e($design['font']) ?>">
  <?php if (!empty($design['header_image'])): ?><div style="height:64px;border-radius:12px;margin-bottom:12px;background:url('<?= e($design['header_image']) ?>') center/cover no-repeat"></div><?php endif; ?>
  <div class="d-flex justify-content-between">
    <div><div class="small opacity-75"><?= e(strtoupper($card['business_name'])) ?></div>
    <div class="fs-5 fw-bold"><?= e($card['program_name']) ?></div></div>
    <?php if ($card['logo_path']): ?><img src="<?= e($card['logo_path']) ?>" alt="" style="height:40px;border-radius:8px"><?php endif; ?>
  </div>
  <?php if ($card['type'] === 'stamp'): ?>
    <div class="stamp-grid mt-3">
      <?php for ($i = 0; $i < (int)$card['stamps_required']; $i++): ?>
      <span class="stamp-dot <?= $i < (int)$card['stamps_count'] ? 'filled' : '' ?>"
            style="<?= $i < (int)$card['stamps_count']
                ? 'background:' . e($design['stamp']) . ';border:2px solid ' . e($design['stamp']) . ';color:' . e($design['text'])
                : 'border:2px dashed ' . e($design['text']) . '99;color:transparent' ?>"><?= CardDesignService::iconSvg($design['stamp_icon'], 20) ?></span>
      <?php endfor; ?>
    </div>
    <?php $remaining = max(0, (int)$card['stamps_required'] - (int)$card['stamps_count']); ?>
    <div class="mt-2"><?= (int)$card['stamps_count'] ?> of <?= (int)$card['stamps_required'] ?> stamps —
    <?php if ($remaining === 0): ?><strong>reward ready! 🎉</strong>
    <?php elseif ($remaining === 1): ?><span class="badge text-bg-warning">⭐ Just 1 stamp to your reward!</span>
    <?php else: ?><strong><?= $remaining ?> stamps to your reward</strong> (<?= e($card['reward_description']) ?>)<?php endif; ?></div>
    <div class="progress mt-2" style="height:10px"><div class="progress-bar bg-warning" style="width:<?= (int)$card['stamps_required'] ? round(100 * $card['stamps_count'] / $card['stamps_required']) : 0 ?>%"></div></div>
  <?php elseif ($card['type'] === 'points'): ?>
    <div class="fs-3 fw-bold mt-2"><?= (int)$card['points_balance'] ?> pts</div>
    <?php $ptsLeft = max(0, (int)$card['points_required'] - (int)$card['points_balance']); ?>
    <div><?= (int)$card['points_required'] ?> pts = <?= e($card['reward_description']) ?>
    <?php if ($ptsLeft > 0): ?>— <strong><?= $ptsLeft ?> pts to your reward</strong><?php else: ?>— <strong>reward ready! 🎉</strong><?php endif; ?></div>
    <div class="progress mt-2" style="height:10px"><div class="progress-bar bg-warning" style="width:<?= (int)$card['points_required'] ? min(100, round(100 * $card['points_balance'] / $card['points_required'])) : 0 ?>%"></div></div>
  <?php else: ?>
    <div class="fs-4 fw-bold mt-2"><?= e($card['tier']) ?> member</div>
    <div><?= (int)$card['visits_count'] ?> visits · Reward: <?= e($card['reward_description']) ?></div>
  <?php endif; ?>
  <?php if ($card['expires_at']): ?><div class="small opacity-75 mt-2">Card expires <?= e(date('M j, Y', strtotime($card['expires_at']))) ?></div><?php endif; ?>
  <?php if (!empty($card['tier_progress'])): $tp = $card['tier_progress']; ?>
  <div class="small mt-3">
    <span class="badge text-bg-warning"><?= $tp['tier'] === 'Gold' ? '🥇' : ($tp['tier'] === 'Silver' ? '🥈' : '🥉') ?> <?= e($tp['tier']) ?> member</span>
    <?= (int)$tp['visits'] ?> visits in 90 days
    <?php if (!empty($tp['perk'])): ?>· <?= e($tp['perk']) ?><?php endif; ?>
    <?php if (!empty($tp['next_tier'])): ?>· <?= (int)$tp['visits_to_next'] ?> more visits to <?= e($tp['next_tier']) ?><?php endif; ?>
    <div class="progress mt-1" style="height:6px"><div class="progress-bar bg-warning" style="width:<?= (int)$tp['percent'] ?>%"></div></div>
  </div>
  <?php endif; ?>
  <?php if (!empty($card['share_url'])): ?>
  <div class="small mt-2">🎁 Give a friend a bonus stamp, get one too
    <?php if (!empty($card['referrals_rewarded'])): ?>· <strong><?= (int)$card['referrals_rewarded'] ?> referral<?= (int)$card['referrals_rewarded'] === 1 ? '' : 's' ?> rewarded</strong><?php endif; ?>
    <div class="input-group input-group-sm mt-1">
      <input class="form-control" readonly value="<?= e($card['share_url']) ?>" id="share-<?= (int)$card['id'] ?>">
      <button class="btn btn-light" onclick="navigator.clipboard.writeText(document.getElementById('share-<?= (int)$card['id'] ?>').value);this.textContent='Copied!'">Copy invite link</button>
    </div>
  </div>
  <?php endif; ?>
  <div class="d-flex gap-2 mt-3 flex-wrap">
    <a class="btn btn-sm btn-light" href="/b/<?= e($card['business_slug']) ?>">Visit page</a>
    <a class="btn btn-sm btn-dark" href="/wallet/pass/apple/<?= (int)$card['id'] ?>">Add to Apple Wallet</a>
    <a class="btn btn-sm btn-light" href="/wallet/pass/google/<?= (int)$card['id'] ?>">Add to Google Wallet</a>
  </div>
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
  <form method="post" action="/wallet/geofence-consent" class="mb-3">
    <?= csrf_field() ?>
    <div class="form-check">
      <input class="form-check-input" type="checkbox" name="consent" value="1" id="geofence-consent"
             <?= !empty($customer['geofence_consent']) ? 'checked' : '' ?> onchange="this.form.submit()">
      <label class="form-check-label small" for="geofence-consent">📍 Notify me when I am near a shop I belong to during its quiet hours (max once a week per shop)</label>
    </div>
  </form>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-outline-primary btn-sm" href="/wallet/export">⬇ Export my data (JSON)</a>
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

var deferredPrompt = null;
window.addEventListener('beforeinstallprompt', function (e) {
  e.preventDefault(); deferredPrompt = e;
  document.getElementById('install-btn').hidden = false;
});
document.getElementById('install-btn').addEventListener('click', function () {
  if (deferredPrompt) deferredPrompt.prompt();
});

if ('Notification' in window && Notification.permission === 'granted' && 'serviceWorker' in navigator) {
  navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); })
    .then(function (sub) { if (sub) document.getElementById('push-btn').textContent = '\uD83D\uDD14 Notifications on'; })
    .catch(function () {});
}
document.getElementById('push-btn').addEventListener('click', function () {
  if (!('serviceWorker' in navigator) || !('PushManager' in window)) { alert('Push is not supported here. On iPhone, add this page to your Home Screen (Share \u2192 Add to Home Screen) and open it from there, or add your card to Apple Wallet. Email notifications still work.'); return; }
  Notification.requestPermission().then(function (permission) {
    if (permission !== 'granted') { alert('Notifications were not enabled.'); return; }
    navigator.serviceWorker.ready.then(function (reg) {
      var vapid = '<?= e($vapidPublicKey) ?>';
      if (!vapid) { alert('Push notifications are being set up — please try again in a few minutes. Email notifications still work.'); return Promise.reject(new Error('push-not-configured')); }
      var options = { userVisibleOnly: true };
      if (vapid) {
        var padding = '='.repeat((4 - vapid.length % 4) % 4);
        var raw = atob((vapid + padding).replace(/-/g, '+').replace(/_/g, '/'));
        options.applicationServerKey = Uint8Array.from(raw.split('').map(function(c){return c.charCodeAt(0);}));
      }
      return reg.pushManager.subscribe(options);
    }).then(function (sub) {
      return fetch('/wallet/push-subscribe', { method: 'POST', headers: {'Content-Type':'application/json'}, body: JSON.stringify(sub) });
    }).then(function () { document.getElementById('push-btn').textContent = '\uD83D\uDD14 Notifications on'; alert('Notifications enabled! Watch your lock screen at 1 stamp to your reward.'); })
      .catch(function (err) { if (err.message !== 'push-not-configured') alert('Could not enable push: ' + err.message + ' (email notifications still work)'); });
  });
});

document.getElementById('nearby-btn').addEventListener('click', function () {
  if (!navigator.geolocation) { alert('Geolocation is not available.'); return; }
  navigator.geolocation.getCurrentPosition(function (pos) {
    fetch('/wallet/nearby?lat=' + pos.coords.latitude + '&lng=' + pos.coords.longitude)
      .then(function(r){return r.json();})
      .then(function(d){
        var box = document.getElementById('nearby-result');
        if (!d.nearby || !d.nearby.length) { box.innerHTML = '<div class="alert alert-light border small">No participating shops within 500m right now.</div>'; return; }
        box.innerHTML = d.nearby.map(function(n){
          var note = n.push_sent ? ' · notification sent 🔔' : '';
          return '<div class="alert alert-success small">📍 ' + n.message + ' (' + n.distance_km + ' km)' + note + '</div>';
        }).join('');
      });
  }, function () { alert('Location permission denied.'); });
});
</script>
