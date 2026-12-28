# LoyaltyStamp — Test Checklist

Run through every business case before launch. Demo logins are in `README.md`.
Check each box only when the **Expected** result is observed.

## 1. Marketing site & SEO
- [ ] Visit `/` — hero, 3-step how-it-works, benefits, testimonials, CTA render; responsive on mobile.
- [ ] Visit `/features`, `/faq` (accordion opens/closes), `/contact`, `/terms`, `/privacy`.
- [ ] Visit `/pricing` — LITE $9.99 / GROWTH $29.99 / PREMIUM $79.99 load from DB; toggle Yearly →
  prices show $8.33/$24.99/$66.66 per month with “2 months free” note.
- [ ] Submit contact form — success message; row in `contact_messages`; visible in Admin → Contact messages; email queued.
- [ ] View page source — meta description, Open Graph tags, schema.org JSON-LD present.
- [ ] `/sitemap.xml` lists marketing pages + `/b/scoop-smile` + `/b/daily-grind`; `/robots.txt` loads.

## 2. Sign-up → onboarding → trial
- [ ] `/signup` with a new email + password ≥8 chars → redirected to onboarding step 2.
- [ ] Step 2: business name, category, logo upload (try a non-image → rejected with warning), colours → Continue.
- [ ] Step 3: first location with address/hours/lat/lng → Continue.
- [ ] Step 4: loyalty program (stamp type, 10 required, reward, welcome bonus 1, cooldown, daily cap) → Continue.
- [ ] Step 5: choose GROWTH monthly → dashboard loads with “14-day free trial” banner; subscription
  row is `trialing` with `trial_ends_at` = +14 days; no card was requested.
- [ ] Public page `/b/{your-slug}` shows card preview, join form, location + map/directions.
- [ ] Sign up again with the same email → friendly “already exists” error.

## 3. Auth & security
- [ ] Log in as owner with wrong password 10× → throttled (“wait 15 minutes”); `login_attempts` rows exist.
- [ ] Log out → dashboard redirects to `/login`. Session cookie is HttpOnly + SameSite=Lax (+Secure on HTTPS).
- [ ] Submit any form with a tampered/missing `_csrf` → 419 response.
- [ ] Forgot password → reset link queued by email (shown on screen in demo mode); reset works once; reuse fails.
- [ ] Owner Settings → set up TOTP 2FA (scan QR) → log out/in → 6-digit code required; wrong code rejected.
- [ ] Staff PIN login: `/login` → Staff PIN tab → code `SCOOP` + PIN `1234` → staff app opens.
  Wrong PIN → error; repeated failures throttle.
- [ ] Customer login: `/customer/login` → code emailed (shown in demo) → verify → wallet opens.
  Magic link also logs in; expired/used code rejected.

## 4. Plan limits & feature gates
- [ ] As Daily Grind owner (LITE): add a 2nd location → upgrade prompt, location not created.
- [ ] As LITE: add staff beyond 3 sellers → upgrade prompt.
- [ ] As LITE: open Campaigns / Advanced stats / API keys → redirected to Billing with upgrade message.
- [ ] As LITE: Google Maps link field disabled on location form; role dropdown locked to Staff.
- [ ] As Scoop owner (PREMIUM): unlimited locations/sellers, branding colours/logo/domain editable,
  API keys + webhooks accessible, nearby check works.
- [ ] Super Admin → Plans: toggle a feature flag / change a price → pricing page + gates reflect it.

## 5. Subscribe / upgrade / downgrade / cancel (PayPal default; see §23)
- [ ] Billing page shows PayPal provider/merchant, current plan, usage, invoices (no demo banner).
- [ ] Choose GROWTH yearly with coupon `WELCOME20` → PayPal approval shows the trial/price →
  approve → subscription syncs, invoice row `paid` after first sale, PDF downloads and opens.
- [ ] Invalid coupon → warning, no checkout.
- [ ] Upgrade to PREMIUM → plan changes immediately; API/branding unlock.
- [ ] Downgrade to LITE → takes effect via checkout (note copy: next billing cycle for Stripe mode).
- [ ] Cancel subscription → “cancels at period end” badge; access continues until period end.
- [ ] With Stripe test keys instead: Checkout redirects to Stripe, test card `4242…` succeeds,
  webhook `checkout.session.completed` activates the plan; Portal opens; cancel in Portal →
  `customer.subscription.updated/deleted` syncs status.

## 6. Payment failure → grace → read-only
- [ ] PayPal `BILLING.SUBSCRIPTION.PAYMENT.FAILED` webhook (or sandbox failure) → status
  `past_due`, grace banner (7 days), owner email queued.
