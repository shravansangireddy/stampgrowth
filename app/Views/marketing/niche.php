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
      <div class="alert alert-warning mt-3"><strong>Founding offer:</strong> <?= (int)$founding['discount_percent'] ?>% off your first payment (one time, after your trial) with code
        <code><?= e($founding['code']) ?></code>.</div>
      <?php endif; ?>
    </div>
    <div class="col-lg-6">
      <?php if (!empty($page['image_url'])): ?>
      <img src="<?= e($page['image_url']) ?>" alt="<?= e($page['title']) ?>" class="img-fluid rounded-4 shadow" loading="lazy" width="800" height="520">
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
            <span><strong><?= e($plan['name']) ?></strong><?php if ($plan['slug'] === 'reviews'): ?> <span class="badge text-bg-primary">reviews only</span><?php endif; ?> <span class="text-muted small"><?= e($plan['description']) ?></span><?php if ($plan['slug'] === 'reviews'): ?> <a class="small" href="/google-reviews">What's in it</a><?php endif; ?></span>
            <strong>$<?= e(number_format((float)$plan['price_monthly'], 2)) ?>/mo</strong>
          </li>
          <?php endforeach; ?>
        </ul>
        <a class="btn btn-primary w-100" href="/signup"><?= e($page['cta_text']) ?></a>
      </div></div>
    </div>
  </div>

  <div class="row g-4 mt-4"><div class="col-lg-7">
    <h2 class="h4 fw-bold">How it works at the counter</h2>
    <ol>
      <li class="mb-2"><strong>They scan once.</strong> A counter QR opens your card in the phone browser — no app store, no account form. Most customers are joined in about ten seconds.</li>
      <li class="mb-2"><strong>Staff stamp in seconds.</strong> Scan the customer's rotating QR, confirm their counter scan with a PIN, or search by phone number. Signed tokens, cooldowns and daily caps stop stamp farming.</li>
      <li class="mb-2"><strong>The card does the reminding.</strong> At one stamp to go, and again when the reward is ready, the customer gets a lock-screen alert. That single nudge is where paper cards quietly fail.</li>
      <li><strong>Quiet customers get chased for you.</strong> If someone stops coming, an eight-step sequence runs over 30 days with double stamps, bonus stamps and a one-time code — and it stops the moment they return.</li>
    </ol>
    <h2 class="h4 fw-bold mt-4">Common questions</h2>
    <h3 class="h6 fw-bold">Do customers need to download an app?</h3>
    <p class="text-muted">No. The card lives in their mobile browser and can be added to the home screen. Native Apple and Google Wallet passes are still in setup, so we won't pretend otherwise.</p>
    <h3 class="h6 fw-bold">Can I choose how many stamps a reward takes?</h3>
    <p class="text-muted">Yes — any count from 2 to 50, or points per dollar, or visit tiers. Most shops land between 8 and 12.</p>
    <h3 class="h6 fw-bold">What does it cost after the trial?</h3>
    <p class="text-muted">Plans start at $9.99 a month. The 14-day trial is $0 today; your card is charged only if you stay past it, and we email you first. See <a href="/pricing">pricing</a>, browse <a href="/features">all the merchant features</a>, or read how we <a href="/compare">compare with Loopy, Stamp Me, Square and TapFive</a>. If you only want Google reviews and not a card, <a href="/google-reviews">REVIEWS is $24.99 a month</a> for one location.</p>
  </div></div>
</section>
