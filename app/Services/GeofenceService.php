<?php
namespace App\Services;

use App\Core\DB;

/**
 * PREMIUM geofenced push, restricted to owner-defined slow hours and
 * max 1 push per customer per business per week.
 */
class GeofenceService
{
    /**
     * Pure: is $now inside the slow-hours window?
     * $slowHours: {"mon":[14,17],"tue":[14,17],...} 24h start/end (end exclusive).
     */
    public static function inSlowHours(array $slowHours, int $now): bool
    {
        $day = strtolower(date('D', $now)); // mon, tue, ...
        $window = $slowHours[$day] ?? null;
        if (!is_array($window) || count($window) < 2) return false;
        $hour = (int)date('G', $now);
        $start = (int)$window[0];
        $end = (int)$window[1];
        if ($start === $end) return false;
        if ($start < $end) return $hour >= $start && $hour < $end;
        return $hour >= $start || $hour < $end; // overnight window
    }

    public static function settings(int $businessId): ?array
    {
        try {
            return DB::one('SELECT * FROM geofence_settings WHERE business_id=?', [$businessId]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function pushedThisWeek(int $businessId, int $customerId): bool
    {
        try {
            return (int)DB::scalar(
                'SELECT COUNT(*) FROM geofence_push_log WHERE business_id=? AND customer_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)',
                [$businessId, $customerId]
            ) > 0;
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Evaluate one nearby hit. Returns ['allowed'=>bool,'reason'=>string].
     * On allow, logs the push and queues the notification.
     */
    public static function maybePush(array $business, array $customer, array $location, float $distanceKm): array
    {
        $bid = (int)$business['id'];
        $cid = (int)$customer['id'];
        if (!PlanService::hasFeature($bid, 'geofence')) return ['allowed' => false, 'reason' => 'plan'];
        $settings = self::settings($bid);
        if (!$settings || empty($settings['is_enabled'])) return ['allowed' => false, 'reason' => 'disabled'];
        if (empty($customer['geofence_consent'])) return ['allowed' => false, 'reason' => 'no_consent'];
        if ($distanceKm * 1000 > (int)$settings['radius_m']) return ['allowed' => false, 'reason' => 'outside_radius'];
        $slow = json_decode($settings['slow_hours_json'] ?? '', true) ?: [];
        // No windows configured means no slow hours, not "any time":
        // the owner UI promises pushes only inside the chosen windows.
        if (!self::inSlowHours($slow, time())) return ['allowed' => false, 'reason' => 'outside_slow_hours'];
        if (self::pushedThisWeek($bid, $cid)) return ['allowed' => false, 'reason' => 'weekly_cap'];

        DB::insert('geofence_push_log', [
            'business_id' => $bid, 'customer_id' => $cid,
            'location_id' => (int)$location['id'],
            'distance_m' => (int)round($distanceKm * 1000),
        ]);
        PushService::notify($cid, $bid, 'geofence', $business['name'] . ' is nearby 📍',
            $settings['message'] ?: 'You are nearby — pop in and collect a stamp!');
        return ['allowed' => true, 'reason' => 'sent'];
    }
}
