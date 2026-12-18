-- StampGrowth migration 010: API key scopes (build 20261217e, MCP Phase 1)
--
-- Keys used to be all-or-nothing: any key could read every customer,
-- add stamps and redeem rewards. That's the wrong thing to hand an AI
-- assistant. Scopes: analytics (MCP read-only, PII masked),
-- customers_pii (unmask), marketing (REST reads), staff (REST counter
-- actions), full (everything).
--
-- Existing keys default to 'full' so live POS integrations don't break.
-- New keys default to analytics-only in the dashboard. IDEMPOTENT: the
-- guard makes a re-run a no-op, and it never rewrites scopes someone
-- has already chosen.
--
-- IMPORTANT: select the StampGrowth database in phpMyAdmin first, or
-- DATABASE() is NULL and the guard sees nothing (same trap as 009).
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='api_keys' AND COLUMN_NAME='scopes');
SET @s := IF(@c=0, "ALTER TABLE api_keys ADD COLUMN scopes VARCHAR(190) NOT NULL DEFAULT 'full'", 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;
