-- LoyaltyStamp migration 004: card upfront, charge after trial
-- (build 20261213e).
-- IDEMPOTENT: safe to run more than once on MySQL 8 / MariaDB 10.4+.
-- Stores ONLY card brand + last4 + expiry (never PAN/CVC). Stripe mode
-- stores the Stripe payment-method id; the card itself lives at Stripe.
-- Deploy order: backup DB -> this migration -> patch zip (never overwrite .env).
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS payment_methods (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  subscription_id INT UNSIGNED NULL,
  provider ENUM('demo','stripe') NOT NULL DEFAULT 'demo',
  stripe_payment_method_id VARCHAR(120) NULL,
  stripe_customer_id VARCHAR(120) NULL,
  brand VARCHAR(40) NULL,
  last4 CHAR(4) NULL,
  exp_month TINYINT UNSIGNED NULL,
  exp_year SMALLINT UNSIGNED NULL,
  is_default TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_pm_business (business_id, is_default),
  INDEX idx_pm_subscription (subscription_id),
  INDEX idx_pm_stripe (stripe_payment_method_id),
  CONSTRAINT fk_pm_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_pm_subscription FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='payment_method_id');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN payment_method_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='card_brand');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN card_brand VARCHAR(40) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='card_last4');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN card_last4 CHAR(4) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='card_exp_month');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN card_exp_month TINYINT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='card_exp_year');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN card_exp_year SMALLINT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='stripe_payment_method_id');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN stripe_payment_method_id VARCHAR(120) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='trial_charge_amount');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN trial_charge_amount DECIMAL(10,2) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='coupon_code');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN coupon_code VARCHAR(60) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Trial-ending reminder copy now states the card on file will be charged
-- (only rewrites the seeded default text, never admin-customised copy).
UPDATE email_templates
SET body_html = '<p>Hi {{name}},</p><p>Your trial for <strong>{{business}}</strong> ends on {{trial_end}}. The card you added at signup will be charged then — cancel before {{trial_end}} in <a href="{{billing_url}}">Billing</a> and you will not be charged.</p>'
WHERE slug = 'trial_ending'
  AND body_html LIKE '%Choose a plan%to keep stamping%';

UPDATE email_templates
SET body_html = '<p>Hi {{name}},</p><p>Your trial ends in 2 days. The card you added at signup will be charged then and nothing pauses — or cancel before then in <a href="{{billing_url}}">Billing</a> and you will not be charged.</p>'
WHERE slug = 'drip_day_12' AND body_html LIKE '%pick a plan before your trial ends%';

UPDATE email_templates
SET body_html = '<p>Hi {{name}},</p><p>Today is the last day of your trial. Your card on file will be charged as the trial ends — cancel now in <a href="{{billing_url}}">Billing</a> if you do not want to continue, and you will not be charged.</p>'
WHERE slug = 'drip_day_14' AND body_html LIKE '%Subscribe now to keep collecting%';
