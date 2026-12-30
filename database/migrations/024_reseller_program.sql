-- StampGrowth migration 024: reseller / partner program (20261229a)
-- IDEMPOTENT: CREATE TABLE IF NOT EXISTS, INSERT IGNORE for seed rows.
--
-- The gap between StampGrowth and TapFive on distribution: TapFive runs a
-- field-sales reseller program (route app, demo kit, 25% recurring
-- commission) that StampGrowth lacks entirely. This table backs the public
-- reseller application form at /reseller-program/apply — not a full partner
-- portal yet, but a genuine intake that a human reviews, so a distributor
-- doesn't land in the contact form's same queue as a café with a stamp
-- question.
--
-- Reseller applications are separate from CRM leads because the decision is
-- different (accept/reject a partner vs. nurture a prospect), the data is
-- different (territory, existing book, hardware comfort), and the follow-up
-- is different (a kit and a contract vs. an email drip).

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS reseller_applications (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  -- Contact
  contact_name VARCHAR(160) NOT NULL,
  contact_email VARCHAR(190) NOT NULL,
  contact_phone VARCHAR(40) NULL,
  company_name VARCHAR(190) NULL,
  website_url VARCHAR(500) NULL,
  -- Fit
  territory VARCHAR(255) NOT NULL,
  verticals TEXT NULL,
  current_book INT UNSIGNED NULL,
  reason TEXT NOT NULL,
  -- Review state
  status ENUM('new','reviewing','accepted','rejected','inactive') NOT NULL DEFAULT 'new',
  admin_notes TEXT NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  -- Tracking
  referral_code VARCHAR(40) NULL,
  utm_source VARCHAR(100) NULL,
  utm_medium VARCHAR(100) NULL,
  utm_campaign VARCHAR(100) NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  INDEX idx_reseller_status (status, created_at),
  INDEX idx_reseller_email (contact_email),
  CONSTRAINT fk_reseller_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Track the referral code in the same referral system used for business
-- referrals. A reseller's code credits them 6 months per paid conversion.
-- We reuse the existing referral_bonus_ledger rather than building a
-- parallel commission engine: the reseller is just a referrer with a
-- different landing page, and the bonus mechanics are identical.
