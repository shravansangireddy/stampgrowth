<?php
namespace App\Services;

use App\Core\Auth;
use App\Core\DB;

/**
 * Staff email invitations (20261224i).
 *
 * The owner invites by email instead of inventing a starter password.
 * Only the SHA-256 hash of the token is stored; the raw token travels
 * in the emailed link once. Invitations expire after 7 days, can be
 * resent (new token, old link dies) or cancelled, and accepting one
 * creates/links the user, sets their own password + optional PIN, and
 * applies the invited role and location assignments.
 */
class StaffInviteService
{
    public const EXPIRY_DAYS = 7;

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    public static function isExpired(array $invite, ?int $now = null): bool
    {
        return strtotime((string)$invite['expires_at']) < ($now ?? time());
    }

    public static function isPending(array $invite, ?int $now = null): bool
    {
        return empty($invite['accepted_at']) && empty($invite['cancelled_at'])
            && !self::isExpired($invite, $now);
    }

    /** Pending (not accepted/cancelled/expired) invitations for a business. */
    public static function pending(int $businessId): array
    {
        try {
            return DB::all(
                'SELECT * FROM staff_invitations WHERE business_id=? AND accepted_at IS NULL
                  AND cancelled_at IS NULL AND expires_at > NOW() ORDER BY id DESC',
                [$businessId]
            );
        } catch (\Throwable $e) {
            return []; // pre-migration 020
        }
    }

