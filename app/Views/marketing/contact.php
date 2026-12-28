<?php
// Build 20261224c: labels tied to fields, autocomplete, visible
// required/optional cues, and error wiring like the login screens
// (values preserved, aria-invalid + aria-describedby, focus to summary).
$contactError = $contactError ?? null;
$old = $contactError['values'] ?? [];
$invalid = $contactError['fields'] ?? [];
$fieldAttrs = function (string $field) use ($invalid): string {
    return in_array($field, $invalid, true)
        ? ' aria-invalid="true" aria-describedby="contact-error"'
        : '';
};
?>
<section class="container py-5" style="max-width:640px">
  <h1 class="fw-bold text-center">Contact us</h1>
  <p class="text-muted text-center">Questions about plans, migration from paper cards, or the API? We usually reply within one business day.</p>
  <form method="post" action="/contact" class="card border-0 shadow-sm p-4" toolname="contact_stampgrowth" tooldescription="Send a message to the StampGrowth team about plans, migration from paper cards, or the API. Requires name, email and message.">
    <?= csrf_field() ?>
    <?php if ($contactError): ?>
    <div class="alert alert-danger" id="contact-error" tabindex="-1" data-focus-on-load><?= e($contactError['message']) ?></div>
    <?php endif; ?>
    <p class="text-muted small">Fields marked <span aria-hidden="true">*</span> are required.</p>
    <div class="mb-3"><label class="form-label" for="contact-name">Your name <span aria-hidden="true">*</span></label>
      <input id="contact-name" name="name" class="form-control" required autocomplete="name" value="<?= e($old['name'] ?? '') ?>"<?= $fieldAttrs('name') ?>></div>
    <div class="mb-3"><label class="form-label" for="contact-email">Email <span aria-hidden="true">*</span></label>
      <input id="contact-email" name="email" type="email" class="form-control" required autocomplete="email" value="<?= e($old['email'] ?? '') ?>"<?= $fieldAttrs('email') ?>></div>
    <div class="mb-3"><label class="form-label" for="contact-subject">Subject <span class="text-muted">(optional)</span></label>
      <input id="contact-subject" name="subject" class="form-control" placeholder="How can we help?" value="<?= e($old['subject'] ?? '') ?>"></div>
    <div class="mb-3"><label class="form-label" for="contact-message">Message <span aria-hidden="true">*</span></label>
      <textarea id="contact-message" name="message" rows="5" class="form-control" required<?= $fieldAttrs('message') ?>><?= e($old['message'] ?? '') ?></textarea></div>
    <button class="btn btn-primary w-100">Send message</button>
    <p class="text-muted small text-center mt-3 mb-0">Prefer email? Write to
      <a class="ls-tap-link" href="mailto:stampgrowth@gmail.com">stampgrowth@gmail.com</a></p>
    <p class="text-muted small text-center mb-0">StampGrowth, operated by VYOM LLC<br>7157 Bentz St, Charlotte, NC 28269<br>Phone <a class="ls-tap-link" href="tel:+17372324091">+1 (737) 232-4091</a></p>
  </form>
  <div class="text-center mt-4">
    <p class="text-muted mb-2">Follow StampGrowth for a new shop idea every day:</p>
    <?php \App\Core\View::partial('partials/social_links', ['socialVariant' => 'contact']); ?>
  </div>
</section>
