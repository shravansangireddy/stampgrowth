<?php
namespace App\Services;

use App\Core\DB;

/** Outbound webhooks (PREMIUM API): stamp.created, reward.redeemed, etc. */
class WebhookService
{
    public static function dispatch(int $businessId, string $event, array $payload): void
    {
        try {
            $hooks = DB::all('SELECT * FROM webhooks WHERE business_id=? AND is_active=1', [$businessId]);
        } catch (\Throwable $e) { return; }
        foreach ($hooks as $hook) {
            $events = array_map('trim', explode(',', (string)$hook['events']));
            if (!in_array($event, $events, true) && !in_array('*', $events, true)) continue;
            $id = DB::insert('webhook_deliveries', [
                'webhook_id' => (int)$hook['id'],
                'event' => $event,
                'payload_json' => json_encode(['event' => $event, 'data' => $payload, 'created_at' => date('c')]),
                'status' => 'pending',
                'next_retry_at' => date('Y-m-d H:i:s'),
            ]);
            self::deliver($id);
        }
    }

    public static function deliver(int $deliveryId): bool
    {
        $d = DB::one('SELECT wd.*, w.url, w.secret FROM webhook_deliveries wd JOIN webhooks w ON w.id=wd.webhook_id WHERE wd.id=?', [$deliveryId]);
        if (!$d) return false;
        $body = $d['payload_json'];
        $signature = hash_hmac('sha256', $body, (string)$d['secret']);
        $code = 0; $response = '';
        if (function_exists('curl_init')) {
            $ch = curl_init($d['url']);
            curl_setopt_array($ch, [
                CURLOPT_POST => true,
                CURLOPT_POSTFIELDS => $body,
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 10,
                CURLOPT_HTTPHEADER => [
                    'Content-Type: application/json',
                    'X-LoyaltyStamp-Event: ' . $d['event'],
                    'X-LoyaltyStamp-Signature: sha256=' . $signature,
                ],
            ]);
            $response = (string)curl_exec($ch);
            $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
            curl_close($ch);
        }
        $attempts = (int)$d['attempts'] + 1;
        $ok = $code >= 200 && $code < 300;
        DB::update('webhook_deliveries', [
            'status' => $ok ? 'delivered' : ($attempts >= 6 ? 'failed' : 'pending'),
            'attempts' => $attempts,
            'response_code' => $code ?: null,
            'response_body' => substr($response, 0, 1000),
            // Exponential backoff: 1m, 4m, 16m, 64m, 256m.
            'next_retry_at' => $ok ? null : date('Y-m-d H:i:s', time() + 60 * (4 ** ($attempts - 1))),
        ], 'id=?', [$deliveryId]);
        return $ok;
    }

    public static function retryDue(int $limit = 50): array
    {
        $rows = DB::all("SELECT id FROM webhook_deliveries WHERE status='pending' AND next_retry_at<=NOW() ORDER BY id LIMIT " . (int)$limit);
        $ok = 0;
        foreach ($rows as $r) if (self::deliver((int)$r['id'])) $ok++;
        return ['processed' => count($rows), 'delivered' => $ok];
    }
}
