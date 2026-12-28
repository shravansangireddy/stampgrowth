-- 20261228d: business website URL (Branding field, public page link).
-- Idempotent: safe to run twice. Code tolerates the column being
-- absent (separate update, null-safe reads), so run before/with patch.

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='website_url');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN website_url VARCHAR(255) NULL', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;
