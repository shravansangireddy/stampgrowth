-- StampGrowth migration 018: in-place Stripe plan changes (20261220j)
-- IDEMPOTENT: column adds are guarded, table is CREATE IF NOT EXISTS.
--
-- Downgrades take effect next billing cycle (the site's copy). The Stripe
-- price is switched immediately with proration_behavior=none, so Stripe
-- itself invoices the new price at period end; these pending_* columns
-- hold the local plan/features on the old plan until that date, when
-- cron (or a webhook) flips them. Upgrades need no pending state.
--
-- stripe_duplicate_subscriptions is the webhook safety net: if a second
-- different Stripe subscription ever appears for a business that already
-- has a live one, it is recorded here for admin instead of silently
-- overwriting the local row (and never auto-cancelled — cancelling the
-- wrong one could kill the subscription that is actually paying).

SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='pending_plan_id');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN pending_plan_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='pending_billing_interval');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN pending_billing_interval VARCHAR(20) NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='pending_effective_at');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN pending_effective_at DATETIME NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

CREATE TABLE IF NOT EXISTS stripe_duplicate_subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  existing_stripe_subscription_id VARCHAR(120) NULL,
  duplicate_stripe_subscription_id VARCHAR(120) NOT NULL,
  source VARCHAR(60) NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'needs_review',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_duplicate_sub (duplicate_stripe_subscription_id),
  INDEX idx_dup_business (business_id),
  CONSTRAINT fk_dup_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
