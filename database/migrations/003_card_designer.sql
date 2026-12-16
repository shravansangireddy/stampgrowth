-- LoyaltyStamp migration 003: card designer, QR styles, quarterly billing,
-- milestone push notifications (build 20261213c).
-- IDEMPOTENT: safe to run more than once on MySQL 8 / MariaDB 10.4+.
-- Design choice: dedicated businesses.card_* / qr_* columns (queryable and
-- validated in CardDesignService) rather than a single JSON blob.
-- Deploy order: backup DB -> this migration -> 003_seed_demo.sql -> patch zip
-- (never overwrite .env).
SET NAMES utf8mb4;


SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='card_template');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN card_template VARCHAR(40) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='card_bg_color');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN card_bg_color VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='card_stamp_color');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN card_stamp_color VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='card_reward_color');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN card_reward_color VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='card_text_color');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN card_text_color VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='card_stamp_icon');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN card_stamp_icon VARCHAR(40) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='card_reward_icon');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN card_reward_icon VARCHAR(40) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='card_header_image');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN card_header_image VARCHAR(255) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='qr_style');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN qr_style VARCHAR(40) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='qr_color');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN qr_color VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='qr_bg_color');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN qr_bg_color VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='qr_center_logo');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN qr_center_logo TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='plans' AND COLUMN_NAME='price_quarterly');
SET @s := IF(@c=0, 'ALTER TABLE plans ADD COLUMN price_quarterly DECIMAL(10,2) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='plans' AND COLUMN_NAME='stripe_price_quarterly');
SET @s := IF(@c=0, 'ALTER TABLE plans ADD COLUMN stripe_price_quarterly VARCHAR(120) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='loyalty_programs' AND COLUMN_NAME='milestone_push_enabled');
SET @s := IF(@c=0, 'ALTER TABLE loyalty_programs ADD COLUMN milestone_push_enabled TINYINT(1) NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Quarterly billing interval on subscriptions (repeatable enum widening).
ALTER TABLE subscriptions MODIFY billing_interval ENUM('monthly','quarterly','yearly') NOT NULL DEFAULT 'monthly';

-- Milestone notification log: one row per card + milestone (dedupe).
CREATE TABLE IF NOT EXISTS milestone_notifications (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  card_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NULL,
  milestone VARCHAR(40) NOT NULL,
  channel VARCHAR(120) NOT NULL DEFAULT '',
  delivery_status VARCHAR(255) NOT NULL DEFAULT 'pending',
  dedupe_key VARCHAR(120) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_milestone_business (business_id, created_at),
  INDEX idx_milestone_card (card_id),
  CONSTRAINT fk_milestone_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_milestone_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_milestone_card FOREIGN KEY (card_id) REFERENCES cards(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Quarterly prices: monthly x 3 minus 10%, rounded to .99
-- (LITE 26.99, GROWTH 80.99, PREMIUM 215.99). Only fills missing values so
-- admin edits are never overwritten on re-run.
UPDATE plans SET price_quarterly = FLOOR(price_monthly * 3 * 0.9) + 0.99
WHERE price_quarterly IS NULL OR price_quarterly = 0;
