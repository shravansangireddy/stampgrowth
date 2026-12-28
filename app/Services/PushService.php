<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * Web Push (VAPID). Subscriptions are stored from the PWA; notifications are
 * recorded in `notifications` and, when VAPID keys are configured, a signed
 * VAPID JWT is generated and the push is POSTed to each endpoint.
 * Payload encryption (RFC 8291 aes128gcm) requires the openssl EC keys; when
 * keys are absent the notification is still stored + emailed (demo mode).
 */
class PushService
{
    /** Direct (human-typed) lock-screen message limits. */
    public const DIRECT_TITLE_MAX = 60;
    public const DIRECT_BODY_MAX = 180;
    /** Customer self-tests: generous for a phone check, useless for spam. */
    public const TEST_LIMIT_PER_HOUR = 5;
    /** Owner 1:1 notifications: per customer and per business, per day. */
    public const DIRECT_LIMIT_CUSTOMER_DAY = 3;
    public const DIRECT_LIMIT_BUSINESS_DAY = 100;

    /** Lock-screen notification payload (title/body/icon/badge/vibrate/deep link). */
    public static function payload(string $title, string $body, string $url = '/wallet', ?string $tag = null): array
    {
        return [
            'title' => $title,
            'body' => $body,
            // Chrome/Android don't render SVG notification icons reliably.
            'icon' => '/assets/icon-192.png',
            'badge' => '/assets/icon-192.png',
            'vibrate' => [200, 100, 200],
            'tag' => $tag ?: 'loyaltystamp',
            'data' => ['url' => $url],
        ];
    }

    /** Returns number of push endpoints the notification was delivered to. */
    public static function notify(?int $customerId, ?int $businessId, string $type, string $title, string $body, string $url = '/wallet'): int
    {
        try {
            DB::insert('notifications', [
                'business_id' => $businessId,
                'customer_id' => $customerId,
                'type' => $type,
                'title' => $title,
                'body' => $body,
            ]);
        } catch (\Throwable $e) { /* notifications table optional at runtime */ }
        return $customerId ? self::sendToCustomer($customerId, $title, $body, $url, $type) : 0;
    }

    public static function sendToCustomer(int $customerId, string $title, string $body, string $url = '/wallet', ?string $tag = null): int
    {
        $public = Env::get('VAPID_PUBLIC_KEY');
        $private = Env::get('VAPID_PRIVATE_KEY');
        if (!$public || !$private) return 0; // demo mode: stored notification only
        // One consent gate for every caller. Milestone and campaign code
        // checked customers.consent, but the generic stamp/reward/expiry
        // pushes didn't, so unsubscribing didn't stop lock-screen alerts.
        // The in-app notification row is still recorded by notify().
        try {
            $consent = DB::scalar('SELECT consent FROM customers WHERE id=?', [$customerId]);
            if ($consent !== null && !$consent) return 0;
        } catch (\Throwable $e) {}
        $subs = DB::all('SELECT * FROM push_subscriptions WHERE customer_id=?', [$customerId]);
        $payload = json_encode(self::payload($title, $body, $url, $tag));
        $sent = 0;
        foreach ($subs as $sub) {
            if (self::sendPush($sub, $payload)) $sent++;
        }
        return $sent;
    }

    /**
     * Push to a dashboard user's own subscribed devices, returning how many
     * endpoints accepted it.
     *
     * Zero is an ordinary answer, not a failure to paper over: no VAPID keys,
     * or — the common case today — this user has never subscribed a device,
     * because the only subscribe route so far is the customer wallet PWA.
     * Callers have to treat zero as "in-app and email only" and say so, rather
     * than recording a push nobody received. There's no consent column to
     * check here the way there is for customers; subscribing a device is the
     * opt-in, and the feature's own setting (review alerts, say) is the gate
     * the caller applies.
     */
    public static function sendToUser(int $userId, string $title, string $body, string $url = '/dashboard', ?string $tag = null): int
    {
        if (!$userId || !self::configured()) return 0;
        try {
            $subs = DB::all('SELECT * FROM push_subscriptions WHERE user_id=?', [$userId]);
        } catch (\Throwable $e) {
            return 0;
        }
        $payload = json_encode(self::payload($title, $body, $url, $tag));
        $sent = 0;
        foreach ($subs as $sub) {
            if (self::sendPush($sub, $payload)) $sent++;
        }
        return $sent;
    }

