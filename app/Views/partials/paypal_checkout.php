<?php
/**
 * PayPal checkout button (default provider, build 20261213f).
 * Expects: $ppAction, $ppConfigured, $ppMerchantEmail;
 * optional: $ppSubmit, $ppHidden (assoc), $ppAmount, $ppTrialEndDate.
 * When PayPal credentials are missing this renders a professional
 * "being connected" state — never a fake card form.
 */
$ppHidden = $ppHidden ?? [];
$ppSubmit = $ppSubmit ?? 'Pay with PayPal';
?>
<?php if (!empty($ppConfigured)): ?>
<form method="post" action="<?= e($ppAction) ?>">
  <?= csrf_field() ?>
  <?php foreach ($ppHidden as $k => $v): ?>
  <input type="hidden" name="<?= e($k) ?>" value="<?= e($v) ?>">
  <?php endforeach; ?>
  <button class="btn btn-lg w-100 fw-bold" type="submit"
          style="background:#ffc439;color:#003087;border:1px solid #e0a800;border-radius:24px">
    <?= e($ppSubmit) ?> <span style="font-style:italic;color:#003087">Pay</span><span style="font-style:italic;color:#0079c1">Pal</span>
  </button>
  <p class="text-muted small text-center mt-2 mb-0">🔒 $0 today
  <?php if (!empty($ppTrialEndDate)): ?>, trial until <?= e($ppTrialEndDate) ?>, then
  <?= e(money($ppAmount ?? 0)) ?> via PayPal (<?= e($ppMerchantEmail) ?>)<?php else: ?>
  — payment is handled securely by PayPal (<?= e($ppMerchantEmail) ?>)<?php endif; ?>.
  Cancel anytime before your trial ends and you will not be charged.</p>
</form>
<?php endif; /* Unconfigured PayPal renders nothing at all (20261217f):
                 Stripe is live, so a "being connected" box only confuses. */ ?>
