-- LoyaltyStamp demo seed 006 (build 20261213g): Scoop & Smile referred
-- Daily Grind Coffee. Daily Grind has not made its first package payment
-- yet, so Scoop's 6-month bonus is 'pending-payment' (it is earned only
-- when Daily Grind first pays); Daily Grind's 1-month referred bonus is
-- shown as applied to its trial. Idempotent: safe to run more than once.
SET NAMES utf8mb4;

UPDATE businesses b
JOIN businesses r ON r.slug='scoop-smile'
SET b.referred_by_business_id = r.id
WHERE b.slug='daily-grind' AND (b.referred_by_business_id IS NULL OR b.referred_by_business_id = r.id);

INSERT IGNORE INTO referral_bonus_ledger
  (business_id, referrer_business_id, referred_business_id, type,
   months_total, months_remaining, status, note)
SELECT r.id, r.id, b.id, 'referrer_6mo', 6, 0, 'pending-payment',
       'Demo: 6 months free earned when Daily Grind makes its first package payment'
FROM businesses r JOIN businesses b ON b.slug='daily-grind'
WHERE r.slug='scoop-smile';

INSERT IGNORE INTO referral_bonus_ledger
  (business_id, referrer_business_id, referred_business_id, type,
   months_total, months_remaining, status, earned_at, expires_at, note)
SELECT b.id, r.id, b.id, 'referred_1mo', 1, 0, 'applied', NOW(),
       DATE_ADD(NOW(), INTERVAL 24 MONTH),
       'Demo: 1 month free applied as trial extension at signup'
FROM businesses r JOIN businesses b ON b.slug='daily-grind'
WHERE r.slug='scoop-smile';
