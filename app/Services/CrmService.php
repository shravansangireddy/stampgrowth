<?php
namespace App\Services;

use App\Core\DB;

/** Super-admin sales CRM: leads auto-created from contact form + signups. */
class CrmService
{
    public const STATUSES = ['lead', 'demo', 'trial', 'paid', 'churned'];

    /** Idempotent upsert by email (unique). Returns lead id or null. */
    public static function upsertLead(array $data): ?int
    {
        try {
            $email = strtolower(trim((string)($data['email'] ?? ''))) ?: null;
            if ($email) {
                $existing = DB::one('SELECT * FROM crm_leads WHERE email=?', [$email]);
                if ($existing) {
                    $update = [];
                    foreach (['name', 'business_name', 'phone', 'business_id'] as $field) {
                        if (!empty($data[$field]) && empty($existing[$field])) $update[$field] = $data[$field];
                    }
                    // Only move status forward automatically.
                    $order = array_flip(self::STATUSES);
                    if (!empty($data['status']) && ($order[$data['status']] ?? 0) > ($order[$existing['status']] ?? 0)
                        && $existing['status'] !== 'churned') {
                        $update['status'] = $data['status'];
                    }
                    if ($update) DB::update('crm_leads', $update, 'id=?', [(int)$existing['id']]);
                    return (int)$existing['id'];
                }
            }
            return DB::insert('crm_leads', [
                'name' => $data['name'] ?? 'Unknown',
                'business_name' => $data['business_name'] ?? null,
                'email' => $email,
                'phone' => $data['phone'] ?? null,
                'source' => $data['source'] ?? 'manual',
                'status' => in_array($data['status'] ?? 'lead', self::STATUSES, true) ? $data['status'] : 'lead',
                'business_id' => $data['business_id'] ?? null,
                'next_follow_up_at' => $data['next_follow_up_at'] ?? date('Y-m-d H:i:s', time() + 86400),
                'notes' => $data['notes'] ?? null,
            ]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /** Keep CRM status in sync when a linked business pays/churns. */
    public static function syncBusinessStatus(int $businessId, string $status): void
    {
        try {
            DB::query('UPDATE crm_leads SET status=? WHERE business_id=?', [$status, $businessId]);
        } catch (\Throwable $e) { /* pre-migration */ }
    }

    public static function reports(): array
    {
        $funnel = [];
        try {
            foreach (DB::all('SELECT status, COUNT(*) AS n FROM crm_leads GROUP BY status') as $row) {
                $funnel[$row['status']] = (int)$row['n'];
            }
        } catch (\Throwable $e) {}
        foreach (self::STATUSES as $s) $funnel[$s] = $funnel[$s] ?? 0;

        $trials = (int)DB::scalar("SELECT COUNT(*) FROM subscriptions");
        $paid = (int)DB::scalar("SELECT COUNT(*) FROM subscriptions WHERE status='active'");
        $churned = (int)DB::scalar("SELECT COUNT(*) FROM subscriptions WHERE status='canceled'");
        $readOnly = (int)DB::scalar("SELECT COUNT(*) FROM subscriptions WHERE status='read_only'");
        return [
            'funnel' => $funnel,
            'trial_to_paid_percent' => $trials > 0 ? round(100 * $paid / $trials, 1) : 0.0,
            'paid' => $paid,
            'churned' => $churned + $funnel['churned'],
            'churn_rate_percent' => $trials > 0 ? round(100 * ($churned + $readOnly) / $trials, 1) : 0.0,
            'due_follow_ups' => self::dueFollowUps(10),
        ];
    }

    public static function dueFollowUps(int $limit = 10): array
    {
        try {
            return DB::all(
                "SELECT * FROM crm_leads
                 WHERE next_follow_up_at IS NOT NULL AND next_follow_up_at <= DATE_ADD(NOW(), INTERVAL 1 DAY)
                   AND status IN ('lead','demo','trial')
                 ORDER BY next_follow_up_at ASC LIMIT " . (int)$limit
            );
        } catch (\Throwable $e) {
            return [];
        }
    }
}
