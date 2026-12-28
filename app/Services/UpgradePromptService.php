<?php
namespace App\Services;

use App\Core\DB;

/**
 * In-app upgrade prompts: shown on plan-limit hits / locked features,
 * click tracked, conversion attributed when the subscription upgrades
 * within 30 days of the click.
 */
class UpgradePromptService
{
    public const FEATURE_PLAN = [
        'locations' => 'growth', 'sellers' => 'growth',
        'advanced_stats' => 'growth', 'email_campaigns' => 'growth',
        'automations' => 'growth', 'winback' => 'growth',
        'retention_dashboard' => 'growth',
        'google_maps' => 'growth', 'role_control' => 'growth',
        'review_alerts' => 'growth', 'review_monitoring' => 'growth',
        'api_access' => 'premium', 'custom_branding' => 'premium',
        'geofence' => 'premium', 'priority_support' => 'premium',
        // The loyalty product itself (20261220e). GROWTH is the honest
        // recommendation for a REVIEWS shop: LITE has the card but would
        // take the review alerts, monitoring and analytics away, and
        // nobody should be sold a "upgrade" that loses what they bought.
        'stamp_cards' => 'growth', 'customers' => 'growth',
        'staff_counter' => 'growth', 'referrals' => 'growth', 'tiers' => 'growth',
        'review_analytics' => 'growth',
        // Site Audit is on every plan; LITE is the cheapest way in.
        'site_audit' => 'lite',
    ];

    public const FEATURE_LABEL = [
        'locations' => 'More locations', 'sellers' => 'More seller profiles',
        'advanced_stats' => 'Advanced statistics', 'email_campaigns' => 'Email campaigns',
        'automations' => 'Automation rules', 'winback' => '30-day win-back sequence',
        'retention_dashboard' => 'Retention dashboard',
        'google_maps' => 'Google Maps listing', 'role_control' => 'User role control',
        'review_alerts' => 'Review alerts', 'review_monitoring' => 'Google review monitoring',
        'api_access' => 'REST API access', 'custom_branding' => 'Custom branding',
        'geofence' => 'Nearby-customer notifications', 'priority_support' => 'Priority support',
        'stamp_cards' => 'Stamp cards & loyalty programs', 'customers' => 'Customers & rewards',
        'staff_counter' => 'Staff counter app', 'referrals' => 'Referrals',
        'tiers' => 'Bronze / Silver / Gold tiers', 'review_analytics' => 'Review analytics', 'site_audit' => 'Website Site Audit',
    ];

    /**
     * One honest sentence per feature where the label alone undersells or
     * misleads (20261217g). Win-back needed this most: it is gated by the
     * automations plan feature, so owners who clicked "Win-back" used to
     * land on a page about generic automation rules.
     */
    public const FEATURE_BLURB = [
        'winback' => 'When a regular goes quiet, StampGrowth runs an 8-step SMS and email sequence over 30 days — quiet hours, a one-time promo code, double-stamp days, and it stops the moment they come back. You set the trigger and the offer; the sequence does the chasing.',
        'automations' => 'Set it once and let it run: welcome bonuses, birthday rewards, double-stamp days and expiry nudges, sent automatically when customers hit the trigger.',
        // The limits belong in the blurb, not after the purchase: Places
        // gives us totals, never the reviews themselves (20261220c).
        'review_alerts' => 'We check each connected Google listing\'s public review count and average rating about every 6 hours and put every change in one inbox with your private feedback — right away or in a daily digest, with quiet hours and snoozes. Counts and the average rating only: Google doesn\'t send us review text, individual stars or who reviewed, and the real review feed is still pending Google\'s approval.',
        'review_monitoring' => 'Once Google approves StampGrowth, connected listings sync real reviews into your dashboard, where you can reply without leaving StampGrowth. That approval is still pending, so do not upgrade for this alone — review alerts, which watch your public totals, work today on REVIEWS and GROWTH.',
        'stamp_cards' => 'A digital stamp card customers join by QR, with no app to download: any stamp count, points or tiers, a card designer and printable counter posters. REVIEWS is reviews only, so the card lives on the loyalty plans. GROWTH keeps everything you have now — review alerts, monitoring, analytics and AI drafts — and adds the card on top, which is why we recommend it over LITE.',
        'customers' => 'Your customer list, visit history, stamps, rewards and CSV export come with the stamp card, because that is what collects them. A reviews-only shop does not collect members, and we will not pretend otherwise. If you downgraded, your old customers are still here, kept rather than deleted, and they return with a loyalty plan.',
        'staff_counter' => 'The counter app your team uses to scan a customer QR, add stamps and redeem rewards, with PIN login and per-location access. There is nothing to stamp on REVIEWS, so the counter app is part of the loyalty plans.',
        'referrals' => 'Customer referrals that reward both sides in stamps, plus the business referral program. Both need a stamp card underneath them, so they sit on the loyalty plans.',
        'tiers' => 'Bronze, Silver and Gold tiers over a rolling 90 days, with perks and stamp multipliers for your best regulars. Tiers count visits, and a reviews-only shop has no visits to count.',
        'review_analytics' => 'Asks, clicks and private feedback broken down by trigger, source, channel and location, plus response time and a CSV. Clicks stay clicks — Google never reports who finished a review. This depth is on REVIEWS, GROWTH and PREMIUM; the basic numbers stay on every plan.',
        'site_audit' => 'Add your website, crawl up to 25 pages, and get a 0-100 health score with broken links, missing or duplicate titles and meta descriptions, H1, HTTPS, sitemap and robots issues grouped by severity. Available to subscribed members on every plan, trial included, enabled by our team on request.',
        'locations' => 'More locations, each with its own Google listing, QR poster and review page. REVIEWS covers one location; GROWTH covers three and PREMIUM has no limit.',
    ];

