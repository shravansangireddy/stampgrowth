-- StampGrowth migration 011: Google review collection (build 20261220a)
-- IDEMPOTENT: safe to run more than once on MySQL 8 / MariaDB 10.4+.
-- New tables use CREATE TABLE IF NOT EXISTS; new columns and the one new
-- foreign key on an existing table are added only when missing
-- (information_schema guard + prepared statement), same as 002.
--
-- What changes and why:
--   * review_requests is the single record of every time we asked, whatever
--     triggered it. One table is what makes the cooldown real — a redemption
--     ask in March has to be able to stop a milestone ask in April — and it's
--     what makes clicks countable, since the wallet links to /r/{token}
--     rather than straight to Google. clicked_at means the customer opened
--     the Google review page. Google never reports back who actually
--     reviewed, so no column here claims otherwise.
--   * feedback.location_id, because without it the feedback page had to
--     guess which shop's listing to offer and guessed the first location
--     that had a URL. Existing rows stay NULL and fall back to the
--     business-level listing; we don't invent a location for them.
--   * google_place_id on businesses and locations, next to the pasted URL
--     that's already there. A Place ID builds a write-a-review link we can
--     check the shape of, so ReviewService prefers it.
--   * Owner settings on businesses: asks on by default, one ask per customer
--     per 90 days, milestone asks every 5 lifetime real stamps (0 = off).
--     Asks still don't happen until a Google listing resolves, so the
--     default doesn't put an unanswerable card in anyone's wallet.
--   * The feedback_low email stops promising that low ratings are never sent
--     to Google. Every customer now gets the same screen with both choices.
SET NAMES utf8mb4;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='google_place_id');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN google_place_id VARCHAR(255) NULL AFTER google_review_url', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='review_enabled');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN review_enabled TINYINT(1) NOT NULL DEFAULT 1', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='review_cooldown_days');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN review_cooldown_days INT NOT NULL DEFAULT 90', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='businesses' AND COLUMN_NAME='review_milestone_stamps');
SET @s := IF(@c=0, 'ALTER TABLE businesses ADD COLUMN review_milestone_stamps INT NOT NULL DEFAULT 5', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='locations' AND COLUMN_NAME='google_place_id');
SET @s := IF(@c=0, 'ALTER TABLE locations ADD COLUMN google_place_id VARCHAR(255) NULL AFTER google_review_url', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

SET @c := (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='feedback' AND COLUMN_NAME='location_id');
SET @s := IF(@c=0, 'ALTER TABLE feedback ADD COLUMN location_id INT UNSIGNED NULL AFTER customer_id', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- Deleting a location shouldn't delete the feedback left there, so the
-- feedback keeps its words and loses only the pointer.
SET @c := (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='feedback' AND CONSTRAINT_NAME='fk_feedback_location');
SET @s := IF(@c=0, 'ALTER TABLE feedback ADD CONSTRAINT fk_feedback_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL', 'SELECT 1');
PREPARE stmt FROM @s; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- source_id has no foreign key on purpose: it points at a reward for a
-- redemption or an unlocked reward, and at a stamp for a milestone.
CREATE TABLE IF NOT EXISTS review_requests (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  customer_id INT UNSIGNED NULL,
  trigger_type ENUM('redemption','reward_unlocked','milestone','manual') NOT NULL,
  source_id INT UNSIGNED NULL,
  token VARCHAR(64) NOT NULL UNIQUE,
  channel VARCHAR(30) NOT NULL DEFAULT 'wallet',
  shown_at DATETIME NULL,
  clicked_at DATETIME NULL,
  dismissed_at DATETIME NULL,
  feedback_id INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_review_business (business_id, created_at),
  INDEX idx_review_customer (business_id, customer_id, created_at),
  INDEX idx_review_pending (customer_id, created_at),
  CONSTRAINT fk_review_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_review_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  -- SET NULL, like feedback: deleting a customer shouldn't rewrite the
  -- owner's history of how many people they asked.
  CONSTRAINT fk_review_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_review_feedback FOREIGN KEY (feedback_id) REFERENCES feedback(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Owner alert copy. REPLACE rather than a whole new body, so a template the
-- owner or an admin has edited keeps their wording and loses only the
-- sentence that stopped being true. Re-running it finds nothing to replace.
UPDATE email_templates
   SET body_html = REPLACE(body_html, 'Low ratings are never sent to Google.',
         'Every customer is offered the same choice: a Google review or private feedback to you.')
 WHERE slug = 'feedback_low';
UPDATE email_templates SET name = 'Private customer feedback'
 WHERE slug = 'feedback_low' AND name = 'Private low-rating feedback';

-- Live salon niche copy (seed fix doesn't reach existing rows).
UPDATE niche_pages SET copy_html = REPLACE(copy_html,
  'Post-visit feedback that routes happy clients to Google reviews',
  'Post-visit review requests that ask every client the same way, with private feedback alongside the Google option')
 WHERE copy_html LIKE '%routes happy clients%';
