<?php
namespace App\Core;

class Auth
{
    public static function user(): ?array
    {
        if (empty($_SESSION['user_id'])) return null;
        static $cache = null;
        if ($cache && (int)$cache['id'] === (int)$_SESSION['user_id']) return $cache;
        $cache = DB::one(
            'SELECT u.*, r.slug AS role_slug, r.name AS role_name FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=? AND u.is_active=1',
            [(int)$_SESSION['user_id']]
        );
        return $cache;
    }

    public static function login(array $user): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = (int)$user['id'];
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        DB::query('UPDATE users SET last_login_at=NOW() WHERE id=?', [(int)$user['id']]);
        // Default active store = first membership (My Stores can switch it).
        unset($_SESSION['business_id'], $_SESSION['active_business_id']);
        $biz = DB::one('SELECT business_id FROM business_users WHERE user_id=? AND is_active=1 ORDER BY id LIMIT 1', [(int)$user['id']]);
        if ($biz) self::setActiveBusiness((int)$biz['business_id']);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
        }
        session_destroy();
    }

    public static function check(): bool { return self::user() !== null; }

    public static function role(): ?string { return self::user()['role_slug'] ?? null; }

    public static function isSuperAdmin(): bool { return self::role() === 'super_admin'; }

    /** Remember the active store (both the new and legacy session keys). */
    public static function setActiveBusiness(int $businessId): void
    {
        $_SESSION['active_business_id'] = $businessId;
        $_SESSION['business_id'] = $businessId;
    }

    public static function activeBusinessId(): int
    {
        return (int)($_SESSION['active_business_id'] ?? $_SESSION['business_id'] ?? 0);
    }

    /**
     * Current tenant business for owner/staff (tenant isolation anchor).
     * Returns the session's active store when the user owns it or is an
     * active member; otherwise falls back to the first membership, then
     * the first owned store.
     */
    public static function business(): ?array
    {
        $user = self::user();
        if (!$user) return null;
        $uid = (int)$user['id'];
        $select = "SELECT b.*, COALESCE(bu.role, IF(b.owner_id=?, 'owner', NULL)) AS membership_role
                   FROM businesses b
                   LEFT JOIN business_users bu ON bu.business_id=b.id AND bu.user_id=? AND bu.is_active=1";
        $bid = self::activeBusinessId();
        if ($bid) {
            $biz = DB::one(
                $select . ' WHERE b.id=? AND (bu.id IS NOT NULL OR b.owner_id=?)',
                [$uid, $uid, $bid, $uid]
            );
            if ($biz) return $biz;
            unset($_SESSION['business_id'], $_SESSION['active_business_id']);
        }
        $biz = DB::one(
            $select . ' WHERE bu.id IS NOT NULL OR b.owner_id=? ORDER BY bu.id IS NULL, bu.id, b.id LIMIT 1',
            [$uid, $uid, $uid]
        );
        if ($biz) self::setActiveBusiness((int)$biz['id']);
        return $biz;
    }

    public static function businessId(): int
    {
        $b = self::business();
        return $b ? (int)$b['id'] : 0;
    }

    public static function customer(): ?array
    {
        $user = self::user();
        if (!$user) return null;
        return DB::one('SELECT * FROM customers WHERE user_id=?', [(int)$user['id']])
            ?? DB::one('SELECT * FROM customers WHERE email=?', [$user['email']]);
    }

    /** Record a login attempt; returns true if the account/IP is throttled. */
    public static function throttled(string $email): bool
    {
        $fails = (int)DB::scalar(
            'SELECT COUNT(*) FROM login_attempts WHERE (email=? OR ip=?) AND success=0 AND attempted_at > DATE_SUB(NOW(), INTERVAL 15 MINUTE)',
            [$email, client_ip()]
        );
        return $fails >= 10;
    }

    public static function recordAttempt(string $email, bool $success): void
    {
        DB::insert('login_attempts', ['email' => $email, 'ip' => client_ip(), 'success' => $success ? 1 : 0]);
    }

    public static function hashPassword(string $password): string
    {
        $algo = defined('PASSWORD_ARGON2ID') ? PASSWORD_ARGON2ID : PASSWORD_DEFAULT;
        return password_hash($password, $algo);
    }
}
