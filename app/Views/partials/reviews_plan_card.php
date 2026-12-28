<?php
/**
 * The REVIEWS card, shared by pricing and /google-reviews (20261220e).
 *
 * One copy, deliberately. The list of what works today against what waits
 * on Google is the easiest claim on this site to let drift, and two
 * versions would drift apart the first time one got updated.
 *
 * Expects $reviewsPlan (a plans row) or falls back to list prices, and
 * $reviewsCta for the button label. The .price / .billing-note /
 * .signup-link hooks match the pricing page's interval switcher; on pages
 * without a switcher they just sit there showing monthly.
 */
$rp = $reviewsPlan ?? null;
$prices = \App\Services\PlanService::REVIEWS_PRICES;
$monthly = $rp ? (float)$rp['price_monthly'] : $prices['monthly'];
$quarterly = $rp ? \App\Services\CardDesignService::intervalPrice($rp, 'quarterly') : $prices['quarterly'];
$yearly = $rp ? (float)$rp['price_yearly'] : $prices['yearly'];
?>
<div class="card shadow-sm border-primary border-2 h-100" id="reviews-plan">
  <div class="card-body p-4">
    <div class="row g-4">
      <div class="col-lg-4">
        <span class="badge text-bg-primary mb-2">Reviews only</span>
        <h2 class="h4 fw-bold">REVIEWS</h2>
        <p class="text-muted">Google reviews for one location, without buying a loyalty program you didn't ask for.</p>
        <div class="display-6 fw-bold">
          $<span class="price" data-monthly="<?= e(number_format($monthly, 2)) ?>" data-quarterly="<?= e(number_format($quarterly / 3, 2)) ?>" data-yearly="<?= e(number_format($yearly / 12, 2)) ?>"><?= e(number_format($monthly, 2)) ?></span>
          <span class="fs-6 text-muted">/month</span>
        </div>
        <p class="text-muted small billing-note" data-monthly="Billed monthly — $<?= e(number_format($quarterly, 2)) ?>/quarter or $<?= e(number_format($yearly, 2)) ?>/year if you'd rather" data-quarterly="Billed quarterly — $<?= e(number_format($quarterly, 2)) ?>/quarter (save 10%)" data-yearly="Billed yearly — $<?= e(number_format($yearly, 2)) ?>/year (2 months free)">Billed monthly — $<?= e(number_format($quarterly, 2)) ?>/quarter or $<?= e(number_format($yearly, 2)) ?>/year if you'd rather</p>
        <p class="small">One location. 14-day trial, card taken at signup and charged only after the trial ends. Cancel before then and you pay nothing.</p>
        <a href="/signup?plan=reviews&amp;interval=monthly" data-plan-slug="reviews" class="signup-link btn btn-primary w-100"><?= e($reviewsCta ?? 'Start free trial') ?></a>
        <p class="text-muted small mt-2 mb-0">No hardware required, and no "free forever" fine print — it's $<?= e(number_format($monthly, 2)) ?> a month.</p>
      </div>
      <div class="col-lg-4">
        <h3 class="h6 fw-bold">Works today</h3>
        <ul class="list-unstyled small">
          <li>✓ Your own review page, with the same Google link for everyone</li>
          <li>✓ Counter QR, printable posters and cards (PDF), receipt copy</li>
          <li>✓ Instructions for blank NFC tags, if you want tap-to-review</li>
          <li>✓ Private feedback beside the Google link, with 1–3★ alerts</li>
          <li>✓ Review analytics by placement, with CSV export</li>
          <li>✓ Listing snapshots you record yourself</li>
          <li>✓ Alert inbox with quiet hours, digests and a weekly report</li>
          <li>✓ Website Site Audit — crawl up to 25 pages for broken links, titles, meta, H1, HTTPS, sitemap and robots, with a 0–100 score (enabled by our team on request)</li>
        </ul>
        <h3 class="h6 fw-bold mt-3">Switches on with Google's approval</h3>
        <ul class="list-unstyled small mb-0">
          <li>⏳ Automatic checks of your rating and review count</li>
          <li>⏳ New Google reviews in your dashboard, with replies from there</li>
          <li>⏳ 50 AI reply drafts a month, always yours to edit and approve</li>
        </ul>
        <p class="text-muted small mt-2 mb-0">Google hasn't approved our Business Profile access yet and the
        keys aren't all in place, so those three aren't live today. They're included in the price, and we won't
        give you a date Google hasn't given us.</p>
      </div>
      <div class="col-lg-4">
        <h3 class="h6 fw-bold">Not in this plan</h3>
        <ul class="list-unstyled small text-muted">
          <li>— Stamp cards and loyalty programs</li>
          <li>— Customers, wallet passes, stamps and rewards</li>
          <li>— Campaigns, win-back and automations</li>
          <li>— Referrals, tiers and nearby push</li>
          <li>— Staff counter app</li>
          <li>— API, webhooks and MCP</li>
          <li>— A second location</li>
        </ul>
        <p class="small mb-0">Want the card later? Move to <strong>GROWTH ($29.99/month)</strong> and your review
        page, printed QR codes, private notes and history come with you. Nothing resets, and you don't reprint
        anything.</p>
      </div>
    </div>
  </div>
</div>
