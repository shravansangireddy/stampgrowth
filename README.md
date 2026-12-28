# LoyaltyStamp ★

A complete, production-ready **multi-tenant SaaS digital stamp/loyalty card platform** for small
businesses (cafes, ice cream shops, salons, car washes…). Customers collect stamps on a mobile
web card — **no app download**. Built with PHP 8.2+ (no framework, lightweight MVC + PSR-4),
MySQL 8, Bootstrap 5, vanilla JS and Chart.js. Runs on shared hosting/XAMPP.

## Highlights

- **4 roles**: Super Admin, Business Owner, Seller/Staff, Customer (passwordless OTP + magic link)
- **Marketing site**: home, features, pricing (DB-driven, monthly/yearly toggle — yearly = 2 months
  free), FAQ accordion, contact, terms/privacy, SEO meta/Open Graph/schema.org, sitemap.xml, robots.txt
- **Plans**: LITE $9.99 (1 location, 3 sellers) · GROWTH $29.99 (3 locations, 10 sellers, Maps link,
  role control, advanced stats, email campaigns) · PREMIUM $79.99 (unlimited, geofence nearby
  notifications, priority support, REST API, custom branding/domain) · **REVIEWS $24.99**
  (20261220e, reviews only for one location — review QR/posters/receipt copy, NFC instructions,
  private feedback, review analytics + CSV, snapshots, alerts, and Google monitoring with 50 AI
  reply drafts a month once Google approves access; no stamp card, customers, campaigns, staff app
  or API, locked in the router rather than hidden in the nav). Landing page `/google-reviews`,
  comparison `/compare/tapfive`, admin tracking at `/admin/reviews`. Physical NFC/QR review kits
  (20261220g, `/review-kits`) are **order requests**, not a shop: owners on any plan request cards,
  stands, stickers or plates programmed to their review page, an admin confirms the final total before
  payment exists, and Stripe one-time checkout sits behind `REVIEW_KITS_STRIPE_ENABLED` (off) until
  there's a supplier — see `docs/review-kits-fulfillment.md`. Build 20261220h adds the 30-second kits
  video to `/review-kits`, lets starter-kit plans (REVIEWS/GROWTH) upload a logo for the counter card
  without unlocking PREMIUM colours/domain, and makes kit requests survive Back → resubmit: an
  identical open request inside 30 minutes returns the existing order instead of minting a twin. **14-day free trial — PayPal connected at signup, charged only after the trial completes (cancel before then = no charge).**
- **Billing**: **PayPal Subscriptions is the default provider** (merchant
  `vyomitsolutions@gmail.com`, live mode only — demo/simulated checkout removed in
  20261213f): $0 14-day trial cycle, first charge at trial end, verified webhooks,
  7-day grace → read-only, invoices with PDF download. Stripe Checkout + Portal +
  webhooks remain an optional secondary provider when Stripe keys are configured.
- **Loyalty engine**: stamp cards, points-per-$, visit tiers; welcome bonus, birthday rewards,
  expiry, daily caps, cooldowns; 3 stamp flows (staff scans customer QR / customer scans rotating
  counter QR + staff PIN / phone search); HMAC-signed 60-second QR tokens; full audit log;
  auto-reward + fresh card; one-time reward codes; 5-minute undo (owner); manual adjust with reason.
- **Customer PWA**: public page `/b/{slug}`, installable wallet (manifest + service worker),
  stamp progress, rewards, history, email + web-push (VAPID) notifications, consent/unsubscribe,
  GDPR export/delete, Apple/Google Wallet pass payload interface (stub).
- **Owner dashboard**: KPIs, Chart.js charts, busiest-hours heatmap, advanced stats (cohort
  retention, churn-risk, per-location, CSV), CRUD for locations/staff/programs/customers/rewards,
  email campaigns (segments, scheduling, open/click tracking), branding, printable QR poster (+PDF),
  API keys/webhooks, support tickets, TOTP 2FA.
- **Staff app**: big-button mobile UI, camera QR scan (html5-qrcode), search, stamp/redeem,
  today's activity, email+password or business code + 4-digit PIN, locked to assigned locations.
- **Super Admin**: MRR/ARR/churn/trial conversion, businesses (impersonate with audit, suspend,
  extend trial), plans + feature flags, coupons, PREMIUM-first ticket queue, announcements,
  email templates, settings, activity logs.
- **REST API v1** (PREMIUM): Bearer keys (SHA-256 hashed), 120 req/min/key, customers/stamps/
  rewards/programs/webhooks, OpenAPI 3 spec in `docs/openapi.yaml`, docs page at `/api-docs`.
- **Cron**: email queue, scheduled campaigns, expiry reminders, birthday rewards, trial-ending
  emails, grace/read-only enforcement, webhook retries with exponential backoff.
- **Security**: Argon2id passwords, CSRF on all forms, XSS escaping, strict session cookies
  (HttpOnly, Secure on HTTPS, SameSite=Lax), session regeneration, login throttling, optional
  TOTP 2FA, tenant isolation (`business_id` scoping) on every query, validated image uploads,
  CSP/HSTS/X-Frame-Options headers, PDO prepared statements only.

Graceful fallbacks: the app runs **before `composer install`** (fallback autoloader + .env loader),
uses PHPMailer/Stripe SDK/endroid-qr-code when installed and mail()/Stripe REST/QR-image
fallbacks otherwise.

## Demo logins (seed data — change before production!)

| Role | Login | Password / PIN |
|---|---|---|
| Super Admin | `admin@loyaltystamp.test` | `Admin123!` |
| Owner (Scoop & Smile, PREMIUM) | `owner@scoop.test` | `Owner123!` |
| Staff (Scoop & Smile) | `staff@scoop.test` | `Staff123!` — or business code `SCOOP` + PIN `1234` |
| Owner (Daily Grind, LITE trial) | `owner@dailygrind.test` | `Owner123!` |
| Staff (Daily Grind) | `staff@dailygrind.test` | `Staff123!` — or code `GRIND` + PIN `1234` |
| Customer | `customer@demo.test` | one-time code / magic link at `/customer/login` (shown on screen in demo mode); password `Customer123!` also works on `/login` |

