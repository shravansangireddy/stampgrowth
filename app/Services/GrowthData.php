<?php
namespace App\Services;

use App\Core\DB;

/** Safe (pre-migration tolerant) reads for growth marketing data. */
class GrowthData
{
    /** Active founding-member coupon with live seats-left counter. */
    public static function foundingOffer(): ?array
    {
        try {
            $row = DB::one(
                "SELECT * FROM coupons WHERE is_founding=1 AND is_active=1
                   AND (expires_at IS NULL OR expires_at>NOW()) ORDER BY id LIMIT 1"
            );
        } catch (\Throwable $e) {
            return null;
        }
        if (!$row) return null;
        $row['seats_left'] = ReferralService::seatsLeft(
            $row['max_redemptions'] !== null ? (int)$row['max_redemptions'] : null,
            (int)$row['times_redeemed']
        );
        $row['seats_total'] = $row['max_redemptions'] !== null ? (int)$row['max_redemptions'] : null;
        return $row;
    }

    public static function nichePages(): array
    {
        try {
            return DB::all('SELECT * FROM niche_pages WHERE is_active=1 ORDER BY sort_order, title');
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function nichePage(string $slug): ?array
    {
        try {
            return DB::one('SELECT * FROM niche_pages WHERE slug=? AND is_active=1', [$slug]);
        } catch (\Throwable $e) {
            return null;
        }
    }
}
