-- StampGrowth migration 009: customer consent columns guard (build 20261217c)
--
-- WHY: a live INFORMATION_SCHEMA check on 2026-12-17 reported no consent
-- column on customers. That almost certainly was a bad check (for example
-- DATABASE() with no database selected in phpMyAdmin, which matches zero
-- rows for every table), because consent has been in 001_init.sql since the
-- first build and the app cannot create a customer without it:
-- AuthController::loginCustomer(), the email join, the SMS join, the API and
-- seed.sql all INSERT/UPDATE customers.consent, and PDO runs with
-- ERRMODE_EXCEPTION and no column filtering. Demo customers, Mochascoops
-- members and the 2026-12-16 OTP wallet test could not exist otherwise.
--
-- This migration settles it either way. It is IDEMPOTENT: on the expected
-- schema every statement is a no-op and no existing consent value changes.
-- Only if a column is genuinely missing does it add the column, and only
-- then does it backfill consent=1 for customers who belong to a business —
-- every join flow requires the consent checkbox, and an unsubscribe could
-- not have been recorded without the column, so members are people who
-- opted in. Customers with no membership stay at 0. SMS and nearby
-- (geofence) consent are never backfilled; those need their own opt-in.
--
-- IMPORTANT: select the StampGrowth database in phpMyAdmin before running
-- this, or DATABASE() is NULL and the guards see nothing (the same trap
-- that likely produced the original finding).
SET NAMES utf8mb4;

SET @had_consent := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='consent');
SET @s := IF(@had_consent=0, 'ALTER TABLE customers ADD COLUMN consent TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Backfill ONLY when the column was just created. If it already existed,
-- existing opt-outs must stay opted out.
SET @s := IF(@had_consent=0,
  'UPDATE customers c SET c.consent=1 WHERE EXISTS (SELECT 1 FROM business_customers bc WHERE bc.customer_id=c.id)',
  'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='sms_consent');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN sms_consent TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='geofence_consent');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN geofence_consent TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='customers' AND COLUMN_NAME='sms_opt_out');
SET @s := IF(@c=0, 'ALTER TABLE customers ADD COLUMN sms_opt_out TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- push_subscriptions existed live on 2026-12-17 (0 rows). Kept here so a
-- fresh or damaged install ends up with the table the wallet writes to.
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
