-- StampGrowth migration 013: interim review alerts (build 20261220c)
-- IDEMPOTENT: CREATE TABLE IF NOT EXISTS plus an ON DUPLICATE KEY UPDATE
-- plan-feature seed, so running it twice changes nothing.
--
-- What this is, and what it isn't. Until Google Business Profile API access
-- exists (Phase C), nobody can be told "you got a 2-star review from Sam" —
-- Google simply doesn't share that. What the official Places API (New) does
-- share is the listing's public rating and review count, so cron polls those
-- two numbers every six hours for GROWTH+ listings that have their own Place
-- ID and raises an alert when a total actually moves. No scraping, no review
-- text, no reviewer names; the columns below don't even have anywhere to put
-- them, which is deliberate. external_review_id and stars are here now so
-- Phase C's real reviews can land in the same inbox without another redesign.
--
--   * review_alerts is the inbox: count went up, count went down, rating
--     changed, or a 1-3 star private feedback note arrived. One row per
--     thing worth the owner's attention, with snooze/handled triage.
--   * review_alert_preferences is one row per business, created only when
--     the owner saves settings (or cron stamps a digest/weekly cycle).
--     ReviewAlertService::defaults() matches the column defaults here, so a
--     missing row and an untouched row mean exactly the same thing.
--   * review_monitoring_state is the polling bookkeeping: the alert baseline
--     we compare against, the totals the last poll actually saw, and when to
--     ask Google again.
--
-- Review collection stays on every plan; only the monitoring and inbox are
-- GROWTH+. Private-feedback alerts are recorded for LITE too, so a shop that
-- upgrades finds its history waiting rather than an empty inbox.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS review_alerts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NULL,
  -- VARCHAR, not ENUM: 'new_review' arrives with Business Profile access,
  -- and adding a type shouldn't need a schema change on a live table.
  -- Today: count_increase, count_decrease, rating_change, private_feedback.
  alert_type VARCHAR(40) NOT NULL,
  -- places_api, private_feedback, and later gbp. Same reasoning as above.
  source VARCHAR(30) NOT NULL,
  feedback_id INT UNSIGNED NULL,
  external_review_id VARCHAR(255) NULL,
  stars TINYINT NULL,
  previous_count INT NULL,
  current_count INT NULL,
  count_delta INT NULL,
  previous_rating DECIMAL(2,1) NULL,
  current_rating DECIMAL(2,1) NULL,
  listing_url VARCHAR(500) NULL,
  payload_json TEXT NULL,
  status ENUM('new','snoozed','handled') NOT NULL DEFAULT 'new',
  snooze_until DATETIME NULL,
  handled_at DATETIME NULL,
  handled_by INT UNSIGNED NULL,
  -- Delivery bookkeeping. emailed_at / push_sent_at mean that channel really
  -- went out; instant_processed_at means the instant path has dealt with the
  -- row (including "both channels off" and "owner handled it in the inbox
  -- first"), which is what stops cron reconsidering it every five minutes.
  -- digest_sent_at is the same idea for the daily digest cycle.
  emailed_at DATETIME NULL,
  push_sent_at DATETIME NULL,
  digest_sent_at DATETIME NULL,
  instant_processed_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  -- One inbox row per private feedback note, however often the hook runs.
  -- MySQL lets a unique key hold any number of NULLs, so Places alerts
  -- (feedback_id NULL) don't collide with each other.
  UNIQUE KEY uq_ralert_feedback (feedback_id),
  UNIQUE KEY uq_ralert_external (business_id, external_review_id),
  INDEX idx_ralert_inbox (business_id, status, created_at),
  INDEX idx_ralert_business (business_id, created_at),
  INDEX idx_ralert_pending (instant_processed_at, digest_sent_at, created_at),
  CONSTRAINT fk_ralert_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  -- Deleting a location shouldn't erase the alerts it produced.
  CONSTRAINT fk_ralert_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL,
  CONSTRAINT fk_ralert_feedback FOREIGN KEY (feedback_id) REFERENCES feedback(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_alert_preferences (
  business_id INT UNSIGNED NOT NULL PRIMARY KEY,
  email_enabled TINYINT(1) NOT NULL DEFAULT 1,
  push_enabled TINYINT(1) NOT NULL DEFAULT 1,
  delivery ENUM('instant','daily_digest') NOT NULL DEFAULT 'instant',
  quiet_hours_enabled TINYINT(1) NOT NULL DEFAULT 0,
  -- 'H:i' in the shop's own timezone (businesses.timezone). Overnight
  -- windows like 22:00-08:00 are the normal case, not an error.
  quiet_start VARCHAR(5) NOT NULL DEFAULT '22:00',
  quiet_end VARCHAR(5) NOT NULL DEFAULT '08:00',
  weekly_report_enabled TINYINT(1) NOT NULL DEFAULT 1,
  -- Reviews the count must move before we bother the owner. The baseline
  -- holds still until this is crossed, so +1, +1, +1 against a threshold
  -- of 3 alerts on the third one instead of never alerting at all.
  min_count_change INT NOT NULL DEFAULT 1,
  -- Scheduler markers for the digest / weekly cycles, stamped even when a
  -- cycle had nothing to send, so an alert at 3pm doesn't trigger that
  -- morning's digest late. They are not proof an email went out.
  last_digest_at DATETIME NULL,
  last_weekly_report_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_ralertprefs_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- location_id 0 is the business-level ("main") listing. A real NULL can't
-- sit in the unique key without letting duplicate main rows in, so the
-- sentinel earns its keep; the price is no foreign key on location_id,
-- because 0 isn't a location. Queries always start from businesses and
-- locations and join this table, so a state row left behind by a deleted
-- location is simply never read again.
CREATE TABLE IF NOT EXISTS review_monitoring_state (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  location_id INT UNSIGNED NOT NULL DEFAULT 0,
  place_id VARCHAR(255) NOT NULL,
  -- The alert baseline: the totals the next poll is compared against. These
  -- only move when an alert fires (or the Place ID changes), which is what
  -- lets small moves accumulate towards min_count_change.
  last_count INT NULL,
  last_rating DECIMAL(2,1) NULL,
  -- What the most recent poll actually saw, threshold or not. The dashboard
  -- shows these, because showing a held baseline as "your current total"
  -- would be quietly wrong for any shop that raised its threshold.
  observed_count INT NULL,
  observed_rating DECIMAL(2,1) NULL,
  last_polled_at DATETIME NULL,
  next_poll_at DATETIME NULL,
  -- Google's status word only (NOT_FOUND, RESOURCE_EXHAUSTED, ...). The error
  -- message can echo request details and never reaches the database.
  last_error VARCHAR(60) NULL,
  consecutive_failures INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_rmonitor_listing (business_id, location_id),
  INDEX idx_rmonitor_due (next_poll_at),
  CONSTRAINT fk_rmonitor_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- GROWTH and PREMIUM monitor listings and get the inbox; LITE keeps review
-- collection, manual snapshots and the private-feedback email it already had.
-- Keyed on slug rather than plan id, because ids are a seed detail.
INSERT INTO plan_features (plan_id, feature_key, feature_value, label)
SELECT p.id, 'review_alerts',
       CASE p.slug WHEN 'lite' THEN '0' WHEN 'growth' THEN '1' WHEN 'premium' THEN '1' END,
       'Review alerts inbox (Google listing monitoring)'
  FROM plans p
 WHERE p.slug IN ('lite','growth','premium')
ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value), label=VALUES(label);
