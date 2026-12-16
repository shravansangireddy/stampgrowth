<section class="container py-5">
  <div class="row align-items-center g-4">
    <div class="col-lg-6">
      <span class="badge text-bg-primary mb-2"><?= e($page['title']) ?></span>
      <h1 class="display-5 fw-bold"><?= e($page['headline']) ?></h1>
      <p class="lead text-muted"><?= e($page['subheadline']) ?></p>
      <div class="d-flex gap-2 flex-wrap mt-3">
        <a class="btn btn-primary btn-lg" href="/signup"><?= e($page['cta_text']) ?></a>
        <a class="btn btn-outline-primary btn-lg" href="/pricing">See pricing</a>
      </div>
      <p class="text-muted small mt-2">14-day free trial · $0 today, charged only after trial · Customers join by QR in ~10 seconds</p>
      <?php if (!empty($founding) && $founding['seats_left'] !== null && $founding['seats_left'] > 0): ?>
      <div class="alert alert-warning mt-3">🎉 <strong>Founding members:</strong> <?= (int)$founding['discount_percent'] ?>% off with code
        <code><?= e($founding['code']) ?></code> — only <strong><?= (int)$founding['seats_left'] ?></strong> of <?= (int)$founding['seats_total'] ?> seats left.</div>
      <?php endif; ?>
    </div>
    <div class="col-lg-6">
      <?php if (!empty($page['image_url'])): ?>
      <img src="<?= e($page['image_url']) ?>" alt="<?= e($page['title']) ?>" class="img-fluid rounded-4 shadow" loading="lazy">
      <?php endif; ?>
    </div>
  </div>
  <div class="row g-4 mt-4">
    <div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body p-4 fs-5">
      <?= $page['copy_html'] /* admin-authored HTML */ ?>
    </div></div></div>
    <div class="col-lg-5">
      <?php if (!empty($page['testimonial_quote'])): ?>
      <figure class="card border-0 shadow-sm bg-light"><div class="card-body p-4">
        <blockquote class="blockquote fs-5">“<?= e($page['testimonial_quote']) ?>”</blockquote>
        <figcaption class="blockquote-footer mb-0"><?= e($page['testimonial_name']) ?> · <?= e($page['testimonial_business']) ?></figcaption>
      </div></figure>
      <?php endif; ?>
      <div class="card border-0 shadow-sm mt-3"><div class="card-body p-4">
        <h2 class="h5 fw-bold">Plans for every shop</h2>
        <ul class="list-unstyled mb-3">
          <?php foreach ($plans as $plan): ?>
          <li class="d-flex justify-content-between border-bottom py-2">
            <span><strong><?= e($plan['name']) ?></strong> <span class="text-muted small"><?= e($plan['description']) ?></span></span>
            <strong>$<?= e(number_format((float)$plan['price_monthly'], 2)) ?>/mo</strong>
          </li>
          <?php endforeach; ?>
        </ul>
        <a class="btn btn-primary w-100" href="/signup"><?= e($page['cta_text']) ?></a>
      </div></div>
    </div>
  </div>
</section>
