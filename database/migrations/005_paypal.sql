-- LoyaltyStamp migration 005: PayPal Subscriptions as default provider,
-- demo billing removed (build 20261213f).
-- IDEMPOTENT: safe to run more than once on MySQL 8 / MariaDB 10.4+.
-- Existing demo subscriptions are grandfathered as provider='demo';
-- no new demo subscriptions can be created.
-- Deploy order: backup DB -> this migration -> patch zip (never overwrite .env).
SET NAMES utf8mb4;

-- Cached PayPal billing plans (plan x interval x coupon x trial length).
CREATE TABLE IF NOT EXISTS paypal_plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  billing_interval ENUM('monthly','quarterly','yearly') NOT NULL DEFAULT 'monthly',
  coupon_code VARCHAR(60) NOT NULL DEFAULT '',
  trial_days INT NOT NULL DEFAULT 14,
  paypal_product_id VARCHAR(64) NULL,
  paypal_plan_id VARCHAR(64) NOT NULL,
  regular_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  first_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_paypal_plan_variant (plan_id, billing_interval, coupon_code, trial_days),
  INDEX idx_paypal_plans_paypal_id (paypal_plan_id),
  CONSTRAINT fk_paypal_plans_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Webhook idempotency ledger: one row per PayPal event id processed.
CREATE TABLE IF NOT EXISTS paypal_webhook_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id VARCHAR(128) NOT NULL,
  event_type VARCHAR(128) NOT NULL,
  paypal_subscription_id VARCHAR(64) NULL,
  payload_json MEDIUMTEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_paypal_event (event_id),
  INDEX idx_paypal_events_sub (paypal_subscription_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='payment_provider');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN payment_provider ENUM(''paypal'',''stripe'',''demo'') NOT NULL DEFAULT ''paypal''', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='paypal_subscription_id');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN paypal_subscription_id VARCHAR(64) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='paypal_status');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN paypal_status VARCHAR(40) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND INDEX_NAME='idx_subs_paypal');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD INDEX idx_subs_paypal (paypal_subscription_id)', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='payment_methods' AND COLUMN_NAME='paypal_subscription_id');
SET @s := IF(@c=0, 'ALTER TABLE payment_methods ADD COLUMN paypal_subscription_id VARCHAR(64) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='invoices' AND COLUMN_NAME='paypal_sale_id');
SET @s := IF(@c=0, 'ALTER TABLE invoices ADD COLUMN paypal_sale_id VARCHAR(64) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='invoices' AND INDEX_NAME='uq_invoices_paypal_sale');
SET @s := IF(@c=0, 'ALTER TABLE invoices ADD UNIQUE KEY uq_invoices_paypal_sale (paypal_sale_id)', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Provider enums gain 'paypal' (repeatable MODIFY).
ALTER TABLE payment_methods
  MODIFY COLUMN provider ENUM('paypal','stripe','demo') NOT NULL DEFAULT 'paypal';

-- Backfill provider for rows created before this migration. Only touches
-- rows still at the new default with clear legacy markers, so re-running
-- never reclassifies a real PayPal subscription.
UPDATE subscriptions
SET payment_provider = 'demo'
WHERE payment_provider = 'paypal'
  AND paypal_subscription_id IS NULL
  AND stripe_subscription_id LIKE 'sub_demo_%';

UPDATE subscriptions
SET payment_provider = 'stripe'
WHERE payment_provider = 'paypal'
  AND paypal_subscription_id IS NULL
  AND stripe_subscription_id IS NOT NULL
  AND stripe_subscription_id NOT LIKE 'sub_demo_%';
