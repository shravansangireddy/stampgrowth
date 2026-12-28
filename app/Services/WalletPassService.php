<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * Apple / Google Wallet passes with live stamp counts.
 *
 * Apple: builds a real signed .pkpass (pass.json + manifest.json SHA-1 +
 * PKCS#7 signature via openssl + icon) when APPLE_PASS_TYPE_ID,
 * APPLE_TEAM_ID, APPLE_CERT_PATH (.p12 or PEM) and APPLE_CERT_PASSWORD
 * are configured. Without them, returns the signed payload JSON in
 * clearly-labelled demo mode.
 *
 * Google: builds a LoyaltyClass/LoyaltyObject save-to-wallet JWT, signed
 * RS256 with the service-account key (GOOGLE_WALLET_SERVICE_ACCOUNT_JSON
 * path or GOOGLE_WALLET_PRIVATE_KEY + ISSUER_EMAIL) when present;
 * otherwise returns the unsigned demo payload.
 *
 * Live updates: queueUpdate() records pass_updates rows on every stamp;
 * cron pushes them (Google PATCH via service-account OAuth; Apple APNs
 * requires the pass push token + cert — queued/demo without credentials).
 */
interface WalletPassProvider
{
    public function applePass(array $card, array $business, array $customer): array;
    public function googlePass(array $card, array $business, array $customer): array;
}

class WalletPassService implements WalletPassProvider
{
    public static function appleConfigured(): bool
    {
        return (bool)(Env::get('APPLE_PASS_TYPE_ID') && Env::get('APPLE_TEAM_ID')
            && Env::get('APPLE_CERT_PATH') && is_file((string)Env::get('APPLE_CERT_PATH')));
    }

    public static function googleConfigured(): bool
    {
        return (bool)(Env::get('GOOGLE_WALLET_ISSUER_ID')
            && (Env::get('GOOGLE_WALLET_SERVICE_ACCOUNT_JSON') || Env::get('GOOGLE_WALLET_PRIVATE_KEY')));
    }

    /**
     * The shop's public review page for the back of the pass, or null when
     * no Google listing is connected.
     *
     * Ready rather than live: native signing is still demo-mode (no Apple
     * certificate, no Google service account), so nobody is carrying one of
     * these passes yet. When the credentials land, the link is already in
     * the payload — a permanent, quiet door on the back of the card, not a
     * notification and not tied to stamps. It points at our review page
     * with src=wallet rather than straight at Google, so the customer still
     * gets the private-feedback choice and the owner can tell where the
     * visit came from.
     */
    private function reviewUrl(array $business): ?string
    {
        try {
            if (empty($business['slug']) || !ReviewService::hasListing($business)) return null;
            return ReviewService::publicUrl((string)$business['slug'], null, 'wallet');
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function remaining(array $card): int
    {
        $required = (int)($card['stamps_required'] ?? 0);
        return $required > 0 ? max(0, $required - (int)$card['stamps_count']) : 0;
    }

    public function applePass(array $card, array $business, array $customer): array
    {
        $payload = [
            'formatVersion' => 1,
            'passTypeIdentifier' => Env::get('APPLE_PASS_TYPE_ID', 'pass.test.loyaltystamp'),
            'teamIdentifier' => Env::get('APPLE_TEAM_ID', 'DEMO'),
            'serialNumber' => 'card-' . $card['id'],
            'organizationName' => $business['name'],
            'description' => $business['name'] . ' loyalty card',
            'backgroundColor' => self::rgb(CardDesignService::design($business)['bg']),
            'foregroundColor' => self::rgb(CardDesignService::design($business)['text']),
            'labelColor' => self::rgb(CardDesignService::design($business)['reward']),
            'webServiceURL' => app_url('wallet/pass-updates'),
            'authenticationToken' => hash_hmac('sha256', 'card-' . $card['id'], QrService::secret()),
            'storeCard' => [
                'primaryFields' => [['key' => 'stamps', 'label' => 'STAMPS',
                    'value' => (int)$card['stamps_count'] . (isset($card['stamps_required']) ? ' / ' . (int)$card['stamps_required'] : ''),
                    'changeMessage' => $this->remaining($card) === 0
                        ? 'Your reward is ready — %@ stamps collected'
                        : ($this->remaining($card) === 1
                            ? '1 stamp to your reward — you now have %@ stamps'
                            : 'You now have %@ stamps')]],
                'secondaryFields' => [
                    ['key' => 'member', 'label' => 'MEMBER', 'value' => $customer['name']],
                    ['key' => 'remaining', 'label' => 'TO REWARD', 'value' => (string)$this->remaining($card),
                     'changeMessage' => $this->remaining($card) === 0
                         ? 'Your reward is ready'
                         : 'Only %@ stamp(s) to your reward'],
                ],
                'backFields' => array_values(array_filter([
                    ['key' => 'terms', 'label' => 'Program',
                        'value' => 'Collect stamps at ' . $business['name'] . '. Reward: ' . ($card['reward_description'] ?? 'Free item')],
                    // Apple linkifies a plain URL on the back of a pass.
                    ($reviewUrl = $this->reviewUrl($business))
                        ? ['key' => 'review', 'label' => 'Leave a Google review', 'value' => $reviewUrl]
                        : null,
                ])),
            ],
            'barcodes' => [['format' => 'PKBarcodeFormatQR',
                'message' => QrService::signedToken(['type' => 'customer', 'customer_id' => (int)$customer['id']], 86400),
                'messageEncoding' => 'iso-8859-1']],
        ];
        if (!self::appleConfigured()) {
            $payload['_signature'] = hash_hmac('sha256', json_encode($payload), QrService::secret());
            $payload['_demo_mode'] = true;
            $payload['_note'] = 'Demo payload. Set APPLE_PASS_TYPE_ID, APPLE_TEAM_ID, APPLE_CERT_PATH (+ APPLE_CERT_PASSWORD) to download a signed .pkpass.';
        }
        return $payload;
    }

    /** Build the signed .pkpass binary, or null when not configured. */
    public function applePkpass(array $card, array $business, array $customer): ?string
    {
        if (!self::appleConfigured() || !class_exists('ZipArchive')) return null;
        $passJson = json_encode($this->applePass($card, $business, $customer));
        $icon = self::iconPng();
        $files = ['pass.json' => $passJson, 'icon.png' => $icon, 'icon@2x.png' => $icon, 'logo.png' => $icon];
        $manifest = [];
        foreach ($files as $name => $contents) $manifest[$name] = sha1($contents);
        $manifestJson = json_encode($manifest);

        $certPath = (string)Env::get('APPLE_CERT_PATH');
        $certPassword = (string)Env::get('APPLE_CERT_PASSWORD', '');
        $tmpDir = sys_get_temp_dir() . '/pkpass-' . bin2hex(random_bytes(6));
        mkdir($tmpDir, 0700, true);
        try {
            file_put_contents($tmpDir . '/manifest.json', $manifestJson);
            $certPem = $tmpDir . '/cert.pem';
            $keyPem = $tmpDir . '/key.pem';
            if (str_ends_with(strtolower($certPath), '.p12')) {
                $p12 = file_get_contents($certPath);
                if (!openssl_pkcs12_read($p12, $certs, $certPassword)) return null;
                file_put_contents($certPem, $certs['cert']);
                file_put_contents($keyPem, $certs['pkey']);
                $extra = $certs['extracerts'] ?? [];
                if ($extra) file_put_contents($tmpDir . '/wwdr.pem', implode("\n", (array)$extra));
            } else {
                copy($certPath, $certPem);
                $keyPath = (string)Env::get('APPLE_KEY_PATH', $certPath);
                copy($keyPath, $keyPem);
            }
            $wwdr = Env::get('APPLE_WWDR_CERT_PATH');
            $signed = openssl_pkcs7_sign(
                $tmpDir . '/manifest.json', $tmpDir . '/signature',
                'file://' . $certPem,
                ['file://' . $keyPem, $certPassword],
                [],
                PKCS7_BINARY | PKCS7_DETACHED,
                $wwdr && is_file((string)$wwdr) ? (string)$wwdr : ($tmpDir . '/wwdr.pem' && is_file($tmpDir . '/wwdr.pem') ? $tmpDir . '/wwdr.pem' : null)
            );
            if (!$signed) return null;
            // openssl writes S/MIME; extract the DER signature block.
            $smime = file_get_contents($tmpDir . '/signature');
            if (preg_match('/Content-Type: application\/x-pkcs7-signature.*?\r?\n\r?\n(.*?)\r?\n--/s', $smime, $m)) {
                $signature = base64_decode(preg_replace('/\s+/', '', $m[1]));
            } else {
                $signature = $smime;
            }
            $zipPath = $tmpDir . '/pass.pkpass';
            $zip = new \ZipArchive();
            $zip->open($zipPath, \ZipArchive::CREATE | \ZipArchive::OVERWRITE);
            foreach ($files as $name => $contents) $zip->addFromString($name, $contents);
            $zip->addFromString('manifest.json', $manifestJson);
            $zip->addFromString('signature', $signature);
            $zip->close();
            return file_get_contents($zipPath) ?: null;
        } finally {
            foreach (glob($tmpDir . '/*') ?: [] as $f) @unlink($f);
            @rmdir($tmpDir);
        }
    }

    private static function iconPng(): string
    {
        // 58x58 purple PNG generated without GD (solid colour via zlib).
        if (function_exists('imagecreatetruecolor')) {
            $img = imagecreatetruecolor(58, 58);
            $purple = imagecolorallocate($img, 109, 40, 217);
            imagefill($img, 0, 0, $purple);
            ob_start(); imagepng($img); $png = ob_get_clean(); imagedestroy($img);
            return $png;
        }
        return base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8DwHwAFAAH/q842iQAAAABJRU5ErkJggg==');
    }

    private static function rgb(string $hex): string
    {
        if (!preg_match('/^#([0-9a-f]{6})$/i', $hex, $m)) return 'rgb(109,40,217)';
        $n = hexdec($m[1]);
        return 'rgb(' . (($n >> 16) & 255) . ',' . (($n >> 8) & 255) . ',' . ($n & 255) . ')';
    }

    public function googlePass(array $card, array $business, array $customer): array
    {
        $issuerId = (string)Env::get('GOOGLE_WALLET_ISSUER_ID', 'demo');
        $reviewUrl = $this->reviewUrl($business);
        $payload = [
            'iss' => Env::get('GOOGLE_WALLET_ISSUER_EMAIL', 'demo@loyaltystamp.test'),
            'aud' => 'google',
            'typ' => 'savetowallet',
            'iat' => time(),
            'payload' => [
                'loyaltyClasses' => [[
                    'id' => $issuerId . '.business-' . $business['id'],
                    'issuerName' => $business['name'],
                    'programName' => $card['program_name'] ?? 'Loyalty card',
                    'hexBackgroundColor' => CardDesignService::design($business)['bg'],
                    'reviewStatus' => 'UNDER_REVIEW',
                    'programLogo' => !empty($business['logo_path']) ? ['sourceUri' => ['uri' => app_url(ltrim($business['logo_path'], '/'))]] : null,
                ]],
                'loyaltyObjects' => [[
                    'id' => $issuerId . '.card-' . $card['id'],
                    'classId' => $issuerId . '.business-' . $business['id'],
                    'state' => 'ACTIVE',
                    'accountName' => $customer['name'],
                    'accountId' => (string)$customer['id'],
                    'loyaltyPoints' => ['label' => 'Stamps', 'balance' => ['int' => (int)$card['stamps_count']]],
                    'textModulesData' => [[
                        'header' => 'To your reward',
                        'body' => $this->remaining($card) . ' stamps to go',
                    ]],
                    'messages' => $this->remaining($card) <= 1 ? [[
                        'header' => $this->remaining($card) === 0 ? 'Your reward is ready' : '1 stamp to your reward',
                        'body' => $this->remaining($card) === 0
                            ? 'You unlocked ' . ($card['reward_description'] ?? 'your reward') . ' at ' . $business['name'] . '.'
                            : 'One more visit to ' . $business['name'] . ' unlocks ' . ($card['reward_description'] ?? 'your reward') . '.',
                        'messageType' => 'TEXT_AND_NOTIFY',
                    ]] : [],
                    'barcode' => ['type' => 'QR_CODE',
                        'value' => QrService::signedToken(['type' => 'customer', 'customer_id' => (int)$customer['id']], 86400)],
                    // Details view of the pass, where Google puts links.
                    'linksModuleData' => $reviewUrl ? ['uris' => [[
                        'uri' => $reviewUrl,
                        'description' => 'Leave a Google review',
                        'id' => 'review',
                    ]]] : null,
                ]],
            ],
        ];
        if (!$reviewUrl) unset($payload['payload']['loyaltyObjects'][0]['linksModuleData']);
        if (!self::googleConfigured()) {
            $payload['_signature'] = hash_hmac('sha256', json_encode($payload), QrService::secret());
            $payload['_demo_mode'] = true;
            $payload['_note'] = 'Demo payload. Set GOOGLE_WALLET_ISSUER_ID + service account to get a signed save-to-wallet link.';
        }
        return $payload;
    }

    /** Signed Google save-to-wallet URL, or null in demo mode. */
    public function googleSaveUrl(array $card, array $business, array $customer): ?string
    {
        if (!self::googleConfigured()) return null;
        $key = self::googlePrivateKey();
        $email = self::googleServiceEmail();
        if (!$key || !$email) return null;
        $claims = $this->googlePass($card, $business, $customer);
        $claims['iss'] = $email;
        unset($claims['_signature'], $claims['_demo_mode'], $claims['_note']);
        $jwt = self::signJwtRs256($claims, $key);
        return $jwt ? 'https://pay.google.com/gp/v/save/' . $jwt : null;
    }

    public static function signJwtRs256(array $claims, string $privateKeyPem): ?string
    {
        $b64 = fn($d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $segments = $b64(json_encode(['alg' => 'RS256', 'typ' => 'JWT'])) . '.' . $b64(json_encode($claims));
        $signature = '';
        if (!openssl_sign($segments, $signature, $privateKeyPem, OPENSSL_ALGO_SHA256)) return null;
        return $segments . '.' . $b64($signature);
    }

    private static function googleServiceAccount(): ?array
    {
        $path = Env::get('GOOGLE_WALLET_SERVICE_ACCOUNT_JSON');
        if ($path && is_file((string)$path)) {
            $data = json_decode((string)file_get_contents((string)$path), true);
            if (is_array($data)) return $data;
        }
        return null;
    }

    private static function googlePrivateKey(): ?string
    {
        $sa = self::googleServiceAccount();
        if (!empty($sa['private_key'])) return $sa['private_key'];
        $key = Env::get('GOOGLE_WALLET_PRIVATE_KEY');
        return $key ? str_replace('\\n', "\n", (string)$key) : null;
    }

    private static function googleServiceEmail(): ?string
    {
        $sa = self::googleServiceAccount();
        return $sa['client_email'] ?? Env::get('GOOGLE_WALLET_ISSUER_EMAIL');
    }

    /** Queue live pass updates after a stamp/reward change. */
    public static function queueUpdate(int $businessId, int $customerId, int $cardId, int $stampsCount, ?string $changeMessage = null, ?string $milestone = null): void
    {
        foreach (['apple', 'google'] as $platform) {
            try {
                DB::insert('pass_updates', [
                    'business_id' => $businessId, 'customer_id' => $customerId,
                    'card_id' => $cardId, 'platform' => $platform,
                    'status' => 'queued',
                    'payload_json' => json_encode(array_filter([
                        'stamps_count' => $stampsCount,
                        'change_message' => $changeMessage,
                        'milestone' => $milestone,
                    ], fn($v) => $v !== null)),
                ]);
            } catch (\Throwable $e) { /* pre-migration */ }
        }
    }

    /** Cron: push queued pass updates (Google PATCH; Apple APNs demo-safe). */
    public static function processUpdates(int $limit = 50): array
    {
        $sent = $demo = $failed = 0;
        try {
            $rows = DB::all("SELECT * FROM pass_updates WHERE status='queued' ORDER BY id LIMIT " . (int)$limit);
        } catch (\Throwable $e) {
            return ['sent' => 0, 'demo' => 0, 'failed' => 0];
        }
        $loyalty = [];
        foreach ($rows as $row) {
            // A reviews-only shop's passes are paused with its cards.
            $bid = (int)$row['business_id'];
            $loyalty[$bid] ??= PlanService::hasLoyalty($bid);
            if (!$loyalty[$bid]) continue;
            try {
                if ($row['platform'] === 'google' && self::googleConfigured()) {
                    self::googlePatchObject($row);
                    DB::update('pass_updates', ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s'),
                        'attempts' => (int)$row['attempts'] + 1], 'id=?', [(int)$row['id']]);
                    $sent++;
                } else {
                    // Apple updates need the device push token registered via
                    // the pass web service; without it the update stays demo.
                    DB::update('pass_updates', ['status' => 'demo', 'sent_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$row['id']]);
                    $demo++;
                }
            } catch (\Throwable $e) {
                $attempts = (int)$row['attempts'] + 1;
                DB::update('pass_updates', [
                    'status' => $attempts >= 5 ? 'failed' : 'queued',
                    'attempts' => $attempts,
                    'last_error' => substr($e->getMessage(), 0, 500),
                ], 'id=?', [(int)$row['id']]);
                $failed++;
            }
        }
        return ['sent' => $sent, 'demo' => $demo, 'failed' => $failed];
    }

    private static function googlePatchObject(array $row): void
    {
        $token = self::googleAccessToken();
        if (!$token) throw new \RuntimeException('Google OAuth token unavailable');
        $payload = json_decode($row['payload_json'] ?? '', true) ?: [];
        $objectId = Env::get('GOOGLE_WALLET_ISSUER_ID') . '.card-' . $row['card_id'];
        $ch = curl_init('https://walletobjects.googleapis.com/walletobjects/v1/loyaltyObject/' . urlencode($objectId));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_CUSTOMREQUEST => 'PATCH',
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $token, 'Content-Type: application/json'],
            CURLOPT_POSTFIELDS => json_encode(array_filter([
                'loyaltyPoints' => ['label' => 'Stamps', 'balance' => ['int' => (int)($payload['stamps_count'] ?? 0)]],
                'messages' => !empty($payload['change_message']) ? [[
                    'header' => ($payload['milestone'] ?? '') === 'reward_ready' ? 'Your reward is ready'
                        : (($payload['milestone'] ?? '') === 'near_reward' ? '1 stamp to your reward' : 'Loyalty update'),
                    'body' => (string)$payload['change_message'],
                    'messageType' => 'TEXT_AND_NOTIFY',
                ]] : null,
            ], fn($v) => $v !== null)),
        ]);
        curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code >= 400) throw new \RuntimeException('Google Wallet PATCH HTTP ' . $code);
    }

    private static function googleAccessToken(): ?string
    {
        $key = self::googlePrivateKey();
        $email = self::googleServiceEmail();
        if (!$key || !$email) return null;
        $now = time();
        $jwt = self::signJwtRs256([
            'iss' => $email,
            'scope' => 'https://www.googleapis.com/auth/wallet_object.issuer',
            'aud' => 'https://oauth2.googleapis.com/token',
            'iat' => $now, 'exp' => $now + 3600,
        ], $key);
        if (!$jwt) return null;
        $ch = curl_init('https://oauth2.googleapis.com/token');
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30, CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => http_build_query([
                'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
                'assertion' => $jwt,
            ]),
        ]);
        $body = curl_exec($ch);
        curl_close($ch);
        $data = json_decode((string)$body, true) ?: [];
        return $data['access_token'] ?? null;
    }
}
