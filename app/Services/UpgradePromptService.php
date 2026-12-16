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
        'automations' => 'growth', 'retention_dashboard' => 'growth',
        'google_maps' => 'growth', 'role_control' => 'growth',
        'api_access' => 'premium', 'custom_branding' => 'premium',
        'geofence' => 'premium', 'priority_support' => 'premium',
    ];

    public const FEATURE_LABEL = [
        'locations' => 'More locations', 'sellers' => 'More seller profiles',
        'advanced_stats' => 'Advanced statistics', 'email_campaigns' => 'Email campaigns',
        'automations' => 'Automation rules', 'retention_dashboard' => 'Retention dashboard',
        'google_maps' => 'Google Maps listing', 'role_control' => 'User role control',
        'api_access' => 'REST API access', 'custom_branding' => 'Custom branding',
        'geofence' => 'Nearby-customer notifications', 'priority_support' => 'Priority support',
    ];

    public static function suggestedPlanSlug(string $feature): string
    {
        return self::FEATURE_PLAN[$feature] ?? 'growth';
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
