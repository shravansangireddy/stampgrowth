<?php
namespace App\Services;

use App\Core\DB;

/** Plan limits + feature gates, enforced server-side on every relevant write. */
class PlanService
{
    /**
     * The plan matrix in code (build 20261220e). plan_features rows stay
     * the live truth an admin can edit; this copy exists so (a) migration
     * 015, seed.sql and the tests can be checked against one another, and
     * (b) the three keys 015 introduces fail soft if code reaches the
     * server before the migration does. Without (b), a missing
     * loyalty_program row would read as "no stamp card" and lock every
     * existing shop out of its own dashboard.
     *
     * REVIEWS is a side door, not a rung on the ladder: it carries the
     * review depth of GROWTH (alerts, monitoring, 50 AI drafts, analytics)
     * and none of the loyalty product. advanced_stats stays 0 on purpose —
     * review depth moved to its own review_analytics key, so the reviews
     * plan can never inherit customer CSVs or cohort stats through a
     * shared flag. Customer-list CSV export split out of advanced_stats
     * into customer_export in 20261224g: every stamp-card plan (LITE
     * included) can export its own list; advanced reports stay GROWTH+.
     */
    public const FEATURE_MATRIX = [
        'lite' => [
            'loyalty_program' => '1', 'review_collection' => '1', 'review_analytics' => '0',
            'unlimited_stamps' => '1', 'basic_stats' => '1', 'notifications' => '1',
            'program_changes' => '1', 'google_maps' => '0', 'role_control' => '0',
            'advanced_stats' => '0', 'customer_export' => '1', 'email_campaigns' => '0', 'geofence' => '0',
            'priority_support' => '0', 'api_access' => '0', 'custom_branding' => '0',
            'site_audit' => '1',
            'automations' => '0', 'retention_dashboard' => '0', 'review_alerts' => '0',
            'review_monitoring' => '0', 'ai_reply_drafts' => '0',
        ],
        'growth' => [
            'loyalty_program' => '1', 'review_collection' => '1', 'review_analytics' => '1',
            'unlimited_stamps' => '1', 'basic_stats' => '1', 'notifications' => '1',
            'program_changes' => '1', 'google_maps' => '1', 'role_control' => '1',
            'advanced_stats' => '1', 'customer_export' => '1', 'email_campaigns' => '1', 'geofence' => '0',
            'priority_support' => '0', 'api_access' => '0', 'custom_branding' => '0',
            'site_audit' => '1',
            'automations' => '1', 'retention_dashboard' => '1', 'review_alerts' => '1',
            'review_monitoring' => '1', 'ai_reply_drafts' => '50',
        ],
        'premium' => [
            'loyalty_program' => '1', 'review_collection' => '1', 'review_analytics' => '1',
            'unlimited_stamps' => '1', 'basic_stats' => '1', 'notifications' => '1',
            'program_changes' => '1', 'google_maps' => '1', 'role_control' => '1',
            'advanced_stats' => '1', 'customer_export' => '1', 'email_campaigns' => '1', 'geofence' => '1',
            'priority_support' => '1', 'api_access' => '1', 'custom_branding' => '1',
            'site_audit' => '1',
            'automations' => '1', 'retention_dashboard' => '1', 'review_alerts' => '1',
            'review_monitoring' => '1', 'ai_reply_drafts' => '300',
        ],
        'reviews' => [
            'loyalty_program' => '0', 'review_collection' => '1', 'review_analytics' => '1',
            'unlimited_stamps' => '0', 'basic_stats' => '0', 'notifications' => '0',
            'program_changes' => '0', 'google_maps' => '1', 'role_control' => '0',
            'advanced_stats' => '0', 'customer_export' => '0', 'email_campaigns' => '0', 'geofence' => '0',
            'priority_support' => '0', 'api_access' => '0', 'custom_branding' => '0',
            'site_audit' => '1',
            'automations' => '0', 'retention_dashboard' => '0', 'review_alerts' => '1',
            'review_monitoring' => '1', 'ai_reply_drafts' => '50',
        ],
    ];

    /** Labels for the keys migration 015 writes (pricing + admin read these). */
    public const FEATURE_LABELS = [
        'loyalty_program' => 'Digital stamp cards & loyalty programs',
        'review_collection' => 'Google review QR, posters, NFC & private feedback',
        'review_analytics' => 'Review analytics, breakdowns & CSV export',
        'customer_export' => 'Customer list CSV export',
        'site_audit' => 'Website Site Audit (subscribed members, enabled on request)',
    ];

    /** Keys introduced by 015; only these (plus the whole reviews plan) get code defaults. */
    public const DEFAULTED_FEATURES = ['loyalty_program', 'review_collection', 'review_analytics', 'customer_export', 'site_audit'];

    /** REVIEWS list prices: quarterly = CardDesignService::quarterlyPrice(24.99), yearly = 10 x monthly. */
    public const REVIEWS_PRICES = ['monthly' => 24.99, 'quarterly' => 67.99, 'yearly' => 249.90];

    /** Code default for a missing plan_features row, or null when missing means off. */
    public static function defaultFeature(?string $slug, string $feature): ?string
    {
        $slug = strtolower((string)$slug);
        if (!isset(self::FEATURE_MATRIX[$slug][$feature])) return null;
        if ($slug !== 'reviews' && !in_array($feature, self::DEFAULTED_FEATURES, true)) return null;
        return self::FEATURE_MATRIX[$slug][$feature];
    }

    public static function isReviewsOnly(array $plan): bool
    {
        return strtolower((string)($plan['slug'] ?? '')) === 'reviews';
    }

