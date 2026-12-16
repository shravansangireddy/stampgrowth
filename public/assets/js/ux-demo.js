// StampGrowth homepage interactive UX demo (build 20261214g). Example data only.
(function () {
  'use strict';
  var reduced = window.matchMedia('(prefers-reduced-motion: reduce)').matches;

  // 1) Stamp card simulator
  var grid = document.getElementById('ux-stamps');
  if (grid) {
    var total = 10, count = 0;
    var status = document.getElementById('ux-status');
    var progress = document.getElementById('ux-progress');
    var toast = document.getElementById('ux-toast');
    var addBtn = document.getElementById('ux-add-stamp');
    var resetBtn = document.getElementById('ux-reset');
    var confetti = document.getElementById('ux-confetti');
    var dots = [];
    for (var i = 0; i < total; i++) {
      var d = document.createElement('span');
      d.className = 'stamp-dot';
      d.setAttribute('aria-hidden', 'true');
      grid.appendChild(d); dots.push(d);
    }
    function showToast(msg) {
      toast.textContent = msg; toast.hidden = false;
      toast.classList.remove('ux-toast-show'); void toast.offsetWidth;
      toast.classList.add('ux-toast-show');
    }
    function render(pop) {
      dots.forEach(function (d, idx) {
        d.classList.toggle('filled', idx < count);
        d.textContent = idx < count ? '☕' : '';
        if (pop && idx === count - 1 && !reduced) {
          d.classList.remove('ux-pop'); void d.offsetWidth; d.classList.add('ux-pop');
        }
      });
      progress.style.width = (count / total * 100) + '%';
      if (count === 0) status.textContent = '0 of 10 stamps — scan, join, start collecting.';
      else if (count < 9) status.textContent = count + ' of 10 stamps — ' + (total - count) + ' more for a free coffee.';
      else if (count === 9) status.textContent = '9 of 10 stamps — 1 stamp to your free coffee!';
      else status.textContent = '10 of 10 — your free coffee is ready! 🎁';
      addBtn.hidden = count >= total;
      resetBtn.hidden = count < total;
    }
    addBtn.addEventListener('click', function () {
      if (count >= total) return;
      count++; render(true);
      if (count === 9) showToast('🔔 1 stamp to your free coffee');
      if (count === 10) {
        showToast('🎁 Your reward is ready — free coffee!');
        if (!reduced) {
          confetti.innerHTML = '';
          for (var j = 0; j < 36; j++) {
            var p = document.createElement('i');
            p.style.left = Math.random() * 100 + '%';
            p.style.background = ['#f59e0b', '#6d28d9', '#db2777', '#059669'][j % 4];
            p.style.animationDelay = (Math.random() * 0.35) + 's';
            confetti.appendChild(p);
          }
          confetti.classList.add('ux-confetti-go');
          setTimeout(function () { confetti.classList.remove('ux-confetti-go'); confetti.innerHTML = ''; }, 2600);
        }
      }
    });
    resetBtn.addEventListener('click', function () {
      count = 0; render(false);
      showToast('✅ Reward redeemed — new card started');
    });
    render(false);
  }

  // 2) Paper vs StampGrowth comparison
  var compare = document.getElementById('ux-compare');
  var range = document.getElementById('ux-compare-range');
  if (compare && range) {
    var btns = document.querySelectorAll('.ux-compare-btn');
    function setSplit(v) {
      compare.style.setProperty('--ux-split', v + '%');
      range.value = v;
      btns.forEach(function (b) {
        b.setAttribute('aria-pressed', String(Number(b.dataset.compare) === Number(v)));
      });
    }
    range.addEventListener('input', function () { setSplit(range.value); });
    btns.forEach(function (b) {
      b.addEventListener('click', function () { setSplit(b.dataset.compare); });
    });
  }

  // 3) Customer journey steps
  var steps = document.querySelectorAll('.ux-step');
  var jTitle = document.getElementById('ux-journey-title');
  var jBody = document.getElementById('ux-journey-body');
  steps.forEach(function (step) {
    step.addEventListener('click', function () {
      steps.forEach(function (s) { s.classList.remove('is-active'); s.setAttribute('aria-pressed', 'false'); });
      step.classList.add('is-active'); step.setAttribute('aria-pressed', 'true');
      jTitle.textContent = step.dataset.title;
      jBody.textContent = step.dataset.body;
    });
  });

  // 4) Animated example counters
  var counters = document.querySelectorAll('.ux-stat-num');
  function animate(el) {
    var target = Number(el.dataset.count), suffix = el.dataset.suffix || '';
    if (reduced) { el.textContent = target + suffix; return; }
    var start = null, dur = 1400;
    function tick(ts) {
      if (!start) start = ts;
      var p = Math.min((ts - start) / dur, 1);
      el.textContent = Math.round(target * (1 - Math.pow(1 - p, 3))) + suffix;
      if (p < 1) requestAnimationFrame(tick);
    }
    requestAnimationFrame(tick);
  }
  if ('IntersectionObserver' in window && counters.length) {
    var seen = false;
    var io = new IntersectionObserver(function (entries) {
      if (!seen && entries.some(function (e) { return e.isIntersecting; })) {
        seen = true; counters.forEach(animate); io.disconnect();
      }
    }, { threshold: 0.35 });
    io.observe(document.getElementById('ux-counters'));
  } else {
    counters.forEach(animate);
  }
})();

// Marquee pause control (WCAG 2.2.2)
(function(){var b=document.getElementById('marquee-pause');if(!b)return;b.addEventListener('click',function(){var p=b.getAttribute('aria-pressed')==='true';document.querySelectorAll('.shop-marquee').forEach(function(m){m.classList.toggle('is-paused',!p)});b.setAttribute('aria-pressed',String(!p));b.textContent=p?'Pause scrolling':'Resume scrolling';});})();
