<section class="container py-5" style="max-width:560px">
  <div class="card border-0 shadow-sm"><div class="card-body p-4 text-center">
    <div class="fs-1" aria-hidden="true">🔒</div>
    <h1 class="h4 fw-bold"><?= e($label) ?> isn't on this shop's plan</h1>
    <p class="text-muted"><?= e($business['name']) ?> is on the <strong><?= e($planName) ?></strong> plan,
    which covers Google reviews rather than the stamp card, so there's no counter app to open here.
    Nothing is broken and nothing was changed.</p>
    <p class="text-muted small">If you need to stamp cards again, the owner can switch the shop to a
    loyalty plan in Billing — the cards, customers and history are kept, not deleted, and they come
    back with the plan.</p>
    <a class="btn btn-primary" href="/my-stores">Back to my stores</a>
  </div></div>
</section>
