-- LoyaltyStamp demo seed 007: win-back sequence (build 20261213l).
-- Run AFTER 007_winback_sequence.sql. Idempotent: re-running does not
-- duplicate settings, enrollments or messages.
SET NAMES utf8mb4;

-- Scoop & Smile: win-back enabled with owner settings filled in.
INSERT INTO winback_settings
  (business_id,is_enabled,trigger_days,discount_percent,addon_text,menu_item_1,menu_item_2,quiet_start_hour,quiet_end_hour,ab_enabled)
SELECT id,1,30,20,'topping','salted caramel swirl','mango sorbet',11,19,1
FROM businesses WHERE slug='scoop-smile'
ON DUPLICATE KEY UPDATE is_enabled=1, trigger_days=30, discount_percent=20,
  addon_text='topping', menu_item_1='salted caramel swirl',
  menu_item_2='mango sorbet', quiet_start_hour=11, quiet_end_hour=19, ab_enabled=1;

-- Demo customers in the sample enrollments are SMS opted-in.
UPDATE customers SET sms_consent=1, sms_opt_out=0
WHERE email IN ('harper.lewis17@example.com','leo.walker18@example.com');

-- Sample ACTIVE enrollment: Harper has not visited for 36 days, was
-- enrolled 6 days ago and has received Day0/Day2/Day5.
UPDATE business_customers bc
JOIN businesses b ON b.id=bc.business_id AND b.slug='scoop-smile'
JOIN customers c ON c.id=bc.customer_id AND c.email='harper.lewis17@example.com'
SET bc.last_visit_at=DATE_SUB(NOW(), INTERVAL 36 DAY), bc.lapsed_at=NULL;

INSERT INTO winback_enrollments
  (business_id,customer_id,card_id,enrolled_at,last_visit_at,current_step,status,variant_day5,variant_day21,next_step_at)
SELECT b.id, c.id,
       (SELECT ca.id FROM cards ca WHERE ca.business_id=b.id AND ca.customer_id=c.id AND ca.status='active' ORDER BY ca.id DESC LIMIT 1),
       DATE_SUB(NOW(), INTERVAL 6 DAY), DATE_SUB(NOW(), INTERVAL 36 DAY),
       5, 'active', 'A', 'A', DATE_ADD(NOW(), INTERVAL 4 DAY)
FROM businesses b JOIN customers c ON c.email='harper.lewis17@example.com'
WHERE b.slug='scoop-smile'
  AND NOT EXISTS (SELECT 1 FROM winback_enrollments we
                  WHERE we.business_id=b.id AND we.customer_id=c.id);

INSERT IGNORE INTO winback_messages (enrollment_id,step_day,channel,variant,status,sent_at,body)
SELECT we.id, s.step_day, s.channel, 'A', s.status,
       DATE_ADD(we.enrolled_at, INTERVAL s.step_day DAY), s.body
FROM winback_enrollments we
JOIN businesses b ON b.id=we.business_id AND b.slug='scoop-smile'
JOIN customers c ON c.id=we.customer_id AND c.email='harper.lewis17@example.com'
JOIN (
  SELECT 0 AS step_day,'sms' AS channel,'demo' AS status,
         'Hi Harper, it''s Scoop & Smile Ice Cream. You''re 3 stamps from a free Free single scoop. Your card''s waiting: /wallet Reply STOP to opt out' AS body
  UNION ALL SELECT 2,'email','queued','Hi Harper, your card has 5 stamps, so you''re only 3 visits from a free Free single scoop. Since your last visit, we''ve added salted caramel swirl and mango sorbet.'
  UNION ALL SELECT 5,'sms','demo','Harper, double stamps on your next visit to Scoop & Smile Ice Cream, valid through this week. Just show your card: /wallet STOP to opt out'
) s ON 1=1;

-- Sample RETURNED enrollment: Leo came back 2 days after Day5, so the
-- Day5 message carries the return attribution and the welcome-back
-- message is logged as step -1.
UPDATE business_customers bc
JOIN businesses b ON b.id=bc.business_id AND b.slug='scoop-smile'
JOIN customers c ON c.id=bc.customer_id AND c.email='leo.walker18@example.com'
SET bc.last_visit_at=DATE_SUB(NOW(), INTERVAL 2 DAY), bc.lapsed_at=NULL;

INSERT INTO winback_enrollments
  (business_id,customer_id,card_id,enrolled_at,last_visit_at,current_step,status,variant_day5,variant_day21,returned_at,next_step_at)
SELECT b.id, c.id,
       (SELECT ca.id FROM cards ca WHERE ca.business_id=b.id AND ca.customer_id=c.id AND ca.status='active' ORDER BY ca.id DESC LIMIT 1),
       DATE_SUB(NOW(), INTERVAL 9 DAY), DATE_SUB(NOW(), INTERVAL 39 DAY),
       5, 'returned', 'B', 'B', DATE_SUB(NOW(), INTERVAL 2 DAY), NULL
FROM businesses b JOIN customers c ON c.email='leo.walker18@example.com'
WHERE b.slug='scoop-smile'
  AND NOT EXISTS (SELECT 1 FROM winback_enrollments we
                  WHERE we.business_id=b.id AND we.customer_id=c.id);

INSERT IGNORE INTO winback_messages (enrollment_id,step_day,channel,variant,status,sent_at,returned_within_7d,body)
SELECT we.id, s.step_day, s.channel, s.variant, s.status,
       DATE_ADD(we.enrolled_at, INTERVAL s.step_day DAY), s.returned, s.body
FROM winback_enrollments we
JOIN businesses b ON b.id=we.business_id AND b.slug='scoop-smile'
JOIN customers c ON c.id=we.customer_id AND c.email='leo.walker18@example.com'
JOIN (
  SELECT 0 AS step_day,'sms' AS channel,'A' AS variant,'demo' AS status,0 AS returned,
         'Hi Leo, it''s Scoop & Smile Ice Cream. Your card''s waiting: /wallet Reply STOP to opt out' AS body
  UNION ALL SELECT 5,'sms','B','demo',1,'Hi Leo, we added 1 free stamp to your Scoop & Smile Ice Cream card. STOP to opt out'
  UNION ALL SELECT -1,'sms','A','demo',0,'Welcome back, Leo! Double stamps applied at Scoop & Smile Ice Cream.'
) s ON 1=1;
