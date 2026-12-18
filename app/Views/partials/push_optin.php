<?php
/**
 * Lock-screen notification opt-in (build 20261217b).
 *
 * Shown right after joining and on the wallet, because the wallet-only
 * button meant most customers never subscribed and milestone pushes had
 * nobody to deliver to. Android/desktop get a real permission button.
 * iPhone in a Safari tab can't do web push at all, so it gets
 * add-to-home-screen steps instead of a dead button; once the customer
 * opens the installed app, the same card offers the real button.
 * Dismissing hides it for 30 days — no nagging on every visit.
 *
 * Expects $vapidPublicKey; $pushShowOn (wallet) also shows the
 * "notifications on" state, and $pushTestButton (wallet only) adds
 * "Send me a test notification" once this device is subscribed.
 */
?>
<div id="sg-push-optin" class="card border-0 shadow-sm mb-4" hidden>
  <div class="card-body">
    <div class="d-flex justify-content-between align-items-start gap-2">
      <h2 class="h6 fw-bold mb-1">🔔 Know the moment your reward is ready</h2>
      <button type="button" class="btn-close" id="sg-push-dismiss" aria-label="Not now"></button>
    </div>
    <p class="small text-muted mb-2" id="sg-push-text">
      Get a lock-screen alert at <strong>1 stamp to your reward</strong> and again when
      <strong>your reward unlocks</strong> — that's it, no marketing spam from us.
    </p>
    <div id="sg-push-ios" hidden>
      <ol class="small mb-2 ps-3">
        <li>Tap the <strong>Share</strong> button in Safari (the square with an arrow).</li>
        <li>Choose <strong>Add to Home Screen</strong>, then Add.</li>
        <li>Open <strong>StampGrowth</strong> from your home screen — we'll offer the
            notification button there, because iPhone only allows it from the installed app.</li>
      </ol>
      <p class="small text-muted mb-0">Your card and stamps work either way; email updates keep working too.</p>
    </div>
    <div class="d-flex gap-2 flex-wrap">
      <button type="button" class="btn btn-primary btn-sm" id="sg-push-enable" hidden>Enable lock-screen notifications</button>
      <button type="button" class="btn btn-outline-primary btn-sm" id="sg-push-install" hidden>📲 Install app</button>
      <button type="button" class="btn btn-outline-primary btn-sm" id="sg-push-test" hidden>🔔 Send me a test notification</button>
    </div>
    <p class="small mb-0 mt-2" id="sg-push-status" role="status"></p>
  </div>
</div>
<script>
(function () {
  var box = document.getElementById('sg-push-optin');
  if (!box) return;
  var vapid = <?= json_encode($vapidPublicKey ?? '') ?>;
  var showOn = <?= !empty($pushShowOn) ? 'true' : 'false' ?>;
  var testAllowed = <?= !empty($pushTestButton) ? 'true' : 'false' ?>;
  var csrf = <?= json_encode(\App\Core\Csrf::token()) ?>;
  var status = document.getElementById('sg-push-status');
  var enableBtn = document.getElementById('sg-push-enable');
  var installBtn = document.getElementById('sg-push-install');
  var testBtn = document.getElementById('sg-push-test');
  var standalone = window.matchMedia('(display-mode: standalone)').matches || window.navigator.standalone === true;
  var isIos = /iPad|iPhone|iPod/.test(navigator.userAgent)
    || (navigator.platform === 'MacIntel' && navigator.maxTouchPoints > 1);

  function dismissedRecently() {
    try {
      var at = parseInt(localStorage.getItem('sg_push_dismissed_at') || '0', 10);
      return at && (Date.now() - at) < 30 * 24 * 3600 * 1000;
    } catch (e) { return false; }
  }
  document.getElementById('sg-push-dismiss').addEventListener('click', function () {
    try { localStorage.setItem('sg_push_dismissed_at', String(Date.now())); } catch (e) {}
    box.hidden = true;
  });

  function sync(sub) {
    return fetch('/wallet/push-subscribe', {
      method: 'POST', headers: {'Content-Type': 'application/json'}, body: JSON.stringify(sub)
    });
  }
  function showSubscribed() {
    if (!showOn) { box.hidden = true; return; }
    box.hidden = false;
    document.getElementById('sg-push-text').hidden = true;
    enableBtn.hidden = true; installBtn.hidden = true;
    testBtn.hidden = !testAllowed;
    status.textContent = '\uD83D\uDD14 Notifications are on for this device — watch your lock screen at 1 stamp to your reward.';
  }

  var deferredPrompt = null;
  window.addEventListener('beforeinstallprompt', function (e) {
    e.preventDefault(); deferredPrompt = e;
    if (!box.hidden && !enableBtn.hidden) installBtn.hidden = false;
  });
  installBtn.addEventListener('click', function () { if (deferredPrompt) deferredPrompt.prompt(); });

  enableBtn.addEventListener('click', function () {
    if (!vapid) { status.textContent = 'Push is being set up — please try again in a few minutes. Email updates still work.'; return; }
    Notification.requestPermission().then(function (permission) {
      if (permission !== 'granted') {
        status.textContent = 'Notifications stayed off. You can turn them on later in your browser settings.';
        return;
      }
      return navigator.serviceWorker.ready.then(function (reg) {
        var padding = '='.repeat((4 - vapid.length % 4) % 4);
        var raw = atob((vapid + padding).replace(/-/g, '+').replace(/_/g, '/'));
        return reg.pushManager.subscribe({
          userVisibleOnly: true,
          applicationServerKey: Uint8Array.from(raw.split('').map(function (c) { return c.charCodeAt(0); }))
        });
      }).then(sync).then(function () {
        try { localStorage.removeItem('sg_push_dismissed_at'); } catch (e) {}
        showOn = true; showSubscribed();
      });
    }).catch(function (err) {
      status.textContent = 'Could not enable push: ' + err.message + ' (email updates still work)';
    });
  });

  testBtn.addEventListener('click', function () {
    testBtn.disabled = true;
    status.textContent = 'Sending a test to your devices\u2026';
    fetch('/wallet/push-test', {method: 'POST', headers: {'X-CSRF-Token': csrf}})
      .then(function (r) { return r.json().catch(function () { return {message: 'The server did not answer properly (HTTP ' + r.status + '). Reload the wallet and try again.'}; }); })
      .then(function (d) { status.textContent = d.message || 'No result came back — reload the wallet and try again.'; })
      .catch(function () { status.textContent = 'Could not reach StampGrowth — check your connection and try again.'; })
      .then(function () { testBtn.disabled = false; });
  });

  if (!('serviceWorker' in navigator)) return;
  if (isIos && !standalone) {
    if (showOn || !dismissedRecently()) {
      box.hidden = false;
      document.getElementById('sg-push-ios').hidden = false;
    }
    return;
  }
  if (!('PushManager' in window) || !('Notification' in window)) return;
  if (Notification.permission === 'denied') return; // can't re-prompt; don't nag
  navigator.serviceWorker.ready.then(function (reg) { return reg.pushManager.getSubscription(); })
    .then(function (sub) {
      if (sub && Notification.permission === 'granted') {
        sync(sub).catch(function () {}); // heal a subscription the server lost
        showSubscribed();
        return;
      }
      if (!showOn && dismissedRecently()) return; // wallet always offers it
      box.hidden = false;
      enableBtn.hidden = false;
      if (deferredPrompt) installBtn.hidden = false;
    })
    .catch(function () {});
})();
</script>
