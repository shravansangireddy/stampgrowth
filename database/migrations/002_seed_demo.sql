-- LoyaltyStamp growth-features demo seed (build 20261213b).
-- IDEMPOTENT: safe to run on the live DB more than once, and appended to
-- seed.sql for fresh installs. Run AFTER 002_growth_features.sql.
SET NAMES utf8mb4;

-- Referral codes + review links + avg order for the demo businesses.
UPDATE businesses SET referral_code='REF-SCOOPSMILE-1', google_review_url='https://g.page/r/scoop-smile-demo/review', avg_order_value=8.50 WHERE slug='scoop-smile';
UPDATE businesses SET referral_code='REF-DAILYGRIND-2', google_review_url='https://g.page/r/daily-grind-demo/review', avg_order_value=6.75 WHERE slug='daily-grind';
UPDATE customers SET referral_code=CONCAT('CUST', id, '-', UPPER(SUBSTRING(MD5(CONCAT(id,'-',COALESCE(email,''))),1,6)))
 WHERE referral_code IS NULL OR referral_code='';

-- Niche landing pages.
INSERT INTO niche_pages (slug,title,headline,subheadline,copy_html,image_url,testimonial_name,testimonial_business,testimonial_quote,cta_text,sort_order) VALUES
('ice-cream','Loyalty cards for ice cream shops','Turn first scoops into regulars','A digital stamp card your customers keep on their phone — no app, no plastic, no lost punch cards.',
 '<p>Summer queues move fast. Your loyalty card should too: customers scan the counter QR, enter their phone number, and collect their first stamp in about ten seconds.</p><ul><li>Welcome bonus stamp on join</li><li>Birthday sundae rewards, sent automatically</li><li>Win-back messages when regulars go quiet</li></ul>',
 'https://images.unsplash.com/photo-1501443762994-82bd5dace89a?w=1200','Maya Rivera','Scoop & Smile Ice Cream','Repeat visits climbed within the first month — the counter QR does the work for us.','Start my ice cream shop trial',1),
('coffee','Loyalty cards for coffee shops','The morning regulars, on autopilot','Free-coffee stamp cards and points that live in the phone browser — ready before the milk is steamed.',
 '<p>Coffee is a habit business. Reward the habit: stamps for every cup, points for beans and merch, and a nudge when a regular misses their usual morning.</p><ul><li>Stamp or points-per-dollar programs</li><li>Slow-hour nearby notifications (PREMIUM)</li><li>Bronze / Silver / Gold tiers for your best regulars</li></ul>',
 'https://images.unsplash.com/photo-1495474472287-4d71bcdd2085?w=1200','Daniel Kim','Daily Grind Coffee','Our free-coffee card finally replaced the paper ones people kept losing.','Start my coffee shop trial',2),
('salons','Loyalty cards for salons & barbers','Rebookings that book themselves','Reward every visit and bring clients back before their next cut is due.',
 '<p>Chairs earn when they are full. LoyaltyStamp rewards repeat visits, sends birthday treats, and reminds lapsed clients it is time for a refresh.</p><ul><li>Visit tiers with per-tier perks</li><li>Post-visit review requests that ask every client the same way, with private feedback alongside the Google option</li><li>Referral stamps for bring-a-friend offers</li></ul>',
 'https://images.unsplash.com/photo-1560066984-138dadb4c035?w=1200','Priya Nair','Glow Studio Salon','Clients actually ask how many stamps they have — that never happened with paper cards.','Start my salon trial',3),
('car-wash','Loyalty cards for car washes','Clean cars, loyal drivers','Wash clubs without the plastic membership card.',
 '<p>Drivers scan, join in seconds, and earn a free wash after a set number of visits. Slow Tuesday? A nearby notification fills the bay.</p><ul><li>Fast QR join at the pay station</li><li>Double-stamp slow-day windows</li><li>Retention dashboard with churn-risk list</li></ul>',
 'https://images.unsplash.com/photo-1607860108855-64acf2078ed9?w=1200','Marcus Lee','ShineWorks Car Wash','The double-stamp Tuesdays genuinely moved our slowest day.','Start my car wash trial',4),
