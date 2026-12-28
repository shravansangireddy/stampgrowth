<h1 class="h3 fw-bold">Branding</h1>
<div class="row g-3">
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <form method="post" action="/dashboard/branding" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Business name</label><input name="name" class="form-control" value="<?= e($business['name']) ?>" aria-label="Business name"></div>
    <div class="mb-2"><label class="form-label small">Category</label><input name="category" class="form-control" value="<?= e($business['category']) ?>" aria-label="Category"></div>
    <div class="mb-3"><label class="form-label small">Description</label><textarea name="description" class="form-control" rows="3" aria-label="Description"><?= e($business['description']) ?></textarea></div>
    <div class="mb-3"><label class="form-label small" for="website-url">Website</label><input id="website-url" name="website_url" type="url" inputmode="url" autocomplete="url" class="form-control" value="<?= e($business['website_url'] ?? '') ?>" placeholder="https://yourshop.com" aria-describedby="website-url-help">
      <div class="form-text" id="website-url-help">Shown as a link on your public page. Leave blank if you don't have a website yet.</div></div>
    <?php if ($customBranding): ?>
    <div class="row">
      <div class="col-md-4 mb-2"><label class="form-label small">Primary colour</label><input name="primary_color" type="color" class="form-control form-control-color w-100" value="<?= e($business['primary_color']) ?>" aria-label="Primary colour"></div>
      <div class="col-md-4 mb-2"><label class="form-label small">Accent colour</label><input name="secondary_color" type="color" class="form-control form-control-color w-100" value="<?= e($business['secondary_color']) ?>" aria-label="Accent colour"></div>
      <div class="col-md-4 mb-2"><label class="form-label small">Logo</label><input name="logo" type="file" accept="image/*" class="form-control" aria-label="Logo"></div>
    </div>
    <div class="mb-3"><label class="form-label small">Custom domain</label><input name="custom_domain" class="form-control" value="<?= e($business['custom_domain']) ?>" placeholder="loyalty.yourshop.com" aria-label="Custom domain">
      <div class="form-text">Point a CNAME record for this domain to your StampGrowth host, then save.</div></div>
    <?php elseif (!empty($canUploadLogo)): ?>
    <div class="mb-3"><label class="form-label small">Logo</label>
      <input name="logo" type="file" accept="image/*" class="form-control" aria-label="Logo">
      <div class="form-text">PNG or JPG, up to 2 MB. It goes on your starter-kit counter card, poster and
      review materials straight away. Custom colours and a custom domain are the <strong>PREMIUM</strong> part.</div></div>
    <?php else: ?>
    <div class="alert alert-light border">🎨 Custom logo, colours and domain are part of <strong>PREMIUM</strong>. <a href="/dashboard/upgrade?feature=custom_branding">Upgrade</a> to make the card unmistakably yours.</div>
    <?php endif; ?>
    <hr><h2 class="h6 fw-bold">Growth settings</h2>
    <div class="mb-2"><label class="form-label small">Google review link (every customer is offered it, whatever rating they leave)</label>
      <input name="google_review_url" class="form-control" value="<?= e($business['google_review_url'] ?? '') ?>" placeholder="https://g.page/r/…/review" aria-label="Google review link (every customer is offered it, whatever rating they leave)">
      <div class="form-text">Google links only (g.page, google.com/maps, maps.app.goo.gl). Ask settings, cooldown and results live on <a href="/dashboard/feedback">Reviews &amp; feedback</a>.</div></div>
    <div class="mb-2"><label class="form-label small">Google Place ID (optional — preferred over the link above, we can check its shape)</label>
      <input name="google_place_id" class="form-control" value="<?= e($business['google_place_id'] ?? '') ?>" placeholder="ChIJ…" aria-label="Google Place ID (optional — preferred over the link above, we can check its shap"></div>
    <div class="row">
      <div class="col-md-6 mb-2"><label class="form-label small">Average order value ($) — used for ROI reports</label>
        <input name="avg_order_value" type="number" step="0.01" min="0" class="form-control" value="<?= e($business['avg_order_value'] ?? '12.00') ?>" aria-label="Average order value ($) — used for ROI reports"></div>
      <div class="col-md-6 mb-2"><label class="form-label small">Customer referral bonus (stamps, both sides)</label>
        <input name="referral_bonus_stamps" type="number" min="0" max="10" class="form-control" value="<?= (int)($business['referral_bonus_stamps'] ?? 1) ?>" aria-label="Customer referral bonus (stamps, both sides)"></div>
    </div>
    <button class="btn btn-primary">Save branding</button>
  </form>
