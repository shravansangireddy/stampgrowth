-- 20261227b: Site Audit is enabled per business by Super Admin.
-- Kalyani, 2026-12-27: default OFF for every existing and new business,
-- including her own. Access needs BOTH an active/trialing subscription
-- AND site_audit_enabled=1 (set only from the Super Admin panel).
-- Idempotent: safe to run twice. Adding the column with DEFAULT 0
-- leaves every existing business off; nothing here enables anyone.
-- Code fails closed (locked) while the column is absent, so run this
-- before/with the patch zip.

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='site_audit_enabled');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN site_audit_enabled TINYINT(1) NOT NULL DEFAULT 0', 'SELECT 1');
PREPARE st FROM @s; EXECUTE st; DEALLOCATE PREPARE st;

-- Pricing label now says how access actually works.
UPDATE plan_features
   SET label='Website Site Audit (subscribed members, enabled on request)'
 WHERE feature_key='site_audit';
