<h1 class="h3 fw-bold">Branding</h1>
<div class="row g-3">
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <form method="post" action="/dashboard/branding" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small">Business name</label><input name="name" class="form-control" value="<?= e($business['name']) ?>"></div>
    <div class="mb-2"><label class="form-label small">Category</label><input name="category" class="form-control" value="<?= e($business['category']) ?>"></div>
    <div class="mb-3"><label class="form-label small">Description</label><textarea name="description" class="form-control" rows="3"><?= e($business['description']) ?></textarea></div>
    <?php if ($customBranding): ?>
    <div class="row">
      <div class="col-md-4 mb-2"><label class="form-label small">Primary colour</label><input name="primary_color" type="color" class="form-control form-control-color w-100" value="<?= e($business['primary_color']) ?>"></div>
      <div class="col-md-4 mb-2"><label class="form-label small">Accent colour</label><input name="secondary_color" type="color" class="form-control form-control-color w-100" value="<?= e($business['secondary_color']) ?>"></div>
      <div class="col-md-4 mb-2"><label class="form-label small">Logo</label><input name="logo" type="file" accept="image/*" class="form-control"></div>
    </div>
    <div class="mb-3"><label class="form-label small">Custom domain</label><input name="custom_domain" class="form-control" value="<?= e($business['custom_domain']) ?>" placeholder="loyalty.yourshop.com">
      <div class="form-text">Point a CNAME record for this domain to your LoyaltyStamp host, then save.</div></div>
    <?php else: ?>
    <div class="alert alert-light border">🎨 Custom logo, colours and domain are part of <strong>PREMIUM</strong>. <a href="/dashboard/upgrade?feature=custom_branding">Upgrade</a> to make the card unmistakably yours.</div>
    <?php endif; ?>
    <hr><h2 class="h6 fw-bold">Growth settings</h2>
    <div class="mb-2"><label class="form-label small">Google review link (happy customers are sent here after feedback)</label>
      <input name="google_review_url" class="form-control" value="<?= e($business['google_review_url'] ?? '') ?>" placeholder="https://g.page/r/…/review"></div>
    <div class="row">
      <div class="col-md-6 mb-2"><label class="form-label small">Average order value ($) — used for ROI reports</label>
        <input name="avg_order_value" type="number" step="0.01" min="0" class="form-control" value="<?= e($business['avg_order_value'] ?? '12.00') ?>"></div>
      <div class="col-md-6 mb-2"><label class="form-label small">Customer referral bonus (stamps, both sides)</label>
        <input name="referral_bonus_stamps" type="number" min="0" max="10" class="form-control" value="<?= (int)($business['referral_bonus_stamps'] ?? 1) ?>"></div>
    </div>
    <button class="btn btn-primary">Save branding</button>
  </form>
</div></div></div>
<div class="col-lg-5">
  <div class="card border-0 shadow-sm mb-3"><div class="card-body">
    <h2 class="h5">Your public page</h2>
    <p><a href="/b/<?= e($business['slug']) ?>" target="_blank"><?= e(app_url('b/' . $business['slug'])) ?></a></p>
    <?php if ($business['logo_path']): ?><img src="<?= e($business['logo_path']) ?>" alt="Logo" style="max-height:64px" class="mb-2"><?php endif; ?>
    <div class="loyalty-card text-white" style="background:linear-gradient(135deg,<?= e($business['primary_color']) ?>,<?= e($business['secondary_color']) ?>)">
      <div class="small opacity-75"><?= e(strtoupper($business['name'])) ?></div>
      <div class="fs-5 fw-bold">Loyalty card preview</div>
      <div class="stamp-grid mt-3"><?php for ($i=0;$i<10;$i++): ?><span class="stamp-dot <?= $i<4?'filled':'' ?>"><?= $i<4?'★':'' ?></span><?php endfor; ?></div>
    </div>
  </div></div>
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
      <select name="location_id" class="form-select">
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
</div>
</div>
