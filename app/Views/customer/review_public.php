<?php
/**
 * The public review page (Phase 2). Everyone who scans, taps or opens this
 * link sees the same Google button, before they've rated anything and
 * whatever they go on to say privately. There is no rating question in
 * front of it, no branch on a score, and nothing offered in exchange for a
 * review — the stamp card at the bottom is a separate invitation that
 * stands whether or not anyone reviews.
 */
$mode = $state['mode'];
$location = $state['location'] ?? null;
$others = array_values(array_filter($state['picker_locations'] ?? [],
    fn($l) => !$location || (int)$l['id'] !== (int)$location['id']));
$placeName = $business['name'] . ($location ? ' — ' . $location['name'] : '');
?>
<section class="py-3" style="max-width:560px;margin:0 auto">
  <div class="text-center rounded-4 p-4 mb-3 shadow-sm" style="background:<?= e($design['bg']) ?>;color:<?= e($design['text']) ?>">
    <?php if (!empty($business['logo_path'])): ?>
    <img src="<?= e($business['logo_path']) ?>" alt="" style="max-height:64px;border-radius:10px" class="mb-2">
    <?php endif; ?>
    <h1 class="h3 fw-bold mb-1">How was your visit?</h1>
    <p class="mb-0"><?= e($placeName) ?></p>
  </div>

  <p class="text-muted text-center small mb-3">Two ways to tell us, and you can use either or both.
  Everyone gets the same choice here — we don't ask how it went before showing you the Google link,
  and nothing rides on what you write.</p>

  <?php if (!empty($googleHref)): ?>
  <div class="card border-0 shadow-sm mb-3"><div class="card-body text-center p-4">
    <div class="fs-2" aria-hidden="true">⭐</div>
    <h2 class="h5 fw-bold">Review <?= e($business['name']) ?> on Google</h2>
    <p class="text-muted small">A public review in your own words, whatever you thought of the visit.
    It's the one future customers actually read.</p>
    <?php if (!empty($state['location_without_listing']) && $location): ?>
    <p class="small text-muted"><?= e($location['name']) ?> doesn't have its own Google listing connected yet,
    so this button opens the main <?= e($business['name']) ?> listing — not another shop's.</p>
    <?php endif; ?>
    <a class="btn btn-primary btn-lg w-100" href="<?= e($googleHref) ?>" target="_blank" rel="noopener">Leave a Google review</a>
    <?php if ($others): ?>
    <p class="small text-muted mt-3 mb-1">Visited a different location?</p>
    <div class="d-flex gap-1 flex-wrap justify-content-center">
      <?php foreach ($others as $other): ?>
      <a class="btn btn-sm btn-outline-secondary" href="/review/<?= e($business['slug']) ?>/<?= (int)$other['id'] ?>?src=<?= e($source) ?>"><?= e($other['name']) ?></a>
      <?php endforeach; ?>
    </div>
    <?php endif; ?>
  </div></div>

  <?php elseif ($mode === 'picker'): ?>
  <div class="card border-0 shadow-sm mb-3"><div class="card-body p-4">
    <div class="fs-2 text-center" aria-hidden="true">📍</div>
    <h2 class="h5 fw-bold text-center">Which location did you visit?</h2>
    <?php if (!empty($state['location_without_listing']) && $location): ?>
    <p class="text-muted small text-center"><?= e($location['name']) ?> doesn't have a Google listing connected yet,
    and we won't quietly send you to another shop's page. If you visited one of these instead, pick it below —
    otherwise your private note still reaches the owner.</p>
    <?php else: ?>
    <p class="text-muted small text-center">Each shop has its own Google listing, so this makes sure your review
    lands on the one you actually visited.</p>
    <?php endif; ?>
    <div class="list-group">
      <?php foreach (($location ? $others : ($state['picker_locations'] ?? [])) as $pick): ?>
      <a class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
         href="/review/<?= e($business['slug']) ?>/<?= (int)$pick['id'] ?>?src=<?= e($source) ?>">
        <span><strong><?= e($pick['name']) ?></strong>
        <?php $where = trim(implode(', ', array_filter([$pick['address'] ?? '', $pick['city'] ?? '', $pick['state'] ?? '']))); ?>
        <?php if ($where !== ''): ?><br><span class="small text-muted"><?= e($where) ?></span><?php endif; ?></span>
        <span aria-hidden="true">→</span>
      </a>
      <?php endforeach; ?>
    </div>
  </div></div>

  <?php else: ?>
  <div class="card border-0 shadow-sm mb-3"><div class="card-body text-center p-4">
    <div class="fs-2" aria-hidden="true">⭐</div>
    <h2 class="h5 fw-bold">Google reviews aren't connected yet</h2>
    <p class="text-muted small mb-0"><?= e($placeName) ?> hasn't linked a Google listing here, so there's no
    Google button to offer you today. A private note below still goes straight to the owner.</p>
  </div></div>
  <?php endif; ?>

  <div class="card border-0 shadow-sm mb-3"><div class="card-body p-4">
    <div class="fs-2 text-center" aria-hidden="true">💬</div>
    <h2 class="h5 fw-bold text-center">Tell the owner privately</h2>
    <?php if (!empty($feedbackSent)): ?>
    <p class="text-muted small text-center mb-0">Your note is with the owner — thank you. It isn't posted anywhere,
    and it isn't attached to your name. The Google option above is still yours if you'd like it.</p>
    <?php else: ?>
    <p class="text-muted small text-center">Only the owner reads this. It isn't posted anywhere, you don't need an
    account, and we don't attach your name to it. Sending a note doesn't change the Google option above.</p>
    <form method="post" action="/review/<?= e($business['slug']) ?>/feedback">
      <?= csrf_field() ?>
      <input type="hidden" name="location_id" value="<?= $location ? (int)$location['id'] : '' ?>">
      <input type="hidden" name="source" value="<?= e($source) ?>">
      <input type="hidden" name="review_token" value="<?= e($request['token'] ?? '') ?>">
      <input type="hidden" name="rating" id="review-rating" value="">
      <?php /* Honeypot: hidden from people, tempting to scripts. */ ?>
      <div class="hp-field visually-hidden" aria-hidden="true">
        <label for="review-website">Website</label>
        <input type="text" id="review-website" name="website" tabindex="-1" autocomplete="off">
      </div>
      <div class="text-center my-2" role="radiogroup" aria-label="Rating (optional)">
        <?php for ($i = 1; $i <= 5; $i++): ?>
        <button type="button" class="btn btn-link fs-1 text-decoration-none review-star" data-value="<?= $i ?>"
                role="radio" aria-checked="false"
                aria-label="<?= $i ?> star<?= $i === 1 ? '' : 's' ?>">☆</button>
        <?php endfor; ?>
      </div>
      <p class="small text-muted text-center">Rating optional — a note on its own is plenty.</p>
      <label class="form-label small" for="review-comment">Anything you want the owner to know?</label>
      <textarea name="comment" id="review-comment" class="form-control mb-3" rows="3" maxlength="2000"
                placeholder="What went well, what didn't, what you'd change."></textarea>
      <button class="btn btn-outline-primary btn-lg w-100">Send private feedback</button>
    </form>
    <?php endif; ?>
  </div></div>

  <?php if (!empty($hasLoyalty)): ?>
  <div class="card border-0 shadow-sm"><div class="card-body text-center p-4">
    <div class="fs-2" aria-hidden="true">🎴</div>
    <h2 class="h5 fw-bold"><?= !empty($joined) ? 'Your stamp card' : 'Join the stamp card' ?></h2>
    <?php if (!empty($joined)): ?>
    <p class="text-muted small">You already collect stamps at <?= e($business['name']) ?>. Your card is in your wallet whenever you need it.</p>
    <a class="btn btn-secondary w-100" href="/wallet">Open my wallet</a>
    <?php else: ?>
    <p class="text-muted small">
      <?php if ($program): ?>Collect <?= (int)$program['stamps_required'] ?> stamps at <?= e($business['name']) ?>
      and get <strong><?= e($program['reward_description']) ?></strong>. No app to download.
      <?php else: ?>Collect stamps at <?= e($business['name']) ?> on your phone. No app to download.<?php endif; ?>
    </p>
    <a class="btn btn-secondary btn-lg w-100" href="/join/<?= e($business['slug']) ?>">Join the stamp card</a>
    <p class="small text-muted mt-2 mb-0">Prefer email? <a href="/b/<?= e($business['slug']) ?>">Join with email instead</a></p>
    <?php endif; ?>
    <p class="small text-muted mt-3 mb-0">This part is separate from reviews. Joining doesn't depend on reviewing,
    reviewing doesn't earn stamps, and neither one changes the other.</p>
  </div></div>
  <?php elseif (!empty($viewerRunsShop)): ?>
  <div class="card border-0 shadow-sm border"><div class="card-body text-center p-4">
    <div class="fs-2" aria-hidden="true">🎴</div>
    <h2 class="h5 fw-bold">Only you can see this box</h2>
    <p class="text-muted small">You're on REVIEWS, so your customers see the review and private-feedback
    choices above and nothing else — no stamp card to join, and we don't collect members for you on the
    side. If you'd like this page to offer a card as well, GROWTH keeps everything you have now and adds
    the loyalty product on top.</p>
    <a class="btn btn-outline-primary w-100" href="/dashboard/upgrade?feature=stamp_cards">What adding a stamp card involves</a>
    <p class="small text-muted mt-2 mb-0">Joining would still stay separate from reviewing: no stamps for
    a review, ever.</p>
  </div></div>
  <?php endif; ?>
</section>
<script>
(function () {
  var rating = 0;
  var stars = document.querySelectorAll('.review-star');
  var field = document.getElementById('review-rating');
  function paint() {
    stars.forEach(function (s) {
      var on = parseInt(s.dataset.value, 10) <= rating;
      s.textContent = on ? '★' : '☆';
      s.style.color = on ? '#b45309' : '#595c5f';
      s.setAttribute('aria-checked', parseInt(s.dataset.value, 10) === rating ? 'true' : 'false');
    });
    if (field) field.value = rating || '';
  }
  stars.forEach(function (s) {
    s.addEventListener('click', function () {
      var value = parseInt(s.dataset.value, 10);
      rating = rating === value ? 0 : value; // tap again to leave it unrated
      paint();
    });
  });
  paint();
})();
</script>
