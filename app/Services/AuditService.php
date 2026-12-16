<?php
namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

class AuditService
{
    public static function log(string $action, ?int $businessId = null, ?string $entityType = null, ?int $entityId = null, array $details = [], ?int $userId = null): void
    {
        try {
            DB::insert('audit_logs', [
                'business_id' => $businessId,
                'user_id' => $userId ?? (Auth::user()['id'] ?? null),
                'action' => $action,
                'entity_type' => $entityType,
                'entity_id' => $entityId,
                'details_json' => json_encode($details),
                'ip' => client_ip(),
                'device' => user_agent(),
            ]);
        } catch (\Throwable $e) {
            error_log('audit log failed: ' . $e->getMessage());
        }
    }
}