    /**
     * Devices this user has subscribed, so a settings page can say "no device
     * yet" instead of offering a push toggle that quietly does nothing.
     */
    public static function userSubscriptionCount(int $userId): int
    {
        try {
            return (int)DB::scalar('SELECT COUNT(*) FROM push_subscriptions WHERE user_id=?', [$userId]);
        } catch (\Throwable $e) {
            return 0;
        }
    }

    /**
     * Validate a human-typed direct notification. Pure (no DB) so the test
     * suite can cover it. Over-long text is rejected rather than silently
     * truncated — the sender should know what the lock screen will show.
     *
     * @return array{error: ?string, title: string, body: string}
     */
    public static function validateMessage(string $title, string $body): array
    {
        $clean = fn(string $s) => trim((string)preg_replace('/\s+/u', ' ', strip_tags($s)));
        $title = $clean($title);
        $body = $clean($body);
        $error = null;
        if ($title === '') $error = 'Give the notification a title.';
        elseif ($body === '') $error = 'Write a message for the notification.';
        elseif (mb_strlen($title) > self::DIRECT_TITLE_MAX) {
            $error = 'Title is too long — keep it to ' . self::DIRECT_TITLE_MAX . ' characters so it fits a lock screen.';
        } elseif (mb_strlen($body) > self::DIRECT_BODY_MAX) {
            $error = 'Message is too long — keep it to ' . self::DIRECT_BODY_MAX . ' characters so it fits a lock screen.';
        }
        return ['error' => $error, 'title' => $title, 'body' => $body];
    }

    /**
     * Why a direct push can't go out, or null when it can. Pure, and ordered
     * so the sender hears the most actionable reason first: consent is the
     * customer's choice, a missing subscription is fixed on their phone,
     * missing VAPID keys are our problem.
     */
    public static function preflightStatus(bool $customerExists, bool $consent, int $devices, bool $configured): ?string
    {
        if (!$customerExists) return 'customer_not_found';
        if (!$consent) return 'no_consent';
        if ($devices <= 0) return 'no_subscription';
        if (!$configured) return 'not_configured';
        return null;
    }

    public static function rateLimited(int $recent, int $limit): bool
    {
        return $recent >= $limit;
    }

    /** Outcome of an attempted send, from endpoint responses alone. */
    public static function sendStatus(int $sent, int $devices): string
    {
        if ($sent <= 0) return 'failed';
        return $sent < $devices ? 'partial' : 'sent';
    }

    public static function subscriptionCount(int $customerId): int
    {
        return (int)DB::scalar('SELECT COUNT(*) FROM push_subscriptions WHERE customer_id=?', [$customerId]);
    }

    /**
     * Notifications of one type recorded in the last N hours, optionally
     * scoped to a customer and/or a business. Direct sends only record a
     * row when a push is actually attempted, so this counts real attempts.
     */
    public static function recentCount(string $type, int $hours, ?int $customerId = null, ?int $businessId = null): int
    {
        $where = 'type=? AND created_at >= DATE_SUB(NOW(), INTERVAL ' . max(1, $hours) . ' HOUR)';
        $params = [$type];
        if ($customerId !== null) { $where .= ' AND customer_id=?'; $params[] = $customerId; }
        if ($businessId !== null) { $where .= ' AND business_id=?'; $params[] = $businessId; }
        return (int)DB::scalar("SELECT COUNT(*) FROM notifications WHERE $where", $params);
    }

