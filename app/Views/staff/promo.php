<h1 class="h4 fw-bold"><span aria-hidden="true">🎟️</span> Redeem promo code</h1>
<p class="text-muted">Win-back codes (WB-XXXXXX) are one-time. The customer chooses:
their reward 2 stamps early, or the discount % off this order.</p>
<?php if (!empty($result)): ?>
<div class="alert alert-<?= e($result['type']) ?>"><?= e($result['message']) ?></div>
<?php endif; ?>
<div class="card border-0 shadow-sm"><div class="card-body">
  <form method="get" action="/staff/promo" class="d-flex gap-2">
    <input name="code" class="form-control form-control-lg text-uppercase" placeholder="WB-ABC234"
           value="<?= e($promoCode) ?>" autofocus aria-label="WB-ABC234">
    <button class="btn btn-primary btn-lg">Look up</button>
  </form>
  <?php if ($promoCode !== '' && !$promo): ?>
    <div class="alert alert-danger mt-3 mb-0">Code not found for <?= e($business['name']) ?>. Check the code and try again.</div>
  <?php elseif ($promo): ?>
    <div class="mt-3">
      <div class="fs-5"><strong><?= e($promo['code']) ?></strong> · <?= e($promo['customer_name'] ?? '—') ?></div>
      <div class="text-muted">
        <?= (int)$promo['discount_percent'] ?>% off or early reward ·
        expires <?= e($promo['expires_at'] ? date('M j, Y', strtotime($promo['expires_at'])) : '—') ?> ·
        <span class="badge text-bg-<?= $promo['effective_status'] === 'active' ? 'success' : 'secondary' ?>"><?= e($promo['effective_status']) ?></span>
      </div>
      <?php if ($promo['stamps_count'] !== null): ?>
      <div class="text-muted">Card: <?= (int)$promo['stamps_count'] ?> of <?= (int)$promo['stamps_required'] ?> stamps
        <?= $promo['early_reward_eligible'] ? '— early reward available 🎉' : '— not close enough for the early reward yet' ?></div>
      <?php endif; ?>
      <?php if ($promo['effective_status'] === 'active'): ?>
      <form method="post" action="/staff/promo/redeem" class="mt-3">
        <?= csrf_field() ?>
        <input type="hidden" name="code" value="<?= e($promo['code']) ?>">
        <div class="d-grid gap-2">
          <button name="redeem_as" value="discount" class="btn btn-primary btn-lg">
            Give <?= (int)$promo['discount_percent'] ?>% off</button>
          <button name="redeem_as" value="early_reward" class="btn btn-outline-primary btn-lg"
                  <?= $promo['early_reward_eligible'] ? '' : 'disabled' ?>>
            Give reward early (2 stamps short)</button>
        </div>
      </form>
      <?php elseif ($promo['effective_status'] === 'redeemed'): ?>
      <div class="alert alert-warning mt-3 mb-0">Already redeemed
        <?= $promo['redeemed_at'] ? 'on ' . e(date('M j, Y g:ia', strtotime($promo['redeemed_at']))) : '' ?>.
        Codes are one-time only.</div>
      <?php elseif ($promo['effective_status'] === 'expired'): ?>
      <div class="alert alert-warning mt-3 mb-0">This code has expired and can't be redeemed.</div>
      <?php endif; ?>
    </div>
  <?php endif; ?>
</div></div>
<p class="mt-3"><a href="/staff">← Back to staff app</a></p>
