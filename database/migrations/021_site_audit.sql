-- 20261227a: Website Site Audit for subscribed members.
-- Adapted from the Next.js/Postgres/Redis sprint spec to PHP/MySQL:
-- no worker/queue tables, the bounded crawl runs synchronously and the
-- run row carries queued/running/completed/failed status.
-- Idempotent: safe to run twice. Code defaults a missing site_audit
-- plan_features row from PlanService::FEATURE_MATRIX (all four plans),
-- but the tables must exist before members can add sites, so run this
-- before/with the patch zip.

CREATE TABLE IF NOT EXISTS site_audit_sites (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  business_id INT UNSIGNED NOT NULL,
  url VARCHAR(500) NOT NULL,
  host VARCHAR(255) NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_site_audit_site (business_id, url),
  INDEX idx_site_audit_sites_business (business_id),
  CONSTRAINT fk_site_audit_sites_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_site_audit_sites_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_audit_runs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  site_id INT UNSIGNED NOT NULL,
  business_id INT UNSIGNED NOT NULL,
  status ENUM('queued','running','completed','failed') NOT NULL DEFAULT 'queued',
  score TINYINT UNSIGNED NULL,
  pages_crawled INT UNSIGNED NULL,
  error_message VARCHAR(500) NULL,
  started_at DATETIME NULL,
  finished_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_site_audit_runs_business (business_id, created_at),
  INDEX idx_site_audit_runs_site (site_id, id),
  CONSTRAINT fk_site_audit_runs_site FOREIGN KEY (site_id) REFERENCES site_audit_sites(id) ON DELETE CASCADE,
  CONSTRAINT fk_site_audit_runs_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_audit_pages (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_id INT UNSIGNED NOT NULL,
  url VARCHAR(500) NOT NULL,
  status_code SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  title VARCHAR(500) NULL,
  meta_description VARCHAR(500) NULL,
  h1_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
  depth TINYINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_site_audit_pages_run (run_id),
  CONSTRAINT fk_site_audit_pages_run FOREIGN KEY (run_id) REFERENCES site_audit_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS site_audit_issues (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  run_id INT UNSIGNED NOT NULL,
  severity ENUM('critical','warning','notice') NOT NULL,
  issue_key VARCHAR(60) NOT NULL,
  title VARCHAR(200) NOT NULL,
  detail VARCHAR(500) NOT NULL,
  affected_url VARCHAR(500) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_site_audit_issues_run (run_id, severity),
  CONSTRAINT fk_site_audit_issues_run FOREIGN KEY (run_id) REFERENCES site_audit_runs(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Included on every paid plan; the subscription-status gate in
-- SiteAuditService is the real lock (trialing/active only).
INSERT IGNORE INTO plan_features (plan_id, feature_key, feature_value, label)
  SELECT p.id, 'site_audit', '1', 'Website Site Audit (subscribed members)'
  FROM plans p
  WHERE p.slug IN ('lite', 'growth', 'premium', 'reviews');