</div></div></div>
<div class="col-lg-5">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h5">Your public page</h2>
    <?php if (!empty($isReviewsOnly)): ?>
    <p><a href="/review/<?= e($business['slug']) ?>" target="_blank"><?= e(app_url('review/' . $business['slug'])) ?></a></p>
    <?php if ($business['logo_path']): ?><img src="<?= e($business['logo_path']) ?>" alt="Logo" style="max-height:64px" class="mb-2"><?php endif; ?>
    <p class="text-muted small mb-0">This is the page your counter card, poster and kit pieces point at.
    Download fresh copies any time from the starter kit and the logo you save here is already on them.</p>
    <?php else: ?>
    <p><a href="/b/<?= e($business['slug']) ?>" target="_blank"><?= e(app_url('b/' . $business['slug'])) ?></a></p>
    <?php if ($business['logo_path']): ?><img src="<?= e($business['logo_path']) ?>" alt="Logo" style="max-height:64px" class="mb-2"><?php endif; ?>
    <div class="loyalty-card text-white" style="background:linear-gradient(135deg,<?= e($business['primary_color']) ?>,<?= e($business['secondary_color']) ?>)">
      <div class="small opacity-75"><?= e(strtoupper($business['name'])) ?></div>
      <div class="fs-5 fw-bold">Loyalty card preview</div>
      <div class="stamp-grid mt-3"><?php for ($i=0;$i<10;$i++): ?><span class="stamp-dot <?= $i<4?'filled':'' ?>"><?= $i<4?'★':'' ?></span><?php endfor; ?></div>
    </div>
    <?php endif; ?>
  </div></div>
  <?php if (!empty($isReviewsOnly)): ?>
  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Printed pieces</h2>
    <p class="text-muted small">The counter card and poster carry your logo once you've saved one above.</p>
    <div class="d-flex gap-2 flex-wrap">
      <a class="btn btn-primary" href="/dashboard/starter-kit">Starter kit</a>
      <a class="btn btn-outline-primary" href="/dashboard/review-materials">Review materials</a>
    </div>
  </div></div>
  <?php else: ?>
  <div class="card border-0 shadow-sm"><div class="card-body">
    <h2 class="h5">Card designer &amp; QR</h2>
    <p class="text-muted small">Design your wallet card (templates, colours, icons), style your QR code and print a counter stand.
    Short join link: <code><?= e(app_url('j/' . $business['slug'])) ?></code></p>
    <div class="d-flex gap-2 mb-3 flex-wrap">
      <a class="btn btn-primary" href="/dashboard/designer">Card designer</a>
      <a class="btn btn-outline-primary" href="/dashboard/qr">QR code &amp; stand graphic</a>
    </div>
    <h2 class="h5">QR poster</h2>
    <p class="text-muted small">Print this for your counter — customers scan to join in ~10 seconds, no app, no account.</p>
    <form method="get" action="/dashboard/poster" target="_blank" class="d-flex gap-2">
      <select name="location_id" class="form-select" aria-label="Location id">
        <?php foreach ($locations as $loc): ?><option value="<?= (int)$loc['id'] ?>"><?= e($loc['name']) ?></option><?php endforeach; ?>
      </select>
      <button class="btn btn-primary">Printable poster</button>
    </form>
    <div class="d-flex gap-2 mt-2 flex-wrap">
      <a class="btn btn-outline-secondary" href="/dashboard/poster.pdf?format=a4">A4 poster PDF</a>
      <a class="btn btn-outline-secondary" href="/dashboard/poster.pdf?format=tent">Table-tent PDF</a>
      <a class="btn btn-outline-secondary" href="/dashboard/poster?format=tent" target="_blank">Table tent (print)</a>
    </div>
  </div></div>
  <?php endif; ?>
</div>
</div>
