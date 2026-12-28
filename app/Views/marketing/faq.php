<section class="container py-5" style="max-width:820px">
  <h1 class="fw-bold text-center mb-4">Frequently asked questions</h1>
  <?php
  $faqs = [
    ['Do my customers need to download an app?', 'No. Their loyalty card lives in their mobile browser as an installable web app (PWA). They scan your counter QR, join in seconds, and can add the card to their home screen.'],
    ['How does the 14-day free trial work?', 'Pick any plan and connect your card via ' . \App\Services\PayPalService::providerWording() . ' to start — you get full access for 14 days and are charged only when the trial completes. Cancel anytime before the trial ends and you are never charged. We email you before the first charge.'],
    ['How do customers collect stamps?', 'Three ways: staff scan the customer\'s rotating QR code, the customer scans the counter QR and a staff member confirms with a PIN, or staff search by phone number. All three are anti-fraud protected with signed tokens, cooldowns and daily caps.'],
    ['Can I upgrade or downgrade my plan?', 'Yes, anytime from Billing. Upgrades apply right away; downgrades and cancellations take effect at the next billing cycle, so you keep what you paid for.'],
    ['What happens if a payment fails?', 'You get a 7-day grace period with full access while your payment provider retries. After that the account becomes read-only (customers keep their cards) until billing is updated.'],
    ['Can I run points or tiers instead of stamps?', 'Yes. Programs can be stamp cards (10 stamps = free item), points per dollar spent, or visit-based tier programs (Bronze, Silver, Gold and Platinum by total visits), each with welcome bonuses and birthday rewards. Separately, Bronze/Silver/Gold regulars perks run on a rolling 90-day window.'],
    ['How many locations and staff can I have?', 'LITE includes 1 location and 3 staff profiles, GROWTH 3 locations and 10, PREMIUM unlimited locations and staff profiles. The owner never counts toward the staff limit. REVIEWS covers one location and has no staff app, because there is no card to stamp.'],
    ['Is my customer data private?', 'Yes. Each business only sees its own customers. Customers consent to notifications, can unsubscribe anytime, and can export or delete their data (GDPR/CCPA).'],
    ['Do you have an API?', 'PREMIUM includes a REST API (customers, stamps, rewards, programs) with hashed API keys, rate limiting and webhooks for five events: stamp.created, reward.redeemed, review.requested, review.clicked and feedback.submitted. The API isn\'t in REVIEWS.'],
    ['How does the referral bonus work?', 'On a stamp-card plan (LITE, GROWTH or PREMIUM; not REVIEWS), refer a business from Dashboard → Referrals: they get 1 month free (their 14-day trial is extended by 30 days), and you get 6 months free after they make their first package payment. Free months apply automatically, one at each renewal as a $0 invoice, and expire 24 months after earning. One bonus per referred business; if their first payment is cancelled or refunded within 30 days, unapplied months are revoked.'],
    ['What is MCP, in plain words?', 'MCP (Model Context Protocol) is a standard way for an AI assistant like Claude or Muse to read your shop data with your permission. On PREMIUM you can connect one and ask questions like “who is going quiet?” — it is read-only, and customer emails and phone numbers stay masked unless you deliberately grant that scope.'],
    ['Does StampGrowth connect to my point of sale, or text my customers?', 'No point-of-sale sync today — staff stamp by QR scan, counter QR plus PIN, or phone-number search. Text messages are still in setup: SMS runs on a trial account that reaches verified numbers only, so customers join and log in with an email code for now. Native Apple/Google Wallet passes are also still in setup; the card lives on the customer\'s phone as a mobile web card.'],
    ['Can I export my customer list?', 'Yes — every stamp-card plan, LITE included, can export its own customer list as CSV from the Customers page, any time, including before you cancel. Your customer relationships are yours. Advanced reports (cohorts, churn-risk, retention) are GROWTH and PREMIUM. Review asks export as CSV on GROWTH, PREMIUM and REVIEWS.'],
    ['How do I cancel?', 'From Billing → Cancel. Your plan stays active until the end of the current billing period, then stops. No cancellation fees, and you can export your customer list first — CSV export is included on every stamp-card plan.'],
  ];
  // REVIEWS objections live in ReviewsPlanContent so this page, the landing
  // page and both FAQ schemas always say the same thing (20261220e).
  $faqs = array_merge($faqs, \App\Services\ReviewsPlanContent::faqs());
  ?>
  <script type="application/ld+json"><?= json_encode(['@context'=>'https://schema.org','@type'=>'FAQPage','mainEntity'=>array_map(fn($f)=>['@type'=>'Question','name'=>$f[0],'acceptedAnswer'=>['@type'=>'Answer','text'=>$f[1]]], $faqs)], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG) ?></script>
  <div class="accordion" id="faqAccordion">
    <?php foreach ($faqs as $i => [$q, $a]): ?>
    <div class="accordion-item">
      <h2 class="accordion-header">
        <button class="accordion-button <?= $i > 0 ? 'collapsed' : '' ?>" id="faq-btn-<?= $i ?>" type="button" data-bs-toggle="collapse" data-bs-target="#faq<?= $i ?>" aria-expanded="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="faq<?= $i ?>">
          <?= e($q) ?>
        </button>
      </h2>
      <div id="faq<?= $i ?>" class="accordion-collapse collapse <?= $i === 0 ? 'show' : '' ?>" data-bs-parent="#faqAccordion" role="region" aria-labelledby="faq-btn-<?= $i ?>">
        <div class="accordion-body text-muted"><?= e($a) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="text-center mt-4">Still curious? <a href="/google-reviews">See the REVIEWS plan</a>, <a href="/pricing">compare plans</a> or <a href="/contact">contact us</a>.</p>
</section>