('bakery','Loyalty cards for bakeries','Fresh bread, faithful customers','Reward the daily loaf run with stamps, tiers and birthday treats.',
 '<p>Bakeries live on routine. Make the routine rewarding with a stamp card that is always in the customer''s pocket — their phone.</p><ul><li>Welcome stamp on join</li><li>Birthday pastry rewards</li><li>Printable table tents for the counter</li></ul>',
 'https://images.unsplash.com/photo-1509440159596-0249088772ff?w=1200','Elena Rossi','Crumb & Craft Bakery','Saturday regulars now bring friends to earn referral stamps.','Start my bakery trial',5)
ON DUPLICATE KEY UPDATE title=VALUES(title), headline=VALUES(headline), subheadline=VALUES(subheadline),
  copy_html=VALUES(copy_html), image_url=VALUES(image_url), testimonial_name=VALUES(testimonial_name),
  testimonial_business=VALUES(testimonial_business), testimonial_quote=VALUES(testimonial_quote),
  cta_text=VALUES(cta_text), sort_order=VALUES(sort_order), is_active=1;

-- Founding-member offer: 40% off, 50 seats. Seats claimed = times_redeemed.
INSERT INTO coupons (code,discount_percent,duration,is_active,max_redemptions,is_founding,founding_label)
VALUES ('FOUNDING40',40,'once',1,50,1,'Founding member — 40% off your first payment')
ON DUPLICATE KEY UPDATE discount_percent=VALUES(discount_percent), is_active=1,
  max_redemptions=VALUES(max_redemptions), is_founding=1, founding_label=VALUES(founding_label);

-- Automation rules: enabled for Scoop & Smile (PREMIUM), present but the
-- GROWTH+ gate applies at runtime for other plans.
INSERT INTO automation_rules (business_id,name,trigger_type,trigger_config,action_type,action_config,is_enabled)
SELECT b.id, r.name, r.trigger_type, r.trigger_config, r.action_type, r.action_config, 1
FROM businesses b
JOIN (
  SELECT 'Win back quiet customers' AS name,'no_visit_days' AS trigger_type,'{"days":30}' AS trigger_config,'email' AS action_type,'{"subject":"We miss you at {{business}} 🍦","body":"<p>Hi {{name}}, it has been a while! Pop in this week and collect your next stamp.</p>"}' AS action_config
  UNION ALL SELECT 'Birthday bonus stamp','birthday','{}','bonus_stamps','{"stamps":1}'
  UNION ALL SELECT 'Join anniversary treat','join_anniversary','{}','email','{"subject":"Happy loyalty anniversary, {{name}}!","body":"<p>Thanks for a year of scoops at {{business}} — your next stamp is on us.</p>"}'
  UNION ALL SELECT 'One stamp left nudge','one_stamp_left','{}','push','{"title":"One stamp to go!","body":"You are 1 stamp from your reward at {{business}}."}'
  UNION ALL SELECT 'Reward expiring reminder','reward_unused_days','{"days":7}','email','{"subject":"Your reward at {{business}} is waiting","body":"<p>Hi {{name}}, your reward is still unclaimed — show your code at the counter.</p>"}'
) r ON 1=1
WHERE b.slug='scoop-smile'
ON DUPLICATE KEY UPDATE name=VALUES(name), trigger_config=VALUES(trigger_config), action_config=VALUES(action_config);

-- Tier settings for both demo businesses.
INSERT INTO tier_settings (business_id,silver_visits,gold_visits,bronze_perk,silver_perk,gold_perk,silver_multiplier,gold_multiplier,is_enabled)
SELECT id,6,12,'Member stamp card','Silver: free topping Fridays','Gold: double stamps every visit',1,2,1 FROM businesses WHERE slug IN ('scoop-smile','daily-grind')
ON DUPLICATE KEY UPDATE silver_visits=VALUES(silver_visits), gold_visits=VALUES(gold_visits),
  silver_perk=VALUES(silver_perk), gold_perk=VALUES(gold_perk), gold_multiplier=VALUES(gold_multiplier), is_enabled=1;

