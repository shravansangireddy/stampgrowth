<?php
namespace App\Services;

/**
 * Single source of truth for the public feature showcase (homepage +
 * /features). Every entry maps to implemented functionality; plan badges
 * mark gated features, and connect-your-account notes stay honest where
 * a third-party credential is required (wallet signing, PayPal, SMS/email).
 */
class FeatureCatalog
{
    /** @return array<int,array{id:string,label:string,icon:string,blurb:string,features:array<int,array{icon:string,title:string,benefit:string,badge:?string,home:bool}>}> */
    public static function categories(): array
    {
        $f = static fn(string $icon, string $title, string $benefit, ?string $badge = null, bool $home = false): array =>
            ['icon' => $icon, 'title' => $title, 'benefit' => $benefit, 'badge' => $badge, 'home' => $home];

        return [
            [
                'id' => 'customer', 'label' => 'Customer experience', 'icon' => '📱',
                'blurb' => 'No app download, no account — customers join in seconds and keep their card on their phone.',
                'features' => [
                    $f('⚡', '10-second QR join', 'Scan the counter QR, enter a phone number, done — no app, no password.', null, true),
                    $f('💬', 'SMS OTP join', 'One-time text code verifies the customer (connect Twilio to send live SMS).', null, true),
                    $f('✉️', 'Email join & magic link', 'Passwordless email sign-in for customers who prefer it.'),
                    $f('🍎', 'Apple Wallet pass', 'Card lives in Apple Wallet with live stamp updates (connect your Apple Developer certificate to sign passes).', null, true),
                    $f('🤖', 'Google Wallet pass', 'Card lives in Google Wallet with update messages (connect your Google Wallet service account).', null, true),
                    $f('📲', 'Installable PWA wallet', 'All cards, progress, rewards and history in a mobile web wallet that installs to the home screen.', null, true),
                    $f('🔔', 'Milestone lock-screen push', 'Push at 1 stamp to go and when the reward unlocks — e.g. 9th and 10th stamp on a 10-stamp card.', null, true),
                    $f('🌐', 'Web push notifications', 'Stamp added, reward ready, expiry and campaign pushes to Android and iOS home-screen PWAs.'),
                    $f('📍', 'Nearby notifications', 'Opt-in members near your shop during slow hours get a nudge, max once a week (browser geolocation).', 'PREMIUM', true),
                    $f('🏪', 'Public business page', 'Your own /b/your-shop page with card preview, join button, hours and Google Maps directions link.'),
                    $f('🔗', 'Short join links', 'Clean /j/your-shop link for posters, receipts, Instagram bios and table tents.'),
                    $f('🔒', 'Privacy controls', 'Consent checkbox, unsubscribe, and export/delete-my-data for GDPR/CCPA.'),
                ],
            ],
            [
                'id' => 'loyalty', 'label' => 'Loyalty engine', 'icon' => '🎴',
                'blurb' => 'Stamps, points or tiers — configured your way, protected against fraud.',
                'features' => [
                    $f('🎯', 'Any stamp count, 2–50', 'Reward at 5, 8, 10, 12 or any number you choose — presets plus custom, changeable anytime.', null, true),
                    $f('⭐', 'Points per dollar', 'Points-based programs for higher-ticket businesses, with milestone pushes at 90% and 100%.'),
                    $f('🥉', 'Bronze / Silver / Gold tiers', 'Visit-based tiers over a rolling 90 days with perks and stamp multipliers.'),
                    $f('🎁', 'Welcome bonus', 'New members start with bonus stamps so the first reward feels close.'),
                    $f('🎂', 'Birthday rewards', 'Automatic birthday treats that bring customers in on their day.'),
                    $f('⏳', 'Card & reward expiry', 'Set expiry days with reminder notifications before stamps are lost.'),
                    $f('🎟️', 'One-time reward codes', 'A full card auto-issues a unique reward code and starts a fresh card.'),
                    $f('🛡️', 'Anti-fraud protection', 'Signed 60-second QR tokens, stamp cooldowns and daily caps stop abuse.', null, true),
                    $f('🧾', 'Full audit log', 'Every stamp and redemption logged with staff, location, IP and device.'),
                    $f('↩️', 'Undo a stamp', 'Owner can undo a mistaken stamp within 5 minutes.'),
                    $f('🎨', 'Card designer', '6 templates, brand colours, stamp/reward icons, logo and header image — with live Apple/Google preview.', null, true),
                    $f('🔳', 'QR styles & print kit', '6 QR style presets, centre logo, PNG download, printable poster, table tent and A5 stand graphic.', null, true),
                ],
            ],
            [
                'id' => 'staff', 'label' => 'Staff app', 'icon' => '🧑‍🤝‍🧑',
                'blurb' => 'Big buttons, one-minute training, works on any phone or shop tablet.',
                'features' => [
                    $f('📷', 'Camera QR scanning', 'Staff scan the customer\'s rotating signed QR to stamp instantly.', null, true),
                    $f('🔢', 'Counter QR + staff PIN', 'Customer scans the counter QR, staff confirms with a PIN — no customer phone handover.'),
                    $f('🔎', 'Search by phone', 'Find any customer by phone number when QR is not handy.'),
                    $f('➕', 'Add stamps in one tap', 'Single or multi-stamp with program rules and caps enforced automatically.'),
                    $f('🏆', 'Redeem by code', 'Enter the one-time reward code; redemption is logged and feedback is requested.'),
                    $f('📌', 'PIN login', 'Business code + 4-digit PIN, or email + password — fast shift changes.'),
                    $f('📍', 'Location-locked access', 'Staff only see and stamp at their assigned locations.'),
                    $f('🗓️', 'Today\'s activity', 'Stamps and redemptions today, per staff member and location.'),
                ],
            ],
            [
                'id' => 'dashboard', 'label' => 'Owner dashboard', 'icon' => '📊',
                'blurb' => 'Know your regulars: who comes back, who is drifting away, and what works.',
                'features' => [
                    $f('📈', 'Live KPIs', 'Total and active customers, stamps today/week/month, redemptions, repeat-visit rate.', null, true),
                    $f('🔥', 'Busiest-hours heatmap', 'See exactly when regulars visit so you staff and promote smarter.'),
                    $f('👥', 'Customer CRM', 'Search, tags, notes, visit history and manual stamp adjust with reason.'),
                    $f('🏬', 'My Stores multi-store', 'Own several shops? Switch stores from one login, each with its own dashboard.', null, true),
                    $f('📍', 'Locations & hours', 'Addresses, opening hours, map pins and per-location Google review links.'),
                    $f('🧑‍💼', 'Staff & roles', 'Owner, manager and staff roles with per-location assignment and role control.', 'GROWTH+'),
                    $f('📉', 'Cohort retention', 'Track how each signup month keeps coming back over time.', 'GROWTH+'),
                    $f('⚠️', 'Churn-risk list', 'Customers who have not visited in X days, ready for a win-back offer.', 'GROWTH+', true),
                    $f('💚', 'Retention dashboard', '30-day return rate, redemption rate, campaign/automation ROI and cohorts.', 'GROWTH+'),
                    $f('🏪', 'Per-location comparison', 'Compare stamps, customers and redemptions across your locations.', 'GROWTH+'),
                    $f('⬇️', 'CSV export', 'Export customers and activity for your own reporting or email tools.', 'GROWTH+'),
                    $f('✅', 'Onboarding checklist', 'Guided setup: program, poster, first stamp, campaigns — with progress tracking.'),
                    $f('⭐', 'Feedback dashboard', 'Ratings collected, average score, sent-to-Google count and private low ratings.'),
                    $f('🏆', 'Top staff leaderboard', 'See which team members stamp and redeem the most.'),
                ],
            ],
            [
                'id' => 'growth', 'label' => 'Marketing & growth', 'icon' => '🚀',
                'blurb' => 'Campaigns, automations and review routing that bring customers back on autopilot.',
                'features' => [
                    $f('✉️', 'Email campaigns', 'Segment builder: all, inactive 30 days, near reward, birthday this month.', 'GROWTH+', true),
                    $f('🗓️', 'Scheduled sending', 'Schedule campaigns; they send via cron queue with open/click tracking.', 'GROWTH+'),
                    $f('🤖', 'Automation rules', 'No-visit, birthday, anniversary, 1-stamp-left and unused-reward triggers.', 'GROWTH+', true),
                    $f('🎁', 'Automation rewards', 'Automations can send SMS/email/push, bonus stamps or double-stamp windows.', 'GROWTH+'),
                    $f('⭐', 'Google review routing', 'After redemption, 4–5★ customers are invited to post on Google; 1–3★ stays private with an owner alert.', null, true),
                    $f('🗺️', 'Google Maps positioning', 'Honest review flow plus Maps/directions links — no ranking guarantees, just genuine reviews.'),
                    $f('🧮', 'ROI calculator', 'Show prospects exactly what repeat visits are worth on the pricing page.'),
                    $f('🎯', 'Industry landing pages', 'Ready-made pages for ice cream, coffee, salons, car washes, bakeries and more.'),
                    $f('🔍', 'SEO built in', 'Meta tags, Open Graph, sitemap.xml, robots.txt and schema.org markup.'),
                    $f('💌', 'Onboarding drip emails', 'Day 0/1/3/7/12/14 guidance that stops once a business pays.'),
                    $f('📣', 'Upgrade prompts', 'Contextual, tracked prompts when a plan limit or locked feature is hit.'),
                    $f('📰', 'Case-study generator', 'Turn your real numbers into a publishable testimonial with owner approval.'),
                    $f('🖨️', 'Poster & table tents', 'Branded printable PDFs with your QR, colours and reward.'),
                    $f('🎉', 'Founding offer', 'Limited-seat founding discount with live seats-left counter and atomic seat claim.'),
                ],
            ],
            [
                'id' => 'referrals', 'label' => 'Referrals', 'icon' => '🎁',
                'blurb' => 'Your happiest businesses and customers become your sales team.',
                'features' => [
                    $f('🎁', '6 months free for referrers', 'Refer a business and earn 6 free months after their first package payment.', null, true),
                    $f('🆓', '1 month free for referred', 'Referred businesses get a 44-day trial — 14 days plus a free month.'),
                    $f('📊', 'Bonus tracking', 'Clicks, signups, paid conversions, months earned/remaining and application history.'),
                    $f('🔗', 'Personal referral links', 'Every business gets a shareable /r/code link with 30-day attribution.'),
                    $f('👥', 'Customer referrals', 'Customers share their card; both sides earn bonus stamps on the friend\'s first stamp.'),
                    $f('🛡️', 'Fair-use protection', 'One bonus per referred business, refund revocation, 24-month credit expiry.'),
                ],
            ],
            [
                'id' => 'billing', 'label' => 'Billing & plans', 'icon' => '💳',
                'blurb' => 'Simple pricing, real trials, no surprises.',
                'features' => [
                    $f('💳', 'Secure card payments via Stripe', 'Stripe Checkout collects the card at signup — $0 today, charged only after the trial.', null, true),
                    $f('🆓', '14-day trial, $0 today', 'Payment connected at signup, charged only after the trial ends — cancel before then and pay nothing.', null, true),
                    $f('📅', 'Monthly / quarterly / yearly', 'Quarterly saves 10%, yearly gives 2 months free.'),
                    $f('🎟️', 'Coupons & founding pricing', 'Percentage coupons including the limited FOUNDING40 founding offer.'),
                    $f('🧾', 'Invoices with PDFs', 'Every payment invoiced and downloadable from the billing page.'),
                    $f('⏰', 'Trial-ending reminders', 'Heads-up emails 2 days and 1 day before the first charge, with amount.'),
                    $f('🕊️', '7-day grace period', 'Failed payment gets 7 days grace before read-only mode — no sudden lockout.'),
                    $f('🚦', 'Plan limits enforced', 'Locations, sellers and features checked server-side with friendly upgrade prompts.'),
                    $f('🔁', 'Upgrade / downgrade / cancel', 'Plan changes and cancellation from billing; cancel in trial means never charged.'),
                    PayPalService::isConfigured()
                        ? $f('🅿️', 'PayPal available', 'Prefer PayPal? Approve your subscription on PayPal instead of card.')
                        : $f('🧾', 'Stripe billing portal', 'Update your card, download invoices and manage your subscription in Stripe\'s secure portal.'),
                ],
            ],
            [
                'id' => 'admin', 'label' => 'Admin & API', 'icon' => '🛠️',
                'blurb' => 'Platform control for you, integrations for your stack.',
                'features' => [
                    $f('👑', 'Super Admin panel', 'Manage businesses, plans, feature flags, coupons and platform settings.'),
                    $f('📊', 'Platform metrics', 'MRR, ARR, churn, trial-to-paid conversion, signups chart, failed payments.'),
                    $f('🎭', 'Impersonate with audit', 'Log in as a business to support them — every action audited.'),
                    $f('🧲', 'Sales CRM', 'Leads from contact form and signups, statuses, notes, follow-ups and funnel reports.'),
                    $f('🔌', 'REST API', 'Customers, stamps, rewards and programs via Bearer API keys, rate limited.', 'PREMIUM', true),
                    $f('🪝', 'Outbound webhooks', 'stamp.created and reward.redeemed events with retry and exponential backoff.', 'PREMIUM'),
                    $f('📖', 'OpenAPI docs', 'OpenAPI 3 spec plus a simple API docs page for developers.', 'PREMIUM'),
                    $f('🎫', 'Support tickets', 'Businesses open tickets; PREMIUM gets the priority queue.', null, true),
                    $f('📢', 'Announcements banner', 'Platform-wide announcements shown to owners in their dashboard.'),
                    $f('⏱️', 'Cron automation', 'Email queue, campaigns, expiry/birthday/trial jobs and webhook retries every few minutes.'),
                ],
            ],
            [
                'id' => 'security', 'label' => 'Security', 'icon' => '🔐',
                'blurb' => 'Tenant isolation and modern account security as standard.',
                'features' => [
                    $f('🔑', 'Argon2id passwords', 'Modern password hashing with session regeneration on login.'),
                    $f('📱', 'TOTP two-factor auth', 'Optional authenticator-app 2FA for owners and admins.', null, true),
                    $f('🛡️', 'CSRF + XSS protection', 'CSRF tokens on all forms and escaped output everywhere.'),
                    $f('🏢', 'Tenant isolation', 'Every query scoped by business — one shop can never see another\'s data.', null, true),
                    $f('🚫', 'Login throttling', 'Rate-limited logins and OTP attempts with lockout protection.'),
                    $f('🍪', 'Strict session cookies', 'HttpOnly, Secure, SameSite=Lax cookies plus security headers (CSP, HSTS).'),
                    $f('🖼️', 'Safe uploads', 'Image-only uploads with size limits, MIME checks and renamed files.'),
                    $f('🔏', 'Hashed API keys & webhooks', 'API keys hashed at rest; payment webhooks signature-verified.'),
                ],
            ],
        ];
    }

    public static function totalCount(): int
    {
        $n = 0;
        foreach (self::categories() as $cat) $n += count($cat['features']);
        return $n;
    }

    /** Condensed homepage subset (features flagged home=true), grouped by category. */
    public static function homeCategories(): array
    {
        $out = [];
        foreach (self::categories() as $cat) {
            $features = array_values(array_filter($cat['features'], static fn($x) => !empty($x['home'])));
            if ($features) $out[] = ['id' => $cat['id'], 'label' => $cat['label'], 'icon' => $cat['icon'], 'features' => $features];
        }
        return $out;
    }
}
