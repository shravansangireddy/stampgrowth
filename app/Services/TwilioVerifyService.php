<?php
namespace App\Services;

use App\Core\Env;

/**
 * Twilio Verify for SMS join codes (build 20261218b).
 *
 * Why this exists: a Twilio *trial* account refuses every custom SMS body
 * with 572006 ("Trial accounts can only use predefined SMS templates"),
 * and those templates are Twilio's own sample texts — our 6-digit code
 * isn't in them. Verify is the purpose-built product: Twilio generates
 * the code, texts it under its own template, expires it (10 minutes by
 * default) and caps guesses, and we only ask "was that right?".
 *
 * Consequences worth keeping in mind:
 *  - We never see or store the code. otp_codes keeps a random marker row
 *    purely so the existing per-phone rate limit still has something to
 *    count; nothing in the database can be replayed as a code.
 *  - Verify covers login/join codes only. Win-back, campaigns and
 *    milestone texts are custom bodies and stay blocked on a trial.
 *  - Trial recipients are still limited to numbers verified in the
 *    Twilio console, so a real customer can still be refused. That
 *    refusal is reported honestly instead of looking like a send.
 *
 * Configure with TWILIO_VERIFY_SID (the VA… Verify Service SID) alongside
 * the existing TWILIO_SID / TWILIO_TOKEN. Without it, the join flow falls
 * back to the original sms_queue path unchanged.
 */
class TwilioVerifyService
{
    /** Twilio's default Verify code lifetime. */
    public const CODE_MINUTES = 10;

    public static function configured(): bool
    {
        return (bool)Env::get('TWILIO_SID') && (bool)Env::get('TWILIO_TOKEN')
            && (bool)Env::get('TWILIO_VERIFY_SID');
    }

    /** Status for the admin page — names only, never values. */
    public static function status(): array
    {
        return [
            'configured' => self::configured(),
            'account_sid_set' => (bool)Env::get('TWILIO_SID'),
            'auth_token_set' => (bool)Env::get('TWILIO_TOKEN'),
            'from_set' => (bool)Env::get('TWILIO_FROM'),
            'verify_sid_set' => (bool)Env::get('TWILIO_VERIFY_SID'),
            'code_minutes' => self::CODE_MINUTES,
        ];
    }

    /** Ask Twilio to text a code. Twilio owns the code from here. */
    public static function start(string $phone): array
    {
        $phone = SmsService::normalizePhone($phone);
        if (!self::configured()) {
            return ['sent' => false, 'kind' => 'not_configured', 'error_code' => 0,
                    'error' => 'Twilio Verify is not configured', 'permanent' => true, 'status' => ''];
        }
        if (!SmsService::isValidPhone($phone)) {
            return ['sent' => false, 'kind' => 'invalid_number', 'error_code' => 60200,
                    'error' => 'Invalid phone number', 'permanent' => true, 'status' => ''];
        }
        [$http, $data, $err] = self::post('Verifications', ['To' => $phone, 'Channel' => 'sms']);
        return self::interpretStart($http, $data, $err);
    }

    /** Check a code the customer typed. Only 'approved' lets anyone in. */
    public static function check(string $phone, string $code): array
    {
        $phone = SmsService::normalizePhone($phone);
        $code = preg_replace('/\D+/', '', $code) ?? '';
        if (!self::configured()) {
            return ['approved' => false, 'kind' => 'not_configured', 'error_code' => 0,
                    'error' => 'Twilio Verify is not configured', 'status' => ''];
        }
        if ($code === '') {
            return ['approved' => false, 'kind' => 'wrong_code', 'error_code' => 0,
                    'error' => 'No code entered', 'status' => 'pending'];
        }
        [$http, $data, $err] = self::post('VerificationCheck', ['To' => $phone, 'Code' => $code]);
        return self::interpretCheck($http, $data, $err);
    }

    /** Pure response mapping, so the test suite can cover it without Twilio. */
    public static function interpretStart(int $http, array $data, string $err = ''): array
    {
        $status = (string)($data['status'] ?? '');
        if ($http >= 200 && $http < 300 && in_array($status, ['pending', 'approved'], true)) {
            return ['sent' => true, 'kind' => 'sent', 'error_code' => 0, 'error' => '',
                    'permanent' => false, 'status' => $status, 'http' => $http];
        }
        $code = (int)($data['code'] ?? 0);
        $message = self::errorMessage($code, $data, $err, $http);
        $kind = self::classify($code, $message, $http, true);
        return ['sent' => false, 'kind' => $kind, 'error_code' => $code, 'error' => $message,
                // A network blip is worth another tap; a trial refusal, a
                // bad number or bad credentials will refuse identically.
                'permanent' => $kind !== 'transient', 'status' => $status, 'http' => $http];
    }

