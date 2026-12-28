<?php
namespace App\Services;

use App\Core\DB;

/**
 * Outbound webhooks (PREMIUM API).
 *
 * EVENTS is the one allowlist every surface shares — the dashboard
 * checkboxes, POST /api/v1/webhooks and the docs all read it, because the
 * two hand-copied lists it replaced had already drifted (the API one let a
 * raw string like "*" straight into the column).
 *
 * Review events (build 20261220b) carry ids, the trigger/source and
 * timestamps only. No customer name, email or phone, no /r/{token} link and
 * no private feedback comment: a webhook endpoint is the owner's own
 * system, but payloads sit in logs on both ends, and an integration that
 * needs the customer can fetch them through the scoped REST API. And
 * review.clicked means the customer opened the Google review page —
 * Google never reports who actually reviewed, so no event claims that.
 */
class WebhookService
{
    public const EVENTS = [
        'stamp.created' => 'A stamp or points were added',
        'reward.redeemed' => 'A reward was redeemed at the counter',
        'review.requested' => 'We asked a known customer for a review (anonymous QR/NFC scans don\'t fire this)',
        'review.clicked' => 'Someone opened the Google review page from an ask — not proof they reviewed',
        'feedback.submitted' => 'Private feedback was submitted (rating only, never the comment or the customer)',
    ];

    /** What a webhook gets when the owner or the API didn't choose. */
    public const DEFAULT_EVENTS = ['stamp.created', 'reward.redeemed'];

    /**
     * Clean requested events to the allowlist (pure).
     *
     * Accepts the dashboard's checkbox array, an API array, or a
     * comma-separated string, and answers in EVENTS order so stored values
     * compare cleanly. Unknown names, "*" and blanks simply fall away;
     * nothing valid left means the historical defaults, which keeps an
     * integration that sends an empty list working the way it always did.
     */
    public static function normalizeEvents($raw): array
    {
        if (is_string($raw)) $raw = explode(',', $raw);
        if (!is_array($raw)) return self::DEFAULT_EVENTS;
        $wanted = [];
        foreach ($raw as $event) {
            if (is_string($event)) $wanted[] = trim($event);
        }
        $events = array_values(array_filter(array_keys(self::EVENTS),
            fn($event) => in_array($event, $wanted, true)));
        return $events ?: self::DEFAULT_EVENTS;
    }

    public static function dispatch(int $businessId, string $event, array $payload): void
    {
        // Plan check at dispatch (20261220e), not only where hooks are
        // created: a shop that downgrades to REVIEWS keeps its webhook rows,
        // and review.clicked would otherwise keep firing for free. The rows
        // stay put and start again on PREMIUM.
        try {
            if (!PlanService::hasFeature($businessId, 'api_access')) return;
        } catch (\Throwable $e) { return; }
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
        $d = DB::one('SELECT wd.*, w.url, w.secret, w.business_id FROM webhook_deliveries wd JOIN webhooks w ON w.id=wd.webhook_id WHERE wd.id=?', [$deliveryId]);
        if (!$d) return false;
        // Retries respect the plan too, or a downgrade would keep delivering
        // whatever was queued the day before.
        try {
            if (!PlanService::hasFeature((int)$d['business_id'], 'api_access')) return false;
        } catch (\Throwable $e) { return false; }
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