- [ ] During grace: stamping and dashboard writes still work.
- [ ] Set `grace_ends_at` in the past (DB) and run `php cron/cron.php subscription_sync` →
  status `read_only`; owner email queued.
- [ ] In read-only: try adding a location / stamping as staff → blocked with billing message;
  Billing page still accessible; customers still see cards.
- [ ] Subscribe again → status `active`, writes work again.

## 7. Locations, staff, programs (owner CRUD)
- [ ] Add/edit/delete a location (address, hours, lat/lng, Maps link on GROWTH+).
- [ ] Add staff with PIN + location assignment; edit PIN; deactivate; remove. Staff only sees assigned locations.
- [ ] Create stamp, points and tiers programs; edit stamps_required/reward/cooldown/daily cap/
  welcome bonus/birthday reward; deactivate a program.
- [ ] Customers list: search by name/email/phone/tag; add tags + notes; manual stamp adjust
  requires a reason and appears in audit log.
- [ ] Branding: change name/description (all plans); colours/logo/domain (PREMIUM).
- [ ] QR poster page prints cleanly (print preview hides buttons); poster PDF downloads.

## 8. Customer joins
- [ ] Open `/b/scoop-smile` logged out → join with name/email/phone/birthday + consent → wallet
  shows Scoop card with welcome stamp (1/8). Without consent checkbox → rejected.
- [ ] Join Daily Grind too → wallet shows both cards; progress bars + stamp icons correct.
- [ ] Install PWA prompt / Add to Home Screen; service worker registered; wallet loads offline shell.
- [ ] Enable notifications in wallet → push subscription stored (with VAPID keys); without keys,
  graceful message and email still works.

## 9. Stamp flows (all three) + anti-fraud
- [ ] **(a) Staff scans customer QR**: staff app → Scan → camera reads wallet QR → stamp added,
  success banner, customer email queued + notification stored. Wait 60s → old QR rejected as expired.
- [ ] **(b) Counter QR + PIN**: staff → Show counter QR; customer scans → enters staff PIN `1234` →
  stamp collected. Wrong PIN → rejected + audit log entry. Expired counter QR → friendly error.
- [ ] **(c) Phone search**: staff → Search by phone → Add stamp → card count increments.
- [ ] Cooldown: stamp same customer again immediately (program cooldown 120m at Scoop) → blocked message.
- [ ] Daily cap: exceed max stamps/day → blocked message.
- [ ] Points program: add stamp with $ amount on Grind Points → points = floor(amount × 2).
- [ ] Every stamp writes an audit log row (staff, location, IP, device) — verify Admin → Logs.
- [ ] Owner dashboard → Recent stamps → Undo within 5 minutes works; after 5 minutes undo is gone/rejected.

## 10. Reward → redeem
- [ ] Stamp a card to full (e.g. demo customer 6/8 + 2 stamps, respecting cooldown — or manual adjust)
  → reward auto-issued with one-time code, new card starts with remainder, customer notified.
- [ ] Wallet shows “Rewards ready” with code + expiry.
- [ ] Staff redeems by code → success; redeeming again → “already redeemed”.
- [ ] Owner redeems from Dashboard → Rewards; redemption row + audit log created; webhook fires (if configured).
- [ ] Expired reward (set `expires_at` past, run cron) → status `expired`, redeem rejected.

## 11. Campaigns (GROWTH+)
- [ ] Campaigns page shows segment counts (all / inactive 30 / near reward / birthday month).
- [ ] Create campaign with `{{name}}`/`{{business}}` placeholders → Preview renders → Save draft.
- [ ] Send now → recipients created, emails queued with open pixel + tracked links; run
  `php cron/cron.php email_queue` → queue drains (or fails gracefully without SMTP).
- [ ] Open the email (or GET the pixel URL) → opens count increments; click a link → clicks increment + redirect works.
- [ ] Schedule a campaign in the past → `php cron/cron.php campaigns` sends it.
- [ ] Unsubscribe link in email → consent off; customer excluded from future segments.

## 12. Owner dashboard & stats
- [ ] KPIs match DB (customers, active 30d, stamps today/week/month, redeemed, repeat rate).
- [ ] Stamps chart (14 days), top staff, busiest-hours heatmap render with seed data.
- [ ] Advanced stats (GROWTH+): cohort retention table, churn-risk list (change days), per-location
  chart, CSV export downloads with customer rows.