    public static function suggestedPlanSlug(string $feature): string
    {
        return self::FEATURE_PLAN[$feature] ?? 'growth';
    }

    /**
     * Plan to recommend, never the one the owner is already on (20261217g).
     * The static map said "more locations = GROWTH", so a GROWTH shop at
     * its 3-location limit was told to upgrade to GROWTH. Step up to the
     * next plan instead; null when they're already at the top.
     */
    /** The loyalty ladder. REVIEWS is not on it, which is the whole point. */
    public const LADDER = ['lite', 'growth', 'premium'];

    public static function suggestedPlan(array $plans, string $feature, int $currentPlanId): ?array
    {
        usort($plans, fn($a, $b) => ((int)($a['sort_order'] ?? 0)) <=> ((int)($b['sort_order'] ?? 0)));
        $bySlug = [];
        $current = null; $wanted = null;
        foreach ($plans as $p) {
            $bySlug[(string)($p['slug'] ?? '')] = $p;
            if ((int)$p['id'] === $currentPlanId) $current = $p;
            if (($p['slug'] ?? '') === self::suggestedPlanSlug($feature)) $wanted = $p;
        }
        if (!$wanted) return null;
        if (!$current) return $wanted;
        $currentSlug = (string)($current['slug'] ?? '');
        // A REVIEWS shop is never "already at the top" just because its plan
        // sorts last for display (20261220e). Whatever it clicked, the plan
        // that unlocks that feature is the recommendation — GROWTH for the
        // card and for a second location, PREMIUM for the API.
        if (!in_array($currentSlug, self::LADDER, true)) {
            return $currentSlug === (string)$wanted['slug'] ? ($bySlug['growth'] ?? null) : $wanted;
        }
        $wantedRank = array_search((string)$wanted['slug'], self::LADDER, true);
        $currentRank = array_search($currentSlug, self::LADDER, true);
        if ($wantedRank !== false && $wantedRank > $currentRank) return $wanted;
        // Already on (or past) the plan the map names — a limit, not a lock.
        // Step up the loyalty ladder only; REVIEWS is never an "upgrade" for
        // a shop that runs a stamp card, because it would take the card away.
        foreach (array_slice(self::LADDER, $currentRank + 1) as $slug) {
            if (isset($bySlug[$slug])) return $bySlug[$slug];
        }
        return null;
    }

    /** Log a prompt impression (dedupe: one unclicked row per feature per day). */
    public static function logShown(int $businessId, string $feature, string $context = ''): ?int
    {
        try {
            $existing = DB::one(
                'SELECT id FROM upgrade_prompts WHERE business_id=? AND feature=? AND clicked_at IS NULL AND DATE(shown_at)=CURDATE() ORDER BY id DESC LIMIT 1',
                [$businessId, $feature]
            );
            if ($existing) return (int)$existing['id'];
            return DB::insert('upgrade_prompts', [
                'business_id' => $businessId, 'feature' => $feature, 'context' => $context ?: null,
            ]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function logClick(int $businessId, string $feature): void
    {
        try {
            $row = DB::one(
                'SELECT id FROM upgrade_prompts WHERE business_id=? AND feature=? AND clicked_at IS NULL ORDER BY id DESC LIMIT 1',
                [$businessId, $feature]
            );
            if ($row) {
                DB::update('upgrade_prompts', ['clicked_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$row['id']]);
            } else {
                DB::insert('upgrade_prompts', [
                    'business_id' => $businessId, 'feature' => $feature,
                    'clicked_at' => date('Y-m-d H:i:s'),
                ]);
            }
        } catch (\Throwable $e) { /* pre-migration */ }
    }

    /** Mark clicked prompts converted when the business upgrades (30-day window). */
    public static function markConverted(int $businessId, int $planId): void
    {
        try {
            DB::query(
                'UPDATE upgrade_prompts SET converted_at=NOW(), converted_plan_id=?
                 WHERE business_id=? AND clicked_at IS NOT NULL AND converted_at IS NULL
                   AND clicked_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
                [$planId, $businessId]
            );
        } catch (\Throwable $e) { /* pre-migration */ }
    }

    /** Super-admin funnel by feature. */
    public static function funnel(): array
    {
        try {
            return DB::all(
                'SELECT feature, COUNT(*) AS shown,
                        SUM(clicked_at IS NOT NULL) AS clicked,
                        SUM(converted_at IS NOT NULL) AS converted
                 FROM upgrade_prompts GROUP BY feature ORDER BY shown DESC'
            );
        } catch (\Throwable $e) {
            return [];
        }
    }
}
