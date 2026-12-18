// LoyaltyStamp front-end helpers (vanilla JS).
document.addEventListener('DOMContentLoaded', function () {
  // Confirm dangerous actions marked with data-confirm.
  document.querySelectorAll('[data-confirm]').forEach(function (el) {
    el.addEventListener('click', function (e) {
      if (!window.confirm(el.getAttribute('data-confirm'))) e.preventDefault();
    });
  });
  // Register the PWA service worker (wallet + staff pages benefit most).
  if ('serviceWorker' in navigator) {
    navigator.serviceWorker.register('/sw.js').catch(function () {});
  }
  // Loading state: prevent double-submit, announce busy (20261217g).
  // A cancelled confirm() — onsubmit="return confirm(...)" on Delete,
  // Undo, Redeem, Revoke etc. — prevents the default, but other submit
  // listeners still run, so the old guard disabled the button anyway and
  // left it stuck on "Please wait…" until reload. Honour
  // defaultPrevented, and defer a tick so a confirm handler registered
  // after this one can still veto (deferring also keeps the clicked
  // button's name/value in the submitted payload).
  document.querySelectorAll('form').forEach(function (f) {
    if ((f.method || '').toLowerCase() !== 'post') return;
    f.addEventListener('submit', function (e) {
      if (e.defaultPrevented) return; // confirm() said no
      if (f.dataset.sgSubmitting) { e.preventDefault(); return; }
      setTimeout(function () {
        if (e.defaultPrevented) return; // a later handler vetoed it
        f.dataset.sgSubmitting = '1';
        var b = f.querySelector('button[type="submit"], button:not([type])');
        if (b && !b.disabled) {
          b.dataset.sgLabel = b.textContent;
          b.disabled = true; b.setAttribute('aria-busy', 'true'); b.textContent = 'Please wait…';
        }
      }, 0);
    });
  });
  // Back/forward cache can restore a page mid-submit; hand the buttons back.
  window.addEventListener('pageshow', function () {
    document.querySelectorAll('form[data-sg-submitting]').forEach(function (f) {
      delete f.dataset.sgSubmitting;
      f.querySelectorAll('button[data-sg-label]').forEach(function (b) {
        b.disabled = false; b.removeAttribute('aria-busy');
        b.textContent = b.dataset.sgLabel; delete b.dataset.sgLabel;
      });
    });
  });
});

// GA4 key-event clicks (build 20261215a). No PII: only event name plus
// allow-listed location/plan values are passed to window.sgTrack().
document.addEventListener('click', function (e) {
  if (typeof window.sgTrack !== 'function' || !e.target.closest) return;
  var el = e.target.closest('[data-ga-event]');
  var eventName = el ? el.getAttribute('data-ga-event') : null;
  var link = e.target.closest('a[href]');
  var url = null;
  try { url = link ? new URL(link.href, window.location.origin) : null; } catch (err) { url = null; }

  if (!eventName && url && url.origin === window.location.origin && url.pathname === '/signup') {
    eventName = 'signup_start';
    el = link;
  }
  if (!eventName && e.target.closest('#ux-add-stamp')) {
    eventName = 'demo_simulator_stamp';
    el = e.target.closest('#ux-add-stamp');
  }
  if (!eventName || !el) return;

  var params = {
    // Page section only (never a full path, which could contain a slug/code).
    location: el.getAttribute('data-ga-location') ||
      (window.location.pathname === '/' ? 'homepage' : (window.location.pathname.split('/')[1] || 'homepage'))
  };
  var plan = el.getAttribute('data-ga-plan') || el.getAttribute('data-plan-slug') ||
    (url ? url.searchParams.get('plan') : null);
  if (plan && ['lite', 'growth', 'premium'].indexOf(plan) !== -1) params.plan = plan;
  window.sgTrack(eventName, params);
});
