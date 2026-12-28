<?php /** A reviews-only shop's old join/collect links. Customers get the plain truth and a real next step, never plan language or a dead end. */ ?>
<section class="py-3" style="max-width:560px;margin:0 auto">
  <div class="card border-0 shadow-sm"><div class="card-body text-center p-4">
    <div class="fs-1" aria-hidden="true">⭐</div>
    <h1 class="h4 fw-bold"><?= e($business['name']) ?></h1>
    <p class="text-muted">This shop doesn't run a stamp card here right now, so there's nothing to
    join and no stamp to collect on this page. Sorry for the detour — an old poster or link probably
    sent you here.</p>
    <p class="text-muted">You can still tell them how your visit went. Everyone gets the same choice:
    a Google review in your own words, or a private note that goes straight to the owner.</p>
    <a class="btn btn-primary btn-lg w-100" href="<?= e($reviewUrl) ?>">Review <?= e($business['name']) ?></a>
  </div></div>
</section>
