-- StampGrowth migration 016: the digital customer starter kit (20261220f)
-- IDEMPOTENT: one CREATE TABLE IF NOT EXISTS, so running it twice changes
-- nothing. No data is seeded and nothing existing is altered.
--
-- The kit's checklist detects what the server can honestly detect from
-- rows that already exist: a Google listing on the business or a location,
-- a review_alert_preferences row, review asks, Google-link clicks and
-- private feedback. What it can't see is the physical half — a counter
-- card printed and placed, staff briefed, a test scan from the printed
-- card — so those ticks need somewhere to live.
--
-- One row per shop per step, with source keeping the owner's ticks
-- ('manual') apart from things the server recorded itself ('auto', today
-- only the kit/poster download). That split matters when someone unticks
-- a step: deleting their tick must never erase a real download, and a
-- download must never look like the owner claimed they'd printed it.
--
-- The older onboarding_checklist table stays as it is. It still owns
-- poster_downloaded_at, dismissed_at and completed_at for every plan, and
-- the kit reads it rather than duplicating it.
--
-- Code before migration is safe: every read here fails soft to "nothing
-- ticked yet", and a tick that can't be saved says so instead of
-- pretending. Migration before code is safer still, so deploy in that
-- order.

SET NAMES utf8mb4;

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
