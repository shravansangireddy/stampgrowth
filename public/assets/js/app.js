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

  // Login accessibility (build 20261224b).
  // After a failed login the server renders an error summary; move focus
  // to it so keyboard and screen reader users land on the problem, with
  // the fields already linked to it via aria-describedby.
  var focusTarget = document.querySelector('[data-focus-on-load]');
  if (focusTarget) focusTarget.focus();
  // Show/hide toggles for password and PIN fields (aria-pressed).
  document.querySelectorAll('[data-toggle-visibility]').forEach(function (btn) {
    btn.addEventListener('click', function () {
      var field = document.getElementById(btn.getAttribute('data-toggle-visibility'));
      if (!field) return;
      var show = field.type === 'password';
      field.type = show ? 'text' : 'password';
      btn.setAttribute('aria-pressed', show ? 'true' : 'false');
      btn.textContent = show ? 'Hide' : 'Show';
      var noun = field.id === 'login-pin' ? 'PIN' : 'password';
      btn.setAttribute('aria-label', (show ? 'Hide ' : 'Show ') + noun);
      field.focus();
    });
  });
  // Complete the ARIA tab pattern Bootstrap starts: roving tabindex plus
  // Arrow/Home/End keys (Bootstrap activates on click; selection follows
  // focus, per APG). Tab clicks keep tabindex in sync too.
  document.querySelectorAll('[role="tablist"]').forEach(function (list) {
    var tabs = Array.prototype.slice.call(list.querySelectorAll('[role="tab"]'));
    function sync() {
      tabs.forEach(function (t) {
        t.tabIndex = t.getAttribute('aria-selected') === 'true' ? 0 : -1;
      });
    }
    tabs.forEach(function (tab, i) {
      tab.addEventListener('click', function () { setTimeout(sync, 0); });
      tab.addEventListener('keydown', function (e) {
        var next = null;
        if (e.key === 'ArrowRight') next = tabs[(i + 1) % tabs.length];
        else if (e.key === 'ArrowLeft') next = tabs[(i - 1 + tabs.length) % tabs.length];
        else if (e.key === 'Home') next = tabs[0];
        else if (e.key === 'End') next = tabs[tabs.length - 1];
        if (!next) return;
        e.preventDefault();
        next.focus();
        next.click();
        setTimeout(sync, 0);
      });
    });
    sync();
  });
  // FAQ accordions (20261224c): Bootstrap collapse toggles aria-expanded
  // on the trigger itself; this sync is a safety net so the state can
  // never drift from the panel, whichever Bootstrap version ships.
  document.querySelectorAll('.accordion-collapse').forEach(function (panel) {
    var btn = document.querySelector('[aria-controls="' + panel.id + '"]');
    if (!btn) return;
    panel.addEventListener('shown.bs.collapse', function () { btn.setAttribute('aria-expanded', 'true'); });
    panel.addEventListener('hidden.bs.collapse', function () { btn.setAttribute('aria-expanded', 'false'); });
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
