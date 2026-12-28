<?php
namespace App\Services;

use App\Core\Env;

/**
 * Authenticated encryption for secrets the database has to hold, which today
 * means Google OAuth tokens (build 20261220d).
 *
 * AES-256-GCM with a key derived from APP_KEY through HKDF. The derivation
 * matters more than it looks: APP_KEY also signs QR tokens and wallet
 * payloads, and reusing one raw key across signing and encryption is the
 * kind of shortcut that turns a leak in one place into a break in both. The
 * HKDF info string scopes this key to this job, so the encryption key isn't
 * recoverable from anything the signing side publishes.
 *
 * The service fails closed. A missing, placeholder or plainly-too-short
 * APP_KEY returns null from encrypt() rather than producing ciphertext that
 * anyone who has seen our .env.example could open — a connection that won't
 * save is an obvious problem the operator can fix, while tokens encrypted
 * under "change-me" would look fine right up until they didn't. The same
 * goes for decrypt(): a tampered value, a wrong key or a malformed string
 * all come back null, never a partial or guessed plaintext.
 *
 * Stored format: 'v1.' plus base64url(iv || tag || ciphertext). The version
 * prefix earns its keep the day we rotate keys or change algorithms, because
 * old rows will say which scheme wrote them instead of leaving us to guess.
 * Rotating APP_KEY itself still orphans existing ciphertext — owners would
 * need to reconnect Google — so that's an operator decision, not something
 * to do casually.
 */
class CryptoService
{
    private const CIPHER = 'aes-256-gcm';
    private const PREFIX = 'v1.';
    private const IV_BYTES = 12;   // the GCM standard; random per message
    private const TAG_BYTES = 16;
    /** Below this an APP_KEY is a password, not a key. */
    private const MIN_KEY_LENGTH = 16;

    /**
     * Values that are public knowledge no matter how long they are. The
     * .env.example placeholder is 33 characters, so length alone wouldn't
     * catch it, and the test bootstrap key is in the repo for anyone to read.
     */
    private const PLACEHOLDERS = [
        'change-me-to-a-long-random-string',
        'change-me',
        'changeme',
        'test-signing-key',
        'secret',
        'password',
        'your-app-key',
        'app-key',
        'random-string',
    ];

    /** Whether APP_KEY is usable at all, without saying anything about it. */
    public static function keyConfigured(): bool
    {
        return self::appKey() !== null;
    }

    /** Encrypt one secret, or null when there's no trustworthy key to do it with. */
    public static function encrypt(string $plaintext): ?string
    {
        $key = self::derivedKey();
        if ($key === null) return null;
        try {
            $iv = random_bytes(self::IV_BYTES);
        } catch (\Throwable $e) {
            return null; // no CSPRNG, no ciphertext; don't improvise an IV
        }
        $tag = '';
        $ciphertext = openssl_encrypt(
            $plaintext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag, '', self::TAG_BYTES
        );
        if ($ciphertext === false || strlen($tag) !== self::TAG_BYTES) return null;
        return self::PREFIX . self::base64UrlEncode($iv . $tag . $ciphertext);
    }

    /**
     * The plaintext, or null for anything that isn't intact ciphertext this
     * key produced. GCM's tag is what makes "tampered" and "wrong key" the
     * same clean refusal instead of garbage that might pass for a token.
     */
    public static function decrypt(?string $stored): ?string
    {
        if ($stored === null || !str_starts_with($stored, self::PREFIX)) return null;
        $key = self::derivedKey();
        if ($key === null) return null;
        $raw = self::base64UrlDecode(substr($stored, strlen(self::PREFIX)));
        if ($raw === null || strlen($raw) < self::IV_BYTES + self::TAG_BYTES) return null;
        $iv = substr($raw, 0, self::IV_BYTES);
        $tag = substr($raw, self::IV_BYTES, self::TAG_BYTES);
        $ciphertext = substr($raw, self::IV_BYTES + self::TAG_BYTES);
        $plaintext = openssl_decrypt(
            $ciphertext, self::CIPHER, $key, OPENSSL_RAW_DATA, $iv, $tag
        );
        return $plaintext === false ? null : $plaintext;
    }

    /**
     * APP_KEY if it's fit to derive from. Placeholder matching ignores case
     * and also refuses anything that merely starts with "change-me", because
     * the operator who edited the example to "change-me-please-123" hasn't
     * actually chosen a secret yet.
     */
    private static function appKey(): ?string
    {
        $key = trim((string)Env::get('APP_KEY', ''));
        if (strlen($key) < self::MIN_KEY_LENGTH) return null;
        $lower = strtolower($key);
        if (in_array($lower, self::PLACEHOLDERS, true)) return null;
        if (str_starts_with($lower, 'change-me') || str_starts_with($lower, 'changeme')) return null;
        // A single repeated character is long, not strong.
        if (str_repeat($key[0], strlen($key)) === $key) return null;
        return $key;
    }

    private static function derivedKey(): ?string
    {
        $appKey = self::appKey();
        if ($appKey === null) return null;
        $key = hash_hkdf('sha256', $appKey, 32, 'stampgrowth:stored-secrets:v1');
        return strlen($key) === 32 ? $key : null;
    }

    private static function base64UrlEncode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    private static function base64UrlDecode(string $encoded): ?string
    {
        if ($encoded === '' || !preg_match('/\A[A-Za-z0-9_-]+\z/', $encoded)) return null;
        $padded = strtr($encoded, '-_', '+/');
        $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
        $raw = base64_decode($padded, true);
        return $raw === false ? null : $raw;
    }
}
