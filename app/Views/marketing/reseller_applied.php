<?php /** Reseller application confirmation (20261229a). Expects $input. */ ?>
<section class="container py-5 text-center" style="max-width:600px">
  <div class="fs-1 mb-3">✅</div>
  <h1 class="h3 fw-bold">Application received</h1>
  <p class="text-muted lead">Thanks, <?= e($input['contact_name'] ?? 'there') ?>. We've got your application
  and it will be reviewed.</p>
  <p class="text-muted">If you have questions in the meantime, email us at
  <a href="mailto:stampgrowth@gmail.com">stampgrowth@gmail.com</a>.</p>
  <div class="d-flex gap-2 justify-content-center mt-4">
    <a href="/pricing" class="btn btn-outline-primary">Explore pricing</a>
    <a href="/" class="btn btn-outline-secondary">Back to home</a>
  </div>
</section>