    public static function interpretCheck(int $http, array $data, string $err = ''): array
    {
        $status = (string)($data['status'] ?? '');
        if ($http >= 200 && $http < 300) {
            // Twilio answers 200 for a wrong code too, with status
            // 'pending'. Anything that isn't an explicit approval (and
            // valid, when Twilio sends that field) keeps the door shut.
            $valid = !array_key_exists('valid', $data) || $data['valid'] === true;
            if ($status === 'approved' && $valid) {
                return ['approved' => true, 'kind' => 'approved', 'error_code' => 0,
                        'error' => '', 'status' => $status, 'http' => $http];
            }
            $kind = match ($status) {
                'expired', 'canceled' => 'expired',
                'max_attempts_reached' => 'max_attempts',
                default => 'wrong_code',
            };
            return ['approved' => false, 'kind' => $kind, 'error_code' => 0,
                    'error' => '', 'status' => $status, 'http' => $http];
        }
        $code = (int)($data['code'] ?? 0);
        $message = self::errorMessage($code, $data, $err, $http);
        return ['approved' => false, 'kind' => self::classify($code, $message, $http, false),
                'error_code' => $code, 'error' => $message, 'status' => $status, 'http' => $http];
    }

    /**
     * Map Twilio's codes to the handful of situations a customer can act on.
     * $starting matters because 20404/60200 mean different things on each
     * side: on send they're a wrong Service SID or bad number, on check
     * they usually just mean the verification already expired.
     */
    private static function classify(int $code, string $message, int $http, bool $starting): string
    {
        $lower = strtolower($message);
        if ($code === 21608 || $code === 572006
            || str_contains($lower, 'trial')
            || str_contains($lower, 'verified number')
            || str_contains($lower, 'unverified')) {
            return 'trial_unverified';
        }
        return match (true) {
            $code === 60203 => 'max_sends',       // too many codes to this number
            $code === 60202 => 'max_attempts',    // five wrong guesses
            $code === 60212, $http === 429 => 'rate_limited',
            in_array($code, [60205, 21211, 21614], true) => 'invalid_number', // landline / not mobile
            in_array($code, [60410, 21408], true) => 'geo_blocked',
            $code === 60238 => 'blocked',         // Twilio fraud protection
            in_array($code, [20003, 60204], true) => 'config_error',
            $code === 20404 => $starting ? 'config_error' : 'expired',
            $code === 60200 => $starting ? 'invalid_number' : 'expired',
            $http === 0, $http >= 500 => 'transient',
            default => $starting ? 'rejected' : 'wrong_code',
        };
    }

    /** Customer-facing wording. Honest about the trial, no codes or secrets. */
    public static function customerMessage(string $kind, string $phone = ''): string
    {
        return match ($kind) {
            'trial_unverified' => 'Our texting service is still in trial mode and can only message numbers the shop has verified in Twilio, so it cannot text '
                . ($phone !== '' ? $phone . ' ' : 'that number ')
                . 'yet. Please join with email below instead — SMS opens up for everyone once Twilio is upgraded.',
            'invalid_number' => 'That number cannot receive texts — it may be a landline or missing a country code. Please check it, or join with email below.',
            'geo_blocked' => 'Our texting service is not allowed to message that country yet. Please join with email below.',
            'blocked' => 'Our texting service blocked that request for safety checks. Please join with email below, or ask staff for help.',
            'max_sends', 'rate_limited' => 'Too many codes have gone to that number in the last few minutes. The newest code still works for '
                . self::CODE_MINUTES . ' minutes — please wait a little before asking for another.',
            'max_attempts' => 'That code has had too many wrong guesses, so Twilio retired it. Please ask for a new code.',
            'expired' => 'That code has expired. Codes last ' . self::CODE_MINUTES . ' minutes — please ask for a new one.',
            'wrong_code' => 'That code does not match. Check the newest text, or ask for a new code.',
            'config_error', 'not_configured' => 'Texting is not set up correctly on our side, so no code was sent. Please join with email below — the shop needs to check its Twilio Verify settings.',
            'transient' => 'Our texting service did not answer just now, so we cannot confirm a code went out. Please try again in a minute, or join with email below.',
            default => 'Our texting service could not send that code. Please check the number, or join with email below.',
        };
    }

    private static function errorMessage(int $code, array $data, string $err, int $http): string
    {
        $raw = (string)($data['message'] ?? '');
        if ($raw === '') $raw = $err !== '' ? $err : "HTTP $http";
        return substr(($code ? "Twilio Verify $code: " : '') . $raw, 0, 500);
    }

    /** @return array{0:int,1:array,2:string} */
    private static function post(string $resource, array $fields): array
    {
        $url = 'https://verify.twilio.com/v2/Services/'
            . urlencode((string)Env::get('TWILIO_VERIFY_SID')) . '/' . $resource;
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 20,
            CURLOPT_POST => true,
            CURLOPT_USERPWD => Env::get('TWILIO_SID') . ':' . Env::get('TWILIO_TOKEN'),
            CURLOPT_POSTFIELDS => http_build_query($fields),
        ]);
        $body = curl_exec($ch);
        $http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = (string)curl_error($ch);
        curl_close($ch);
        $data = json_decode((string)$body, true);
        return [$http, is_array($data) ? $data : [], $err];
    }
}