## 13. Super Admin
- [ ] Metrics: MRR/ARR, businesses, churn, trial conversion, sign-ups chart, plan mix, failed payments.
- [ ] Businesses list + search; open a business → subscription, locations, staff, invoices.
- [ ] Impersonate owner → banner shows, dashboard is theirs, audit log records start/stop; Stop returns to admin.
- [ ] Suspend a business → owner/staff blocked, public page 404; reactivate restores.
- [ ] Extend trial by 14 days → `trial_ends_at` moves; status back to `trialing`.
- [ ] Coupons CRUD (WELCOME20 seeded); announcement publish → banner in owner dashboards; delete removes it.
- [ ] Email templates edit → next queued email uses new copy. System settings save. Logs filter by action.
- [ ] Ticket queue: PREMIUM business ticket first; reply (emailed to owner), internal note (not emailed), close.

## 14. Support tickets (owner side)
- [ ] Owner opens ticket → PREMIUM shows priority badge; admin sees it; owner replies; status updates.

## 15. REST API (PREMIUM)
- [ ] `GET /api/v1/customers` with demo key `ls_live_demo_scoop_0123456789abcdef` → 200 + pagination meta.
- [ ] No key / wrong key → 401 JSON error. Key of a LITE business → 403 plan_required.
- [ ] `POST /api/v1/customers` creates + enrols (welcome stamp); validation error → 422.
- [ ] `GET /api/v1/customers/{id}` includes cards + rewards; other business's customer → 404 (tenant isolation).
- [ ] `POST /api/v1/stamps` adds stamp; full card returns `rewards_issued`; cooldown → 409.
- [ ] `GET /api/v1/rewards?status=available`; `POST /api/v1/rewards/{id}/redeem` works once.
- [ ] `GET /api/v1/programs`; webhooks CRUD via API; stamp via API triggers `stamp.created` webhook
  delivery with HMAC signature header; failing endpoint retries with backoff (cron `webhook_retries`).
- [ ] Rate limit: >120 requests in a minute → 429 + `X-RateLimit-*` headers.
- [ ] `/api-docs` page renders; `docs/openapi.yaml` parses as valid OpenAPI 3.

## 16. Cron jobs
- [ ] `php cron/cron.php` runs all jobs and prints JSON summary; log appended to `storage/logs/cron.log`.
- [ ] Individual jobs work: `php cron/email_queue.php`, `campaigns.php`, `expiry_reminders.php`,
  `birthday_rewards.php` (set a customer birthday to today → reward issued once),
  `trial_ending.php`, `subscription_sync.php`, `webhook_retries.php`.
- [ ] Web cron without key → 403; with `?key=CRON_SECRET` → runs.

## 17. Privacy (GDPR/CCPA)
- [ ] Wallet → Export my data → JSON download with profile/cards/stamps/rewards.
- [ ] Unsubscribe link → consent off, confirmation page.
- [ ] Delete my data → account + cards gone, logged out, cannot log back in with OTP as same customer data.

## 18. Automated tests
- [ ] `php tests/run.php` → all checks pass (cooldown, daily cap, full-card reward math, plan limits,
  QR token expiry/tamper, TOTP, Stripe signature).
- [ ] `vendor/bin/phpunit` (after `composer install`) → green.
- [ ] `php -l` clean on every PHP file.

## 19. Growth features (build 20261213b)
- [ ] `/pricing` ROI calculator: move uplift slider / change avg order, visits, plan,
  monthly↔yearly → extra visits/revenue/net gain/multiple update without reload;
  `GET /pricing/roi.json?avg_order=12&visits=800&uplift=10&plan=growth` returns JSON.
- [ ] Founding banner on `/pricing` shows live seats left; checkout with `FOUNDING40`
  decrements seats; sold-out coupon is rejected at checkout; admin coupon form can
  flag a founding offer + label.
- [ ] `/for/ice-cream`, `/for/coffee`, `/for/salons` (also car-wash, bakery) render with
  SEO title, testimonial and plan prices; footer + features page link to them;
  Super Admin → Niche pages CRUD works; inactive page 404s.
- [ ] Business referral: `/r/REF-SCOOPSMILE-1` sets cookie; new signup is attributed;
  when the referred business first pays (demo checkout), referrer earns 1 free month
  (ledger credit in demo, applied to next demo invoice; Stripe balance txn with keys);
  second payment does not double-credit; `/dashboard/referrals` shows clicks/signups/credits.
- [ ] Upgrade prompts: LITE hitting location/seller limit or opening automations/
  retention/geofence lands on `/dashboard/upgrade?feature=…`; click goes to billing with
  plan preselected; Super Admin → Upgrade funnel shows shown/clicked/converted.
