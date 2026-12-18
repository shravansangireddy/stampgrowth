<?php
namespace App\Services;

use App\Core\DB;

/**
 * API key authentication + scopes, shared by REST and MCP (20261217e).
 *
 * Scopes: analytics (MCP read-only, PII masked), customers_pii (unmask),
 * marketing (REST reads), staff (REST stamps/redemptions), full (all).
 * Keys created before scopes existed are 'full' via migration 010's
 * default, so existing POS integrations keep working; new keys default
 * to analytics-only in the dashboard.
 */
class ApiKeyService
{
    public const SCOPES = [
        'analytics' => 'MCP analytics (read-only, customer emails/phones masked)',
        'customers_pii' => 'Show full customer emails and phones in MCP results',
        'marketing' => 'REST API reads (customers, rewards, programs)',
        'staff' => 'REST API counter actions (add stamps, redeem, enrol customers)',
        'full' => 'Everything, including webhooks and unmasked customer details',
    ];
    public const RATE_LIMIT = 120;

    /** Pure: normalise stored/requested scopes to a clean list. */
    public static function parseScopes($raw): array
    {
        if (is_string($raw)) $raw = explode(',', $raw);
        if (!is_array($raw)) return [];
        $out = [];
        foreach ($raw as $s) {
            $s = strtolower(trim((string)$s));
            if (isset(self::SCOPES[$s]) && !in_array($s, $out, true)) $out[] = $s;
        }
        return $out;
    }

    /** Pure: 'full' satisfies everything; empty stored scopes = legacy full. */
    public static function hasScope(array $scopes, string $needed): bool
    {
        if (!$scopes) $scopes = ['full']; // pre-migration row safety
        return in_array('full', $scopes, true) || in_array($needed, $scopes, true);
    }

    public static function hasAnyScope(array $scopes, array $needed): bool
    {
        foreach ($needed as $n) if (self::hasScope($scopes, $n)) return true;
        return false;
    }

    /** Whether migration 010 has run (cached per request). */
    private static ?bool $hasScopesColumn = null;
    public static function hasScopesColumn(): bool
    {
        if (self::$hasScopesColumn === null) {
            try {
                self::$hasScopesColumn = (int)DB::scalar(
                    "SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='api_keys' AND COLUMN_NAME='scopes'"
                ) > 0;
            } catch (\Throwable $e) { self::$hasScopesColumn = false; }
        }
        return self::$hasScopesColumn;
    }

    /**
     * Authenticate the Bearer key, enforce plan + rate limit.
     * Returns ['key'=>row,'scopes'=>[...],'business_id'=>int] or
     * ['error'=>['code'=>..,'message'=>..],'status'=>int].
     */
    public static function authenticate(string $endpointLabel): array
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            return ['status' => 401, 'error' => ['code' => 'unauthorized', 'message' => 'Missing Bearer API key']];
        }
        $key = DB::one('SELECT * FROM api_keys WHERE key_hash=? AND is_active=1', [hash('sha256', trim($m[1]))]);
        if (!$key || ($key['expires_at'] && strtotime($key['expires_at']) < time())) {
            return ['status' => 401, 'error' => ['code' => 'unauthorized', 'message' => 'Invalid or expired API key']];
        }
        $bid = (int)$key['business_id'];
        if (!PlanService::hasFeature($bid, 'api_access')) {
            return ['status' => 403, 'error' => ['code' => 'plan_required', 'message' => 'API and MCP access require the PREMIUM plan']];
        }
        $recent = (int)DB::scalar(
            'SELECT COUNT(*) FROM api_requests WHERE api_key_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)',
            [(int)$key['id']]
        );
        DB::insert('api_requests', [
            'api_key_id' => (int)$key['id'],
            'endpoint' => substr($endpointLabel, 0, 190),
            'ip' => client_ip(),
        ]);
        header('X-RateLimit-Limit: ' . self::RATE_LIMIT);
        header('X-RateLimit-Remaining: ' . max(0, self::RATE_LIMIT - $recent - 1));
        if ($recent >= self::RATE_LIMIT) {
            return ['status' => 429, 'error' => ['code' => 'rate_limited', 'message' => 'Rate limit exceeded (120/min)']];
        }
        DB::query('UPDATE api_keys SET last_used_at=NOW() WHERE id=?', [(int)$key['id']]);
        $scopes = self::parseScopes($key['scopes'] ?? 'full');
        return ['key' => $key, 'scopes' => $scopes ?: ['full'], 'business_id' => $bid];
    }
}