-- Geofence settings (Scoop enabled, slow weekday afternoons).
INSERT INTO geofence_settings (business_id,is_enabled,radius_m,slow_hours_json,message)
SELECT id,1,500,'{"mon":[14,17],"tue":[14,17],"wed":[14,17],"thu":[14,17],"fri":[14,17]}','You are near Scoop & Smile — slow-hour double stamps are on!' FROM businesses WHERE slug='scoop-smile'
ON DUPLICATE KEY UPDATE is_enabled=1, radius_m=VALUES(radius_m), slow_hours_json=VALUES(slow_hours_json), message=VALUES(message);

-- Onboarding checklist rows for demo businesses (poster already printed for Scoop).
INSERT INTO onboarding_checklist (business_id,poster_downloaded_at)
SELECT id, NOW() FROM businesses WHERE slug='scoop-smile'
ON DUPLICATE KEY UPDATE poster_downloaded_at=COALESCE(onboarding_checklist.poster_downloaded_at, VALUES(poster_downloaded_at));
INSERT IGNORE INTO onboarding_checklist (business_id) SELECT id FROM businesses WHERE slug='daily-grind';

-- Approved case study for Scoop & Smile.
INSERT INTO case_studies (business_id,slug,title,summary,metrics_json,status,owner_approved_at,admin_approved_at)
SELECT id,'scoop-smile-results','How Scoop & Smile turned scoops into regulars',
 'Since launching their digital stamp card, Scoop & Smile regulars visit more often, rewards are redeemed every week, and the counter QR collects new members without staff effort. (Demo case study generated from seeded data.)',
 '{"repeat_rate_percent":72,"rewards_redeemed":42,"stamps_30d":217,"active_customers_30d":26}',
 'published',NOW(),NOW() FROM businesses WHERE slug='scoop-smile'
ON DUPLICATE KEY UPDATE title=VALUES(title), summary=VALUES(summary), metrics_json=VALUES(metrics_json), status='published';

-- Sample feedback (low private rating + high rating that clicked through to Google).
INSERT INTO feedback (business_id,customer_id,token,rating,comment,status,is_private,redirected_to_google,submitted_at)
SELECT b.id, c.id, 'demo-feedback-5star', 5, 'Best scoops in Charlotte!', 'submitted', 0, 1, NOW()
FROM businesses b JOIN customers c ON c.email='customer@demo.test' WHERE b.slug='scoop-smile'
ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment), status='submitted';
INSERT INTO feedback (business_id,customer_id,token,rating,comment,status,is_private,redirected_to_google,submitted_at)
SELECT b.id, c.id, 'demo-feedback-2star', 2, 'Queue was slow on Saturday.', 'submitted', 1, 0, NOW()
FROM businesses b JOIN customers c ON c.email='customer@demo.test' WHERE b.slug='scoop-smile'
ON DUPLICATE KEY UPDATE rating=VALUES(rating), comment=VALUES(comment), status='submitted', is_private=1;

-- Sales CRM sample leads across statuses.
INSERT INTO crm_leads (name,business_name,email,phone,source,status,next_follow_up_at,notes) VALUES
('Ava Thompson','Bloom Bakery','ava@bloombakery.example','704-555-0111','contact_form','lead',DATE_ADD(NOW(),INTERVAL 1 DAY),'Asked about table tents.'),
('Noah Garcia','Garcia Barbers','noah@garciabarbers.example','704-555-0112','referral','demo',DATE_ADD(NOW(),INTERVAL 2 DAY),'Demo booked; wants tiers.'),
('Mia Chen','Chen Tea House','mia@chentea.example','704-555-0113','signup','trial',DATE_ADD(NOW(),INTERVAL 3 DAY),'Trial day 4, no poster printed yet.'),
('Liam Patel','Patel Car Wash','liam@patelwash.example','704-555-0114','signup','paid',NULL,'On GROWTH, happy with double-stamp Tuesdays.'),
('Sofia Rossi','Rossi Gelato','sofia@rossigelato.example','704-555-0115','contact_form','churned',NULL,'Churned: seasonal closure, revisit in spring.'),
('Ethan Wright','Wright Fitness Cafe','ethan@wrightcafe.example','704-555-0116','niche_page','lead',DATE_SUB(NOW(),INTERVAL 1 DAY),'Follow-up overdue — call today.'),
('Isabella Moore','Moore Salon','isabella@mooresalon.example','704-555-0117','referral','demo',DATE_ADD(NOW(),INTERVAL 4 DAY),'Wants Google review requests.')
ON DUPLICATE KEY UPDATE name=VALUES(name), business_name=VALUES(business_name), status=VALUES(status), notes=VALUES(notes);