- [ ] Onboarding checklist widget + `/dashboard/checklist` progress bar auto-detects
  logo/location/program/poster/first-10-customers; dismiss hides widget; drip rows
  scheduled days 0/1/3/7/12/14, cron sends due, stops after payment.
- [ ] Poster: A4 + table-tent print views and PDFs (`?format=a4|tent`) show branding,
  reward headline and join QR to `/join/{slug}`; download marks checklist item.
- [ ] Case study: `/dashboard/case-study` metrics + editable summary; owner approve →
  pending; Super Admin approve → published testimonial on home page; reject/unpublish work.
- [ ] CRM: contact form + signup auto-create leads; `/admin/crm` filter/search/status,
  lead detail notes/follow-up/assignee, due list on admin home, trial→paid + churn reports.
- [ ] 10-second join: `/join/scoop-smile` phone → SMS code (demo: shown + `sms_queue`
  row) → wallet with welcome stamps; wrong/expired code rejected; >3 codes/hour rate
  limited; email join still works; `?ref=` customer referral attribution recorded.
- [ ] Progress nudges: wallet card shows "X stamps to your reward" (+ near-reward badge
  at 1 left, points equivalent); stamp-added email/push includes remaining count.
- [ ] Automations (GROWTH+): 5 prebuilt rules toggle/threshold/channel editable;
  cron `automations` fires win-back/birthday/anniversary/one-stamp-left/unused-reward
  once per dedupe bucket; run history lists sent/applied; LITE is gated to upgrade page.
- [ ] Tiers: settings thresholds/perks/multipliers save; wallet + staff search show
  tier/progress/perk; Gold stamps multiply; cron `tiers` refreshes cache.
- [ ] Customer referrals: wallet share link copy; friend joins via link and collects
  first stamp → both earn bonus stamps once; wallet shows rewarded count.
- [ ] Feedback: redeem reward → feedback link; 5★ offers Google review button and sets
  redirected flag; 2★ stays private, owner alerted; `/dashboard/feedback` average + list.
- [ ] Wallet passes: Apple/Google buttons return demo payloads without credentials;
  with Apple cert env → downloadable `.pkpass`; with Google service account → signed
  save link; stamp changes queue `pass_updates`, cron processes them.
- [ ] Geofence (PREMIUM): owner sets radius/slow hours/message; customer opt-in toggle
  in wallet; nearby check inside radius + slow window queues one push/week max.
- [ ] Retention (GROWTH+): return/redemption rates, churn-risk list + CSV export,
  campaign/automation ROI, cohort table and weekly chart render; LITE gated.
- [ ] Migration: `002_growth_features.sql` + `002_seed_demo.sql` each run twice without
  error on an existing database; `php tests/run.php` green (incl. growth checks).

## 20. Card designer / QR / wallet-first / quarterly / milestone push (build 20261213c)

- [ ] Designer: `/dashboard/designer` renders 6 templates, colour/hex/swatch controls,
  stamp+reward icon pickers, logo/header upload; Apple/Google preview toggle + stamp
  stepper update instantly; Apply Changes persists (re-open page, `/b/{slug}`, `/join/{slug}`,
  wallet card, poster all show the design); Reset to Template restores preset colours/icons.
- [ ] Stamps required: presets 5/8/10/12 and custom values (e.g. 7) save from designer,
  program form and Super Admin business view; 1, 51, fractional and non-numeric rejected;
  card grid wraps at 50; existing progress preserved, reward triggers at the new count.
- [ ] QR page: 6 styles change frame/pattern/typography; QR + background colours preview;
  centre-logo toggle overlays logo on white plate and code still scans; Copy Link copies
  `/j/{slug}`; short link 302-redirects to `/join/{slug}` keeping `?ref=`.
- [ ] QR download: PNG magic bytes, scans to the short join URL (zbar/phone camera),
  works with vendor/ removed; stand graphic print view + PDF show "Collect stamps",
  wallet badges, QR and branding in the chosen style; downloads tick the poster checklist.
- [ ] Wallet-first join: `/join/scoop-smile` shows design card + Apple/Google buttons
  scrolling to the phone form + "No app. No account. 10 seconds."; SMS verify lands on
  `/join/scoop-smile/done` with pass links + browser-wallet option; email join still works;
  `/b/scoop-smile` shows design preview + wallet buttons (real pass links when joined).
