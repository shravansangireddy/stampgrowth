<section class="container py-5" style="max-width:820px">
  <h1 class="fw-bold">Terms of Service</h1>
  <p class="text-muted">Last updated: December 24, 2026</p>
  <h2 class="h5 mt-4">1. The service</h2>
  <p>StampGrowth is operated by VYOM LLC, 7157 Bentz St, Charlotte, NC 28269. StampGrowth provides a digital stamp/loyalty card platform for small businesses. Businesses create loyalty programs; customers collect stamps and redeem rewards through a mobile web card. No app download is required.</p>
  <h2 class="h5 mt-4">2. Accounts</h2>
  <p>You are responsible for your account credentials, staff PINs and all activity under your account. Notify us immediately of unauthorized use. One business account may have multiple locations and staff according to its plan limits.</p>
  <h2 class="h5 mt-4">3. Trials, billing and cancellation</h2>
  <p>New businesses receive a 14-day free trial. <?= e(\App\Services\PayPalService::paymentWording()) ?> is connected at signup to activate the trial, but the first charge is made only after the trial period completes; cancelling before the trial ends means no charge is made. Paid plans bill monthly, quarterly or yearly (yearly = 2 months free) through <?= e(\App\Services\PayPalService::providerWording()) ?>. Upgrades apply immediately and are prorated for the rest of the current period; downgrades and cancellations after the trial take effect at the next billing cycle, so you keep the plan you paid for until then. Promotional codes such as FOUNDING40 discount the first payment only (40% once, after the trial) unless the offer says otherwise. Failed payments receive a 7-day grace period, after which the account becomes read-only until billing is updated.</p>
  <p>Refunds: cancel during the 14-day trial and you are never charged. After a paid period starts we do not refund partial periods, because downgrades and cancellations already run to the end of the period you paid for; if we charged you in error, contact us and we will put it right.</p>
  <h2 class="h5 mt-4">4. Acceptable use</h2>
  <p>You may not use StampGrowth to send spam, mislead customers about rewards, or attempt to circumvent plan limits or anti-fraud controls. Campaign emails must honor customer consent and unsubscribe requests.</p>
  <h2 class="h5 mt-4">5. Customer data</h2>
  <p>Businesses own their customer relationships. StampGrowth processes customer data only to operate the service. Customers may export or delete their data at any time from their wallet. Business customer-list CSV export is included on every stamp-card plan (LITE, GROWTH and PREMIUM), so you can take your list with you at any time. REVIEWS does not collect a customer list and does not include that export; review-ask CSV is included on GROWTH, PREMIUM and REVIEWS.</p>
  <p>When you cancel, your plan runs to the end of the paid period. We do not automatically delete a cancelled business account or its customer data, so you can return and pick up where you left off; email us to request deletion of a business account and its data and we will confirm when it is done. Disconnecting Google in the dashboard deletes the Google review content we stored for that listing.</p>
  <h2 class="h5 mt-4">6. Availability and liability</h2>
  <p>We work to keep the service available and secure, but it is provided "as is" without warranties. To the extent permitted by law, our liability is limited to the fees you paid in the previous 12 months.</p>
  <h2 class="h5 mt-4">7. Contact</h2>
  <p>Questions about these terms: <a href="mailto:stampgrowth@gmail.com">stampgrowth@gmail.com</a> or the <a href="/contact">contact form</a>.</p>
  <h2 class="h5 mt-4">8. Changes</h2>
  <p>We may update these terms; material changes will be announced in the dashboard and by email at least 14 days before taking effect.</p>
</section>