    /**
     * Direct wallet (PWA web-push) notification with an honest, structured
     * result — unlike notify(), which always records a row and returns a
     * count, this refuses up front when delivery is impossible and says why.
     * Used by the customer test button and the owner 1:1 form; tenant and
     * rate-limit checks stay with the caller, consent is re-checked here so
     * no caller can skip it.
     *
     * Native Apple/Google Wallet passes can't carry this message — pass
     * signing is still demo-mode — so this only ever goes to the customer's
     * StampGrowth wallet PWA subscriptions.
     *
     * @return array{status: string, sent: int, devices: int}
     */
    public static function sendDirect(int $customerId, ?int $businessId, string $type, string $title, string $body, string $url = '/wallet'): array
    {
        $customer = DB::one('SELECT id, consent FROM customers WHERE id=?', [$customerId]);
        $subs = $customer
            ? DB::all('SELECT * FROM push_subscriptions WHERE customer_id=?', [$customerId])
            : [];
        $blocked = self::preflightStatus((bool)$customer, !empty($customer['consent']), count($subs), self::configured());
        if ($blocked !== null) return ['status' => $blocked, 'sent' => 0, 'devices' => count($subs)];

        // Row first, like notify(): the service worker's tickle fallback
        // fetches the latest notification, and the wallet inbox keeps the
        // message even when a push endpoint rejects the delivery.
        DB::insert('notifications', [
            'business_id' => $businessId,
            'customer_id' => $customerId,
            'type' => $type,
            'title' => $title,
            'body' => $body,
        ]);
        // Unique tag per message so a direct note doesn't replace an unread
        // milestone (or an earlier direct note) on the lock screen.
        $tag = $type . '-' . time() . '-' . bin2hex(random_bytes(3));
        $payload = json_encode(self::payload($title, $body, $url, $tag));
        $sent = 0;
        foreach ($subs as $sub) {
            if (self::sendPush($sub, $payload)) $sent++;
        }
        return ['status' => self::sendStatus($sent, count($subs)), 'sent' => $sent, 'devices' => count($subs)];
    }

    public static function configured(): bool
    {
        return (bool)(Env::get('VAPID_PUBLIC_KEY') && Env::get('VAPID_PRIVATE_KEY'));
    }

    private static function base64Url(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }

    /** Build a VAPID JWT (ES256) for the push service origin. */
    public static function vapidJwt(string $endpoint): ?string
    {
        $private = Env::get('VAPID_PRIVATE_KEY');
        if (!$private || !function_exists('openssl_sign')) return null;
        $parts = parse_url($endpoint);
        $aud = ($parts['scheme'] ?? 'https') . '://' . ($parts['host'] ?? '');
        $header = self::base64Url(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
        $claims = self::base64Url(json_encode([
            'aud' => $aud,
            'exp' => time() + 12 * 3600,
            'sub' => self::vapidSubject(),
        ]));
        $signingInput = "$header.$claims";
        // VAPID private key is the raw 32-byte EC scalar, base64url-encoded.
        $raw = base64_decode(strtr($private, '-_', '+/'));
        if ($raw === false || strlen($raw) !== 32) return null;
        $pem = self::ecPrivateKeyPem($raw);
        if (!$pem) return null;
        $signature = '';
        if (!openssl_sign($signingInput, $signature, $pem, OPENSSL_ALGO_SHA256)) return null;
        // Convert DER signature to raw R||S.
        $rawSig = self::derToRaw($signature);
        return $rawSig ? $signingInput . '.' . self::base64Url($rawSig) : null;
    }

    /** VAPID sub must be a mailto: or https: URL; accept either .env shape. */
    public static function vapidSubject(): string
    {
        $subject = trim((string)Env::get('VAPID_SUBJECT', 'admin@loyaltystamp.test'));
        if (str_starts_with($subject, 'mailto:') || str_starts_with($subject, 'https://')) return $subject;
        return 'mailto:' . $subject;
    }

    private static function ecPrivateKeyPem(string $rawScalar): ?string
    {
        // Build a PKCS#8 EC private key for prime256v1 around the raw scalar.
        $der = hex2bin('30770201010420') . $rawScalar
            . hex2bin('a00a06082a8648ce3d030107a144034200');
        // Public point is unknown here; openssl can still sign with the scalar-only form below.
        $der = hex2bin('302e0201010420') . $rawScalar . hex2bin('a00706052b8104000a');
        $pem = "-----BEGIN EC PRIVATE KEY-----\n" . chunk_split(base64_encode($der), 64, "\n") . "-----END EC PRIVATE KEY-----\n";
        return openssl_pkey_get_private($pem) ? $pem : null;
    }

    private static function derToRaw(string $der): ?string
    {
        if (strlen($der) < 8 || ord($der[0]) !== 0x30) return null;
        $offset = 2;
        if (ord($der[1]) & 0x80) $offset += ord($der[1]) & 0x7f;
        $readInt = function () use ($der, &$offset) {
            if (ord($der[$offset]) !== 0x02) return null;
            $len = ord($der[$offset + 1]);
            $val = substr($der, $offset + 2, $len);
            $offset += 2 + $len;
            return str_pad(ltrim($val, "\x00"), 32, "\x00", STR_PAD_LEFT);
        };
        $r = $readInt(); $s = $readInt();
        return ($r && $s) ? $r . $s : null;
    }

    private static function sendPush(array $sub, string $payload): bool
    {
        $jwt = self::vapidJwt($sub['endpoint']);
        if (!$jwt || !function_exists('curl_init')) return false;
        // RFC 8291 aes128gcm-encrypted payload so title/body/vibrate/deep
        // link land on the lock screen; tickle fallback (service worker
        // fetches /wallet/notifications.json) if keys are unusable.
        $encrypted = self::encryptPayload($sub, $payload);
        $headers = [
            'TTL: 86400',
            'Urgency: high',
            'Authorization: vapid t=' . $jwt . ', k=' . Env::get('VAPID_PUBLIC_KEY'),
        ];
        if ($encrypted !== null) {
            $headers[] = 'Content-Encoding: aes128gcm';
            $headers[] = 'Content-Type: application/octet-stream';
        }
        $ch = curl_init($sub['endpoint']);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => $encrypted ?? '',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 10,
            CURLOPT_HTTPHEADER => $headers,
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 404 || $code === 410) {
            DB::query('DELETE FROM push_subscriptions WHERE id=?', [(int)$sub['id']]);
        }
        return $code >= 200 && $code < 300;
    }