- [ ] Quarterly pricing: `/pricing` toggle Monthly/Quarterly (save 10%)/Yearly shows
  $26.99/$80.99/$215.99 per quarter (monthly equivalents $9.00/$27.00/$72.00); ROI
  calculator + `/pricing/roi.json?interval=quarterly` use quarterly cost; demo checkout
  with `interval=quarterly` charges the quarterly amount, period ends +3 months;
  FOUNDING40 claims a seat on quarterly; admin plan editor saves quarterly price/ID;
  admin MRR counts quarterly ÷ 3.
- [ ] Google Maps: `/google-maps` explains review requests with no ranking guarantee;
  linked from features/footer/pricing; dashboard card shows review-link status, ratings
  count/average/Google redirects and links to `/dashboard/feedback`.
- [ ] Landing: hero wallet badges, "No app. No account." strip, comparison table render.
- [ ] Milestone push: card at 8/10 +1 stamp → "1 stamp to your reward"; +1 → "Your reward
  is ready" with code; 5-stamp card fires at 4th/5th; points at 90%/100%; jump past both
  fires ready only; replay/duplicate stamp does not re-notify (dedupe log); toggle off in
  designer/program form stops milestone pushes; consent off stops all channels.
- [ ] Lock-screen channels: wallet page "Enable lock-screen notifications" explains
  Android + iOS Home Screen/Wallet; with VAPID keys + subscription, push payload carries
  title/body/icon/badge/vibrate and tapping opens `/wallet`; without keys, in-app
  notification + email/SMS fallback fire and `milestone_notifications.delivery_status`
  records each channel; `pass_updates` rows queue with milestone change message
  (Apple `changeMessage`, Google `TEXT_AND_NOTIFY` on PATCH when credentialed).
- [ ] Migration: `003_card_designer.sql` + `003_seed_demo.sql` each run twice without
  error on a pre-003 database; fresh `schema.sql` (57 tables) + `seed.sql` import clean;
  `php tests/run.php` green (140 checks incl. designer/quarterly/milestone/QR/push).

## 21. My Stores switcher (build 20261213d)

- [ ] Owner with 1 store: login → `/dashboard` (no extra click); `/my-stores`
  shows the store card (Owner ribbon, logo/initial, "Exists since …", customers /
  stamps given / redeemed counts, plan badge, Active highlight).
- [ ] Add new store from `/my-stores` (name/category/stamps 5/reward) → lands on
  `/dashboard/checklist`, dashboard header shows the new store, trial badge on card.
- [ ] Switch store: click the other card → dashboard/designer/QR/customers/billing
  all show that store; "Switch store" header link returns to `/my-stores`.
- [ ] Owner with 2+ stores: fresh login lands on `/my-stores`.
- [ ] Staff login → `/staff`; `/my-stores` shows their store with Staff ribbon;
  opening it returns to `/staff`. Customer visiting `/my-stores` → `/wallet`;
  guest → `/login`.
- [ ] Cannot open a store you don't own/belong to (POST `/my-stores/{id}/open`
  for another business bounces back with an error, active store unchanged).
- [ ] Store limit: 10 owned stores → "Add new store" replaced by limit message.
- [ ] `php tests/run.php` green (160 checks incl. My Stores merge/role/labels/
  switch authorization).

## 22. Card upfront, charge after trial (build 20261213e)

- [ ] Signup → onboarding plan step (FOUNDING40 prefilled) → payment step shows
  plan/interval, first-charge amount with coupon, "$0 today", trial end date and
  "cancel anytime before then" copy; no subscription exists before payment.
- [ ] Demo card `4242 4242 4242 4242` → trial `trialing`, Visa •••• 4242 on
  Billing, trial ~14 days, **zero invoices**; DB stores brand/last4/expiry only
  (no PAN/CVC anywhere).
- [ ] Decline card `4000 0000 0000 0002`, Luhn-invalid, expired and bad-CVC cards
  are rejected with a clear message and no trial/subscription is created.
- [ ] Cron `subscription_sync` before trial end charges nothing; after moving
  `trial_ends_at` into the past it charges once (paid invoice, status `active`,
  FOUNDING40 amount e.g. GROWTH monthly $17.99); running cron again creates no
  second invoice.
- [ ] Cancel during trial → status `canceled`, "card will not be charged"; cron
  after the would-be trial end creates no invoice and status stays `canceled`.
- [ ] Legacy no-card trial: dashboard banner + checklist item + Billing
  "Add payment method" → `/dashboard/billing/payment-method`; saving a card
  charges $0, keeps trial dates, shows amount/date of first charge.
- [ ] Billing page: card brand/last4/expiry, trial end, charge amount, update
  card, "Cancel trial — no charge" while trialing; plan change during trial
  charges nothing today.
