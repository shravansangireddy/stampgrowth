<div class="text-center py-4">
  <div class="fs-1" aria-hidden="true">★</div>
  <h1 class="h3 fw-bold">Collect your stamp</h1>
  <p class="lead text-muted"><?= e($business['name']) ?><?= $location ? ' · ' . e($location['name']) : '' ?></p>
  <p>Ask a staff member to enter their PIN to confirm your stamp:</p>
  <form method="post" action="/collect/confirm" class="card border-0 shadow-sm p-4" style="max-width:360px;margin:auto">
    <?= csrf_field() ?>
    <input type="hidden" name="token" value="<?= e($token) ?>">
    <input name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="form-control form-control-lg text-center fs-2 mb-3" placeholder="••••" required autofocus aria-label="Staff PIN" autocomplete="off">
    <button class="btn btn-primary btn-lg w-100" style="background:<?= e($business['primary_color']); ?>;color:<?= e(\App\Services\CardDesignService::readableOn($business['primary_color'] ?? '#6d28d9', '#ffffff')) ?>">Confirm stamp</button>
  </form>
  <p class="small text-muted mt-3">This code expires 60 seconds after it was shown. If it expired, scan the fresh counter QR.</p>
</div>