    /**
     * May this shop upload a logo in Branding? (20261220h)
     *
     * Custom colours and domain stay PREMIUM, but the logo alone can't:
     * the starter kit (review_alerts plans — REVIEWS and GROWTH) promises
     * the shop's logo on the counter card and poster, and a shop that
     * skipped the onboarding upload had no way to add one afterwards.
     * Pure decision so the matrix is testable without a database.
     */
    public static function logoUploadAllowed(array $features): bool
    {
        foreach (['custom_branding', 'review_alerts'] as $key) {
            $value = $features[$key] ?? null;
            if ($value !== null && $value !== '' && (string)$value !== '0') return true;
        }
        return false;
    }

    public static function canUploadLogo(int $businessId): bool
    {
        // hasFeature, not features(): a missing plan_features row still
        // gets the code default for the reviews plan.
        return self::hasFeature($businessId, 'custom_branding')
            || self::hasFeature($businessId, 'review_alerts');
    }

    /** Does this shop's plan include the stamp card product at all? */
    public static function hasLoyalty(int $businessId): bool
    {
        return self::hasFeature($businessId, 'loyalty_program');
    }

    public static function planSlug(int $businessId): ?string
    {
        $plan = self::plan($businessId);
        return $plan ? (string)$plan['slug'] : null;
    }
    /** Pure limit check (unit-tested): -1 means unlimited. */
    public static function withinLimit(int $currentCount, int $limit): bool
    {
        return $limit < 0 || $currentCount < $limit;
    }

    public static function subscription(int $businessId): ?array
    {
        return DB::one(
            'SELECT s.*, p.name AS plan_name, p.slug AS plan_slug, p.price_monthly, p.price_quarterly, p.price_yearly, p.max_locations, p.max_sellers
             FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.business_id=? ORDER BY s.id DESC LIMIT 1',
            [$businessId]
        );
    }

    public static function plan(int $businessId): ?array
    {
        $sub = self::subscription($businessId);
        if (!$sub) return DB::one('SELECT * FROM plans WHERE slug=?', ['lite']);
        return DB::one('SELECT * FROM plans WHERE id=?', [(int)$sub['plan_id']]);
    }

    public static function features(int $businessId): array
    {
        $plan = self::plan($businessId);
        if (!$plan) return [];
        $rows = DB::all('SELECT feature_key, feature_value FROM plan_features WHERE plan_id=?', [(int)$plan['id']]);
        $out = [];
        foreach ($rows as $r) $out[$r['feature_key']] = $r['feature_value'];
        return $out;
    }

    public static function hasFeature(int $businessId, string $feature): bool
    {
        $value = self::featureValue($businessId, $feature);
        return $value !== null && $value !== '' && $value !== '0';
    }

    /** Raw feature value ('1', '50', ...), with the 015 fail-soft defaults applied. */
    public static function featureValue(int $businessId, string $feature): ?string
    {
        $plan = self::plan($businessId);
        if (!$plan) return null;
        $rows = DB::all('SELECT feature_key, feature_value FROM plan_features WHERE plan_id=?', [(int)$plan['id']]);
        foreach ($rows as $r) {
            if ($r['feature_key'] === $feature) return (string)$r['feature_value'];
        }
        return self::defaultFeature((string)($plan['slug'] ?? ''), $feature);
    }

    public static function canAddLocation(int $businessId): bool
    {
        $plan = self::plan($businessId);
        $count = (int)DB::scalar('SELECT COUNT(*) FROM locations WHERE business_id=? AND is_active=1', [$businessId]);
        return self::withinLimit($count, (int)($plan['max_locations'] ?? 1));
    }

    public static function canAddSeller(int $businessId): bool
    {
        $plan = self::plan($businessId);
        $count = (int)DB::scalar("SELECT COUNT(*) FROM business_users WHERE business_id=? AND role IN ('staff','manager') AND is_active=1", [$businessId]);
        return self::withinLimit($count, (int)($plan['max_sellers'] ?? 3));
    }

    /** Trialing/active = full access; past_due within grace = full; after grace = read-only. */
    public static function isReadOnly(int $businessId): bool
    {
        $sub = self::subscription($businessId);
        if (!$sub) return false;
        if ($sub['status'] === 'read_only') return true;
        if ($sub['status'] === 'past_due' && $sub['grace_ends_at'] && strtotime($sub['grace_ends_at']) < time()) return true;
        if ($sub['status'] === 'canceled' && $sub['current_period_end'] && strtotime($sub['current_period_end']) < time()) return true;
        return false;
    }

    public static function inGrace(int $businessId): bool
    {
        $sub = self::subscription($businessId);
        return $sub && $sub['status'] === 'past_due' && $sub['grace_ends_at'] && strtotime($sub['grace_ends_at']) >= time();
    }

    public static function usage(int $businessId): array
    {
        $plan = self::plan($businessId);
        return [
            'plan' => $plan,
            'locations_used' => (int)DB::scalar('SELECT COUNT(*) FROM locations WHERE business_id=? AND is_active=1', [$businessId]),
            'sellers_used' => (int)DB::scalar("SELECT COUNT(*) FROM business_users WHERE business_id=? AND role IN ('staff','manager') AND is_active=1", [$businessId]),
            'customers' => (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=?', [$businessId]),
            'stamps_month' => (int)DB::scalar("SELECT COUNT(*) FROM stamps WHERE business_id=? AND is_undone=0 AND created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')", [$businessId]),
        ];
    }
}
