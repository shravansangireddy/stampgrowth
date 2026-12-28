-- 20261224i: customer design pages — QR module shapes, staff email
-- invitations, support ticket categories.
-- Idempotent: safe to run twice. Code also tolerates these being absent
-- (module shape defaults to classic, invites/categories degrade), but
-- run this before/with the patch zip so the new features work.

-- QR module (dot) shape, independent of the frame style in qr_style.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='qr_module_style');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN qr_module_style VARCHAR(20) NOT NULL DEFAULT ''classic''', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Support ticket category.
SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='support_tickets' AND COLUMN_NAME='category');
SET @s := IF(@c=0, 'ALTER TABLE support_tickets ADD COLUMN category VARCHAR(30) NOT NULL DEFAULT ''general''', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Staff email invitations: only the SHA-256 token hash is stored.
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
