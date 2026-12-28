-- StampGrowth migration 017: physical NFC/QR review kit ordering (20261220g)
-- IDEMPOTENT: CREATE TABLE IF NOT EXISTS throughout, and the product seed is
-- INSERT IGNORE keyed on slug, so running this twice changes nothing and
-- re-running it later won't overwrite a price, name or active flag Kalyani
-- has since edited in the admin. Nothing existing is altered.
--
-- The important thing about this schema is what it refuses to assume.
-- StampGrowth has no kit supplier, inventory or approved fulfilment yet, so
-- an order starts life as 'requested' with shipping_cents and tax_cents NULL
-- and total_confirmed=0. NULL there means "nobody has worked this out yet",
-- which is a different fact from 0 ("we checked, and it's free"), and the
-- customer copy depends on being able to tell them apart. An admin confirms
-- the real total by hand; only then does money enter the picture, and even
-- then card payment stays off unless REVIEW_KITS_STRIPE_ENABLED is set.
--
-- Money is integer cents everywhere. Prices and names are copied onto each
-- order item at order time, so editing a product next month can't rewrite
-- what somebody agreed to this month. Bundle contents are copied too, which
-- is what lets the programming sheet expand a bundle into physical pieces
-- even after the bundle itself changes.
--
-- Seeded prices (Card/Sticker $14.95, Plate $29.95, Stand $39.95, two
-- bundles) are proposals, not decisions: price_confirmed starts at 0 and the
-- admin shows a banner until Kalyani confirms each one against a real
-- supplier quote. The public page shows them with explicit order-request
-- framing — the final total including shipping is confirmed before any
-- payment — rather than pretending a warehouse exists.
--
-- Idempotency: (business_id, idempotency_key) is unique. A double-click, a
-- retried POST or a refreshed confirmation finds the order it already made
-- instead of making a twin.
--
-- Code before migration is safe: product reads fail soft to "no kits listed
-- yet" and the order form says ordering isn't open rather than erroring.
-- Migration before code is safer still, so deploy in that order.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS review_kit_products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  slug VARCHAR(60) NOT NULL UNIQUE,
  name VARCHAR(160) NOT NULL,
  tagline VARCHAR(255) NOT NULL DEFAULT '',
  description TEXT NULL,
  -- Which of our own SVG mockups the pages draw (card/stand/sticker/plate/
  -- bundle). Mockups are labelled as mockups; there is no stock to photograph.
  mockup VARCHAR(20) NOT NULL DEFAULT 'card',
  price_cents INT UNSIGNED NOT NULL,
  -- 0 until Kalyani confirms the price against a supplier quote in admin.
  price_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  -- Bundles only: {"nfc-card":1,"sticker":2,...}. NULL for single pieces.
  contents_json JSON NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  sort_order INT NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_kit_orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(30) NOT NULL UNIQUE,
  business_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NULL,
  -- SET NULL, not CASCADE: deleting a location must not delete order history.
  -- The name snapshot keeps the record readable either way.
  location_id INT UNSIGNED NULL,
  location_name VARCHAR(160) NULL,
  status ENUM('requested','confirmed','paid','programmed','shipped','delivered','cancelled')
    NOT NULL DEFAULT 'requested',
  payment_status ENUM('unpaid','paid','refunded') NOT NULL DEFAULT 'unpaid',
  payment_method VARCHAR(20) NULL,
  currency VARCHAR(3) NOT NULL DEFAULT 'USD',
  items_subtotal_cents INT UNSIGNED NOT NULL DEFAULT 0,
  -- NULL = not worked out yet. Never default these to 0.
  shipping_cents INT UNSIGNED NULL,
  tax_cents INT UNSIGNED NULL,
  total_cents INT UNSIGNED NOT NULL DEFAULT 0,
  total_confirmed TINYINT(1) NOT NULL DEFAULT 0,
  -- Was a Google listing connected when they ordered? Live readiness is
  -- re-checked on the programming sheet; this is the historical fact.
  listing_connected TINYINT(1) NOT NULL DEFAULT 0,
  contact_email VARCHAR(190) NOT NULL,
  contact_phone VARCHAR(40) NULL,
  ship_name VARCHAR(160) NOT NULL,
  ship_company VARCHAR(160) NULL,
  ship_address1 VARCHAR(255) NOT NULL,
  ship_address2 VARCHAR(255) NULL,
  ship_city VARCHAR(100) NOT NULL,
  ship_state VARCHAR(60) NOT NULL DEFAULT '',
  ship_postal_code VARCHAR(20) NOT NULL,
  ship_country VARCHAR(2) NOT NULL DEFAULT 'US',
  customer_notes TEXT NULL,
  admin_notes TEXT NULL,
  carrier VARCHAR(80) NULL,
  tracking_number VARCHAR(120) NULL,
  tracking_url VARCHAR(500) NULL,
  stripe_checkout_session_id VARCHAR(255) NULL,
  stripe_payment_intent_id VARCHAR(255) NULL,
  stripe_amount_cents INT UNSIGNED NULL,
  idempotency_key VARCHAR(80) NOT NULL,
  confirmed_at DATETIME NULL,
  paid_at DATETIME NULL,
  programmed_at DATETIME NULL,
  shipped_at DATETIME NULL,
  delivered_at DATETIME NULL,
  cancelled_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_kit_order_idempotency (business_id, idempotency_key),
  INDEX idx_kit_orders_status (status, created_at),
  INDEX idx_kit_orders_business (business_id, created_at),
  CONSTRAINT fk_kit_order_business FOREIGN KEY (business_id) REFERENCES businesses(id) ON DELETE CASCADE,
  CONSTRAINT fk_kit_order_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_kit_order_location FOREIGN KEY (location_id) REFERENCES locations(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS review_kit_order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  -- Snapshots: the order keeps saying what was agreed, whatever admin
  -- edits later. contents_json is the bundle as it was when ordered.
  product_slug VARCHAR(60) NOT NULL,
  product_name VARCHAR(160) NOT NULL,
  mockup VARCHAR(20) NOT NULL DEFAULT 'card',
  contents_json JSON NULL,
  unit_price_cents INT UNSIGNED NOT NULL,
  quantity INT UNSIGNED NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_kit_items_order (order_id),
  CONSTRAINT fk_kit_item_order FOREIGN KEY (order_id) REFERENCES review_kit_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_kit_item_product FOREIGN KEY (product_id) REFERENCES review_kit_products(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Every status change, who made it, and what was said. internal_note never
-- reaches the customer; customer_note is the line that went in their email.
CREATE TABLE IF NOT EXISTS review_kit_order_events (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  from_status VARCHAR(20) NULL,
  to_status VARCHAR(20) NOT NULL,
  actor_type ENUM('admin','customer','system','stripe') NOT NULL DEFAULT 'system',
  actor_user_id INT UNSIGNED NULL,
  internal_note TEXT NULL,
  customer_note TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_kit_events_order (order_id, created_at),
  CONSTRAINT fk_kit_event_order FOREIGN KEY (order_id) REFERENCES review_kit_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_kit_event_user FOREIGN KEY (actor_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Proposed catalogue. INSERT IGNORE on the unique slug: a rerun can't reset
-- Kalyani's later price edits, and a product she deactivates stays inactive.
-- Descriptions promise nothing about materials, sizes or durability that a
-- supplier hasn't confirmed yet — they describe the job each piece does.
INSERT IGNORE INTO review_kit_products
  (slug, name, tagline, description, mockup, price_cents, price_confirmed, contents_json, is_active, sort_order)
VALUES
  ('nfc-card', 'NFC Review Card',
   'A tap-or-scan card staff can hand over with the bill',
   'Card-sized and programmed to your own StampGrowth review page before it leaves us. Staff hand it over with the receipt, keep one by each till, or take it to a job site where there is no counter at all. The customer taps it with their phone or scans the QR — no app either way.',
   'card', 1495, 0, NULL, 1, 10),
  ('counter-stand', 'Counter Stand',
   'The one that lives beside the till, where people already wait',
   'A standing sign for the counter, programmed to your review page, with tap and QR on the same face. It does the asking at the moment people are waiting to pay, which is when the visit is still fresh and nobody has to be chased.',
   'stand', 3995, 0, NULL, 1, 20),
  ('sticker', 'Review Sticker',
   'For tables, windows, menus and the door on the way out',
   'A stick-on tap-or-scan disc for the places a stand will not fit: table edges, the window, a menu cover, the inside of the door. One per table means the ask happens where the meal happened, not only at the till.',
   'sticker', 1495, 0, NULL, 1, 30),
  ('plate', 'Wall Plate',
   'A fixed plate for the wall by the exit or the waiting area',
   'A rigid plate that mounts where people stand still for a minute — by the exit, in the waiting area, next to the collection point. Tap or scan, same review page, nothing to knock over or walk away with.',
   'plate', 2995, 0, NULL, 1, 40),
  ('counter-kit', 'Counter + Tables Kit',
   'One stand, one card and two stickers for a single location',
   'The sensible starting set for one shop: the stand asks at the till, the card travels with the bill, and two stickers cover tables or the window. Every piece is programmed to the same location, and your analytics still tell taps and scans apart.',
   'bundle', 7495, 0, '{"counter-stand":1,"nfc-card":1,"sticker":2}', 1, 50),
  ('team-cards', 'Team Cards (5)',
   'Five NFC cards, so nobody has to go looking for the one card',
   'Five of the tap-or-scan cards for teams that work away from a counter — drivers, fitters, cleaners, mobile services — or for a shop with several tills. All five point at the same location''s review page.',
   'bundle', 5995, 0, '{"nfc-card":5}', 1, 60);
