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
  business_code VARCHAR(30) NOT NULL UNIQUE,
  referral_code VARCHAR(40) NULL UNIQUE,
  referred_by_business_id INT UNSIGNED NULL,
  google_review_url VARCHAR(500) NULL,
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

