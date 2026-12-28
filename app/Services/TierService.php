<?php
namespace App\Services;

use App\Core\DB;

/**
 * Bronze/Silver/Gold tiers by visits in a rolling 90-day window.
 * Pure tier math is unit-tested; DB helpers cache into customer_tiers.
 */
class TierService
{
    public const DEFAULTS = [
        'silver_visits' => 6, 'gold_visits' => 12,
        'bronze_perk' => 'Member stamp card',
        'silver_perk' => 'Silver member treats',
        'gold_perk' => 'Double stamps for Gold members',
        'silver_multiplier' => 1, 'gold_multiplier' => 2,
        'is_enabled' => 1,
    ];

    /** Pure: tier name for a 90-day visit count. */
    public static function tierForVisits90(int $visits, array $settings): string
    {
        $silver = max(1, (int)($settings['silver_visits'] ?? self::DEFAULTS['silver_visits']));
        $gold = max($silver + 1, (int)($settings['gold_visits'] ?? self::DEFAULTS['gold_visits']));
        if ($visits >= $gold) return 'Gold';
        if ($visits >= $silver) return 'Silver';
        return 'Bronze';
    }

    /** Pure: progress to next tier [tier, visits, next_tier|null, visits_to_next, percent]. */
    public static function progress(int $visits, array $settings): array
    {
        $silver = max(1, (int)($settings['silver_visits'] ?? self::DEFAULTS['silver_visits']));
        $gold = max($silver + 1, (int)($settings['gold_visits'] ?? self::DEFAULTS['gold_visits']));
        $tier = self::tierForVisits90($visits, $settings);
        if ($tier === 'Gold') {
            return ['tier' => 'Gold', 'visits' => $visits, 'next_tier' => null, 'visits_to_next' => 0, 'percent' => 100];
        }
        $next = $tier === 'Silver' ? 'Gold' : 'Silver';
        $target = $tier === 'Silver' ? $gold : $silver;
        $floor = $tier === 'Silver' ? $silver : 0;
        $percent = $target > $floor ? (int)round(100 * ($visits - $floor) / ($target - $floor)) : 100;
        return [
            'tier' => $tier, 'visits' => $visits, 'next_tier' => $next,
            'visits_to_next' => max(0, $target - $visits),
            'percent' => max(0, min(100, $percent)),
        ];
    }

    public static function multiplierFor(string $tier, array $settings): int
    {
        if (empty($settings['is_enabled'])) return 1;
        return match ($tier) {
            'Gold' => max(1, (int)($settings['gold_multiplier'] ?? 2)),
            'Silver' => max(1, (int)($settings['silver_multiplier'] ?? 1)),
            default => 1,
        };
    }

    public static function settings(int $businessId): array
    {
        try {
            $row = DB::one('SELECT * FROM tier_settings WHERE business_id=?', [$businessId]);
        } catch (\Throwable $e) {
            $row = null;
        }
        return array_merge(self::DEFAULTS, $row ?: []);
    }

    public static function ensureSettings(int $businessId): void
    {
        try {
            DB::query('INSERT IGNORE INTO tier_settings (business_id) VALUES (?)', [$businessId]);
        } catch (\Throwable $e) { /* pre-migration */ }
    }

    public static function visits90(int $businessId, int $customerId): int
    {
        return (int)DB::scalar(
            "SELECT COUNT(DISTINCT DATE(created_at)) FROM stamps
             WHERE business_id=? AND customer_id=? AND is_undone=0
               AND source NOT IN ('welcome','referral','automation')
               AND created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)",
            [$businessId, $customerId]
        );
    }

    /** Recompute + cache one customer's tier. Returns progress array. */
    public static function refresh(int $businessId, int $customerId): array
    {
        $settings = self::settings($businessId);
        $visits = self::visits90($businessId, $customerId);
        $progress = self::progress($visits, $settings);
        try {
            DB::query(
                'INSERT INTO customer_tiers (business_id, customer_id, tier, visits_90d) VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE tier=VALUES(tier), visits_90d=VALUES(visits_90d)',
                [$businessId, $customerId, $progress['tier'], $visits]
            );
        } catch (\Throwable $e) { /* pre-migration */ }
        $progress['perk'] = $settings[strtolower($progress['tier']) . '_perk'] ?? '';
        $progress['multiplier'] = self::multiplierFor($progress['tier'], $settings);
        return $progress;
    }

    /** Cron: refresh all cached tiers. */
    public static function refreshAll(int $limit = 2000): array
    {
        $rows = DB::all('SELECT business_id, customer_id FROM business_customers LIMIT ' . (int)$limit);
        $loyalty = [];
        $refreshed = 0;
        foreach ($rows as $row) {
            $bid = (int)$row['business_id'];
            // REVIEWS shops keep their tier cache exactly as it was.
            $loyalty[$bid] ??= PlanService::hasLoyalty($bid);
            if (!$loyalty[$bid]) continue;
            self::refresh($bid, (int)$row['customer_id']);
            $refreshed++;
        }
        return ['refreshed' => $refreshed];
    }
}