- [ ] Stripe mode (test keys): onboarding payment redirects to Stripe Checkout
  with 14-day trial; webhook creates `trialing` subscription with card
  brand/last4 and no paid invoice; trial-end invoice webhook activates;
  setup-mode card update stores new brand/last4; cancel during trial deletes
  the Stripe subscription.
- [ ] Migration `004_payment_upfront.sql` runs twice on a pre-004 database;
  fresh `schema.sql` (58 tables) + `seed.sql` import clean;
  `php tests/run.php` green (187 checks incl. card validation, charge timing,
  cancel-before-trial, FOUNDING40 amounts, last4-only storage).

## 23. PayPal default provider, demo billing removed (build 20261213f)

- [ ] No demo billing anywhere: grep views for `4242` / “Demo billing” is clean;
  `/billing/demo-checkout` and the demo card form no longer exist.
- [ ] Without PayPal credentials: onboarding payment step + Billing show
  “PayPal checkout is being connected — please contact support” with merchant
  `vyomitsolutions@gmail.com`; no fake card form; Super Admin →
  `/admin/billing-config` lists missing `PAYPAL_CLIENT_ID/SECRET/WEBHOOK_ID`,
  mode, merchant email, webhook URL + events, and never shows secret values.
- [ ] With sandbox credentials (`PAYPAL_MODE=sandbox`): onboarding → “Pay with
  PayPal” → sandbox approval → return URL syncs `trialing` subscription with
  `payment_provider=paypal`, PayPal subscription id/status, trial ~14 days,
  **zero invoices**; Billing shows PayPal + merchant + next charge amount/date
  + manage-at-PayPal link.
- [ ] FOUNDING40 signup: PayPal plan has $0 14-day TRIAL cycle, discounted
  first REGULAR cycle (e.g. GROWTH monthly $17.99), then full-price cycles;
  founding seat claimed once even though return URL + ACTIVATED webhook both fire.
- [ ] Quarterly plan = 3 MONTH frequency, yearly = 1 YEAR; plan cache row in
  `paypal_plans` is reused on the second signup for the same variant.
- [ ] Cancel during trial → PayPal subscription cancelled via API, local
  status `canceled`, no charge/invoice ever; cancel after trial → access
  until period end.
- [ ] Webhooks: unsigned/unconfigured `POST /webhooks/paypal` rejected;
  verified `PAYMENT.SALE.COMPLETED` records one paid invoice and activates;
  replaying the same event id is a no-op (duplicate); `PAYMENT.FAILED` →
  `past_due` + 7-day grace; `CANCELLED` → `canceled`.
- [ ] Legacy `provider='demo'` subscription still finishes via cron at trial
  end and is labelled “Legacy demo” in Admin; cron never charges
  PayPal/Stripe trials (provider charges + webhook syncs, 3-day window).
- [ ] Stripe secondary: with Stripe keys, “Use a card via Stripe instead”
  works; `PAYMENT_PROVIDER=stripe` makes Stripe the onboarding checkout.
- [ ] Migration `005_paypal.sql` runs twice on a pre-005 database; fresh
  `schema.sql` (60 tables) + `seed.sql` import clean; `php tests/run.php`
  green (219 checks incl. PayPal payloads/founding/webhook mapping/mock API).
- [ ] Live check after adding real credentials: one live trial signup +
  cancel-in-trial, confirm no charge in the vyomitsolutions@gmail.com
  PayPal account and the webhook deliveries show 200 in developer.paypal.com.

## 24. Referral bonuses 6mo/1mo (build 20261213g)
- [ ] Referred signup via `/r/{code}`: onboarding plan + payment steps show
  “Referral bonus: 1 month free”, 44-day trial, first-charge date = +44d;
  PayPal plan provisioned with `trial_days=44` (Stripe `trial_period_days=44`);
  ledger rows: referrer `pending-payment` (6 mo), referred `applied` (1 mo)
  once trial syncs; Billing + Referrals show “You joined via referral”.
- [ ] Referrer bonus does NOT earn at signup, during trial, or on a $0 trial
  invoice; earns exactly 6 months on the referred first package payment
  (PayPal SALE.COMPLETED / Stripe invoice.paid > $0); webhook replay and
  renewal payments do not double-earn; balance cache = 6.
- [ ] Dashboard → Referrals tracking: clicks/signups/paid conversions,
  ledger table (signup, first payment date/amount, status, months left,
  expiry), free-month history; pricing page referral section + terms.
