-- LoyaltyStamp migration 002: growth features (build 20261213b)
-- IDEMPOTENT: safe to run more than once on MySQL 8 / MariaDB 10.4+.
-- New tables use CREATE TABLE IF NOT EXISTS; new columns are added only
-- when missing (information_schema guard + prepared statement).
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='referral_code');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN referral_code VARCHAR(40) NULL UNIQUE', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='referred_by_business_id');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN referred_by_business_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='google_review_url');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN google_review_url VARCHAR(500) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='avg_order_value');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN avg_order_value DECIMAL(10,2) NOT NULL DEFAULT 12.00', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='double_stamp_until');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN double_stamp_until DATETIME NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='referral_bonus_stamps');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN referral_bonus_stamps INT NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='poster_downloaded_at');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN poster_downloaded_at DATETIME NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='referral_code');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN referral_code VARCHAR(40) NULL UNIQUE', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='referred_by_customer_id');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN referred_by_customer_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='sms_consent');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN sms_consent TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='geofence_consent');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN geofence_consent TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='business_customers' AND COLUMN_NAME='referred_by_customer_id');
SET @s := IF(@c=0, 'ALTER TABLE business_customers ADD COLUMN referred_by_customer_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='coupons' AND COLUMN_NAME='is_founding');
SET @s := IF(@c=0, 'ALTER TABLE coupons ADD COLUMN is_founding TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='coupons' AND COLUMN_NAME='founding_label');
SET @s := IF(@c=0, 'ALTER TABLE coupons ADD COLUMN founding_label VARCHAR(160) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='locations' AND COLUMN_NAME='google_review_url');
SET @s := IF(@c=0, 'ALTER TABLE locations ADD COLUMN google_review_url VARCHAR(500) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Widen enums (MODIFY is naturally idempotent).
ALTER TABLE otp_codes MODIFY purpose ENUM('login','magic_link','sms_join') NOT NULL DEFAULT 'login';
ALTER TABLE stamps MODIFY source ENUM('scan','search','location_qr','manual','api','welcome','birthday','referral','automation','tier_bonus') NOT NULL DEFAULT 'search';

CREATE TABLE IF NOT EXISTS niche_pages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL UNIQUE,
  title VARCHAR(160) NOT NULL,
  headline VARCHAR(255) NOT NULL,
  subheadline VARCHAR(500) NULL,
  copy_html MEDIUMTEXT NULL,
  image_url VARCHAR(500) NULL,
  testimonial_name VARCHAR(120) NULL,
  testimonial_business VARCHAR(160) NULL,
  testimonial_quote VARCHAR(1000) NULL,
  cta_text VARCHAR(120) NOT NULL DEFAULT 'Start your free trial',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS referral_clicks (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  referral_code VARCHAR(40) NOT NULL,
  ip VARCHAR(45) NULL, device VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_refclick_business (business_id, created_at),
  CONSTRAINT fk_refclick_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS referral_credits (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  referrer_business_id INT UNSIGNED NOT NULL,
  referred_business_id INT UNSIGNED NOT NULL UNIQUE,
  amount DECIMAL(10,2) NOT NULL,
  currency VARCHAR(10) NOT NULL DEFAULT 'USD',
  status ENUM('earned','applied','stripe_applied','failed') NOT NULL DEFAULT 'earned',
  stripe_balance_txn_id VARCHAR(120) NULL,
  applied_invoice_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  applied_at DATETIME NULL,
  INDEX idx_refcredit_referrer (referrer_business_id, status),
  CONSTRAINT fk_refcredit_referrer FOREIGN KEY (referrer_business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_refcredit_referred FOREIGN KEY (referred_business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS upgrade_prompts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  feature VARCHAR(80) NOT NULL,
  context VARCHAR(120) NULL,
  shown_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  clicked_at DATETIME NULL,
  converted_at DATETIME NULL,
  converted_plan_id INT UNSIGNED NULL,
  INDEX idx_prompt_funnel (feature, shown_at),
  INDEX idx_prompt_business (business_id, shown_at),
  CONSTRAINT fk_prompt_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS onboarding_checklist (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL UNIQUE,
  poster_downloaded_at DATETIME NULL,
  dismissed_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_checklist_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS drip_emails (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  day_offset INT NOT NULL,
  template_slug VARCHAR(80) NOT NULL,
  scheduled_at DATETIME NOT NULL,
  status ENUM('scheduled','sent','skipped','cancelled') NOT NULL DEFAULT 'scheduled',
  sent_at DATETIME NULL,
  skip_reason VARCHAR(255) NULL,
  UNIQUE KEY uq_drip_business_day (business_id, day_offset),
  INDEX idx_drip_due (status, scheduled_at),
  CONSTRAINT fk_drip_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS case_studies (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  title VARCHAR(200) NOT NULL,
  summary TEXT NOT NULL,
  metrics_json JSON NULL,
  status ENUM('draft','pending','published','rejected') NOT NULL DEFAULT 'draft',
  owner_approved_at DATETIME NULL,
  admin_approved_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_case_status (status),
  CONSTRAINT fk_case_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_leads (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  business_name VARCHAR(160) NULL,
  email VARCHAR(190) NULL UNIQUE,
  phone VARCHAR(40) NULL,
  source VARCHAR(60) NOT NULL DEFAULT 'manual',
  status ENUM('lead','demo','trial','paid','churned') NOT NULL DEFAULT 'lead',
  business_id INT UNSIGNED NULL,
  assigned_to INT UNSIGNED NULL,
  next_follow_up_at DATETIME NULL,
  notes TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_crm_status (status, next_follow_up_at),
  CONSTRAINT fk_crm_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE SET NULL,
  CONSTRAINT fk_crm_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS crm_lead_notes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  lead_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  note TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_crmnote_lead FOREIGN KEY (lead_id) REFERENCES crm_leads(id) ON DELETE CASCADE,
  CONSTRAINT fk_crmnote_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS sms_queue (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NULL,
  customer_id INT UNSIGNED NULL,
  to_phone VARCHAR(40) NOT NULL,
  body VARCHAR(1000) NOT NULL,
  status ENUM('queued','sent','failed','demo') NOT NULL DEFAULT 'queued',
  provider_sid VARCHAR(120) NULL,
  attempts INT NOT NULL DEFAULT 0,
  send_after DATETIME NULL,
  sent_at DATETIME NULL,
  last_error VARCHAR(500) NULL,
  related_type VARCHAR(60) NULL,
  related_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_sms_due (status, send_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS automation_rules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  trigger_type ENUM('no_visit_days','birthday','join_anniversary','one_stamp_left','reward_unused_days') NOT NULL,
  trigger_config JSON NULL,
  action_type ENUM('sms','email','push','bonus_stamps','double_stamp_window') NOT NULL,
  action_config JSON NULL,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  last_run_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rule_business_trigger_action (business_id, trigger_type, action_type),
  INDEX idx_rules_business (business_id, is_enabled),
  CONSTRAINT fk_rule_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS automation_runs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  rule_id INT UNSIGNED NOT NULL,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  action_type VARCHAR(40) NOT NULL,
  status ENUM('sent','queued','applied','skipped','failed') NOT NULL DEFAULT 'queued',
  dedupe_key VARCHAR(190) NOT NULL UNIQUE,
  details_json JSON NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_runs_business (business_id, created_at),
  CONSTRAINT fk_run_rule FOREIGN KEY (rule_id) REFERENCES automation_rules(id) ON DELETE CASCADE,
  CONSTRAINT fk_run_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_run_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS tier_settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL UNIQUE,
  silver_visits INT NOT NULL DEFAULT 6,
  gold_visits INT NOT NULL DEFAULT 12,
  bronze_perk VARCHAR(255) NOT NULL DEFAULT 'Member stamp card',
  silver_perk VARCHAR(255) NOT NULL DEFAULT 'Silver member treats',
  gold_perk VARCHAR(255) NOT NULL DEFAULT 'Double stamps for Gold members',
  silver_multiplier INT NOT NULL DEFAULT 1,
  gold_multiplier INT NOT NULL DEFAULT 2,
  is_enabled TINYINT(1) NOT NULL DEFAULT 1,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_tiersettings_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_tiers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  tier ENUM('Bronze','Silver','Gold') NOT NULL DEFAULT 'Bronze',
  visits_90d INT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_tier (business_id, customer_id),
  CONSTRAINT fk_ctier_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_ctier_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customer_referrals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  referrer_customer_id INT UNSIGNED NOT NULL,
  referred_customer_id INT UNSIGNED NOT NULL,
  status ENUM('pending','rewarded') NOT NULL DEFAULT 'pending',
  bonus_stamps INT NOT NULL DEFAULT 1,
  rewarded_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_customer_referral (business_id, referred_customer_id),
  INDEX idx_custref_referrer (business_id, referrer_customer_id, status),
  CONSTRAINT fk_custref_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_custref_referrer FOREIGN KEY (referrer_customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_custref_referred FOREIGN KEY (referred_customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS feedback (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NULL,
  redemption_id INT UNSIGNED NULL,
  reward_id INT UNSIGNED NULL,
  token VARCHAR(64) NOT NULL UNIQUE,
  rating TINYINT NULL,
  comment TEXT NULL,
  status ENUM('pending','submitted') NOT NULL DEFAULT 'pending',
  is_private TINYINT(1) NOT NULL DEFAULT 0,
  redirected_to_google TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  submitted_at DATETIME NULL,
  INDEX idx_feedback_business (business_id, submitted_at),
  CONSTRAINT fk_feedback_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_feedback_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS geofence_settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL UNIQUE,
  is_enabled TINYINT(1) NOT NULL DEFAULT 0,
  radius_m INT NOT NULL DEFAULT 500,
  slow_hours_json JSON NULL,
  message VARCHAR(255) NOT NULL DEFAULT 'You are nearby — pop in and collect a stamp!',
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_geo_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS geofence_push_log (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  distance_m INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_geolog_customer (customer_id, business_id, created_at),
  CONSTRAINT fk_geolog_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_geolog_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS pass_updates (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  card_id INT UNSIGNED NOT NULL,
  platform ENUM('apple','google') NOT NULL,
  status ENUM('queued','sent','demo','failed') NOT NULL DEFAULT 'queued',
  payload_json MEDIUMTEXT NULL,
  attempts INT NOT NULL DEFAULT 0,
  last_error VARCHAR(500) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  sent_at DATETIME NULL,
  INDEX idx_passupd_due (status, created_at),
  CONSTRAINT fk_passupd_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_passupd_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Plan feature flags: automations + retention dashboard are GROWTH+.
INSERT INTO plan_features (plan_id, feature_key, feature_value, label)
SELECT p.id, 'automations', IF(p.slug='lite','0','1'), 'Automation rules engine' FROM plans p
ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value), label=VALUES(label);
INSERT INTO plan_features (plan_id, feature_key, feature_value, label)
SELECT p.id, 'retention_dashboard', IF(p.slug='lite','0','1'), 'Retention dashboard' FROM plans p
ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value), label=VALUES(label);

-- Backfill referral codes (only where missing).
UPDATE businesses SET referral_code = CONCAT('REF-', UPPER(REPLACE(slug,'-','')), '-', id) WHERE referral_code IS NULL OR referral_code='';
UPDATE customers SET referral_code = CONCAT('CUST', id, '-', UPPER(SUBSTRING(MD5(CONCAT(id,'-',COALESCE(email,''),'-',COALESCE(phone,''))),1,6))) WHERE referral_code IS NULL OR referral_code='';
