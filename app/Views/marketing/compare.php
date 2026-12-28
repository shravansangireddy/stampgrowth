<?php /** One competitor comparison. $c = ComparisonData row, $others = rest. */ ?>
<section class="container py-5" style="max-width:920px">
  <nav aria-label="Breadcrumb"><ol class="breadcrumb small">
    <li class="breadcrumb-item"><a href="/">Home</a></li>
    <li class="breadcrumb-item"><a href="/compare">Compare</a></li>
    <li class="breadcrumb-item active" aria-current="page">StampGrowth vs <?= e($c['name']) ?></li>
  </ol></nav>
  <h1 class="fw-bold">StampGrowth vs <?= e($c['name']) ?>: an honest comparison</h1>
  <p class="lead text-muted"><?= e($c['tagline']) ?> <?php if (!empty($c['checked_note'])): ?><?= e($c['checked_note']) ?> This page says plainly where they are better, not just where we are.<?php else: ?>We checked <?= e($c['name']) ?>'s public pricing in December 2026 — <?= e($c['their_price']) ?> — and this page says plainly where they are better, not just where we are. Prices change, so confirm current numbers on <a href="<?= e($c['url']) ?>" rel="nofollow noopener" target="_blank">their own site</a> before deciding.<?php endif; ?></p>

  <div class="row g-3 my-4">
    <div class="col-md-6"><div class="card h-100 border-0 shadow-sm"><div class="card-body">
      <h2 class="h5 fw-bold">Choose <?= e($c['name']) ?> if…</h2><p class="mb-0"><?= e($c['best_for_them']) ?></p>
    </div></div></div>
    <div class="col-md-6"><div class="card h-100 border-0 shadow-sm"><div class="card-body">
      <h2 class="h5 fw-bold">Choose StampGrowth if…</h2><p class="mb-0"><?= e($c['best_for_us']) ?></p>
    </div></div></div>
  </div>

  <h2 class="h4 fw-bold mt-4">Feature by feature</h2>
  <div class="table-responsive">
  <table class="table align-middle">
    <caption class="visually-hidden">StampGrowth compared with <?= e($c['name']) ?></caption>
    <thead><tr><th scope="col"></th><th scope="col"><?= e($c['us_label'] ?? 'StampGrowth') ?></th><th scope="col"><?= e($c['name']) ?></th></tr></thead>
    <tbody>
    <?php foreach ($c['rows'] as [$label, $us, $them]): ?>
      <tr><th scope="row"><?= e($label) ?></th><td><?= e($us) ?></td><td class="text-muted"><?= e($them) ?></td></tr>
    <?php endforeach; ?>
    </tbody>
  </table>
  </div>

  <h2 class="h4 fw-bold mt-4">Where <?= e($c['name']) ?> is genuinely better today</h2>
  <ul><?php foreach ($c['they_win'] as $point): ?><li class="mb-2"><?= e($point) ?></li><?php endforeach; ?></ul>
  <p><?= e($c['closing'] ?? 'We would rather you know that now than after you have moved your regulars over. StampGrowth is newer and smaller; what it offers instead is a lower price, an 8-step win-back sequence on GROWTH and PREMIUM that chases quiet customers for 30 days, milestone alerts when someone is one stamp from a reward, and a referral program that pays six months free.') ?></p>

  <h2 class="h4 fw-bold mt-4">What switching actually involves</h2>
  <p><?= e($c['switching'] ?? 'There is no hardware to replace and no app for customers to reinstall. You design the card, print a new counter QR, and regulars join in about ten seconds on their next visit. Stamp balances do not transfer automatically from another provider, so most shops honour the old card once and stamp the new one from there. The 14-day trial is $0 today — your card is connected at signup and charged only if you stay past the trial.') ?></p>
  <p class="mt-3">
    <a class="btn btn-primary btn-lg" href="<?= e($c['cta_url'] ?? '/signup') ?>" data-ga-event="signup_start" data-ga-location="compare"><?= e($c['cta_label'] ?? 'Start the free trial') ?></a>
    <?php if (!empty($c['extra_link'])): ?><a class="btn btn-outline-primary btn-lg" href="<?= e($c['extra_link'][0]) ?>"><?= e(ucfirst($c['extra_link'][1])) ?></a><?php endif; ?>
    <a class="btn btn-outline-primary btn-lg" href="/pricing">See StampGrowth pricing</a>
  </p>
  <p class="text-muted small mt-4">Also comparing:
    <?php foreach ($others as $slug => $o): ?><a href="/compare/<?= e($slug) ?>">StampGrowth vs <?= e($o['name']) ?></a> · <?php endforeach; ?>
    <a href="/features">all features</a> · <a href="/faq">FAQ</a>
  </p>
</section>
