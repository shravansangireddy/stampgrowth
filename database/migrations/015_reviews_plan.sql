-- StampGrowth migration 015: the REVIEWS plan (build 20261220e)
-- IDEMPOTENT: INSERT IGNORE throughout, keyed on slug rather than plan id,
-- so running it twice changes nothing and re-running it later won't reset
-- a price or a feature flag an admin has since edited. No schema changes:
-- plans and plan_features already carry everything a fourth plan needs.
--
-- REVIEWS is reviews only, for one location. It includes the review depth
-- GROWTH has — public review page, QR posters and cards, NFC tag
-- instructions, private feedback, review analytics with CSV, manual
-- listing snapshots, the interim Places count alerts, and Business Profile
-- monitoring with replies and 50 AI drafts a month once Google approves us
-- and the keys are in place. It includes none of the loyalty product: no
-- stamp cards, customers, wallet, campaigns, win-back, automations,
-- referrals, tiers, staff counter, or API/webhooks/MCP. The server refuses
-- those routes (PlanAccessService); hiding nav items was never the gate.
--
-- Prices follow the pattern already in the code, not a new one:
--   monthly   24.99  (the price the owner chose)
--   quarterly 67.99  CardDesignService::quarterlyPrice(24.99), which is
--                    floor(24.99 x 3 x 0.9) + 0.99, the same "save 10%"
--                    rounding that gives 26.99 / 80.99 / 215.99
--   yearly    249.90 ten monthly payments, as 99.90 / 299.90 / 799.90 are
-- sort_order 4 keeps the three loyalty plans together everywhere they are
-- listed; UpgradePromptService knows REVIEWS isn't a rung on that ladder,
-- so sorting last never makes it "the top plan". max_sellers 0 because
-- there is no counter app to give anyone a login for.
--
-- The three new keys also land on the existing plans. loyalty_program is
-- what lets the router ask "does this shop run a stamp card?" in one place.
-- review_analytics takes the review breakdowns and CSV out of
-- advanced_stats, which also guards customer exports and cohorts — sharing
-- that flag would have handed a reviews-only shop a customer list.
-- PlanService carries code defaults for exactly these keys, so deploying
-- the code before this file runs can't lock existing shops out.
--
-- Downgrading to REVIEWS deletes nothing here or anywhere else. Cards,
-- customers, stamps, rewards, API keys and webhooks stay in their tables,
-- paused, and an upgrade brings them back as they were.

SET NAMES utf8mb4;

INSERT IGNORE INTO plans
  (name, slug, description, price_monthly, price_quarterly, price_yearly,
   max_locations, max_sellers, sort_order, is_active)
VALUES
  ('REVIEWS', 'reviews',
   'Google reviews only, for one location: review QR and posters, private feedback, alerts, monitoring and AI reply drafts. No stamp card.',
   24.99, 67.99, 249.90, 1, 0, 4, 1);

-- The whole REVIEWS matrix, zeros included. A missing row and a row that
-- says 0 look the same to hasFeature(), but only one of them shows an admin
-- what the plan deliberately leaves out.
INSERT IGNORE INTO plan_features (plan_id, feature_key, feature_value, label)
  SELECT p.id, 'loyalty_program', '0', 'Digital stamp cards & loyalty programs' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'review_collection', '1', 'Google review QR, posters, NFC & private feedback' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'review_analytics', '1', 'Review analytics, breakdowns & CSV export' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'unlimited_stamps', '0', 'Unlimited stamps' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'basic_stats', '0', 'Basic statistics' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'notifications', '0', 'Customer notifications' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'program_changes', '0', 'Program changes' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'google_maps', '1', 'Google Maps listing link' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'role_control', '0', 'User role control' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'advanced_stats', '0', 'Advanced statistics' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'email_campaigns', '0', 'Email campaigns' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'geofence', '0', 'Nearby-customer notifications (geofence)' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'priority_support', '0', 'Priority support' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'api_access', '0', 'REST API access' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'custom_branding', '0', 'Custom branding (logo, colors, custom domain)' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'automations', '0', 'Automation rules engine' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'retention_dashboard', '0', 'Retention dashboard' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'review_alerts', '1', 'Review alerts inbox (Google listing monitoring)' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'review_monitoring', '1', 'Google review monitoring (Business Profile sync, replies)' FROM plans p WHERE p.slug='reviews'
  UNION ALL
  SELECT p.id, 'ai_reply_drafts', '50', 'AI reply drafts per month' FROM plans p WHERE p.slug='reviews';

-- Existing plans: everyone keeps what they had, spelled out.
INSERT IGNORE INTO plan_features (plan_id, feature_key, feature_value, label)
SELECT p.id, 'loyalty_program', '1', 'Digital stamp cards & loyalty programs'
  FROM plans p WHERE p.slug IN ('lite','growth','premium');

INSERT IGNORE INTO plan_features (plan_id, feature_key, feature_value, label)
SELECT p.id, 'review_collection', '1', 'Google review QR, posters, NFC & private feedback'
  FROM plans p WHERE p.slug IN ('lite','growth','premium');

-- Same split advanced_stats had: LITE keeps the basic numbers, GROWTH and
-- PREMIUM keep the breakdowns and the CSV they already had.
INSERT IGNORE INTO plan_features (plan_id, feature_key, feature_value, label)
SELECT p.id, 'review_analytics',
       CASE p.slug WHEN 'lite' THEN '0' WHEN 'growth' THEN '1' WHEN 'premium' THEN '1' END,
       'Review analytics, breakdowns & CSV export'
  FROM plans p WHERE p.slug IN ('lite','growth','premium');

-- Admin tracking (same build). Subscriptions are updated in place when a
-- shop changes plan, so before this table there was no way at all to answer
-- "how many REVIEWS shops moved to GROWTH?" — the previous plan simply
-- wasn't anywhere. Rows start the day this ships; the admin page says so
-- instead of implying a quiet history.
CREATE TABLE IF NOT EXISTS subscription_plan_changes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  from_plan_id INT UNSIGNED NULL,
  to_plan_id INT UNSIGNED NOT NULL,
  -- Slugs copied in, so renaming or retiring a plan can't rewrite history.
  from_slug VARCHAR(60) NULL,
  to_slug VARCHAR(60) NOT NULL DEFAULT '',
  change_type VARCHAR(40) NOT NULL,
  billing_interval VARCHAR(20) NULL,
  source VARCHAR(40) NOT NULL DEFAULT 'billing',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_planchange_business (business_id, created_at),
  INDEX idx_planchange_type (change_type, created_at),
  CONSTRAINT fk_planchange_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row a day per external review API: how many calls went out and how
-- many failed. Counts only — no Place IDs, no keys, no response bodies.
-- This is what lets the admin see Places cost exposure before a bill does.
CREATE TABLE IF NOT EXISTS review_api_usage (
  day DATE NOT NULL,
  api VARCHAR(40) NOT NULL,
  calls INT NOT NULL DEFAULT 0,
  failures INT NOT NULL DEFAULT 0,
  PRIMARY KEY (day, api)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
