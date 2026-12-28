<section class="container py-5" style="max-width:820px">
  <h1 class="fw-bold">Privacy Policy</h1>
  <p class="text-muted">Last updated: December 24, 2026</p>
  <p>StampGrowth is operated by VYOM LLC, 7157 Bentz St, Charlotte, NC 28269. This policy explains what we collect and why.</p>
  <h2 class="h5 mt-4">What we collect</h2>
  <p>Business accounts: name, email, business details and billing information (processed by <?= e(\App\Services\PayPalService::providerWording()) ?> — we never store card numbers). Customers: name, email, phone, optional birthday, stamp/reward history, and notification preferences. Technical logs include IP address and device for fraud prevention and audit.</p>
  <h2 class="h5 mt-4">How we use it</h2>
  <p>To operate loyalty programs, send stamp/reward/expiry notifications and campaigns you consented to, prevent fraud, provide statistics to the business you joined, and improve the service.</p>
  <h2 class="h5 mt-4">Analytics</h2>
  <p>We use Google Analytics 4 (measurement ID G-G5SBNQ78Q5), which sets first-party cookies (such as <code>_ga</code>) to understand page visits and key actions (for example, starting a trial or using the homepage demo). We do not send Google Analytics your name, email, phone number, or customer/business IDs, and we have disabled Google Signals and ad personalization signals. You can block these cookies in your browser and the service still works; the only other cookies we set are the session cookie that keeps you signed in and security cookies that protect forms.</p>
  <h2 class="h5 mt-4">Consent and unsubscribe</h2>
  <p>Customers opt in with a consent checkbox when joining. Every campaign email includes an unsubscribe link that stops marketing messages immediately.</p>
  <h2 class="h5 mt-4">Your rights (GDPR/CCPA)</h2>
  <p>From your wallet you can export all of your data as JSON or permanently delete your account and data; customer deletion takes effect immediately and removes your cards, stamps and rewards. Businesses can export their customer list as CSV on every stamp-card plan — LITE, GROWTH and PREMIUM (review-ask CSV on GROWTH, PREMIUM and REVIEWS). A cancelled business account is not deleted automatically; the owner can email us to request deletion of the business account and its data, and we will confirm when it is done. Disconnecting Google in the dashboard deletes the Google review content we stored for that listing.</p>
  <h2 class="h5 mt-4">Sharing</h2>
  <p>We share data only with processors needed to run the service (<?= e(\App\Services\PayPalService::providerWording()) ?> for payments, your configured email provider, push notification services) and when required by law. If a business owner connects an AI assistant (such as Claude or Muse) to their own shop through our read-only MCP server, that assistant receives the shop's loyalty analytics; customer emails and phone numbers stay masked unless the owner deliberately grants that scope, and the assistant cannot change any data. We never sell personal data.</p>
  <h2 class="h5 mt-4">Security</h2>
  <p>Passwords are hashed with Argon2id, sessions use HttpOnly/SameSite cookies, QR tokens are HMAC-signed with 60-second expiry, and every tenant's data is isolated by business. Optional TOTP two-factor authentication is available for owners and admins.</p>
  <h2 class="h5 mt-4">Contact</h2>
  <p>Privacy questions: <a href="mailto:stampgrowth@gmail.com">stampgrowth@gmail.com</a> or the <a href="/contact">contact form</a>.</p>
</section>
