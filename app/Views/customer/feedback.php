<section class="container py-5" style="max-width:780px">
  <h1 class="h3 fw-bold text-center">How was your visit to <?= e($business['name']) ?>?</h1>
  <p class="text-muted text-center mb-4">Two ways to tell us — pick either, or both. Your rating here never
  changes what you are offered, and there is nothing in it either way: we just want to hear how it went.</p>
  <div class="row g-3 align-items-stretch">
    <div class="col-md-<?= !empty($googleUrl) ? '6' : '12' ?>">
      <div class="card border-0 shadow-sm h-100"><div class="card-body text-center d-flex flex-column">
        <div class="fs-2">💬</div>
        <h2 class="h5 fw-bold">Tell <?= e($business['name']) ?> privately</h2>
        <p class="text-muted small">Tap a star. Your rating and comment go <strong>only to the owner</strong> —
        they are never posted anywhere.</p>
        <form method="post" action="/feedback/<?= e($feedback['token']) ?>" id="feedback-form" class="mt-auto">
          <?= csrf_field() ?>
          <input type="hidden" name="rating" id="rating" value="">
          <div class="my-3" id="stars" role="radiogroup" aria-label="Rating">
            <?php for ($i = 1; $i <= 5; $i++): ?>
            <button type="button" class="btn btn-link fs-1 text-decoration-none star" data-value="<?= $i ?>" aria-label="<?= $i ?> star<?= $i === 1 ? '' : 's' ?>">☆</button>
            <?php endfor; ?>
          </div>
          <label class="form-label small text-start w-100" for="comment">Anything you want to tell the owner? <span class="text-muted">(optional, private)</span></label>
          <textarea name="comment" id="comment" class="form-control mb-3" rows="3" placeholder="Only the owner will read this."></textarea>
          <button class="btn btn-primary btn-lg w-100" id="submit-btn" disabled>Send private feedback</button>
        </form>
      </div></div>
    </div>
    <?php if (!empty($googleUrl)): ?>
    <div class="col-md-6">
      <div class="card border-0 shadow-sm h-100"><div class="card-body text-center d-flex flex-column">
        <div class="fs-2">⭐</div>
        <h2 class="h5 fw-bold">Review them on Google</h2>
        <p class="text-muted small">A public Google review, in your own words, whatever you thought of the visit.
        It is the one future customers actually read.</p>
        <p class="text-muted small">You do not need to rate your visit here first — the link works the same for everyone.</p>
        <div class="mt-auto">
          <a class="btn btn-primary btn-lg w-100" href="<?= e($googleUrl) ?>" target="_blank" rel="noopener">Leave a Google review</a>
        </div>
      </div></div>
    </div>
    <?php endif; ?>
  </div>
  <p class="text-center mt-4"><a href="/wallet">Back to my wallet</a></p>
</section>
<script>
(function () {
  var rating = 0;
  var stars = document.querySelectorAll('.star');
  function paint() {
    stars.forEach(function (s) {
      s.textContent = parseInt(s.dataset.value, 10) <= rating ? '★' : '☆';
      s.style.color = parseInt(s.dataset.value, 10) <= rating ? '#f59e0b' : '#9ca3af';
    });
    document.getElementById('rating').value = rating || '';
    document.getElementById('submit-btn').disabled = rating === 0;
  }
  stars.forEach(function (s) {
    s.addEventListener('click', function () { rating = parseInt(s.dataset.value, 10); paint(); });
  });
  paint();
})();
</script>
