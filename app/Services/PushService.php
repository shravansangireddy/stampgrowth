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
    /** Lock-screen notification payload (title/body/icon/badge/vibrate/deep link). */
    public static function payload(string $title, string $body, string $url = '/wallet', ?string $tag = null): array
    {
        return [
            'title' => $title,
            'body' => $body,
            'icon' => '/assets/icon.svg',
            'badge' => '/assets/icon.svg',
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
        $subs = DB::all('SELECT * FROM push_subscriptions WHERE customer_id=?', [$customerId]);
        $payload = json_encode(self::payload($title, $body, $url, $tag));
        $sent = 0;
        foreach ($subs as $sub) {
            if (self::sendPush($sub, $payload)) $sent++;
        }
        return $sent;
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
            'sub' => 'mailto:' . Env::get('VAPID_SUBJECT', 'admin@loyaltystamp.test'),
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
