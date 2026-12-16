<section class="container py-5 text-center" style="max-width:520px">
  <h1 class="h3 fw-bold">How was your reward at <?= e($business['name']) ?>?</h1>
  <p class="text-muted">Tap a star — it takes two seconds.</p>
  <form method="post" action="/feedback/<?= e($feedback['token']) ?>" id="feedback-form">
    <?= csrf_field() ?>
    <input type="hidden" name="rating" id="rating" value="">
    <div class="my-4" id="stars" role="radiogroup" aria-label="Rating">
      <?php for ($i = 1; $i <= 5; $i++): ?>
      <button type="button" class="btn btn-link fs-1 text-decoration-none star" data-value="<?= $i ?>" aria-label="<?= $i ?> star<?= $i === 1 ? '' : 's' ?>">☆</button>
      <?php endfor; ?>
    </div>
    <textarea name="comment" class="form-control mb-3" rows="3" placeholder="Anything you want to tell us? (optional)"></textarea>
    <button class="btn btn-primary btn-lg w-100" id="submit-btn" disabled>Send feedback</button>
  </form>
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
