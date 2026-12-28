# Stripe plan changes (20261220i safeguard, 20261220j in-place)

Policy is the site's copy: upgrades immediate, downgrades next cycle.

- **20261220i (safeguard):** a business with a live Stripe subscription
  (trialing/active/past_due, real `sub_…` id) cannot open a new
  subscription Checkout — Stripe or PayPal. Same plan+interval is a
  no-op message; a different pick gets "contact support, nothing
  charged". First signups, local-only trials and demo rows are
  unaffected. `StripeService::checkoutUrl()` enforces this itself.
- **20261220j (fix):** Billing plan picks on a live Stripe subscription
  update the existing subscription's item price in place
  (`PlanChangeService::changePlan`). Upgrade: proration invoiced
  immediately (`always_invoice`), local plan synced at once; during
  trial nothing charges and `trial_end` is preserved exactly.
  Downgrade: price switched with `proration_behavior=none` so Stripe
  invoices the new price at period end; local plan/features stay until
  `pending_effective_at`, flipped by cron/webhook. Re-picking the
  current plan cancels a scheduled downgrade. Discounts are never
  touched, so FOUNDING40/referral coupons stay and no seat re-claims.
- **Webhook safety net:** a second different Stripe subscription for a
  business with a live one is recorded in
  `stripe_duplicate_subscriptions`, audited, and shown in admin — never
  silently overwritten and never auto-cancelled (we can't prove which
  one is paying; a human cancels the wrong one in Stripe).
- Checkout Sessions and Stripe customers are idempotency-keyed /
  searched before minting; onboarding and My Stores guard
  back-resubmit duplicates.

Deploy: i first (no migration), then migration 018, then j.
First real plan change is the live proof — watch Stripe + admin.
