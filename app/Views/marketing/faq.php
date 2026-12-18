<section class="container py-5" style="max-width:820px">
  <h1 class="fw-bold text-center mb-4">Frequently asked questions</h1>
  <?php
  $faqs = [
    ['Do my customers need to download an app?', 'No. Their loyalty card lives in their mobile browser as an installable web app (PWA). They scan your counter QR, join in seconds, and can add the card to their home screen.'],
    ['How does the 14-day free trial work?', 'Pick any plan and connect your card via ' . \App\Services\PayPalService::providerWording() . ' to start — you get full access for 14 days and are charged only when the trial completes. Cancel anytime before the trial ends and you are never charged. We email you before the first charge.'],
    ['How do customers collect stamps?', 'Three ways: staff scan the customer\'s rotating QR code, the customer scans the counter QR and a staff member confirms with a PIN, or staff search by phone number. All three are anti-fraud protected with signed tokens, cooldowns and daily caps.'],
    ['Can I upgrade or downgrade my plan?', 'Yes, anytime from Billing. Upgrades apply right away; downgrades and cancellations take effect at the next billing cycle, so you keep what you paid for.'],
    ['What happens if a payment fails?', 'You get a 7-day grace period with full access while your payment provider retries. After that the account becomes read-only (customers keep their cards) until billing is updated.'],
    ['Can I run points or tiers instead of stamps?', 'Yes. Programs can be stamp cards (10 stamps = free item), points per dollar spent, or visit-based tiers (Bronze → Platinum), each with welcome bonuses and birthday rewards.'],
    ['How many locations and staff can I have?', 'LITE includes 1 location and 3 staff profiles, GROWTH 3 locations and 10, PREMIUM unlimited locations and employees. The owner never counts toward the staff limit.'],
    ['Is my customer data private?', 'Yes. Each business only sees its own customers. Customers consent to notifications, can unsubscribe anytime, and can export or delete their data (GDPR/CCPA).'],
    ['Do you have an API?', 'PREMIUM includes a REST API (customers, stamps, rewards, programs) with hashed API keys, rate limiting and webhooks for stamp.created and reward.redeemed.'],
    ['How does the referral bonus work?', 'Refer a business from Dashboard → Referrals: they get 1 month free (their 14-day trial is extended by 30 days), and you get 6 months free after they make their first package payment. Free months apply automatically, one at each renewal as a $0 invoice, and expire 24 months after earning. One bonus per referred business; if their first payment is cancelled or refunded within 30 days, unapplied months are revoked.'],
    ['How do I cancel?', 'From Billing → Cancel. Your plan stays active until the end of the current billing period, then stops. No cancellation fees, and you can export your customer list first (GROWTH+).'],
  ];
  ?>
  <script type="application/ld+json"><?= json_encode(['@context'=>'https://schema.org','@type'=>'FAQPage','mainEntity'=>array_map(fn($f)=>['@type'=>'Question','name'=>$f[0],'acceptedAnswer'=>['@type'=>'Answer','text'=>$f[1]]], $faqs)], JSON_UNESCAPED_SLASHES|JSON_UNESCAPED_UNICODE|JSON_HEX_TAG) ?></script>
  <div class="accordion" id="faqAccordion">
    <?php foreach ($faqs as $i => [$q, $a]): ?>
    <div class="accordion-item">
      <h2 class="accordion-header">
        <button class="accordion-button <?= $i > 0 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#faq<?= $i ?>">
          <?= e($q) ?>
        </button>
      </h2>
      <div id="faq<?= $i ?>" class="accordion-collapse collapse <?= $i === 0 ? 'show' : '' ?>" data-bs-parent="#faqAccordion">
        <div class="accordion-body text-muted"><?= e($a) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="text-center mt-4">Still curious? <a href="/contact">Contact us</a>.</p>
</section>