    private static function b64urlDecode(string $data): ?string
    {
        $decoded = base64_decode(strtr($data, '-_', '+/') . str_repeat('=', (4 - strlen($data) % 4) % 4), true);
        return $decoded === false ? null : $decoded;
    }

    private static function hkdf(string $ikm, string $salt, string $info, int $length): string
    {
        $prk = hash_hmac('sha256', $ikm, $salt, true);
        $okm = '';
        $block = '';
        for ($i = 1; strlen($okm) < $length; $i++) {
            $block = hash_hmac('sha256', $block . $info . chr($i), $prk, true);
            $okm .= $block;
        }
        return substr($okm, 0, $length);
    }

    /**
     * RFC 8291 Web Push payload encryption (aes128gcm, single record).
     * Returns the full content-coded body, or null when the subscription
     * keys are missing/invalid (caller falls back to a tickle push).
     */
    public static function encryptPayload(array $sub, string $payload): ?string
    {
        if (empty($sub['p256dh']) || empty($sub['auth'])) return null;
        $uaPublic = self::b64urlDecode((string)$sub['p256dh']);
        $authSecret = self::b64urlDecode((string)$sub['auth']);
        if (!$uaPublic || strlen($uaPublic) !== 65 || $uaPublic[0] !== "\x04" || !$authSecret) return null;
        if (!function_exists('openssl_pkey_derive') || !function_exists('openssl_encrypt')) return null;

        $ephemeral = openssl_pkey_new(['curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC]);
        if (!$ephemeral) return null;
        $details = openssl_pkey_get_details($ephemeral);
        $x = str_pad($details['ec']['x'] ?? '', 32, "\x00", STR_PAD_LEFT);
        $y = str_pad($details['ec']['y'] ?? '', 32, "\x00", STR_PAD_LEFT);
        if (strlen($x) !== 32 || strlen($y) !== 32) return null;
        $asPublic = "\x04" . $x . $y;

        // Peer public key PEM (SubjectPublicKeyInfo for prime256v1).
        $spki = hex2bin('3059301306072a8648ce3d020106082a8648ce3d030107034200') . $uaPublic;
        $peerPem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode($spki), 64, "\n") . "-----END PUBLIC KEY-----\n";
        $peer = openssl_pkey_get_public($peerPem);
        if (!$peer) return null;
        $shared = openssl_pkey_derive($peer, $ephemeral, 32);
        if (!$shared || strlen($shared) !== 32) return null;

        $ikm = self::hkdf($shared, $authSecret, "WebPush: info\x00" . $uaPublic . $asPublic, 32);
        $salt = random_bytes(16);
        $cek = self::hkdf($ikm, $salt, "Content-Encoding: aes128gcm\x00", 16);
        $nonce = self::hkdf($ikm, $salt, "Content-Encoding: nonce\x00", 12);
        $tag = '';
        $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag, '', 16);
        if ($cipher === false) return null;
        // aes128gcm header: salt | record size (4096) | key id length | key id
        return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
    }
}
