<?php
// Google Analytics 4 (build 20261215a). Included once by every layout.
// Privacy: only allow-listed event names/params are sent; never names,
// emails, phone numbers, business/customer IDs, or free-form text.
if (!defined('SG_GA4_RENDERED')) {
    define('SG_GA4_RENDERED', true);
    $sgGaQueuedEvent = $_SESSION['_ga_event'] ?? null;
    unset($_SESSION['_ga_event']);
    if (!is_array($sgGaQueuedEvent) || empty($sgGaQueuedEvent['name'])) {
        $sgGaQueuedEvent = null;
    } else {
        // Defense in depth: strip anything not allow-listed before output.
        $sgGaParams = [];
        foreach ((array)($sgGaQueuedEvent['params'] ?? []) as $sgGaKey => $sgGaValue) {
            if (!in_array($sgGaKey, ['method', 'plan', 'location', 'stamp_count'], true)) continue;
            if (is_int($sgGaValue) || is_float($sgGaValue)) {
                $sgGaParams[$sgGaKey] = $sgGaValue;
            } elseif (is_string($sgGaValue) && preg_match('/^[a-zA-Z0-9_\/-]{1,64}$/', $sgGaValue)) {
                $sgGaParams[$sgGaKey] = $sgGaValue;
            }
        }
        $sgGaQueuedEvent['params'] = $sgGaParams;
    }
?>
<!-- Google tag (gtag.js) -->
<script async src="https://www.googletagmanager.com/gtag/js?id=G-G5SBNQ78Q5"></script>
<script>
window.dataLayer = window.dataLayer || [];
function gtag(){dataLayer.push(arguments);}
gtag('js', new Date());
gtag('config', 'G-G5SBNQ78Q5', {
  anonymize_ip: true,
  allow_google_signals: false,
  allow_ad_personalization_signals: false
});
window.sgTrack = function (name, params) {
  var allowedEvents = {
    signup_start: true,
    signup_complete: true,
    login: true,
    demo_simulator_stamp: true
  };
  var allowedParams = { method: true, plan: true, location: true, stamp_count: true };
  if (!allowedEvents[name] || typeof window.gtag !== 'function') return;
  var clean = {};
  params = params || {};
  Object.keys(params).forEach(function (key) {
    if (!allowedParams[key]) return;
    var value = params[key];
    if (typeof value === 'number' && isFinite(value)) {
      clean[key] = value;
    } else if (typeof value === 'string' && /^[a-zA-Z0-9_\/-]{1,64}$/.test(value)) {
      clean[key] = value;
    }
  });
  window.gtag('event', name, clean);
};
<?php if ($sgGaQueuedEvent): ?>
window.sgTrack(<?= json_encode((string)$sgGaQueuedEvent['name'], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>, <?= json_encode(is_array($sgGaQueuedEvent['params'] ?? null) ? $sgGaQueuedEvent['params'] : new stdClass(), JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP) ?>);
<?php endif; ?>
</script>
<?php } ?>
