<?php
/** Reseller application form (20261229a). Expects $utm, $errors, $input. */
$utm = $utm ?? [];
$errors = $errors ?? [];
$input = $input ?? [];
$val = fn(string $key) => e($input[$key] ?? '');
?>
<section class="container py-5" style="max-width:700px">
  <h1 class="h2 fw-bold">Apply to the StampGrowth Reseller Program</h1>
  <p class="text-muted">Tell us about yourself and the shops you'd bring on board.
  We review every application by hand — you'll hear back within a few days.</p>

  <?php foreach ($errors as $err): ?>
    <div class="alert alert-danger"><?= e($err) ?></div>
  <?php endforeach; ?>

  <div class="card border-0 shadow-sm">
    <div class="card-body p-4">
      <form method="post" action="/reseller-program/apply" novalidate>
        <?= csrf_field() ?>
        <?php foreach ($utm as $k => $v): ?>
          <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
        <?php endforeach; ?>

        <h2 class="h5 fw-bold mb-3">About you</h2>
        <div class="row g-3 mb-4">
          <div class="col-md-6">
            <label class="form-label">Full name <span class="text-danger">*</span></label>
            <input name="contact_name" class="form-control" required value="<?= $val('contact_name') ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Email <span class="text-danger">*</span></label>
            <input name="contact_email" type="email" class="form-control" required value="<?= $val('contact_email') ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Phone</label>
            <input name="contact_phone" type="tel" class="form-control" value="<?= $val('contact_phone') ?>">
          </div>
          <div class="col-md-6">
            <label class="form-label">Company / agency name</label>
            <input name="company_name" class="form-control" placeholder="e.g., Main Street Web Design" value="<?= $val('company_name') ?>">
          </div>
          <div class="col-12">
            <label class="form-label">Website</label>
            <input name="website_url" type="url" class="form-control" placeholder="https://..." value="<?= $val('website_url') ?>">
          </div>
        </div>

        <h2 class="h5 fw-bold mb-3">About the shops</h2>
        <div class="row g-3 mb-4">
          <div class="col-12">
            <label class="form-label">Territory you'd cover <span class="text-danger">*</span></label>
            <input name="territory" class="form-control" required placeholder="e.g., Charlotte NC metro, or Restaurant suppliers in the Southeast" value="<?= $val('territory') ?>">
          </div>
          <div class="col-12">
            <label class="form-label">What types of businesses do you work with?</label>
            <input name="verticals" class="form-control" placeholder="e.g., salons, cafés, car washes, HVAC contractors" value="<?= $val('verticals') ?>">
          </div>
          <div class="col-12">
            <label class="form-label">How many local businesses do you currently help with marketing, tech, or operations?</label>
            <input name="current_book" type="number" min="0" max="99999" class="form-control" style="max-width:200px" value="<?= $val('current_book') ?>">
            <div class="form-text">A rough number is fine.</div>
          </div>
        </div>

        <div class="mb-4">
          <label class="form-label">Why would you be a great StampGrowth partner? <span class="text-danger">*</span></label>
          <textarea name="reason" class="form-control" rows="5" required placeholder="Tell us about your background, how you find clients, and why customers trust you."><?= $val('reason') ?></textarea>
        </div>

        <button class="btn btn-primary btn-lg w-100">Submit application</button>
      </form>
    </div>
  </div>

  <p class="text-muted small text-center mt-3">
    No fee to apply · No quota · No exclusivity · We reply within a few business days
  </p>
</section>
