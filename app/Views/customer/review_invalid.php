<section class="container py-5 text-center" style="max-width:520px">
  <div class="fs-1">🔗</div>
  <h1 class="h3 fw-bold">This link is not working</h1>
  <?php if (($reason ?? '') === 'no_url'): ?>
  <p class="lead text-muted">The shop has not finished setting up its Google review link yet, so there is
  nowhere for this link to send you. Nothing is wrong with your card or your stamps.</p>
  <?php else: ?>
  <p class="lead text-muted">This link may be old, or a character may have gone missing when it was copied.
  Nothing is wrong with your card or your stamps.</p>
  <?php endif; ?>
  <p class="text-muted">You can always find the shop on Google Maps and review it there, in your own words.</p>
  <p class="mt-4"><a class="btn btn-primary" href="/wallet">Back to my wallet</a></p>
</section>