    /**
     * Create (or refresh) an invitation and email the accept link.
     * Returns [inviteId, rawToken]. Throws RuntimeException with an
     * owner-readable message on validation failure.
     */
    public static function invite(array $biz, int $invitedBy, string $name, string $email, string $role, array $locationIds): array
    {
        $email = strtolower(trim($email));
        $name = trim($name);
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \RuntimeException('A name and a valid email are required to invite staff.');
        }
        $role = $role === 'manager' && PlanService::hasFeature((int)$biz['id'], 'role_control') ? 'manager' : 'staff';
        $existing = DB::one(
            'SELECT bu.id FROM business_users bu JOIN users u ON u.id=bu.user_id
              WHERE bu.business_id=? AND u.email=?',
            [(int)$biz['id'], $email]
        );
        if ($existing) throw new \RuntimeException('That person is already on your team.');
        if (!PlanService::canAddSeller((int)$biz['id'])) {
            throw new \RuntimeException('Your plan\'s staff limit is full — remove someone or upgrade before inviting more.');
        }
        // Only this business's locations can be assigned.
        $validLocations = [];
        foreach ($locationIds as $locId) {
            $loc = DB::one('SELECT id FROM locations WHERE id=? AND business_id=?', [(int)$locId, (int)$biz['id']]);
            if ($loc) $validLocations[] = (int)$locId;
        }
        $token = bin2hex(random_bytes(32));
        $expires = date('Y-m-d H:i:s', time() + self::EXPIRY_DAYS * 86400);
        // Re-inviting the same email refreshes the pending invite.
        $pending = DB::one(
            'SELECT id FROM staff_invitations WHERE business_id=? AND email=? AND accepted_at IS NULL AND cancelled_at IS NULL',
            [(int)$biz['id'], $email]
        );
        $data = [
            'name' => $name, 'role' => $role,
            'location_ids' => json_encode($validLocations),
            'token_hash' => self::hashToken($token),
            'expires_at' => $expires, 'invited_by' => $invitedBy,
        ];
        if ($pending) {
            DB::update('staff_invitations', $data, 'id=?', [(int)$pending['id']]);
            $id = (int)$pending['id'];
        } else {
            $id = DB::insert('staff_invitations', $data + [
                'business_id' => (int)$biz['id'], 'email' => $email,
            ]);
        }
        self::sendEmail($biz, $name, $email, $token);
        AuditService::log('staff.invited', (int)$biz['id'], 'staff_invitation', $id, ['email' => $email, 'role' => $role]);
        return [$id, $token];
    }

    /** New token + fresh expiry for a pending invite; old link dies. */
    public static function resend(array $biz, int $inviteId): void
    {
        $invite = DB::one('SELECT * FROM staff_invitations WHERE id=? AND business_id=?', [$inviteId, (int)$biz['id']]);
        if (!$invite || !empty($invite['accepted_at']) || !empty($invite['cancelled_at'])) {
            throw new \RuntimeException('That invitation is no longer pending.');
        }
        $token = bin2hex(random_bytes(32));
        DB::update('staff_invitations', [
            'token_hash' => self::hashToken($token),
            'expires_at' => date('Y-m-d H:i:s', time() + self::EXPIRY_DAYS * 86400),
        ], 'id=?', [$inviteId]);
        self::sendEmail($biz, (string)$invite['name'], (string)$invite['email'], $token);
        AuditService::log('staff.invite_resent', (int)$biz['id'], 'staff_invitation', $inviteId);
    }

    public static function cancel(array $biz, int $inviteId): void
    {
        DB::query(
            'UPDATE staff_invitations SET cancelled_at=NOW() WHERE id=? AND business_id=? AND accepted_at IS NULL',
            [$inviteId, (int)$biz['id']]
        );
        AuditService::log('staff.invite_cancelled', (int)$biz['id'], 'staff_invitation', $inviteId);
    }

    /** Invite row for a raw token, or null (unknown/used/cancelled/expired). */
    public static function findByToken(string $token): ?array
    {
        if (!preg_match('/^[a-f0-9]{64}$/', $token)) return null;
        try {
            $invite = DB::one(
                'SELECT i.*, b.name AS business_name, b.business_code, b.slug
                   FROM staff_invitations i JOIN businesses b ON b.id=i.business_id
                  WHERE i.token_hash=?',
                [self::hashToken($token)]
            );
        } catch (\Throwable $e) {
            return null;
        }
        if (!$invite || !self::isPending($invite)) return null;
        return $invite;
    }

    /**
     * Accept: create or link the user with their own password/PIN, apply
     * role + locations, mark accepted. Returns the user row.
     */
    public static function accept(array $invite, string $password, string $pin): array
    {
        if (strlen($password) < 8) {
            throw new \RuntimeException('Choose a password of at least 8 characters.');
        }
        if ($pin !== '' && !preg_match('/^\d{4}$/', $pin)) {
            throw new \RuntimeException('PIN must be exactly 4 digits, or leave it blank.');
        }
        $businessId = (int)$invite['business_id'];
        $user = DB::one('SELECT * FROM users WHERE email=?', [$invite['email']]);
        if ($user) {
            $userId = (int)$user['id'];
            $data = ['password_hash' => Auth::hashPassword($password), 'is_active' => 1];
            if ($pin !== '') $data['pin_hash'] = Auth::hashPassword($pin);
            DB::update('users', $data, 'id=?', [$userId]);
        } else {
            $roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='staff'");
            $userId = DB::insert('users', [
                'role_id' => $roleId,
                'name' => $invite['name'],
                'email' => $invite['email'],
                'password_hash' => Auth::hashPassword($password),
                'pin_hash' => $pin !== '' ? Auth::hashPassword($pin) : null,
                'email_verified_at' => date('Y-m-d H:i:s'),
            ]);
        }
        if (!DB::one('SELECT id FROM business_users WHERE business_id=? AND user_id=?', [$businessId, $userId])) {
            DB::insert('business_users', [
                'business_id' => $businessId, 'user_id' => $userId,
                'role' => $invite['role'] === 'manager' ? 'manager' : 'staff',
            ]);
        }
        DB::query('DELETE FROM staff_locations WHERE business_id=? AND user_id=?', [$businessId, $userId]);
        foreach ((array)json_decode((string)($invite['location_ids'] ?? '[]'), true) as $locId) {
            $loc = DB::one('SELECT id FROM locations WHERE id=? AND business_id=?', [(int)$locId, $businessId]);
            if ($loc) DB::insert('staff_locations', ['business_id' => $businessId, 'user_id' => $userId, 'location_id' => (int)$locId]);
        }
        DB::update('staff_invitations', ['accepted_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$invite['id']]);
        AuditService::log('staff.invite_accepted', $businessId, 'user', $userId);
        return DB::one('SELECT * FROM users WHERE id=?', [$userId]);
    }

    private static function sendEmail(array $biz, string $name, string $email, string $token): void
    {
        $url = app_url('staff/invite/' . $token);
        MailService::queueAndSend(
            $email,
            'You are invited to ' . $biz['name'] . ' on StampGrowth',
            MailService::wrap(
                '<p>Hi ' . e($name) . ',</p>'
                . '<p>' . e($biz['name']) . ' invited you to their StampGrowth team. '
                . 'Set your password and you can start stamping customers:</p>'
                . '<p><a href="' . e($url) . '">Accept invitation</a></p>'
                . '<p>This link works for ' . self::EXPIRY_DAYS . ' days. '
                . 'After that, ask the owner to resend it. '
                . 'You can also log in at the counter with business code <strong>'
                . e($biz['business_code'] ?? '') . '</strong> plus the PIN you choose.</p>'
            ),
            $name
        );
    }
}
