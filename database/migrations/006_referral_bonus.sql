-- LoyaltyStamp migration 006: referral bonus upgrade (build 20261213g).
-- Referrer earns 6 MONTHS FREE after the referred business makes its
-- FIRST package payment; the referred business gets 1 MONTH FREE as a
-- 30-day trial extension at signup. Bonus months live in a ledger with
-- full tracking; 1 month is applied per renewal as a $0 invoice.
-- IDEMPOTENT: safe to run more than once on MySQL 8 / MariaDB 10.4+.
-- Deploy order: backup DB -> this migration -> patch zip (never overwrite .env).
SET NAMES utf8mb4;

-- businesses.referred_by_business_id exists since 002; add only if missing.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='referred_by_business_id');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN referred_by_business_id INT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Cached free-month balance on the subscription (ledger is source of truth).
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='subscriptions' AND COLUMN_NAME='bonus_months_balance');
SET @s := IF(@c=0, 'ALTER TABLE subscriptions ADD COLUMN bonus_months_balance INT NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Bonus ledger: one row per referred business per bonus type.
--   type='referrer_6mo'  business_id = referrer (beneficiary, 6 months)
--   type='referred_1mo'  business_id = referred business (1 month / +30d trial)
-- status: pending-payment -> earned -> applying -> applied
--         (or expired after 24 months, or revoked on early cancel/refund)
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

-- One row per free month actually applied to a renewal ($0 invoice).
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

-- Backfill: legacy 1-month dollar credits become 1-month ledger rows so
-- tracking/balance include them. INSERT IGNORE + unique key = idempotent.
INSERT IGNORE INTO referral_bonus_ledger
  (business_id, referrer_business_id, referred_business_id, type,
   months_total, months_remaining, status, earned_at, expires_at, note, created_at)
SELECT rc.referrer_business_id, rc.referrer_business_id, rc.referred_business_id,
       'referrer_6mo', 1,
       CASE WHEN rc.status='earned' THEN 1 ELSE 0 END,
       CASE WHEN rc.status='earned' THEN 'earned' ELSE 'applied' END,
       rc.created_at, DATE_ADD(rc.created_at, INTERVAL 24 MONTH),
       CONCAT('Backfilled from legacy referral credit $', rc.amount), rc.created_at
FROM referral_credits rc;

-- Backfill pending tracking rows for businesses already referred but not
-- yet paid (referrer bonus waits for their first package payment).
INSERT IGNORE INTO referral_bonus_ledger
  (business_id, referrer_business_id, referred_business_id, type,
   months_total, months_remaining, status, note, created_at)
SELECT b.referred_by_business_id, b.referred_by_business_id, b.id,
       'referrer_6mo', 6, 0, 'pending-payment',
       'Backfilled: waiting for first package payment', b.created_at
FROM businesses b
WHERE b.referred_by_business_id IS NOT NULL
  AND b.referred_by_business_id <> b.id;

-- Referral-earned email copy: 6 months free (was 1-month dollar credit).
UPDATE email_templates
SET subject='🎁 You earned 6 months free!',
    body_html='<p>Hi {{name}},</p><p><strong>{{referred}}</strong> just made their first LoyaltyStamp package payment through your referral link. You have earned <strong>{{amount}}</strong> — applied automatically, one free month at each renewal as a $0 invoice. Track your balance in Dashboard → Referrals.</p>'
WHERE slug='referral_credit';
