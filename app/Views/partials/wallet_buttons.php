<?php
/**
 * Digital-card buttons (20261224h). Native Apple/Google Wallet passes are
 * still in setup (demo signing), so the primary action is the browser
 * wallet card that works today; pass buttons say "in setup" instead of
 * promising an install that cannot complete yet.
 * Data: $appleHref, $googleHref, $browserHref (optional), $walletNote.
 */
$isPassLink = static fn($href) => is_string($href) && str_contains($href, '/wallet/pass/');
$primaryHref = !empty($browserHref) ? $browserHref : $appleHref;
?>
<div class="d-grid gap-2">
  <a class="btn btn-dark btn-lg" href="<?= e($primaryHref) ?>">Get your digital card (browser wallet)</a>
  <?php if ($isPassLink($appleHref)): ?>
  <a class="btn btn-outline-dark btn-lg" href="<?= e($appleHref) ?>">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="vertical-align:-3px;margin-right:6px"><path d="M17.05 12.54c-.03-2.89 2.36-4.27 2.47-4.34-1.35-1.97-3.44-2.24-4.18-2.27-1.78-.18-3.47 1.05-4.37 1.05-.9 0-2.29-1.02-3.77-1-1.94.03-3.72 1.13-4.72 2.86-2.01 3.49-.51 8.66 1.45 11.5.96 1.38 2.1 2.94 3.6 2.88 1.45-.06 2-.93 3.74-.93s2.24.93 3.77.9c1.56-.02 2.55-1.41 3.5-2.8 1.1-1.61 1.55-3.17 1.58-3.25-.04-.02-3.03-1.16-3.07-4.6zM14.16 4.06c.8-.97 1.34-2.32 1.19-3.66-1.15.05-2.55.77-3.38 1.74-.74.86-1.39 2.23-1.22 3.55 1.29.1 2.6-.65 3.41-1.63z"/></svg>Apple Wallet pass — in setup
  </a>
  <?php endif; ?>
  <?php if ($isPassLink($googleHref)): ?>
  <a class="btn btn-outline-dark btn-lg" href="<?= e($googleHref) ?>">
    <svg width="18" height="18" viewBox="0 0 24 24" fill="currentColor" aria-hidden="true" style="vertical-align:-3px;margin-right:6px"><path d="M21 7H5a2 2 0 0 1 0-4h14v2H5v12h16v-6h-6a2 2 0 1 1 0-4h8v8a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h16v4z"/></svg>Google Wallet pass — in setup
  </a>
  <?php endif; ?>
  <?php if (!empty($walletNote)): ?><p class="text-muted small mb-0"><?= e($walletNote) ?></p><?php endif; ?>
</div>
