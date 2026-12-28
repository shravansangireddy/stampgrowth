-- LoyaltyStamp schema — MySQL 8 / MariaDB 10.4+, InnoDB, utf8mb4
SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS roles (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  slug VARCHAR(50) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  role_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(40) NULL,
  password_hash VARCHAR(255) NULL,
  pin_hash VARCHAR(255) NULL,
  totp_secret VARCHAR(64) NULL,
  totp_enabled TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  email_verified_at DATETIME NULL,
  last_login_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_users_role FOREIGN KEY (role_id) REFERENCES roles(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS businesses (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  slug VARCHAR(160) NOT NULL UNIQUE,
  category VARCHAR(80) NULL,
  description TEXT NULL,
  logo_path VARCHAR(255) NULL,
  primary_color VARCHAR(20) NOT NULL DEFAULT '#6d28d9',
  secondary_color VARCHAR(20) NOT NULL DEFAULT '#f59e0b',
  custom_domain VARCHAR(190) NULL,
  website_url VARCHAR(255) NULL,
  business_code VARCHAR(30) NOT NULL UNIQUE,
  referral_code VARCHAR(40) NULL UNIQUE,
  referred_by_business_id INT UNSIGNED NULL,
  google_review_url VARCHAR(500) NULL,
  google_place_id VARCHAR(255) NULL,
  review_enabled TINYINT(1) NOT NULL DEFAULT 1,
  site_audit_enabled TINYINT(1) NOT NULL DEFAULT 0,
  review_cooldown_days INT NOT NULL DEFAULT 90,
  review_milestone_stamps INT NOT NULL DEFAULT 5,
  avg_order_value DECIMAL(10,2) NOT NULL DEFAULT 12.00,
  double_stamp_until DATETIME NULL,
  referral_bonus_stamps INT NOT NULL DEFAULT 1,
  poster_downloaded_at DATETIME NULL,
  card_template VARCHAR(40) NULL,
  card_bg_color VARCHAR(20) NULL,
  card_stamp_color VARCHAR(20) NULL,
  card_reward_color VARCHAR(20) NULL,
  card_text_color VARCHAR(20) NULL,
  card_stamp_icon VARCHAR(40) NULL,
  card_reward_icon VARCHAR(40) NULL,
  card_header_image VARCHAR(255) NULL,
  qr_style VARCHAR(40) NULL,
  qr_color VARCHAR(20) NULL,
  qr_bg_color VARCHAR(20) NULL,
  qr_module_style VARCHAR(20) NOT NULL DEFAULT 'classic',
  qr_center_logo TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('active','suspended') NOT NULL DEFAULT 'active',
  timezone VARCHAR(60) NOT NULL DEFAULT 'America/New_York',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_businesses_owner FOREIGN KEY (owner_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS business_users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  role ENUM('owner','manager','staff') NOT NULL DEFAULT 'staff',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_business_user (business_id, user_id),
  CONSTRAINT fk_bu_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_bu_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  address VARCHAR(255) NULL,
  city VARCHAR(100) NULL,
  state VARCHAR(60) NULL,
  zip VARCHAR(20) NULL,
  country VARCHAR(60) NULL DEFAULT 'USA',
  phone VARCHAR(40) NULL,
  lat DECIMAL(10,7) NULL,
  lng DECIMAL(10,7) NULL,
  google_maps_url VARCHAR(500) NULL,
  google_review_url VARCHAR(500) NULL,
  google_place_id VARCHAR(255) NULL,
  hours_json JSON NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_locations_business (business_id),
  CONSTRAINT fk_locations_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS staff_locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NOT NULL,
  UNIQUE KEY uq_staff_location (user_id, location_id),
  CONSTRAINT fk_sl_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_sl_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_sl_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Four plans live here (seed.sql / migration 015): LITE, GROWTH and
-- PREMIUM run the stamp card; REVIEWS ($24.99, one location, no staff
-- profiles) is Google reviews only. plan_features decides what each one
-- unlocks, including loyalty_program and review_analytics, and
-- PlanService::FEATURE_MATRIX mirrors the rows for the tests.
CREATE TABLE IF NOT EXISTS plans (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL,
  slug VARCHAR(80) NOT NULL UNIQUE,
  description VARCHAR(255) NULL,
  price_monthly DECIMAL(10,2) NOT NULL,
  price_quarterly DECIMAL(10,2) NULL,
  price_yearly DECIMAL(10,2) NOT NULL,
  stripe_price_monthly VARCHAR(120) NULL,
  stripe_price_quarterly VARCHAR(120) NULL,
  stripe_price_yearly VARCHAR(120) NULL,
  max_locations INT NOT NULL DEFAULT 1,
  max_sellers INT NOT NULL DEFAULT 3,
  sort_order INT NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS plan_features (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  plan_id INT UNSIGNED NOT NULL,
  feature_key VARCHAR(80) NOT NULL,
  feature_value VARCHAR(120) NOT NULL DEFAULT '1',
  label VARCHAR(160) NULL,
  UNIQUE KEY uq_plan_feature (plan_id, feature_key),
  CONSTRAINT fk_pf_plan FOREIGN KEY (plan_id) REFERENCES plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  plan_id INT UNSIGNED NOT NULL,
  status ENUM('trialing','active','past_due','canceled','read_only') NOT NULL DEFAULT 'trialing',
  billing_interval ENUM('monthly','quarterly','yearly') NOT NULL DEFAULT 'monthly',
  trial_ends_at DATETIME NULL,
  current_period_start DATETIME NULL,
  current_period_end DATETIME NULL,
  cancel_at_period_end TINYINT(1) NOT NULL DEFAULT 0,
  grace_ends_at DATETIME NULL,
  stripe_customer_id VARCHAR(120) NULL,
  stripe_subscription_id VARCHAR(120) NULL,
  -- PayPal default provider (005); 'demo' = grandfathered legacy rows only.
  payment_provider ENUM('paypal','stripe','demo') NOT NULL DEFAULT 'paypal',
  paypal_subscription_id VARCHAR(64) NULL,
  paypal_status VARCHAR(40) NULL,
  -- Card upfront, charge after trial (004): brand/last4/expiry ONLY.
  payment_method_id INT UNSIGNED NULL,
  card_brand VARCHAR(40) NULL,
  card_last4 CHAR(4) NULL,
  card_exp_month TINYINT UNSIGNED NULL,
  card_exp_year SMALLINT UNSIGNED NULL,
  stripe_payment_method_id VARCHAR(120) NULL,
  trial_charge_amount DECIMAL(10,2) NULL,
  coupon_code VARCHAR(60) NULL,
  -- Referral bonus free-month balance cache (006; ledger is source of truth).
  bonus_months_balance INT NOT NULL DEFAULT 0,
  -- Scheduled downgrade (018): local plan flips at pending_effective_at.
  pending_plan_id INT UNSIGNED NULL,
  pending_billing_interval VARCHAR(20) NULL,
  pending_effective_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_subs_business (business_id),
  INDEX idx_subs_stripe (stripe_subscription_id),
  INDEX idx_subs_paypal (paypal_subscription_id),
  CONSTRAINT fk_subs_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_subs_plan FOREIGN KEY (plan_id) REFERENCES plans(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Payment methods on file (004). Brand/last4/expiry only — full PAN and
-- CVC are never stored; in Stripe mode the card lives at Stripe.
CREATE TABLE IF NOT EXISTS payment_methods (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  subscription_id INT UNSIGNED NULL,
  provider ENUM('paypal','stripe','demo') NOT NULL DEFAULT 'paypal',
  stripe_payment_method_id VARCHAR(120) NULL,
  stripe_customer_id VARCHAR(120) NULL,
  paypal_subscription_id VARCHAR(64) NULL,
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

CREATE TABLE IF NOT EXISTS invoices (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  subscription_id INT UNSIGNED NULL,
  stripe_invoice_id VARCHAR(120) NULL,
  paypal_sale_id VARCHAR(64) NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  currency VARCHAR(10) NOT NULL DEFAULT 'USD',
  status ENUM('draft','open','paid','void','uncollectible') NOT NULL DEFAULT 'open',
  description VARCHAR(255) NULL,
  hosted_url VARCHAR(500) NULL,
  pdf_url VARCHAR(500) NULL,
  period_start DATETIME NULL,
  period_end DATETIME NULL,
  due_at DATETIME NULL,
  paid_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_invoices_business (business_id),
  UNIQUE KEY uq_invoices_paypal_sale (paypal_sale_id),
  CONSTRAINT fk_invoices_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_invoices_sub FOREIGN KEY (subscription_id) REFERENCES subscriptions(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;


-- PayPal billing-plan cache (005): plan x interval x coupon x trial days.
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

-- PayPal webhook idempotency ledger (005).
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

CREATE TABLE IF NOT EXISTS coupons (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(60) NOT NULL UNIQUE,
  discount_percent INT NULL,
  amount_off DECIMAL(10,2) NULL,
  duration ENUM('once','repeating','forever') NOT NULL DEFAULT 'once',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  expires_at DATETIME NULL,
  max_redemptions INT NULL,
  times_redeemed INT NOT NULL DEFAULT 0,
  is_founding TINYINT(1) NOT NULL DEFAULT 0,
  founding_label VARCHAR(160) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NULL UNIQUE,
  phone VARCHAR(40) NULL,
  birthday DATE NULL,
  consent TINYINT(1) NOT NULL DEFAULT 0,
  referral_code VARCHAR(40) NULL UNIQUE,
  referred_by_customer_id INT UNSIGNED NULL,
  sms_consent TINYINT(1) NOT NULL DEFAULT 0,
  sms_opt_out TINYINT(1) NOT NULL DEFAULT 0,
  timezone VARCHAR(60) NULL,
  lapsed_at DATETIME NULL,
  geofence_consent TINYINT(1) NOT NULL DEFAULT 0,
  unsubscribe_token VARCHAR(64) NOT NULL UNIQUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_customers_phone (phone),
  CONSTRAINT fk_customers_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS business_customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  tags VARCHAR(255) NULL,
  notes TEXT NULL,
  joined_at DATETIME NULL,
  last_visit_at DATETIME NULL,
  lapsed_at DATETIME NULL,
  double_stamp_until DATETIME NULL,
  total_visits INT NOT NULL DEFAULT 0,
  referred_by_customer_id INT UNSIGNED NULL,
  UNIQUE KEY uq_business_customer (business_id, customer_id),
  INDEX idx_bc_last_visit (business_id, last_visit_at),
  CONSTRAINT fk_bc_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_bc_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS loyalty_programs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  name VARCHAR(160) NOT NULL,
  type ENUM('stamp','points','tiers') NOT NULL DEFAULT 'stamp',
  stamps_required INT NOT NULL DEFAULT 10,
  points_per_dollar DECIMAL(8,2) NOT NULL DEFAULT 1,
  points_required INT NOT NULL DEFAULT 100,
  reward_description VARCHAR(255) NOT NULL DEFAULT 'Free item',
  expiry_days INT NOT NULL DEFAULT 0,
  max_stamps_per_day INT NOT NULL DEFAULT 0,
  cooldown_minutes INT NOT NULL DEFAULT 0,
  welcome_bonus INT NOT NULL DEFAULT 0,
  birthday_reward VARCHAR(255) NULL,
  milestone_push_enabled TINYINT(1) NOT NULL DEFAULT 1,
  tiers_json JSON NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_programs_business (business_id),
  CONSTRAINT fk_programs_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_programs_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS cards (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NOT NULL,
  stamps_count INT NOT NULL DEFAULT 0,
  points_balance INT NOT NULL DEFAULT 0,
  visits_count INT NOT NULL DEFAULT 0,
  tier VARCHAR(40) NOT NULL DEFAULT 'Bronze',
  status ENUM('active','completed','expired') NOT NULL DEFAULT 'active',
  expires_at DATETIME NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_cards_lookup (business_id, customer_id, program_id, status),
  CONSTRAINT fk_cards_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_cards_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_cards_program FOREIGN KEY (program_id) REFERENCES loyalty_programs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS stamps (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  card_id INT UNSIGNED NULL,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  staff_id INT UNSIGNED NULL,
  quantity INT NOT NULL DEFAULT 1,
  points INT NOT NULL DEFAULT 0,
  amount_spent DECIMAL(10,2) NOT NULL DEFAULT 0,
  source ENUM('scan','search','location_qr','manual','api','welcome','birthday','referral','automation','tier_bonus') NOT NULL DEFAULT 'search',
  note VARCHAR(255) NULL,
  ip VARCHAR(45) NULL,
  device VARCHAR(255) NULL,
  is_undone TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_stamps_business_date (business_id, created_at),
  INDEX idx_stamps_customer (business_id, customer_id, created_at),
  CONSTRAINT fk_stamps_card FOREIGN KEY (card_id) REFERENCES cards(id) ON DELETE SET NULL,
  CONSTRAINT fk_stamps_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_stamps_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_stamps_program FOREIGN KEY (program_id) REFERENCES loyalty_programs(id) ON DELETE CASCADE,
  CONSTRAINT fk_stamps_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_stamps_staff FOREIGN KEY (staff_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS rewards (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  program_id INT UNSIGNED NULL,
  card_id INT UNSIGNED NULL,
  code VARCHAR(20) NOT NULL UNIQUE,
  description VARCHAR(255) NOT NULL,
  status ENUM('available','redeemed','expired') NOT NULL DEFAULT 'available',
  expires_at DATETIME NULL,
  redeemed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_rewards_lookup (business_id, customer_id, status),
  CONSTRAINT fk_rewards_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_rewards_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_rewards_program FOREIGN KEY (program_id) REFERENCES loyalty_programs(id) ON DELETE SET NULL,
  CONSTRAINT fk_rewards_card FOREIGN KEY (card_id) REFERENCES cards(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS redemptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  reward_id INT UNSIGNED NOT NULL,
  business_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  staff_id INT UNSIGNED NULL,
  location_id INT UNSIGNED NULL,
  code VARCHAR(20) NULL,
  ip VARCHAR(45) NULL,
  device VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_redemptions_business (business_id, created_at),
  CONSTRAINT fk_red_reward FOREIGN KEY (reward_id) REFERENCES rewards(id) ON DELETE CASCADE,
  CONSTRAINT fk_red_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_red_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_red_staff FOREIGN KEY (staff_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_red_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS campaigns (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  name VARCHAR(160) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  body_html MEDIUMTEXT NOT NULL,
  segment ENUM('all','inactive_30','near_reward','birthday_month') NOT NULL DEFAULT 'all',
  is_seasonal TINYINT(1) NOT NULL DEFAULT 0,
  status ENUM('draft','scheduled','sending','sent') NOT NULL DEFAULT 'draft',
  scheduled_at DATETIME NULL,
  sent_at DATETIME NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_campaigns_due (status, scheduled_at),
  CONSTRAINT fk_campaigns_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_campaigns_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS campaign_recipients (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  campaign_id INT UNSIGNED NOT NULL,
  customer_id INT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  status ENUM('queued','sent','opened','clicked','failed') NOT NULL DEFAULT 'queued',
  open_token VARCHAR(64) NULL,
  click_token VARCHAR(64) NULL,
  opened_at DATETIME NULL,
  clicked_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_campaign_recipient (campaign_id, customer_id),
  INDEX idx_cr_open (open_token),
  INDEX idx_cr_click (click_token),
  CONSTRAINT fk_cr_campaign FOREIGN KEY (campaign_id) REFERENCES campaigns(id) ON DELETE CASCADE,
  CONSTRAINT fk_cr_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS email_queue (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  to_email VARCHAR(190) NOT NULL,
  to_name VARCHAR(120) NULL,
  subject VARCHAR(255) NOT NULL,
  body_html MEDIUMTEXT NOT NULL,
  body_text MEDIUMTEXT NULL,
  status ENUM('queued','sent','failed') NOT NULL DEFAULT 'queued',
  attempts INT NOT NULL DEFAULT 0,
  send_after DATETIME NULL,
  sent_at DATETIME NULL,
  last_error VARCHAR(500) NULL,
  related_type VARCHAR(60) NULL,
  related_id INT UNSIGNED NULL,
  list_unsubscribe VARCHAR(500) NULL,
  reply_to_email VARCHAR(190) NULL,
  reply_to_name VARCHAR(120) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_email_due (status, send_after)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS push_subscriptions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  endpoint VARCHAR(500) NOT NULL UNIQUE,
  p256dh VARCHAR(255) NULL,
  auth VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_push_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_push_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS notifications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NULL,
  customer_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  type VARCHAR(60) NOT NULL,
  title VARCHAR(160) NOT NULL,
  body VARCHAR(500) NULL,
  is_read TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_notifications_customer (customer_id, is_read),
  CONSTRAINT fk_notif_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_notif_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_keys (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  key_hash CHAR(64) NOT NULL UNIQUE,
  key_prefix VARCHAR(20) NOT NULL,
  last_used_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  expires_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_api_keys_business (business_id),
  CONSTRAINT fk_apikeys_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS api_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  api_key_id INT UNSIGNED NOT NULL,
  endpoint VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_api_requests_rate (api_key_id, created_at),
  CONSTRAINT fk_apireq_key FOREIGN KEY (api_key_id) REFERENCES api_keys(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS webhooks (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  url VARCHAR(500) NOT NULL,
  secret VARCHAR(120) NOT NULL,
  events VARCHAR(255) NOT NULL DEFAULT 'stamp.created,reward.redeemed',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_webhooks_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS webhook_deliveries (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  webhook_id INT UNSIGNED NOT NULL,
  event VARCHAR(80) NOT NULL,
  payload_json MEDIUMTEXT NOT NULL,
  status ENUM('pending','delivered','failed') NOT NULL DEFAULT 'pending',
  attempts INT NOT NULL DEFAULT 0,
  next_retry_at DATETIME NULL,
  response_code INT NULL,
  response_body VARCHAR(1000) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_wd_due (status, next_retry_at),
  CONSTRAINT fk_wd_webhook FOREIGN KEY (webhook_id) REFERENCES webhooks(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS support_tickets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NOT NULL,
  subject VARCHAR(255) NOT NULL,
  body TEXT NOT NULL,
  category VARCHAR(30) NOT NULL DEFAULT 'general',
  priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
  status ENUM('open','pending','closed') NOT NULL DEFAULT 'open',
  assigned_to INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_tickets_queue (status, priority, created_at),
  CONSTRAINT fk_tickets_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE SET NULL,
  CONSTRAINT fk_tickets_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_tickets_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ticket_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  is_internal TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_tm_ticket FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE,
  CONSTRAINT fk_tm_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NULL,
  user_id INT UNSIGNED NULL,
  action VARCHAR(100) NOT NULL,
  entity_type VARCHAR(60) NULL,
  entity_id INT UNSIGNED NULL,
  details_json JSON NULL,
  ip VARCHAR(45) NULL,
  device VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_audit_business (business_id, created_at),
  INDEX idx_audit_action (action, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  `key` VARCHAR(120) NOT NULL UNIQUE,
  value TEXT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS password_resets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_resets_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NOT NULL,
  ip VARCHAR(45) NULL,
  success TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_login_attempts (email, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS otp_codes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(190) NULL,
  phone VARCHAR(40) NULL,
  code_hash CHAR(64) NOT NULL,
  purpose ENUM('login','magic_link','sms_join') NOT NULL DEFAULT 'login',
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  attempts INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_otp_email (email, expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS announcements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  body VARCHAR(500) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  starts_at DATETIME NULL,
  ends_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS email_templates (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(80) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  subject VARCHAR(255) NOT NULL,
  body_html MEDIUMTEXT NOT NULL,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS contact_messages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL,
  subject VARCHAR(255) NULL,
  message TEXT NOT NULL,
  status ENUM('new','read','replied') NOT NULL DEFAULT 'new',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Growth features (migration 002)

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

-- Referral bonus ledger (006): referrer 6 months free after the referred
-- business's FIRST package payment; referred 1 month free (+30d trial).
CREATE TABLE IF NOT EXISTS referral_bonus_ledger (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  referrer_business_id INT UNSIGNED NULL,
  referred_business_id INT UNSIGNED NOT NULL,
  type ENUM('referrer_6mo','referred_1mo') NOT NULL,
  months_total INT NOT NULL DEFAULT 0,
  months_remaining INT NOT NULL DEFAULT 0,
  status ENUM('pending-payment','earned','applying','applied','expired','revoked') NOT NULL DEFAULT 'pending-payment',
  earned_at DATETIME NULL,
  expires_at DATETIME NULL,
  first_payment_at DATETIME NULL,
  first_payment_amount DECIMAL(10,2) NULL,
  source_payment_id VARCHAR(128) NULL,
  source_invoice_id INT UNSIGNED NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bonus_type_referred (type, referred_business_id),
  INDEX idx_bonus_business_status (business_id, status),
  INDEX idx_bonus_referrer (referrer_business_id, status),
  INDEX idx_bonus_expires (status, expires_at),
  CONSTRAINT fk_bonus_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_bonus_referred FOREIGN KEY (referred_business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS referral_credit_applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ledger_id INT UNSIGNED NOT NULL,
  business_id INT UNSIGNED NOT NULL,
  invoice_id INT UNSIGNED NULL,
  months_applied INT NOT NULL DEFAULT 1,
  amount_credited DECIMAL(10,2) NOT NULL DEFAULT 0,
  provider VARCHAR(20) NULL,
  period_start DATETIME NULL,
  period_end DATETIME NULL,
  note VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_bonus_application_period (ledger_id, period_start),
  INDEX idx_bonus_app_business (business_id, created_at),
  CONSTRAINT fk_bonus_app_ledger FOREIGN KEY (ledger_id) REFERENCES referral_bonus_ledger(id) ON DELETE CASCADE,
  CONSTRAINT fk_bonus_app_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_bonus_app_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE SET NULL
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

-- Starter-kit ticks (016): owner's manual steps apart from auto downloads.
CREATE TABLE IF NOT EXISTS onboarding_step_completions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  step_key VARCHAR(60) NOT NULL,
  source ENUM('manual','auto') NOT NULL DEFAULT 'manual',
  completed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_onboarding_step (business_id, step_key),
  INDEX idx_onboarding_step_key (step_key, completed_at),
  CONSTRAINT fk_onboarding_step_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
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
  location_id INT UNSIGNED NULL,
  redemption_id INT UNSIGNED NULL,
  reward_id INT UNSIGNED NULL,
  token VARCHAR(64) NOT NULL UNIQUE,
  rating TINYINT NULL,
  comment TEXT NULL,
  status ENUM('pending','submitted') NOT NULL DEFAULT 'pending',
  is_private TINYINT(1) NOT NULL DEFAULT 0,
  redirected_to_google TINYINT(1) NOT NULL DEFAULT 0,
  -- 012: owner follow-up + where the feedback came from (wallet/public page)
  handled_at DATETIME NULL,
  handled_by INT UNSIGNED NULL,
  source VARCHAR(20) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  submitted_at DATETIME NULL,
  INDEX idx_feedback_business (business_id, submitted_at),
  CONSTRAINT fk_feedback_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_feedback_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_feedback_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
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

SET FOREIGN_KEY_CHECKS = 1;

-- Milestone push notification log (build 20261213c): dedupe per card+milestone.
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

-- 30-day win-back sequence (build 20261213l, migration 007).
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

-- Google review collection (build 20261220a, migration 011). One row per
-- ask, whatever triggered it, which is what makes the per-customer cooldown
-- hold across triggers. clicked_at means the customer opened the Google
-- review page via /r/{token}; Google doesn't report who actually reviewed,
-- so nothing here claims a review happened. source_id has no foreign key on
-- purpose: a reward for redemption/reward_unlocked, a stamp for milestone.
CREATE TABLE IF NOT EXISTS review_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  customer_id INT UNSIGNED NULL,
  trigger_type ENUM('redemption','reward_unlocked','milestone','manual','public_page','api') NOT NULL,
  source_id INT UNSIGNED NULL,
  token VARCHAR(64) NOT NULL UNIQUE,
  channel VARCHAR(30) NOT NULL DEFAULT 'wallet',
  -- 012: public-page scans reuse this table with customer_id NULL; source is
  -- qr/nfc/receipt/wallet/link, visitor_hash a salted hash (never a raw IP),
  -- idempotency_key guards POST /api/v1/review-requests replays.
  source VARCHAR(20) NULL,
  visitor_hash CHAR(64) NULL,
  idempotency_key VARCHAR(128) NULL,
  shown_at DATETIME NULL,
  clicked_at DATETIME NULL,
  dismissed_at DATETIME NULL,
  feedback_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_review_business (business_id, created_at),
  INDEX idx_review_customer (business_id, customer_id, created_at),
  INDEX idx_review_pending (customer_id, created_at),
  UNIQUE KEY uq_review_idempotency (business_id, idempotency_key),
  INDEX idx_review_visitor (business_id, visitor_hash, created_at),
  CONSTRAINT fk_review_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_review_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_review_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_review_feedback FOREIGN KEY (feedback_id) REFERENCES feedback(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Review Phases 2-4 (build 20261220b, migration 012).
-- "Joined after visiting the review page" — deliberately not "left a review".
CREATE TABLE IF NOT EXISTS review_joins (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  customer_id INT UNSIGNED NOT NULL,
  review_request_id INT UNSIGNED NULL,
  source VARCHAR(20) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_review_join (business_id, customer_id),
  INDEX idx_review_joins_business (business_id, created_at),
  CONSTRAINT fk_rjoin_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_rjoin_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_rjoin_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE,
  CONSTRAINT fk_rjoin_request FOREIGN KEY (review_request_id) REFERENCES review_requests(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Public listing totals over time. Manual entry always; places_api only via
-- the official Places API (New) when GOOGLE_PLACES_API_KEY is configured.
-- No scraping, and a rising total is a correlation, never attributed proof.
CREATE TABLE IF NOT EXISTS review_snapshots (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  rating DECIMAL(2,1) NULL,
  review_count INT NOT NULL,
  source ENUM('manual','places_api') NOT NULL DEFAULT 'manual',
  captured_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  created_by INT UNSIGNED NULL,
  INDEX idx_rsnap_business (business_id, location_id, captured_at),
  CONSTRAINT fk_rsnap_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_rsnap_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Interim review alerts (build 20261220c, migration 013). Until Business
-- Profile API access exists Google shares only a listing's public rating and
-- review count, so cron polls those two numbers through the official Places
-- API (New) for GROWTH+ listings and alerts when a total moves. No scraping,
-- no review text and no reviewer names anywhere here; external_review_id and
-- stars exist now so Phase C's real reviews join the same inbox. Private
-- 1-3 star feedback is recorded on every plan, so upgrading reveals history
-- rather than an empty inbox. The review_alerts plan feature itself is seeded
-- in seed.sql.
CREATE TABLE IF NOT EXISTS review_alerts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  -- VARCHAR, not ENUM: 'new_review' arrives with Business Profile access,
  -- and adding a type shouldn't need a schema change on a live table.
  -- Today: count_increase, count_decrease, rating_change, private_feedback.
  alert_type VARCHAR(40) NOT NULL,
  -- places_api, private_feedback, and later gbp. Same reasoning as above.
  source VARCHAR(30) NOT NULL,
  feedback_id INT UNSIGNED NULL,
  external_review_id VARCHAR(255) NULL,
  stars TINYINT NULL,
  previous_count INT NULL,
  current_count INT NULL,
  count_delta INT NULL,
  previous_rating DECIMAL(2,1) NULL,
  current_rating DECIMAL(2,1) NULL,
  listing_url VARCHAR(500) NULL,
  payload_json TEXT NULL,
  status ENUM('new','snoozed','handled') NOT NULL DEFAULT 'new',
  snooze_until DATETIME NULL,
  handled_at DATETIME NULL,
  handled_by INT UNSIGNED NULL,
  -- Delivery bookkeeping. emailed_at / push_sent_at mean that channel really
  -- went out; instant_processed_at means the instant path has dealt with the
  -- row (including "both channels off" and "owner handled it in the inbox
  -- first"), which is what stops cron reconsidering it every five minutes.
  -- digest_sent_at is the same idea for the daily digest cycle.
  emailed_at DATETIME NULL,
  push_sent_at DATETIME NULL,
  digest_sent_at DATETIME NULL,
  instant_processed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  -- One inbox row per private feedback note, however often the hook runs.
  -- MySQL lets a unique key hold any number of NULLs, so Places alerts
  -- (feedback_id NULL) don't collide with each other.
  UNIQUE KEY uq_ralert_feedback (feedback_id),
  UNIQUE KEY uq_ralert_external (business_id, external_review_id),
  INDEX idx_ralert_inbox (business_id, status, created_at),
  INDEX idx_ralert_business (business_id, created_at),
  INDEX idx_ralert_pending (instant_processed_at, digest_sent_at, created_at),
  CONSTRAINT fk_ralert_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  -- Deleting a location shouldn't erase the alerts it produced.
  CONSTRAINT fk_ralert_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_ralert_feedback FOREIGN KEY (feedback_id) REFERENCES feedback(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_alert_preferences (
  business_id INT UNSIGNED NOT NULL PRIMARY KEY,
  email_enabled TINYINT(1) NOT NULL DEFAULT 1,
  push_enabled TINYINT(1) NOT NULL DEFAULT 1,
  delivery ENUM('instant','daily_digest') NOT NULL DEFAULT 'instant',
  quiet_hours_enabled TINYINT(1) NOT NULL DEFAULT 0,
  -- 'H:i' in the shop's own timezone (businesses.timezone). Overnight
  -- windows like 22:00-08:00 are the normal case, not an error.
  quiet_start VARCHAR(5) NOT NULL DEFAULT '22:00',
  quiet_end VARCHAR(5) NOT NULL DEFAULT '08:00',
  weekly_report_enabled TINYINT(1) NOT NULL DEFAULT 1,
  -- Reviews the count must move before we bother the owner. The baseline
  -- holds still until this is crossed, so +1, +1, +1 against a threshold
  -- of 3 alerts on the third one instead of never alerting at all.
  min_count_change INT NOT NULL DEFAULT 1,
  -- Scheduler markers for the digest / weekly cycles, stamped even when a
  -- cycle had nothing to send, so an alert at 3pm doesn't trigger that
  -- morning's digest late. They are not proof an email went out.
  last_digest_at DATETIME NULL,
  last_weekly_report_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_ralertprefs_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- location_id 0 is the business-level ("main") listing. A real NULL can't
-- sit in the unique key without letting duplicate main rows in, so the
-- sentinel earns its keep; the price is no foreign key on location_id,
-- because 0 isn't a location. Queries always start from businesses and
-- locations and join this table, so a state row left behind by a deleted
-- location is simply never read again.
CREATE TABLE IF NOT EXISTS review_monitoring_state (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NOT NULL DEFAULT 0,
  place_id VARCHAR(255) NOT NULL,
  -- The alert baseline: the totals the next poll is compared against. These
  -- only move when an alert fires (or the Place ID changes), which is what
  -- lets small moves accumulate towards min_count_change.
  last_count INT NULL,
  last_rating DECIMAL(2,1) NULL,
  -- What the most recent poll actually saw, threshold or not. The dashboard
  -- shows these, because showing a held baseline as "your current total"
  -- would be quietly wrong for any shop that raised its threshold.
  observed_count INT NULL,
  observed_rating DECIMAL(2,1) NULL,
  last_polled_at DATETIME NULL,
  next_poll_at DATETIME NULL,
  -- Google's status word only (NOT_FOUND, RESOURCE_EXHAUSTED, ...). The error
  -- message can echo request details and never reaches the database.
  last_error VARCHAR(60) NULL,
  consecutive_failures INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rmonitor_listing (business_id, location_id),
  INDEX idx_rmonitor_due (next_poll_at),
  CONSTRAINT fk_rmonitor_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Google Business Profile monitoring + AI reply drafts (build 20261220d,
-- migration 014). When an owner connects their own profile through OAuth,
-- Google hands us that shop's reviews through the official Business Profile
-- APIs and lets them reply from the dashboard; there's no scraping path and
-- nowhere for a competitor's reviews to land. Tokens are AES-256-GCM
-- ciphertext only, review words are purged 30 days after Google last
-- returned them (stars, dates and reply_state stay), and a disconnect
-- deletes the connection, listings and reviews while the alert inbox keeps
-- its text-free history. The review_monitoring and ai_reply_drafts plan
-- features are seeded in seed.sql — ai_reply_drafts' value is the monthly
-- allowance (0/50/300), which PlanService reads as both gate and limit.
CREATE TABLE IF NOT EXISTS gbp_connections (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  -- AES-256-GCM ciphertext, 'v1.' prefixed (CryptoService).
  access_token_enc TEXT NULL,
  refresh_token_enc TEXT NULL,
  token_expires_at DATETIME NULL,
  scopes VARCHAR(500) NULL,
  google_email VARCHAR(190) NULL,
  -- connected, or revoked when Google answers invalid_grant on refresh.
  status VARCHAR(30) NOT NULL DEFAULT 'connected',
  connected_by INT UNSIGNED NULL,
  connected_at DATETIME NULL,
  -- Google's status or error word only (invalid_grant, HTTP_500, ...).
  last_error VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gbpconn_business (business_id),
  CONSTRAINT fk_gbpconn_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gbp_locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  -- Resource names as Google spells them: 'accounts/{id}', 'locations/{id}'.
  google_account_name VARCHAR(255) NOT NULL,
  google_location_name VARCHAR(255) NOT NULL,
  title VARCHAR(255) NULL,
  address VARCHAR(500) NULL,
  place_id VARCHAR(255) NULL,
  location_id INT UNSIGNED NULL,
  sync_enabled TINYINT(1) NOT NULL DEFAULT 0,
  -- NULL is the baseline marker: the first sync stores existing reviews
  -- without alerting on any of them.
  last_synced_at DATETIME NULL,
  next_sync_at DATETIME NULL,
  consecutive_failures INT NOT NULL DEFAULT 0,
  last_error VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gbploc_listing (business_id, google_location_name),
  INDEX idx_gbploc_due (sync_enabled, next_sync_at),
  INDEX idx_gbploc_place (place_id),
  CONSTRAINT fk_gbploc_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_gbploc_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS google_reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  gbp_location_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  -- Google's reviewId; the full resource name is rebuilt when we reply.
  external_review_id VARCHAR(255) NOT NULL,
  stars TINYINT NULL,
  comment TEXT NULL,
  reviewer_name VARCHAR(190) NULL,
  review_created_at DATETIME NULL,
  review_updated_at DATETIME NULL,
  reply_comment TEXT NULL,
  reply_updated_at DATETIME NULL,
  -- 'replied' or NULL. Survives the 30-day purge, so "needs a response"
  -- stays honest after the reply text is gone.
  reply_state VARCHAR(30) NULL,
  content_fetched_at DATETIME NULL,
  content_purged_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_greview_external (business_id, external_review_id),
  INDEX idx_greview_business (business_id, review_created_at),
  INDEX idx_greview_location (gbp_location_id, review_created_at),
  INDEX idx_greview_fetched (content_fetched_at),
  CONSTRAINT fk_greview_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_greview_gbplocation FOREIGN KEY (gbp_location_id) REFERENCES gbp_locations(id) ON DELETE CASCADE,
  CONSTRAINT fk_greview_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_ai_settings (
  business_id INT UNSIGNED NOT NULL PRIMARY KEY,
  tone VARCHAR(40) NOT NULL DEFAULT 'warm',
  sign_off VARCHAR(190) NULL,
  low_rating_contact VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_raisettings_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ai_draft_usage (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  `month` CHAR(7) NOT NULL,
  drafts_used INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_aidraft_month (business_id, `month`),
  CONSTRAINT fk_aidraft_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

-- Physical NFC/QR review kits (017, 20261220g). Order requests by default:
-- shipping/tax stay NULL until an admin confirms a real total, and card
-- payment waits behind REVIEW_KITS_STRIPE_ENABLED. The proposed catalogue
-- (prices unconfirmed) is seeded by the migration, keyed on slug.
CREATE TABLE IF NOT EXISTS review_kit_products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  tagline VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NULL,
  -- Which of our own SVG mockups the pages draw (card/stand/sticker/plate/
  -- bundle). Mockups are labelled as mockups; there is no stock to photograph.
  mockup VARCHAR(20) NOT NULL DEFAULT 'card',
  price_cents INT UNSIGNED NOT NULL,
  -- 0 until Kalyani confirms the price against a supplier quote in admin.
  price_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  -- Bundles only: {"nfc-card":1,"sticker":2,...}. NULL for single pieces.
  contents_json JSON NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_kit_orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(30) NOT NULL UNIQUE,
  business_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  -- SET NULL, not CASCADE: deleting a location must not delete order history.
  -- The name snapshot keeps the record readable either way.
  location_id INT UNSIGNED NULL,
  location_name VARCHAR(160) NULL,
  status ENUM('requested','confirmed','paid','programmed','shipped','delivered','cancelled')
    NOT NULL DEFAULT 'requested',
  payment_status ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  payment_method VARCHAR(20) NULL,
  currency VARCHAR(3) NOT NULL DEFAULT 'USD',
  items_subtotal_cents INT UNSIGNED NOT NULL DEFAULT 0,
  -- NULL = not worked out yet. Never default these to 0.
  shipping_cents INT UNSIGNED NULL,
  tax_cents INT UNSIGNED NULL,
  total_cents INT UNSIGNED NOT NULL DEFAULT 0,
  total_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  -- Was a Google listing connected when they ordered? Live readiness is
  -- re-checked on the programming sheet; this is the historical fact.
  listing_connected TINYINT(1) NOT NULL DEFAULT 0,
  contact_email VARCHAR(190) NOT NULL,
  contact_phone VARCHAR(40) NULL,
  ship_name VARCHAR(160) NOT NULL,
  ship_company VARCHAR(160) NULL,
  ship_address1 VARCHAR(255) NOT NULL,
  ship_address2 VARCHAR(255) NULL,
  ship_city VARCHAR(100) NOT NULL,
  ship_state VARCHAR(60) NOT NULL DEFAULT '',
  ship_postal_code VARCHAR(20) NOT NULL,
  ship_country VARCHAR(2) NOT NULL DEFAULT 'US',
  customer_notes TEXT NULL,
  admin_notes TEXT NULL,
  carrier VARCHAR(80) NULL,
  tracking_number VARCHAR(120) NULL,
  tracking_url VARCHAR(500) NULL,
  stripe_checkout_session_id VARCHAR(255) NULL,
  stripe_payment_intent_id VARCHAR(255) NULL,
  stripe_amount_cents INT UNSIGNED NULL,
  idempotency_key VARCHAR(80) NOT NULL,
  confirmed_at DATETIME NULL,
  paid_at DATETIME NULL,
  programmed_at DATETIME NULL,
  shipped_at DATETIME NULL,
  delivered_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_kit_order_idempotency (business_id, idempotency_key),
  INDEX idx_kit_orders_status (status, created_at),
  INDEX idx_kit_orders_business (business_id, created_at),
  CONSTRAINT fk_kit_order_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_kit_order_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_kit_order_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_kit_order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  -- Snapshots: the order keeps saying what was agreed, whatever admin
  -- edits later. contents_json is the bundle as it was when ordered.
  product_slug VARCHAR(60) NOT NULL,
  product_name VARCHAR(160) NOT NULL,
  mockup VARCHAR(20) NOT NULL DEFAULT 'card',
  contents_json JSON NULL,
  unit_price_cents INT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_kit_items_order (order_id),
  CONSTRAINT fk_kit_item_order FOREIGN KEY (order_id) REFERENCES review_kit_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_kit_item_product FOREIGN KEY (product_id) REFERENCES review_kit_products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every status change, who made it, and what was said. internal_note never
-- reaches the customer; customer_note is the line that went in their email.
CREATE TABLE IF NOT EXISTS review_kit_order_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status VARCHAR(20) NOT NULL,
  actor_type ENUM('admin','customer','system','stripe') NOT NULL DEFAULT 'system',
  actor_user_id INT UNSIGNED NULL,
  internal_note TEXT NULL,
  customer_note TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_kit_events_order (order_id, created_at),
  CONSTRAINT fk_kit_event_order FOREIGN KEY (order_id) REFERENCES review_kit_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_kit_event_user FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Duplicate Stripe subscription safety net (018).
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


CREATE TABLE IF NOT EXISTS staff_invitations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  email VARCHAR(190) NOT NULL,
  name VARCHAR(120) NOT NULL,
  role ENUM('manager','staff') NOT NULL DEFAULT 'staff',
  location_ids VARCHAR(255) NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  expires_at DATETIME NOT NULL,
  accepted_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  invited_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_staff_invites_business (business_id, accepted_at, cancelled_at),
  CONSTRAINT fk_staff_invites_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_invites_inviter FOREIGN KEY (invited_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Website Site Audit (20261227a, migration 021): subscribed members only.
CREATE TABLE IF NOT EXISTS site_audit_sites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  url VARCHAR(500) NOT NULL,
  host VARCHAR(255) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_site_audit_site (business_id, url),
  INDEX idx_site_audit_sites_business (business_id),
  CONSTRAINT fk_site_audit_sites_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_site_audit_sites_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_audit_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  business_id INT UNSIGNED NOT NULL,
  status ENUM('queued','running','completed','failed') NOT NULL DEFAULT 'queued',
  score TINYINT UNSIGNED NULL,
  pages_crawled INT UNSIGNED NULL,
  error_message VARCHAR(500) NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_site_audit_runs_business (business_id, created_at),
  INDEX idx_site_audit_runs_site (site_id, id),
  CONSTRAINT fk_site_audit_runs_site FOREIGN KEY (site_id) REFERENCES site_audit_sites(id) ON DELETE CASCADE,
  CONSTRAINT fk_site_audit_runs_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_audit_pages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_id INT UNSIGNED NOT NULL,
  url VARCHAR(500) NOT NULL,
  status_code SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  title VARCHAR(500) NULL,
  meta_description VARCHAR(500) NULL,
  h1_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  depth TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_site_audit_pages_run (run_id),
  CONSTRAINT fk_site_audit_pages_run FOREIGN KEY (run_id) REFERENCES site_audit_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_audit_issues (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_id INT UNSIGNED NOT NULL,
  severity ENUM('critical','warning','notice') NOT NULL,
  issue_key VARCHAR(60) NOT NULL,
  title VARCHAR(200) NOT NULL,
  detail VARCHAR(500) NOT NULL,
  affected_url VARCHAR(500) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_site_audit_issues_run (run_id, severity),
  CONSTRAINT fk_site_audit_issues_run FOREIGN KEY (run_id) REFERENCES site_audit_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