Demo API key (Scoop & Smile, PREMIUM): `ls_live_demo_scoop_0123456789abcdef`
(stored hashed; revoke it in Dashboard → API & webhooks before production).

Seed data: 2 demo businesses (`/b/scoop-smile`, `/b/daily-grind`), locations, staff, programs,
50 customers and ~90 days of realistic stamp/reward history so dashboards show real data.

## Quick start — Docker (recommended)

```bash
docker compose up --build
# App:        http://localhost:8099
# phpMyAdmin: http://localhost:8081  (root / root)
```

The MySQL container auto-imports `database/schema.sql` + `database/seed.sql` on first boot.
To reset the demo data: `docker compose down -v && docker compose up --build`.

## Quick start — XAMPP / local PHP

1. Start Apache + MySQL in XAMPP (or use PHP's built-in server, step 5).
2. Create the database and import schema + seed:
   ```bash
   mysql -u root -e "CREATE DATABASE loyaltystamp CHARACTER SET utf8mb4;"
   mysql -u root loyaltystamp < database/schema.sql
   mysql -u root loyaltystamp < database/seed.sql
   ```
3. Configure environment:
   ```bash
   cp .env.example .env   # edit DB_* and set a long random APP_KEY
   ```
4. (Optional but recommended) install dependencies:
   ```bash
   composer install
   ```
   The app also runs without `vendor/` thanks to built-in fallbacks.
5. Serve the `public/` folder:
   ```bash
   php -S localhost:8099 -t public public/router.php
   # open http://localhost:8099
   ```
   In XAMPP, point the vhost DocumentRoot at `.../loyaltystamp/public` (mod_rewrite on).
   If your host forces the project root as docroot, the bundled root `.htaccess` forwards to `public/`.

## Configuration (.env)

| Key | Purpose |
|---|---|
| `APP_URL`, `APP_DEBUG`, `APP_ENV` | Base URL; debug shows errors + demo OTP/reset links on screen |
| `APP_KEY` | **Change this** — signs QR tokens and wallet payloads |
| `DB_HOST/PORT/DATABASE/USERNAME/PASSWORD` | MySQL connection |
| `MAIL_HOST/PORT/USERNAME/PASSWORD/ENCRYPTION` | SMTP for PHPMailer (empty host = PHP `mail()`) |
| `MAIL_FROM_ADDRESS/NAME`, `CONTACT_EMAIL` | Sender + contact-form inbox |
| `PAYMENT_PROVIDER` | `paypal` (default) or `stripe` |
| `PAYPAL_CLIENT_ID/CLIENT_SECRET/WEBHOOK_ID` | PayPal REST credentials (see below); empty = checkout shows “being connected” |
| `PAYPAL_MODE` | `live` (default) or `sandbox` |
| `PAYPAL_MERCHANT_EMAIL` | Merchant account shown at checkout (default `vyomitsolutions@gmail.com`) |
| `STRIPE_PUBLISHABLE_KEY/SECRET_KEY/WEBHOOK_SECRET` | Optional secondary provider; empty = Stripe unavailable |
| `VAPID_PUBLIC_KEY/PRIVATE_KEY/SUBJECT` | Web push (optional) |
| `CRON_SECRET` | Protects web-cron URL |

### Stripe (test mode)

1. Create a Stripe account, copy **test** keys into `.env`
   (`STRIPE_PUBLISHABLE_KEY=pk_test_…`, `STRIPE_SECRET_KEY=sk_test_…`).
2. Optionally create Products/Prices and paste price IDs in Super Admin → Plans
   (otherwise Checkout uses inline `price_data` from the plan prices).
3. Forward webhooks locally with the Stripe CLI:
   ```bash
   stripe listen --forward-to localhost:8099/webhooks/stripe
   # copy the printed whsec_… into STRIPE_WEBHOOK_SECRET
   ```
4. Test card: `4242 4242 4242 4242`, any future date/CVC (Stripe test mode only).
5. Enable the Customer Portal in Stripe Dashboard → Settings → Billing → Customer portal.

### SMTP

Set `MAIL_HOST` etc. (e.g. Mailtrap for testing, or your host's SMTP). All email goes through
the `email_queue` table and is sent by cron, so a slow SMTP server never blocks a request.

### Web push (VAPID)

```bash
npx web-push generate-vapid-keys
```
Put the keys in `.env`. Customers enable notifications from their wallet. Without keys,
notifications are still stored in-app and emailed (demo mode).

### Cron

Run the master cron every 5 minutes:

```cron
*/5 * * * * php /path/to/loyaltystamp/cron/cron.php >> /path/to/loyaltystamp/storage/logs/cron.log 2>&1
```

Individual jobs also exist (`cron/email_queue.php`, `cron/campaigns.php`, …). On shared hosting
without CLI cron, use a web cron hitting
`https://your-domain/cron.php?key=YOUR_CRON_SECRET` (the secret key guard is enforced; requests without the key get 403).

## Deployment

### cPanel / shared hosting

1. Create a MySQL database + user in cPanel; import `database/schema.sql` then `database/seed.sql`
   via phpMyAdmin (skip the seed for a clean production install — but then create plans/roles/admin
   yourself; easier: import seed, then delete demo businesses and change all passwords).
2. Upload the project, point the domain/subdomain document root at `public/`
   (cPanel → Domains → Document Root). Ensure `mod_rewrite` is enabled.
3. `cp .env.example .env`, set production values: `APP_ENV=production`, `APP_DEBUG=false`,
   real `APP_KEY`, DB credentials, SMTP, Stripe live keys, `CRON_SECRET`.
4. Make `storage/logs` and `storage/uploads` writable by the web server (755/775).
5. Run `composer install --no-dev` if Composer is available (optional; fallbacks work without).
6. Add the cron job above in cPanel → Cron Jobs.
7. Force HTTPS (AutoSSL) — session cookies become `Secure` automatically and HSTS is sent.
8. **Change every demo password and revoke the demo API key.**

### VPS (Apache/Nginx + PHP-FPM)

- PHP 8.2+ with `pdo_mysql`, `mbstring`, `curl`, `zip`; MySQL 8.
- Apache: vhost docroot → `public/`, `AllowOverride All`. Nginx: `try_files $uri $uri/ /index.php?$query_string;`
  with root at `public/`.
- Same `.env`, cron and HTTPS steps as above. Put the app behind HTTPS (Let's Encrypt).

## Project structure

```
public/            index.php front controller, .htaccess, assets, manifest.json, sw.js, robots.txt
app/Core/          DB (PDO), Router, Auth, Csrf, View, Env, helpers (e(), redirect, flash…)
app/Controllers/   Home, Auth, Onboarding, Dashboard, Billing, Staff, Customer, Admin, Api
app/Models/        Thin data-access models
app/Services/      LoyaltyService, PlanService, StripeService, MailService, CampaignService,
                   QrService, TotpService, PushService, WebhookService, WalletPassService, PdfService
app/Middleware/    Role / tenant / plan / read-only guards
app/Views/         layouts + marketing/auth/dashboard/staff/customer/admin templates
config/routes.php  All routes (~110)
database/          schema.sql (37 tables), seed.sql, migrations/001_init.sql
cron/              cron.php master + individual job scripts
docs/openapi.yaml  OpenAPI 3 spec (docs page at /api-docs)
tests/             PHPUnit tests + standalone runner (php tests/run.php)
storage/           logs/, uploads/ (logos)
```

## Tests

```bash
php tests/run.php        # standalone, no dependencies — loyalty engine, plan limits, QR tokens, TOTP, Stripe signatures
composer install && vendor/bin/phpunit   # same coverage as PHPUnit tests
```

See `TEST_CHECKLIST.md` for the full manual business-case checklist
(sign-up → trial → subscribe → stamp → reward → campaign → upgrade/downgrade → cancel →
payment failure → API).

## Notes & honest limitations

- **Demo billing mode** is clearly labelled and fully simulated when Stripe keys are absent;
  with keys set, real Checkout/Portal/webhooks are used. Live Stripe/SMTP/push were not tested
  without credentials — the code paths are complete and signature verification is unit-tested.
- **Apple/Google Wallet**: `WalletPassService` implements the provider interface and returns a
  signed pass payload JSON; generating a binary `.pkpass` / signed Google JWT needs your Apple
  Pass Type certificate / Google issuer credentials (env vars provided).
- **QR codes**: endroid/qr-code when installed; otherwise a QR image service URL is used
  (the signed token payload is identical either way).
- **Geofence**: PREMIUM nearby checks use browser geolocation against location lat/lng
  (`/wallet/nearby`); it is not background geofencing (browsers don't allow that for PWAs).
- Invoice/poster PDFs are generated locally (simple valid PDF), no library needed.

## Growth features (build 20261213b)

Sales: ROI calculator on `/pricing` (+ `GET /pricing/roi.json`), DB niche landing pages
(`/for/{slug}`, Super Admin → Niche pages), founding-member coupon with live seats-left
counter and atomic seat claiming at checkout, business referrals (`/r/{code}` → cookie +
signup attribution → 1 free month credit: Stripe customer-balance transaction when Stripe
is configured, demo ledger credit applied to the next demo invoice otherwise; owner page
`/dashboard/referrals`), in-app upgrade prompts with shown/clicked/converted funnel
(`/dashboard/upgrade`, Super Admin → Upgrade funnel), onboarding checklist + day
0/1/3/7/12/14 email drip (`/dashboard/checklist`), A4 poster + table-tent PDFs with
fold line (`/dashboard/poster.pdf?format=a4|tent`), case-study generator with owner +
Super Admin approval (`/dashboard/case-study`, published stories become home-page
testimonials), and a Super Admin sales CRM (`/admin/crm`, auto-leads from the contact
form and signups, follow-ups, trial→paid + churn reports).

Retention: 10-second SMS join (`/join/{slug}`, Twilio OTP, rate-limited, 10-minute
expiry; demo mode queues/logs the code in `sms_queue` and shows it on screen when
`APP_DEBUG`/demo), progress nudges ("1 stamp to your reward") on wallet cards,
notifications and emails, automation rules engine (GROWTH+; no-visit, birthday, join
anniversary, one-stamp-left, unused-reward triggers; email/SMS/push/bonus-stamp/
double-stamp-window actions; `/dashboard/automations`), Bronze/Silver/Gold tiers by
rolling 90-day visits with stamp multipliers (`/dashboard/tiers`), customer referrals
(share link in wallet, both sides earn bonus stamps on the friend's first stamp),
review requests and private feedback (every customer gets the same ask, with a
Google review and private feedback side by side; `/dashboard/feedback` — see the
build 20261220a section at the end), Apple/Google Wallet passes (real `.pkpass` when
Apple cert env vars are set, signed Google Loyalty JWT when a service account is set,
clearly-labelled demo payloads otherwise; stamp-count updates queued in `pass_updates`
and pushed by cron), PREMIUM geofenced slow-hours push (radius + per-weekday slow
windows, customer opt-in, max 1/week; `/dashboard/geofence`), and a retention dashboard
(GROWTH+; 30-day return rate, redemption rate, churn-risk list + CSV, campaign/automation
ROI, cohorts; `/dashboard/retention`).

Plan gates: automations + retention dashboard are GROWTH+; geofence stays PREMIUM.

### Upgrading an existing install (e.g. live rasasnap.com)

1. Back up the database.
2. Import `database/migrations/002_growth_features.sql` (idempotent — safe to re-run;
   guarded column additions, `CREATE TABLE IF NOT EXISTS`, 19 new tables).
3. Import `database/migrations/002_seed_demo.sql` (idempotent demo data: niche pages,
   FOUNDING40 coupon, automation rules, tiers, CRM leads, case study, feedback, drip
   templates). Skip on a clean production install if you don't want demo rows.
4. Upload the patch zip (changed files only) over the app — never overwrite `.env`.
5. Add the new optional env vars below; leave blank for demo mode.
6. Cron is unchanged (same 5-minute master cron) — it now also runs `automations`,
   `drip_emails`, `sms_queue`, `tiers` and `pass_updates` (individual wrappers in
   `cron/` too).

Fresh installs get everything from `database/schema.sql` (56 tables) + `database/seed.sql`.

### New env vars (all optional, demo mode when blank)

| Key | Purpose |
|---|---|
| `TWILIO_SID`, `TWILIO_TOKEN`, `TWILIO_FROM` | Real SMS (automation/win-back texts). Blank = queued/logged demo SMS |
| `TWILIO_VERIFY_SID` | Twilio Verify Service SID (`VA…`) for SMS join codes — Twilio generates/texts/checks the code. Required on a Twilio trial, which rejects custom SMS bodies (572006). Blank = join codes fall back to `sms_queue` |
| `APPLE_PASS_TYPE_ID`, `APPLE_TEAM_ID`, `APPLE_CERT_PATH`, `APPLE_CERT_PASSWORD`, `APPLE_KEY_PATH`, `APPLE_WWDR_CERT_PATH` | Real signed `.pkpass` generation |
| `GOOGLE_WALLET_ISSUER_ID`, `GOOGLE_WALLET_ISSUER_EMAIL`, `GOOGLE_WALLET_SERVICE_ACCOUNT_JSON` (or `GOOGLE_WALLET_PRIVATE_KEY`) | Signed Google Wallet save links + live pass updates |

Demo-mode limitations: without Twilio no real texts are sent; without Stripe keys
referral credits are ledger-only; without Apple/Google credentials wallet buttons
return labelled demo payloads; Apple pass *updates* additionally need device
push-token registration + APNs credentials (queued in `pass_updates`, marked demo).

## Card designer, QR styles, wallet-first join (build 20261213c)

- **Card designer** (`/dashboard/designer`, owner): 6 templates (Paper, Cafe, Restaurant,
  Beauty, Ice Cream, Salon), custom background/stamp/reward/text colours (picker + hex +
  swatches), stamp/reward icon presets (star, coffee, scissors, scoop, heart, check, gift,
  sparkle — inline SVG), logo + header-image upload (2 MB, image MIME validated), inline
  reward settings, live Apple/Google Wallet preview with stamp stepper (instant JS, no
  reload), Apply Changes + Reset to Template. Design is stored in dedicated
  `businesses.card_*` columns (chosen over a JSON blob: queryable + validated in
  `CardDesignService`) and applies to the customer wallet card, `/b/{slug}`, `/join/{slug}`,
  poster/table tent/stand, and wallet-pass colours/logo. Brand primary/secondary colours
  are kept in sync for older screens.
- **Stamps required is any number 2–50** (quick presets 5/8/10/12 + custom input) in the
  designer, the program form, and Super Admin → business view. Existing customers keep
  their progress; the reward triggers when the new count is reached (lowering the count
  below current progress completes the card on the next stamp). Card grids wrap at any count.
- **QR styles + stand graphic** (`/dashboard/qr`): 6 style presets (Elegant, Simple,
  Dotted, Rounded, Boho, Artistic — frame/radius/pattern/typography around the code; modules
  stay square for scan reliability), QR/background colour pickers, centre-logo toggle (logo
  on a white plate), Copy Link for the short `/j/{slug}` URL (302 → `/join/{slug}`, keeps
  `?ref=`), server-generated **Download QR PNG** (self-contained QR encoder in
  `QrEncoderService` — byte mode, EC level M, versions 1–10; no vendor, no outbound fetch,
  works on Hostinger), printable A5 stand graphic (`/dashboard/qr/stand`) + PDF
  (`/dashboard/qr/stand.pdf`). Downloads mark the onboarding poster checklist item.
  Settings persist in `businesses.qr_*` and apply to poster/table tent too.
- **Wallet-first join**: `/join/{slug}` leads with the card in the business design, big
  Add to Apple/Google Wallet buttons (before phone verification they scroll to the phone
  form; after SMS verify the customer lands on `/join/{slug}/done` with real pass links +
  "continue in browser wallet"), copy "No app. No account. 10 seconds." SMS OTP and email
  join unchanged. `/b/{slug}` gets the same design preview + wallet buttons.
- **Quarterly pricing**: Monthly / Quarterly (save 10%) / Yearly (2 months free) toggle on
  `/pricing`; ROI calculator and `/pricing/roi.json?interval=quarterly` respect the interval.
  `plans.price_quarterly` seeded at monthly×3×0.9 rounded to .99 (LITE $26.99, GROWTH
  $80.99, PREMIUM $215.99); billing/demo checkout, onboarding, founding coupon, Stripe
  Checkout (recurring month × 3, or `stripe_price_quarterly`), subscription periods
  (+3 months) and admin MRR (quarterly ÷ 3) all handle `interval=quarterly`. Admin plan
  editor includes quarterly price + Stripe price ID.
- **Google Maps positioning (honest)**: public `/google-maps` explains the review flow,
  Maps/directions links and nearby notifications, with no ranking guarantees. The flow
  itself was rebuilt in 20261220a (same ask for every customer — see the section at the
  end). Linked from features, footer and pricing; owner dashboard card shows review-link
  status + feedback stats.
- **Landing**: hero Add to Apple/Google Wallet badges, "No app. No account." strip, and a
  paper cards vs loyalty apps vs LoyaltyStamp comparison table (truthful claims only).
- **Milestone lock-screen push**: when a stamp brings a card to `stamps_required − 1`
  (e.g. 9/10, or 4/5) the customer gets "1 stamp to your reward"; at `stamps_required`
  (10/10, 5/5) "Your reward is ready". Points programs fire at 90%/100%. Channels:
  1. **Web Push (VAPID)** with an RFC 8291 aes128gcm-encrypted payload (title/body/icon/
     badge/vibrate/tag/deep link to `/wallet`); the service worker (`public/sw.js`)
     `showNotification` + `notificationclick` focus/open `/wallet`. Android works after
     opt-in; iOS requires the PWA on the Home Screen (explained on the wallet page next to
     the "Enable lock-screen notifications" button).
  2. **Wallet pass update**: Apple pass fields carry milestone `changeMessage` text and
     Google objects carry a `TEXT_AND_NOTIFY` message; updates queue in `pass_updates`
     (Google PATCH includes the message; Apple needs device push-token registration + APNs).
  3. **Email/SMS fallback** via existing queues when there is no push subscription.
  Owner toggle `loyalty_programs.milestone_push_enabled` (default on; designer + program
  form + admin). Customer consent gates everything, `sms_consent` gates SMS. Dedupe per
  card + milestone in `milestone_notifications` (unique `dedupe_key`), which also records
  channel + per-channel delivery status. Generic stamp/reward pushes are suppressed when a
  milestone push fires, so customers never get duplicates.

### Upgrading to 20261213c

1. Back up the database.
2. Import `database/migrations/003_card_designer.sql` (idempotent: guarded
   `businesses.card_*`/`qr_*`, `plans.price_quarterly`/`stripe_price_quarterly`,
   `loyalty_programs.milestone_push_enabled`, subscriptions interval enum widened to
   include `quarterly`, new `milestone_notifications` table — 57 tables total; quarterly
   prices backfilled only where missing).
3. Import `database/migrations/003_seed_demo.sql` (idempotent demo designs for Scoop &
   Smile / Daily Grind + quarterly prices; skip if you don't want demo rows).
4. Upload the patch zip (changed files only) — never overwrite `.env`. Migration first,
   then code (new queries reference the new columns).
5. Cron unchanged. VAPID keys (`VAPID_PUBLIC_KEY`/`VAPID_PRIVATE_KEY`/`VAPID_SUBJECT`)
   enable real web push; blank = in-app notification + email/SMS fallback + demo pass rows.

Demo vs credentialed channels: without VAPID keys no web push leaves the server (in-app
notification recorded, email/SMS fallback fires, milestone log shows
`web_push:no-subscription` or `demo-no-vapid`); without Apple/Google wallet credentials
pass updates queue and cron marks them `demo`; with credentials Google PATCH sends the
`TEXT_AND_NOTIFY` message and Apple `changeMessage` shows on pass update (APNs delivery
still needs registered device tokens).

## My Stores multi-store switcher (build 20261213d)

- **`/my-stores`** (owner/staff/super-admin; customers go to `/wallet`): card per
  store the user owns (`businesses.owner_id`) or belongs to (`business_users`),
  de-duplicated, with role ribbon (Owner red / Manager blue / Staff green),
  circular logo or brand-colour initial, "Exists since today/yesterday/Mon YYYY",
  customers / stamps given / rewards redeemed counts, plan + trial/status badge,
  and an Active highlight on the current store. Empty state with a
  "Create your first store" CTA.
- **Switching**: `POST /my-stores/{id}/open` (CSRF, ownership/membership verified —
  other people's stores are rejected) sets the session `active_business_id`
  (mirrored to the legacy `business_id` key) and enters the store: owners →
  `/dashboard`, staff → `/staff`, super admins → the admin business page.
  `Auth::business()` is the single tenant anchor for dashboard, designer, QR,
  customers, campaigns, growth pages and billing, so the whole admin follows the
  active store (billing shows that store's own subscription). An owner account
  that is only *staff* in the active store is kept out of that store's admin and
  sent to the staff app. Dashboard/staff headers show the current store name with
  a "Switch store" link; sidebar + top nav link to My Stores.
- **Login landing**: owners with 2+ stores land on `/my-stores`; single-store
  owners go straight to `/dashboard`; no store → onboarding; staff → `/staff`.
- **Add new store**: `POST /my-stores/create` (name, category, stamps required
  2–50 with 5/8/10/12 presets, reward) creates the business, owner membership,
  main location, stamp program and a 14-day GROWTH trial, seeds checklist/drip/
  automations/tiers, makes it the active store and lands on
  `/dashboard/checklist`. Limit: 10 owned stores per account.
- **No migration** — active store is session-only; schema unchanged (57 tables).
  Upgrading: upload the patch zip only, never overwrite `.env`.

## Card upfront, charge after trial (build 20261213e)

Payment information is taken at signup; the first charge happens **only
after the 14-day trial completes**. Cancel anytime before trial end and the
card is never charged.

- **Flow**: signup → business → location → program → plan/interval/coupon →
  **payment step** (required to activate the trial) → dashboard. The payment
  step shows plan, interval, first-charge amount (coupon applied, e.g.
  FOUNDING40 = 40% off first payment) and "You won't be charged until
  {date}. Cancel anytime before then."
- **Stripe configured**: hosted Checkout in subscription mode with
  `trial_period_days=14` + `payment_method_collection=always` — the card is
  collected by Stripe and never touches this server. Webhooks
  (`checkout.session.completed`, `customer.subscription.created/updated`,
  `invoice.paid`/`invoice.payment_succeeded`, `invoice.payment_failed`,
  `setup_intent.succeeded`) store `stripe_customer_id`,
  `stripe_subscription_id`, card brand/last4/expiry, `trial_ends_at` and
  status `trialing`; Stripe charges automatically at trial end and the
  invoice webhook activates the plan. Coupons discount the first paid
  invoice (the coupon must also exist in Stripe with the same code/id).
  "Add/Update card" uses Checkout setup mode (SetupIntent). Cancelling
  during trial deletes the Stripe subscription immediately.
- **Demo mode (no Stripe keys)**: clearly-labelled demo card form with
  client+server validation (Luhn, expiry, CVC, brand detection). Test card
  `4242 4242 4242 4242` is accepted; `4000 0000 0000 0002` simulates a
  decline. **Only brand + last4 + expiry are stored — never the full PAN or
  CVC** (`payment_methods` table + mirrored `subscriptions.card_*` columns).
  Cron (`subscription_sync`) "charges" the demo card at trial end: paid
  demo invoice + status `active`, atomically claimed so repeat runs never
  double-charge. No invoice exists during the trial.
- **Existing trials without a card**: banner in the dashboard layout +
  Billing, checklist item, and `/dashboard/billing/payment-method`
  (Stripe setup session or demo form). Billing page shows card
  brand/last4/expiry, trial end, amount to be charged, update card, and
  "Cancel trial — no charge" while trialing (after trial: cancel at period
  end). Changing plan during trial charges nothing today; the new plan is
  what is charged at trial end (remaining trial days preserved).
- **Cron**: trial-ending reminders 2 days and 1 day before the charge
  (deduped per day, with amount + card), drip day 12/14 copy updated,
  past-due retry notices 3/1 days before grace ends. Stripe trials get a
  3-day window after trial end before read-only so a slow webhook never
  locks a paying shop; no-card trials go read-only at trial end.
- **Migration**: `database/migrations/004_payment_upfront.sql` (idempotent;
  `payment_methods` table + `subscriptions` card/trial-charge columns),
  folded into `schema.sql`/`seed.sql` (58 tables). Deploy order: backup DB
  → migration 004 → patch zip (never overwrite `.env`).

## PayPal Subscriptions — default provider (build 20261213f)

PayPal is the **default and live** payment mode. Demo/simulated billing was
removed: there is no test-card form anywhere. Merchant account:
**vyomitsolutions@gmail.com** (`PAYPAL_MERCHANT_EMAIL`, display/config only —
API credentials are still required and live only in `.env`).

### Get your PayPal REST credentials (one-time, ~5 minutes)

1. Sign in at **https://developer.paypal.com** with the
   `vyomitsolutions@gmail.com` PayPal business account.
2. Go to **Apps & Credentials** → make sure the toggle is on **Live** →
   **Create App** (name it e.g. `LoyaltyStamp`). Copy the **Client ID** and
   **Secret** (click *Show*).
3. In the same app, scroll to **Webhooks** → **Add Webhook**:
   - URL: `https://rasasnap.com/webhooks/paypal`
     (in general: `{APP_URL}/webhooks/paypal`)
   - Events: `BILLING.SUBSCRIPTION.CREATED`,
     `BILLING.SUBSCRIPTION.ACTIVATED`, `BILLING.SUBSCRIPTION.CANCELLED`,
     `BILLING.SUBSCRIPTION.SUSPENDED`, `BILLING.SUBSCRIPTION.EXPIRED`,
     `BILLING.SUBSCRIPTION.PAYMENT.FAILED`, `PAYMENT.SALE.COMPLETED`
   - Save and copy the **Webhook ID**.
4. Put the values in the server `.env` (never commit them):
   ```ini
   PAYMENT_PROVIDER=paypal
   PAYPAL_CLIENT_ID=<live client id>
   PAYPAL_CLIENT_SECRET=<live secret>
   PAYPAL_MODE=live
   PAYPAL_WEBHOOK_ID=<webhook id>
   PAYPAL_MERCHANT_EMAIL=vyomitsolutions@gmail.com
   ```
5. Purge the site cache, then check **Super Admin → Billing / PayPal**
   (`/admin/billing-config`): it shows configured/missing status, mode,
   merchant email and the webhook URL/events (never secret values).
   For sandbox testing use Sandbox app credentials + `PAYPAL_MODE=sandbox`.

### How it works

- **Flow**: onboarding payment step / Billing plan change / Add payment
  method → **Pay with PayPal** button → PayPal approval page → return URL
  verifies the subscription via the PayPal API → local subscription syncs
  as `trialing`. Copy shown: “$0 today, trial until {date}, then ${amount}
  via PayPal (vyomitsolutions@gmail.com). Cancel anytime before trial ends.”
- **Plans**: a PayPal Product + Billing Plan is created per
  plan × interval (monthly / quarterly = 3 MONTH / yearly = 1 YEAR) × coupon
  × trial length and cached in `paypal_plans`. Each plan starts with a
  **$0 TRIAL cycle** (14 days for new signups; remaining days on plan
  change), then REGULAR cycles at the plan price. Coupons such as
  FOUNDING40 are a discounted **first REGULAR cycle** (`total_cycles=1`)
  followed by full-price cycles — PayPal has no per-subscription coupon.
- **Webhooks** (`POST /webhooks/paypal`): verified through PayPal's
  `verify-webhook-signature` API using `PAYPAL_WEBHOOK_ID`; unverified or
  unconfigured events are rejected. `ACTIVATED/CREATED` syncs the trial,
  `PAYMENT.SALE.COMPLETED` records the paid invoice (`paypal_sale_id`,
  idempotent) and activates, `PAYMENT.FAILED`/`SUSPENDED` → `past_due` +
  7-day grace, `CANCELLED`/`EXPIRED` → `canceled`. Every event id is stored
  in `paypal_webhook_events`; replays are no-ops.
- **Cancel**: Billing → Cancel calls the PayPal cancel API. During trial =
  immediate, never charged; after trial = access until period end.
  Buyers can also manage/cancel at paypal.com → Settings → Payments →
  Automatic payments.
- **Missing credentials**: checkout shows “PayPal checkout is being
  connected — please contact support” (no fake card form); Super Admin sees
  the setup checklist at `/admin/billing-config`.
- **Stripe** remains optional: set `PAYMENT_PROVIDER=stripe` with Stripe
  keys to make Stripe the checkout, or buyers can pick “Use a card via
  Stripe instead” on the payment-method page when Stripe is configured.
- **Legacy demo rows** (`payment_provider='demo'`, created before
  20261213f) are grandfathered: cron still finishes their trial-end charge
  locally and Admin labels them “Legacy demo”. No new demo subscriptions
  can be created.
- **Migration**: `database/migrations/005_paypal.sql` (idempotent;
  `paypal_plans`, `paypal_webhook_events`, provider/PayPal columns),
  folded into `schema.sql`/`seed.sql` (60 tables). Deploy order: backup DB
  → migration 005 → patch zip (never overwrite `.env`), then add the
  PayPal env vars above.
- **Untested live**: the PayPal paths are unit-tested with a mocked HTTP
  transport (plan payloads, founding discount, webhook mapping,
  verification, cancel) but have not run against real PayPal credentials
  yet — do a sandbox subscription + webhook test after adding credentials,
  then one live trial signup/cancel before announcing.

## Referral bonuses — 6 months / 1 month (build 20261213g)

- **Referred business: 1 MONTH FREE** at signup, applied as a 30-day trial
  extension (14-day trial → **44 days**; PayPal plan provisioning uses
  `trial_days=44`, Stripe `trial_period_days=44`). Shown in onboarding
  (“Referral bonus: 1 month free — trial extended … first charge {date}”),
  on Billing and on Dashboard → Referrals.
- **Referrer: 6 MONTHS FREE**, earned only when the referred business makes
  its **first package payment** (PayPal `PAYMENT.SALE.COMPLETED`, Stripe
  `invoice.paid` with amount > 0 / paid checkout, legacy demo trial charge)
  — never at signup or during trial. One bonus per referred business;
  atomic `pending-payment → earned` claim + `UNIQUE(type, referred_business_id)`
  make webhook replays/renewals no-ops.
- **Tracking**: Dashboard → Referrals shows link/code, clicks, signups, paid
  conversions, bonus ledger (referred business, signup date, first payment
  date/amount, 6 months, status pending-payment/earned/applying/applied/
  expired/revoked, months remaining, expiry) and free-month history.
  Super Admin → Referral bonuses (`/admin/referrals`) lists all bonuses with
  totals, manual +/- month adjustment, revoke and “apply 1 month now” —
  all audit-logged.
- **Applying credits**: earned months are a balance in
  `referral_bonus_ledger` (cached on `subscriptions.bonus_months_balance`).
  Cron job `referral_bonuses` applies **1 month per renewal**: atomic ledger
  decrement, $0 paid invoice, local period extended 1 month,
  `referral_credit_applications` history row (unique per ledger+period, so
  never double-applied). Stripe also gets a customer-balance credit equal to
  the monthly plan price. **PayPal limitation**: PayPal Subscriptions has no
  API to skip/shift the next billing date on an existing subscription
  (revise only changes plan/quantity), so PayPal credits are ledgered
  locally with the period extended and an admin alert audit-logged
  (`referral.paypal_credit_admin_alert`) — refund/skip that month at PayPal
  manually until PayPal supports billing-date shifts.
- **Expiry/revoke**: credits expire **24 months** after earning (cron).
  Cancel/refund of the referred first payment within **30 days** revokes
  unapplied months (PayPal `PAYMENT.SALE.REFUNDED`/`REVERSED` + cancel,
  Stripe `charge.refunded` + subscription deleted, trial cancel revokes the
  pending row). Register the refund events on the PayPal webhook.
- **Migration**: `database/migrations/006_referral_bonus.sql` (idempotent;
  `referral_bonus_ledger`, `referral_credit_applications`,
  `subscriptions.bonus_months_balance`; legacy `referral_credits` backfilled
  as 1-month ledger rows, already-referred businesses get pending rows) +
  `006_seed_demo.sql` (Scoop referred Daily Grind: pending-payment 6-month
  bonus + applied 1-month referred bonus), folded into `schema.sql`/`seed.sql`
  (62 tables). Deploy order: backup DB → migration 006 → seed demo (optional)
  → patch zip (never overwrite `.env`).

## 30-day win-back sequence (build 20261213l)

GROWTH+ (`automations` feature). Dashboard → Automations → **Win-back**
(`/dashboard/automations/winback`): owner settings, message previews with
sample merge data, tracking (enrolled/active/returned/lapsed, per-step
sent/returned/return-rate, Day 5 + Day 21 A/B table, recent enrollments)
and promo-code lookup/redeem. Staff redeem codes at `/staff/promo`.

- **Enrollment** (cron job `winback`, also `php cron/winback.php`): a
  customer with an active card who has not visited for the owner trigger
  (21/30/45 days, default 30) is enrolled once per absence. Steps fire at
  Day 0 SMS (progress, no offer), Day 2 email (new menu items + progress),
  Day 5 SMS (A: double stamps 7 days via per-customer
  `business_customers.double_stamp_until`; B: 1 free stamp), Day 10 email
  (double-stamp reminder + feedback ask), Day 15 SMS (1 bonus stamp added
  through the loyalty engine), Day 21 email (reward 2 stamps early **or**
  discount % off, one-time `WB-XXXXXX` promo code expiring +7 days; subject
  A/B), Day 25 SMS (urgency, same code), Day 30 email ("Should we keep your
  card?" + free add-on, no expiry) — then the customer is marked **lapsed**
  (`business_customers.lapsed_at`).
- **Exit on return**: stamp/redemption/promo redemption (hooks in
  `LoyaltyService` + cron return sweep) closes the enrollment as `returned`,
  cancels future steps, opens a 7-day per-customer double-stamp window and
  sends "Welcome back, double stamps applied" (cap-exempt; SMS respects
  opt-out + quiet hours, else email/push/in-app). Returns are attributed to
  the last step sent within 7 days (`winback_messages.returned_within_7d`).
  Bonus stamps never count as visits.
- **Rules**: SMS only to `sms_consent` customers who have not opted out,
  STOP wording in every SMS, inbound `POST /webhooks/sms/inbound`
  (Twilio-style `From`/`Body`; `X-Twilio-Signature` verified when
  `TWILIO_AUTH_TOKEN`/`TWILIO_TOKEN` is set, otherwise accepted + logged)
  honours STOP/START/HELP. SMS send window default 11:00–19:00 customer
  local time (`customers.timezone` → business timezone → America/New_York),
  owner-configurable. **48h frequency cap**: max 1 marketing message per
  customer per 48h across campaigns + win-back + automations (checked
  against `winback_messages`, `campaign_recipients`, `automation_runs`,
  `sms_queue`); capped/quiet-hours steps are deferred, never skipped.
  Email uses the existing one-click unsubscribe plus a `List-Unsubscribe`
  header. Lapsed customers are excluded from campaigns and automations
  except birthday and seasonal campaigns (`campaigns.is_seasonal`, max 1
  per 30 days). A/B assignment is deterministic by customer-id hash, stored
  on the enrollment.
- **Promo codes** (`promo_codes`): unique, tenant-scoped, one-time,
  expiry-checked; staff/owner validate + redeem (discount or early reward —
  early reward issues the reward and starts a fresh card when within 2
  stamps, otherwise staff redeem the discount; expired/reused rejected,
  all audit-logged).
- **Migration**: `database/migrations/007_winback_sequence.sql` (idempotent;
  `winback_settings`, `winback_enrollments`, `winback_messages`,
  `promo_codes`, lapsed/opt-out/timezone/double-stamp/seasonal/List-Unsubscribe
  columns) + `007_seed_demo.sql` (Scoop enabled, sample active + returned
  enrollments), folded into `schema.sql`/`seed.sql` (66 tables). Deploy
  order: backup DB → migration 007 → seed demo (optional) → patch zip
  (never overwrite `.env`). Real SMS/email delivery still needs Twilio /
  SMTP credentials; without them messages queue in demo mode and are logged.

## Google review collection (build 20261220a)

The old flow gated by rating: 4–5 stars saw the Google link, 1–3 stars were
kept private, and the copy said so out loud. That breaks Google's review
policy and it isn't honest, so `FeedbackService::routeForRating()` is gone.
Every customer now gets the same screen, with a Google review and private
feedback side by side, and nothing in `ReviewService` reads a rating at all.

- **When we ask** (`review_requests`, one row per ask): reward redemption,
  reward unlocked, or a stamp milestone (every 5 lifetime real stamps by
  default, `review_milestone_stamps`; 0 turns milestone asks off). The prompt
  sits in the web wallet, can be dismissed, and stops showing after 30 days.
  Because every trigger writes to the same table, the cooldown is real: at
  most one ask per customer per 90 days (`review_cooldown_days`), counted from
  the last ask whatever triggered it and whatever the customer did with it.
  Owners can switch asks off (`review_enabled`), and no ask is created until
  a Google listing actually resolves.
- **Which listing**: location Place ID, then location URL, then business
  Place ID, then business URL (`ReviewService::resolveUrl()`, pure). A
  location without its own link falls back to the business link — never to
  another location's, which is what the old first-location fallback did.
  `feedback.location_id` records where the redemption happened so the page
  doesn't have to guess. Pasted links must be http(s) on an exact Google host
  (`g.page`, `search.google.com`, `maps.app.goo.gl`, …); `javascript:`,
  lookalike hosts and embedded credentials are rejected, since `/r/{token}`
  redirects to these under our own domain.
- **What we measure**: requests, shown, clicks through to Google, dismissals.
  `feedback.redirected_to_google` is now set on the click, not on a URL merely
  existing. Google never reports back who reviewed or what they wrote, so no
  column, stat or marketing line claims completed reviews, and no stamp,
  reward or discount is ever tied to clicking or reviewing. Low private
  ratings still alert the owner right away; that alert no longer promises the
  customer can't also post publicly.
- **Migration** `011_review_collection.sql` (idempotent): `review_requests`,
  `google_place_id` on businesses and locations, the three owner settings,
  `feedback.location_id`, and a `REPLACE` that removes "Low ratings are never
  sent to Google" from the live `feedback_low` template without overwriting
  wording an admin may have edited. Code is fail-soft before the migration
  runs, so deploying it first won't break stamps or the wallet. Note that
  seeded niche-page copy lives in the database too: `seed.sql` is fixed, but
  an existing install keeps its old salon-page line until that row is updated.
- **Not built yet**, and `/google-maps` says so: no counter QR poster or NFC
  tag for reviews, no native Apple/Google Wallet pass link, no Business
  Profile API. Today the ask reaches existing members in the web wallet.
  Copy was rewritten in place rather than adding a feature, so the showcase
  still counts 94. Tests: `tests/ReviewServiceTest.php` plus the review
  section in `tests/run.php` — pure logic and content guards, because the
  harness has no database; pending prompts, first-click counting and
  dismissal still need a staging pass.

## Review Phases 2–4 (build 20261220b, migration 012)

Builds on 20261220a (Phase 0+1); deploy 011/20261220a first, then run
migration 012 and extract the cumulative 20261220b patch over it.

- **Public page + materials**: `/review/{slug}` (optional `/{location_id}`)
  offers anyone — member or not — the same side-by-side choice, Google
  review or private feedback, with no rating-based filtering and no reward
  tied to reviewing. Dashboard → Review QR & materials prints branded
  counter posters/cards; scans are tagged by source (qr/nfc/receipt/wallet/
  link) and stored in `review_requests` with `customer_id` NULL and a salted
  `visitor_hash`, never a raw IP. People who join the stamp card soon after
  visiting are recorded in `review_joins` ("joined after the review page",
  never "reviewed"), including via the SMS fast join.
- **Analytics**: asks, clicks, dismissals and private feedback by trigger,
  source, channel and location, owner follow-up (`handled_at`, CSV export),
  response time and a repeat-visit correlation. Clicks mean the Google page
  opened; Google never reports who reviewed, so nothing claims reviews.
- **NFC + listing snapshots**: instructions for writing the review link to a
  blank NTAG215/216 tag (StampGrowth doesn't sell tags), plus the listing's
  public rating and review count over time. Manual entry always works;
  automatic weekly fetches use the official **Places API (New)**
  (`GET places.googleapis.com/v1/places/{id}`, key in the `X-Goog-Api-Key`
  header, field mask `rating,userRatingCount`) only when
  `GOOGLE_PLACES_API_KEY` is set on the server. No scraping, throttled
  "Fetch now", failure backoff, and the key never reaches a log or browser.
- **API/MCP/webhooks**: `POST /api/v1/review-requests` (staff scope,
  idempotency key, honest suppression reasons), `GET /api/v1/review-stats`,
  MCP `get_review_stats` (eight read-only tools now), and webhook events
  `review.requested`, `review.clicked`, `feedback.submitted` with ids and
  timestamps only.
- **Still not live**: native Apple/Google Wallet passes (demo signing until
  real credentials exist), and no Business Profile API. `/google-maps` says
  so. Feature count stays 94; tests in `tests/ReviewPhase2/3/4Test.php`.
