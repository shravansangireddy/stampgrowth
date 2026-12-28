-- StampGrowth migration 014: Google Business Profile review monitoring +
-- AI reply drafts (build 20261220d, Review Monitoring Phases C+D)
-- IDEMPOTENT: CREATE TABLE IF NOT EXISTS plus ON DUPLICATE KEY UPDATE
-- plan-feature seeds, so running it twice changes nothing.
--
-- Migration 013 watched the public totals because that was all Google would
-- share without the owner's permission. This is the other half: when an
-- owner connects their own Google Business Profile through OAuth, Google
-- itself hands us that shop's reviews through the official Business Profile
-- APIs, and lets the owner reply without leaving the dashboard. Everything
-- here hangs off that consent. There is no scraping path, no third-party
-- review feed, and no table where a competitor's reviews could land.
--
--   * gbp_connections holds one OAuth connection per business. Tokens are
--     stored only as AES-256-GCM ciphertext (CryptoService, keyed from
--     APP_KEY), and last_error only ever holds Google's status word, never a
--     message that might echo request details.
--   * gbp_locations is what discovery found under that Google account, each
--     row optionally mapped to one of the shop's own locations. The owner
--     chooses the mapping; we only pre-fill it when the Place ID matches a
--     location they already saved.
--   * google_reviews is the synced copy, and it's deliberately temporary
--     where the words are concerned. Google's Business Profile policies cap
--     stored review content at 30 days, so content_fetched_at is the clock:
--     a sync refreshes it for everything Google returned again, and
--     purgeExpiredContent() nulls the comment, the reviewer's name and the
--     reply text once 30 days pass without a refresh. Stars, dates and
--     reply_state stay, because they're the shop's own history in aggregate
--     and reply_state is what keeps "needs a response" honest after the
--     reply text is gone.
--   * review_ai_settings and ai_draft_usage back the reply-draft assistant:
--     the shop's voice, and a per-month counter that only moves when a draft
--     actually comes back. Drafts are never posted automatically, and no
--     draft text is stored here — the owner edits it in the reply box and
--     Google becomes the only copy once they press post.
--
-- Plan gates: review_monitoring and ai_reply_drafts are GROWTH+.
-- ai_reply_drafts carries the monthly draft allowance as its feature_value
-- (0 / 50 / 300) rather than a plain 1, because PlanService::hasFeature()
-- already treats any value other than '0' and '' as on, and one row that
-- answers both "is it included" and "how many" can't disagree with itself.
SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS gbp_connections (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  -- AES-256-GCM ciphertext, 'v1.' prefixed (CryptoService). Plaintext tokens
  -- never reach this table, a log, or a browser.
  access_token_enc TEXT NULL,
  refresh_token_enc TEXT NULL,
  token_expires_at DATETIME NULL,
  scopes VARCHAR(500) NULL,
  -- From the OpenID id_token Google returns with the code exchange, shown in
  -- the dashboard so the owner can see which Google account they connected.
  -- Nullable because a connection is still a connection without it.
  google_email VARCHAR(190) NULL,
  -- connected, or revoked when Google answers invalid_grant on refresh (the
  -- owner removed our access, or the refresh token expired). Transient
  -- failures keep 'connected' and only stamp last_error, since a network
  -- blip isn't evidence the consent went away.
  status VARCHAR(30) NOT NULL DEFAULT 'connected',
  connected_by INT UNSIGNED NULL,
  connected_at DATETIME NULL,
  -- Google's status or error word only (invalid_grant, HTTP_500, ...).
  last_error VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gbpconn_business (business_id),
  CONSTRAINT fk_gbpconn_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS gbp_locations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  -- Resource names exactly as Google spells them: 'accounts/{id}' from the
  -- Account Management API and 'locations/{id}' from Business Information.
  -- The v4 reviews API wants them joined, so we keep both halves rather
  -- than a pre-joined string we'd have to take apart again.
  google_account_name VARCHAR(255) NOT NULL,
  google_location_name VARCHAR(255) NOT NULL,
  title VARCHAR(255) NULL,
  address VARCHAR(500) NULL,
  place_id VARCHAR(255) NULL,
  -- The shop's own location this listing belongs to, when the owner (or an
  -- exact Place ID match) has said so. NULL is fine: an unmapped listing
  -- still syncs, it just isn't attributed to a branch.
  location_id INT UNSIGNED NULL,
  -- Off until the owner switches a listing on. An account can manage listings
  -- that aren't this shop's, and connecting shouldn't fetch all of them.
  sync_enabled TINYINT(1) NOT NULL DEFAULT 0,
  -- NULL last_synced_at is the baseline marker. The first successful sync
  -- stores the reviews that were there all along without alerting on any of
  -- them; only reviews that appear after that earn an inbox row.
  last_synced_at DATETIME NULL,
  next_sync_at DATETIME NULL,
  consecutive_failures INT NOT NULL DEFAULT 0,
  last_error VARCHAR(60) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_gbploc_listing (business_id, google_location_name),
  INDEX idx_gbploc_due (sync_enabled, next_sync_at),
  INDEX idx_gbploc_place (place_id),
  CONSTRAINT fk_gbploc_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  -- Deleting a branch unmaps the listing; it doesn't disconnect Google.
  CONSTRAINT fk_gbploc_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS google_reviews (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  gbp_location_id INT UNSIGNED NOT NULL,
  -- Copied from the listing's mapping at sync time, so reports by branch
  -- don't need the mapping to still exist. Remapping a listing updates the
  -- rows it already produced.
  location_id INT UNSIGNED NULL,
  -- Google's reviewId, the opaque last segment of the review resource name.
  -- The full name is rebuilt from the listing when we reply, which keeps
  -- this column comfortably inside the unique key.
  external_review_id VARCHAR(255) NOT NULL,
  -- NULL only when Google sends STAR_RATING_UNSPECIFIED, which shouldn't
  -- happen for a real review and shouldn't become a made-up number if it does.
  stars TINYINT NULL,
  comment TEXT NULL,
  reviewer_name VARCHAR(190) NULL,
  review_created_at DATETIME NULL,
  review_updated_at DATETIME NULL,
  reply_comment TEXT NULL,
  reply_updated_at DATETIME NULL,
  -- 'replied' or NULL, derived from whether Google returned a reply (or we
  -- just posted one). It survives the 30-day content purge on purpose:
  -- losing it would tell the owner every old review still needs an answer.
  reply_state VARCHAR(30) NULL,
  -- When Google last returned this review's words, and when we erased them.
  -- A later sync that returns the review again refreshes the first and
  -- clears the second, so a shop that stays connected keeps its recent
  -- reviews readable without us ever holding stale content past 30 days.
  content_fetched_at DATETIME NULL,
  content_purged_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_greview_external (business_id, external_review_id),
  INDEX idx_greview_business (business_id, review_created_at),
  INDEX idx_greview_location (gbp_location_id, review_created_at),
  INDEX idx_greview_fetched (content_fetched_at),
  CONSTRAINT fk_greview_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  -- Disconnecting deletes the listings, and the reviews go with them.
  CONSTRAINT fk_greview_gbplocation FOREIGN KEY (gbp_location_id) REFERENCES gbp_locations(id) ON DELETE CASCADE,
  CONSTRAINT fk_greview_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- One row per business, created only when the owner saves their voice.
-- AiReplyService::defaults() matches these column defaults.
CREATE TABLE IF NOT EXISTS review_ai_settings (
  business_id INT UNSIGNED NOT NULL PRIMARY KEY,
  tone VARCHAR(40) NOT NULL DEFAULT 'warm',
  sign_off VARCHAR(190) NULL,
  -- Where an unhappy customer can reach a human ("call us on ...", an email).
  -- Offered to the model only for 1-3 star reviews, since a five-star thank
  -- you that recites a complaints line reads like a form letter.
  low_rating_contact VARCHAR(255) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT fk_raisettings_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS ai_draft_usage (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  `month` CHAR(7) NOT NULL,
  drafts_used INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_aidraft_month (business_id, `month`),
  CONSTRAINT fk_aidraft_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- GROWTH and PREMIUM connect Google and read real reviews; LITE keeps review
-- collection, manual snapshots and the private-feedback email. Keyed on slug
-- rather than plan id, because ids are a seed detail.
INSERT INTO plan_features (plan_id, feature_key, feature_value, label)
SELECT p.id, 'review_monitoring',
       CASE p.slug WHEN 'lite' THEN '0' WHEN 'growth' THEN '1' WHEN 'premium' THEN '1' END,
       'Google review monitoring (Business Profile sync, replies)'
  FROM plans p
 WHERE p.slug IN ('lite','growth','premium')
ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value), label=VALUES(label);

-- The value is the monthly draft allowance, not a boolean. See the header.
INSERT INTO plan_features (plan_id, feature_key, feature_value, label)
SELECT p.id, 'ai_reply_drafts',
       CASE p.slug WHEN 'lite' THEN '0' WHEN 'growth' THEN '50' WHEN 'premium' THEN '300' END,
       'AI reply drafts per month'
  FROM plans p
 WHERE p.slug IN ('lite','growth','premium')
ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value), label=VALUES(label);
