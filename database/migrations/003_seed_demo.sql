-- LoyaltyStamp demo seed for migration 003 (build 20261213c). Idempotent:
-- plain UPDATEs by slug, safe to re-run. Gives Scoop & Smile an Ice Cream
-- template design and Daily Grind a Cafe design, sets quarterly plan prices
-- and enables milestone pushes on demo programs.
SET NAMES utf8mb4;

UPDATE businesses SET
  card_template='ice-cream', card_bg_color='#db2777', card_stamp_color='#f59e0b',
  card_reward_color='#fde68a', card_text_color='#ffffff',
  card_stamp_icon='scoop', card_reward_icon='scoop',
  qr_style='rounded', qr_color='#831843', qr_bg_color='#ffffff', qr_center_logo=0
WHERE slug='scoop-smile';

UPDATE businesses SET
  card_template='cafe', card_bg_color='#6b4f35', card_stamp_color='#e5d3b3',
  card_reward_color='#f59e0b', card_text_color='#ffffff',
  card_stamp_icon='coffee', card_reward_icon='coffee',
  qr_style='elegant', qr_color='#3f2d20', qr_bg_color='#ffffff', qr_center_logo=0
WHERE slug='daily-grind';

UPDATE plans SET price_quarterly=26.99 WHERE slug='lite';
UPDATE plans SET price_quarterly=80.99 WHERE slug='growth';
UPDATE plans SET price_quarterly=215.99 WHERE slug='premium';

UPDATE loyalty_programs SET milestone_push_enabled=1
WHERE business_id IN (SELECT id FROM businesses WHERE slug IN ('scoop-smile','daily-grind'));