- [ ] Cron `referral_bonuses` at renewal (period end ≤ 2 days): applies
  1 month → $0 invoice, period +1 month, balance decrements, application
  history row; rerunning cron does not double-apply the same period.
  Stripe: customer-balance credit = monthly price. PayPal: admin alert
  audit-logged (manual refund/skip — no PayPal billing-date API).
- [ ] Expiry: earned credits older than 24 months → `expired`, balance 0.
  Revoke: referred cancel/refund within 30 days of first payment revokes
  unapplied months; trial cancel revokes pending row; after 30 days no revoke.
- [ ] Super Admin → Referral bonuses: totals, all ledger rows, adjust +/-
  months, revoke, apply-now — each audit-logged.
- [ ] Migration `006_referral_bonus.sql` + `006_seed_demo.sql` run twice;
  pre-006 DB backfills legacy `referral_credits` (1-month rows) and pending
  rows; fresh `schema.sql` (62 tables) + `seed.sql` import clean;
  `php tests/run.php` green (234 checks incl. referral bonus rules).

## 25. Win-back sequence (build 20261213l)
- [ ] Migration `007_winback_sequence.sql` + `007_seed_demo.sql` run twice
  (idempotent); fresh `schema.sql` (66 tables) + `seed.sql` import clean;
  Scoop win-back settings enabled with sample active (Harper, Day 5) +
  returned (Leo, Day 5 B attributed) enrollments on the tracking dashboard.
- [ ] Dashboard → Automations → Win-back (GROWTH+; LITE redirected to
  upgrade): save settings (trigger 21/30/45 only, discount %, menu items,
  add-on, quiet hours, A/B toggle); previews render all steps + variants +
  welcome-back with sample data.
- [ ] Cron `winback`: quiet customer (last visit ≥ trigger, active card)
  enrolled once; Day 0/2/5/10/15/21/25/30 steps send on schedule via
  sms/email queues (demo-logged without Twilio/SMTP); Day 5 A opens
  per-customer double-stamp window, B adds 1 stamp; Day 15 bonus stamp via
  loyalty engine (card/reward logic, not a visit); Day 21 code `WB-XXXXXX`
  +7d expiry reused on Day 25; Day 30 marks lapsed.
- [ ] Return mid-sequence (staff stamp, reward redemption, promo redeem):
  enrollment `returned`, no further steps, 7-day double-stamp window,
  welcome-back message, return attributed to last step ≤7d; lapsed flag
  cleared on return.
- [ ] Quiet hours: SMS step due 20:00 local defers to next 11:00 customer
  local time (not skipped); 48h cap: campaign/automation/win-back message
  within 48h defers the step to cap end; welcome-back exempt from cap.
- [ ] Consent: no `sms_consent` / opted-out customers get no SMS (step
  logged `skipped_*`, offer still applied); inbound STOP to
  `/webhooks/sms/inbound` sets `sms_opt_out` + closes enrollment
  `opted_out`; HELP queues help text; bad Twilio signature rejected when
  `TWILIO_AUTH_TOKEN` set. Email has unsubscribe link + List-Unsubscribe.
- [ ] Promo redeem (owner + `/staff/promo`): lookup shows customer/expiry/
  card progress; discount and early-reward paths each consume the code
  once; expired/reused/other-business codes rejected; early reward when
  >2 stamps short is refused without consuming the code.
- [ ] Lapsed: excluded from normal campaigns + automations; birthday and
  seasonal campaigns (max 1/30d) still reach them.
- [ ] `php tests/run.php` green (win-back templates/schedule/quiet-hours/
  cap/A/B/promo/lapsed/trigger checks; 202 routes).

## Review Phases 2–4 (20261220b, migration 012 — after 011)

- [ ] `/review/{slug}` logged out: Google and private feedback side by side
  for every rating; per-location page points at that location's listing;
  unknown/inactive slug 404s cleanly; feedback POST rate-limited, low
  rating alerts owner without promising it stays private.
- [ ] Dashboard → Review QR & materials: poster + PDF render with branding,
  QR opens the right (location) page, source tags differ for QR/NFC/receipt.
- [ ] Scan, then join (web and SMS fast join): one `review_joins` row, copy
  says "joined after the review page", never "reviewed".
- [ ] Reviews & feedback: analytics by trigger/source/location, mark handled
  records who/when, CSV export scoped to this business only.
- [ ] NFC & listing snapshots: manual snapshot validates (0 reviews = no
  rating, no future dates), delete works, "Fetch now" without
  `GOOGLE_PLACES_API_KEY` explains manual-only; with a Places API (New) key
  it fetches rating+count, throttles within the hour, and cron refreshes at
  most weekly per listing.