-- Onboarding drip email templates (days 0/1/3/7/12/14).
INSERT INTO email_templates (slug,name,subject,body_html) VALUES
('drip_day_0','Drip day 0 — welcome','Welcome to LoyaltyStamp, {{business}}!','<p>Hi {{name}},</p><p>Your loyalty program is live. First step: print your QR poster from the dashboard and put it on the counter.</p><p><a href="{{dashboard_url}}">Open your dashboard</a></p>'),
('drip_day_1','Drip day 1 — poster','Your counter QR is your best salesperson','<p>Hi {{name}},</p><p>Businesses that print the poster on day one collect members 3x faster. Yours takes one click.</p><p><a href="{{dashboard_url}}">Print my poster</a></p>'),
('drip_day_3','Drip day 3 — first customers','Getting your first 10 members','<p>Hi {{name}},</p><p>Ask every customer: "Want a free stamp for joining?" The welcome bonus does the persuading.</p>'),
('drip_day_7','Drip day 7 — halfway','Halfway through your trial, {{business}}','<p>Hi {{name}},</p><p>Check your dashboard: stamps, repeat rate and rewards redeemed so far. Turn on automations to win back quiet customers automatically.</p>'),
('drip_day_12','Drip day 12 — trial ending soon','Your trial ends in 2 days','<p>Hi {{name}},</p><p>Keep the stamps coming — pick a plan before your trial ends and nothing pauses.</p><p><a href="{{billing_url}}">Choose my plan</a></p>'),
('drip_day_14','Drip day 14 — last day','Last day of your free trial','<p>Hi {{name}},</p><p>Today is the last day of your trial. Subscribe now to keep collecting stamps without a break.</p><p><a href="{{billing_url}}">Subscribe</a></p>')
ON DUPLICATE KEY UPDATE name=VALUES(name), subject=VALUES(subject), body_html=VALUES(body_html);

-- Progress-nudge wording in the stamp-added template.
UPDATE email_templates
SET body_html='<p>Hi {{name}},</p><p>You collected a stamp at <strong>{{business}}</strong>. You now have {{stamps}} of {{required}} stamps — only {{remaining}} to go for your reward!</p>'
WHERE slug='stamp_added';

-- Growth notification templates (business referral credit + private feedback alert).
INSERT INTO email_templates (slug,name,subject,body_html) VALUES
('referral_credit','Referral credit earned','🎁 You earned a free month!','<p>Hi {{name}},</p><p><strong>{{referred}}</strong> just subscribed to LoyaltyStamp through your referral link. We have credited your account <strong>{{amount}}</strong> — one free month, applied automatically.</p><p>Keep sharing your link from Dashboard → Referrals.</p>'),
('feedback_low','Private low-rating feedback','New private feedback at {{business}}','<p>Hi {{name}},</p><p>A customer rated their reward visit <strong>{{rating}} stars</strong> and left this private comment:</p><blockquote>{{comment}}</blockquote><p>See all feedback in Dashboard → Feedback. Every customer is offered the same choice — a Google review or private feedback, side by side — so this customer may still post publicly. A quick, kind follow-up is worth it.</p>')
ON DUPLICATE KEY UPDATE name=VALUES(name), subject=VALUES(subject), body_html=VALUES(body_html);
