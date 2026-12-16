<section class="container py-5" style="max-width:820px">
  <h1 class="fw-bold">Terms of Service</h1>
  <p class="text-muted">Last updated: <?= date('F j, Y') ?></p>
  <h2 class="h5 mt-4">1. The service</h2>
  <p>StampGrowth provides a digital stamp/loyalty card platform for small businesses. Businesses create loyalty programs; customers collect stamps and redeem rewards through a mobile web card. No app download is required.</p>
  <h2 class="h5 mt-4">2. Accounts</h2>
  <p>You are responsible for your account credentials, staff PINs and all activity under your account. Notify us immediately of unauthorized use. One business account may have multiple locations and staff according to its plan limits.</p>
  <h2 class="h5 mt-4">3. Trials, billing and cancellation</h2>
  <p>New businesses receive a 14-day free trial. <?= e(\App\Services\PayPalService::paymentWording()) ?> is connected at signup to activate the trial, but the first charge is made only after the trial period completes; cancelling before the trial ends means no charge is made. Paid plans bill monthly, quarterly or yearly (yearly = 2 months free) through <?= e(\App\Services\PayPalService::providerWording()) ?>. Upgrades apply immediately; downgrades and cancellations after the trial take effect at the next billing cycle. Failed payments receive a 7-day grace period, after which the account becomes read-only until billing is updated.</p>
  <h2 class="h5 mt-4">4. Acceptable use</h2>
  <p>You may not use StampGrowth to send spam, mislead customers about rewards, or attempt to circumvent plan limits or anti-fraud controls. Campaign emails must honor customer consent and unsubscribe requests.</p>
  <h2 class="h5 mt-4">5. Customer data</h2>
  <p>Businesses own their customer relationships. StampGrowth processes customer data only to operate the service. Customers may export or delete their data at any time.</p>
  <h2 class="h5 mt-4">6. Availability and liability</h2>
  <p>We work to keep the service available and secure, but it is provided "as is" without warranties. To the extent permitted by law, our liability is limited to the fees you paid in the previous 12 months.</p>
  <h2 class="h5 mt-4">7. Changes</h2>
  <p>We may update these terms; material changes will be announced in the dashboard and by email at least 14 days before taking effect.</p>
</section>
