-- StampGrowth migration 012: review Phases 2-4 (build 20261220b)
-- IDEMPOTENT. Public review page/QR/NFC scans reuse review_requests with
-- customer_id NULL (trigger 'public_page', source qr/nfc/receipt/wallet/link)
-- so one table still answers "how often did we ask and how often did someone
-- open Google". visitor_hash is a salted hash, never a raw IP.
-- clicked_at still means opened Google, never reviewed.
SET NAMES utf8mb4;

ALTER TABLE review_requests MODIFY trigger_type ENUM('redemption','reward_unlocked','milestone','manual','public_page','api') NOT NULL;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_requests' AND COLUMN_NAME='source');
SET @s := IF(@c=0, 'ALTER TABLE review_requests ADD COLUMN source VARCHAR(20) NULL AFTER channel', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_requests' AND COLUMN_NAME='visitor_hash');
SET @s := IF(@c=0, 'ALTER TABLE review_requests ADD COLUMN visitor_hash CHAR(64) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_requests' AND COLUMN_NAME='idempotency_key');
SET @s := IF(@c=0, 'ALTER TABLE review_requests ADD COLUMN idempotency_key VARCHAR(128) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_requests' AND INDEX_NAME='uq_review_idempotency');
SET @s := IF(@c=0, 'ALTER TABLE review_requests ADD UNIQUE KEY uq_review_idempotency (business_id, idempotency_key)', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='review_requests' AND INDEX_NAME='idx_review_visitor');
SET @s := IF(@c=0, 'ALTER TABLE review_requests ADD INDEX idx_review_visitor (business_id, visitor_hash, created_at)', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='feedback' AND COLUMN_NAME='handled_at');
SET @s := IF(@c=0, 'ALTER TABLE feedback ADD COLUMN handled_at DATETIME NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='feedback' AND COLUMN_NAME='handled_by');
SET @s := IF(@c=0, 'ALTER TABLE feedback ADD COLUMN handled_by INT UNSIGNED NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='feedback' AND COLUMN_NAME='source');
SET @s := IF(@c=0, 'ALTER TABLE feedback ADD COLUMN source VARCHAR(20) NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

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
-- official Places API (New) when GOOGLE_PLACES_API_KEY is configured. No scraping.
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