- [ ] API: POST review-requests needs staff scope, respects cooldown/owner
  switch with a suppression reason, Idempotency-Key replay returns the
  original; GET review-stats aggregates only. MCP tools/list shows eight
  tools including `get_review_stats`. Webhooks fire review/feedback events
  without contact details or comment text.
- [ ] `/google-maps` describes posters/NFC/snapshots as built and native
  Wallet passes as still demo signing.

## REVIEWS plan (20261220e, migration 015 — after 014)

- [ ] Demo shop only, never a real store: put a temporary demo business on
  REVIEWS and check the dashboard opens on asks/clicks/notes/alerts, with
  one locked stamp-card section and no stamp widgets.
- [ ] Every locked area refuses on the server (programs, customers + CSV,
  rewards, staff, campaigns, automations, win-back, referrals, tiers, API
  keys, webhooks, `/staff`), and staff get a plain 403 rather than billing.
- [ ] Public: `/b/{slug}` lands on the review page; join, fast join and
  collect show graceful copy and create no member, stamp or SMS code. The
  review page shows no stamp-card invite to customers, and the owner-only
  upgrade box only to the owner.
- [ ] Review areas all work: materials, poster PDF, NFC, snapshots, alerts,
  analytics with the anonymous CSV (no names in the file).
- [ ] Second location prompts an upgrade, including reactivating an
  inactive one. Downgrade a demo loyalty shop and upgrade it back: cards,
  customers, stamps, rewards, keys and webhooks return as they were.
- [ ] `/pricing`, `/google-reviews`, `/compare/tapfive`, homepage, features
  (still 94), FAQ and sitemap agree on $24.99 / $67.99 / $249.90 and on
  monitoring not being live yet.
- [ ] Admin: `/admin` breakdown and `/admin/reviews` (filters, CSV, plan
  moves, Places/AI counters); business detail shows reviews usage for any
  plan. Non-admins can't open any of it.
- [ ] First real REVIEWS checkout creates that interval's Stripe price once;
  check the Stripe dashboard and `plans.stripe_price_*` afterwards.

## Physical review kits (20261220g, migration 017 — after 016)

- [ ] Demo shop only, never a real store, and no real card anywhere: kits are
  order requests while `REVIEW_KITS_STRIPE_ENABLED` is off, so there should
  be no payment button to find.
- [ ] `/review-kits` shows six DB-priced products with labelled mockups, no
  delivery dates, stock, free-shipping or guarantee claims, and it's in the
  sitemap, nav and footer. Change a price in `/admin/review-kit-products`
  and watch the public page follow.
- [ ] As a demo owner (try LITE as well as REVIEWS): pick a location and
  pieces, submit, submit the same form again — one order, not two. The
  confirmation email and the admin heads-up both arrive, and neither claims
  a charge. Staff get 403.
- [ ] A shop with no Google listing can still request; the order is flagged
  and the programming sheet says NOT READY in red.
- [ ] Admin: confirming without shipping is refused; shipping without a
  carrier and tracking is refused; nothing moves backwards. Each move
  emails the customer, and internal notes never appear in those emails or
  on the customer's page.
- [ ] Programming sheet: every piece lists its exact `?src=kit_nfc` address
  and a scannable `?src=kit_qr` QR, bundles expanded. Scan one QR with a
  phone — it should open the demo shop's review page, and the tap should
  show up as "Review kit tap" in analytics.
- [ ] Requests stay out of revenue in `/admin/review-kits` until an order is
  paid. Rerun migration 017 after editing a price: the edit survives.
- [ ] Stripe stays off until the checklist in `docs/review-kits-fulfillment.md`
  is done. If you test it, use test keys and a demo shop, and confirm a kit
  payment and refund leave the subscription, invoices and referral ledger
  untouched.

## Build 20261220h (no migration — after 017)

- [ ] Demo REVIEWS shop only: request a kit, land on the order page, press
  Back so the form re-renders, submit the identical form again. It must
  return the same SGK order number with the "already in" message — one
  order in the list, one confirmation email, no twin. Then change a
  quantity and submit: that is a real second order. Cancel both test
  orders afterwards.
- [ ] `/review-kits` plays the 30-second video only when pressed (no
  autoplay), poster shows first, captions are readable, transcript opens.
- [ ] Demo REVIEWS shop with no logo: Branding offers a logo upload (and
  no colour/domain fields); save a demo logo, re-download the starter-kit
  PDF, and the counter card and poster carry it. A LITE shop still sees
  the PREMIUM branding message instead.
- [ ] `/version.json` shows 20261220h.
