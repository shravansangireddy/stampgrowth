<?php
namespace App\Services;

use App\Core\DB;

/** Plan limits + feature gates, enforced server-side on every relevant write. */
class PlanService
{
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
        $f = self::features($businessId);
        return !empty($f[$feature]) && $f[$feature] !== '0';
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
