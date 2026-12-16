-- LoyaltyStamp migration 007: 30-day win-back sequence (build 20261213l).
-- Win-back settings/enrollments/messages, one-time promo codes, lapsed
-- flag, SMS opt-out + customer timezone, per-customer double-stamp
-- window, seasonal campaign flag, email List-Unsubscribe storage.
-- IDEMPOTENT: safe to run more than once on MySQL 8 / MariaDB 10.4+.
-- Deploy order: backup DB -> this migration -> 007_seed_demo.sql (demo
-- only) -> patch zip (never overwrite .env).
SET NAMES utf8mb4;

-- Owner settings, one row per business. Disabled by default: owners
-- opt in from Dashboard -> Automations -> Win-back (GROWTH+).
CREATE TABLE IF NOT EXISTS winback_settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL UNIQUE,
  is_enabled TINYINT(1) NOT NULL DEFAULT 0,
  trigger_days INT NOT NULL DEFAULT 30,
  discount_percent INT NOT NULL DEFAULT 20,
  addon_text VARCHAR(120) NOT NULL DEFAULT 'topping',
  menu_item_1 VARCHAR(160) NOT NULL DEFAULT 'a new seasonal special',
  menu_item_2 VARCHAR(160) NOT NULL DEFAULT 'a customer favourite',
  quiet_start_hour TINYINT NOT NULL DEFAULT 11,
  quiet_end_hour TINYINT NOT NULL DEFAULT 19,
  ab_enabled TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_winback_settings_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per sequence run for a customer. current_step is the last
-- completed step day (-1 = none yet); next_step_at drives cron.
CREATE TABLE IF NOT EXISTS winback_enrollments (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  card_id INT UNSIGNED NULL,
  enrolled_at DATETIME NOT NULL,
  last_visit_at DATETIME NULL,
  current_step INT NOT NULL DEFAULT -1,
  status ENUM('active','returned','lapsed','completed','opted_out') NOT NULL DEFAULT 'active',
  variant_day5 ENUM('A','B') NOT NULL DEFAULT 'A',
  variant_day21 ENUM('A','B') NOT NULL DEFAULT 'A',
  promo_code_id BIGINT UNSIGNED NULL,
  returned_at DATETIME NULL,
  next_step_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_winback_due (status, next_step_at),
  INDEX idx_winback_business_customer (business_id, customer_id, status),
  CONSTRAINT fk_winback_enroll_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_winback_enroll_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_winback_enroll_card FOREIGN KEY (card_id) REFERENCES cards(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per step attempt (step_day -1 = welcome-back). sent_at is set
-- only when the message was actually queued/sent (demo included);
-- returned_within_7d marks the step a return was attributed to.
CREATE TABLE IF NOT EXISTS winback_messages (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  enrollment_id BIGINT UNSIGNED NOT NULL,
  step_day INT NOT NULL,
  channel ENUM('sms','email','push') NOT NULL,
  variant ENUM('A','B') NOT NULL DEFAULT 'A',
  status ENUM('queued','sent','demo','skipped_opt_out','skipped_no_consent','failed') NOT NULL DEFAULT 'queued',
  sent_at DATETIME NULL,
  returned_within_7d TINYINT(1) NOT NULL DEFAULT 0,
  body VARCHAR(1000) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_winback_message_step (enrollment_id, step_day, channel),
  INDEX idx_winback_msg_step (step_day, variant),
  CONSTRAINT fk_winback_msg_enrollment FOREIGN KEY (enrollment_id) REFERENCES winback_enrollments(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One-time promo codes (win-back Day21: type 'early_reward' carrying
-- both options - reward 2 stamps early OR discount_percent off).
CREATE TABLE IF NOT EXISTS promo_codes (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  enrollment_id BIGINT UNSIGNED NULL,
  code VARCHAR(20) NOT NULL UNIQUE,
  type ENUM('discount','early_reward') NOT NULL DEFAULT 'discount',
  discount_percent INT NOT NULL DEFAULT 0,
  status ENUM('active','redeemed','expired','revoked') NOT NULL DEFAULT 'active',
  expires_at DATETIME NULL,
  redeemed_at DATETIME NULL,
  redeemed_by INT UNSIGNED NULL,
  redeemed_as ENUM('discount','early_reward') NULL,
  reward_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_promo_business_status (business_id, status),
  INDEX idx_promo_customer (business_id, customer_id),
  CONSTRAINT fk_promo_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_promo_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_promo_enrollment FOREIGN KEY (enrollment_id) REFERENCES winback_enrollments(id) ON DELETE SET NULL,
  CONSTRAINT fk_promo_redeemed_by FOREIGN KEY (redeemed_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_promo_reward FOREIGN KEY (reward_id) REFERENCES rewards(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Lapsed flag (per business membership; customers.lapsed_at is added
-- for schema compatibility but business_customers is authoritative -
-- a customer can be lapsed at one shop and active at another).
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='business_customers' AND COLUMN_NAME='lapsed_at');
SET @s := IF(@c=0, 'ALTER TABLE business_customers ADD COLUMN lapsed_at DATETIME NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='lapsed_at');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN lapsed_at DATETIME NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Per-customer double-stamp window (Day5 variant A + welcome-back).
-- businesses.double_stamp_until remains the shop-wide automation window.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='business_customers' AND COLUMN_NAME='double_stamp_until');
SET @s := IF(@c=0, 'ALTER TABLE business_customers ADD COLUMN double_stamp_until DATETIME NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- SMS opt-out (inbound STOP) + customer timezone for quiet hours.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='sms_opt_out');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN sms_opt_out TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='timezone');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN timezone VARCHAR(60) NULL', 'SELECT 1');
PREPARE stmt FROM @s; DEALLOCATE PREPARE stmt;

-- Seasonal campaigns may still reach lapsed customers (max 1/30 days).
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='campaigns' AND COLUMN_NAME='is_seasonal');
SET @s := IF(@c=0, 'ALTER TABLE campaigns ADD COLUMN is_seasonal TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Campaign recipient timestamps feed the 48h frequency cap.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='campaign_recipients' AND COLUMN_NAME='created_at');
SET @s := IF(@c=0, 'ALTER TABLE campaign_recipients ADD COLUMN created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- List-Unsubscribe header value carried through the email queue.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='email_queue' AND COLUMN_NAME='list_unsubscribe');
SET @s := IF(@c=0, 'ALTER TABLE email_queue ADD COLUMN list_unsubscribe VARCHAR(500) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
