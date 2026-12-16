<?php
namespace App\Services;

use App\Core\DB;

/**
 * "My Stores" multi-store switcher (build 20261213d).
 *
 * A user can reach a store two ways: they own it (businesses.owner_id) or
 * they are an active member of it (business_users: owner/manager/staff).
 * Both sources are merged and de-duplicated; ownership wins the role label.
 * The active store lives only in the session (active_business_id, mirrored
 * to the legacy business_id key) — no schema change.
 */
class MyStoresService
{
    public const MAX_STORES_PER_USER = 10;

    /** Role ribbon label for a store row, e.g. Owner / Manager / Staff. */
    public static function roleLabel(array $store, int $userId, ?string $globalRole = null): string
    {
        if ((int)($store['owner_id'] ?? 0) === $userId) return 'Owner';
        $membership = strtolower((string)($store['membership_role'] ?? ''));
        if ($membership === 'owner') return 'Owner';
        if ($membership === 'manager') return 'Manager';
        if ($membership === 'staff') return 'Staff';
        if ($globalRole === 'super_admin') return 'Super Admin';
        return 'Staff';
    }

    /** 'Exists since today' / 'Exists since yesterday' / 'Exists since Dec 2026'. */
    public static function existsSinceLabel(?string $createdAt, ?int $now = null): string
    {
        $ts = $createdAt ? strtotime($createdAt) : false;
        if ($ts === false) return 'Exists since today';
        $now = $now ?? time();
        $day = date('Y-m-d', $ts);
        if ($day === date('Y-m-d', $now)) return 'Exists since today';
        if ($day === date('Y-m-d', $now - 86400)) return 'Exists since yesterday';
        return 'Exists since ' . date('M Y', $ts);
    }

    /**
     * Pure switch-authorization check: may this user open this store?
     * $store needs owner_id and membership_role (null when not a member).
     */
    public static function canOpen(array $store, array $user): bool
    {
        if (($user['role_slug'] ?? null) === 'super_admin') return true;
        if ((int)($store['owner_id'] ?? 0) === (int)($user['id'] ?? 0)) return true;
        return in_array(strtolower((string)($store['membership_role'] ?? '')), ['owner', 'manager', 'staff'], true);
    }

    /**
     * Merge owned + member store rows, de-duplicated by id. When a store is
     * in both lists the owned row wins but keeps any membership role found.
     */
    public static function mergeStores(array $owned, array $member): array
    {
        $byId = [];
        foreach ($member as $store) {
            $byId[(int)$store['id']] = $store;
        }
        foreach ($owned as $store) {
            $id = (int)$store['id'];
            if (isset($byId[$id]) && empty($store['membership_role'])) {
                $store['membership_role'] = $byId[$id]['membership_role'] ?? null;
            }
            $byId[$id] = $store;
        }
        $stores = array_values($byId);
        usort($stores, fn($a, $b) => ((int)$a['id']) <=> ((int)$b['id']));
        return $stores;
    }

    /** Plan/status badge text, e.g. 'GROWTH · Trial, 9 days left'. */
    public static function planBadge(array $store, ?int $now = null): string
    {
        if (($store['status'] ?? 'active') === 'suspended') return 'Suspended';
        $plan = trim((string)($store['plan_name'] ?? ''));
        $status = (string)($store['subscription_status'] ?? '');
        if ($plan === '' && $status === '') return 'No plan yet';
        $label = $plan !== '' ? $plan : 'Plan';
        if ($status === 'trialing') {
            $ends = !empty($store['trial_ends_at']) ? strtotime((string)$store['trial_ends_at']) : false;
            if ($ends !== false) {
                $days = (int)ceil(($ends - ($now ?? time())) / 86400);
                return $label . ' · ' . ($days > 0 ? "Trial, $days day" . ($days === 1 ? '' : 's') . ' left' : 'Trial ended');
            }
            return $label . ' · Trial';
        }
        $statusLabels = [
            'active' => 'Active', 'past_due' => 'Past due',
            'canceled' => 'Canceled', 'read_only' => 'Read-only',
        ];
        return $label . (isset($statusLabels[$status]) ? ' · ' . $statusLabels[$status] : '');
    }

    private static function storeSelect(): string
    {
        return 'SELECT b.*, bu.role AS membership_role,
                (SELECT COUNT(DISTINCT c.customer_id) FROM cards c WHERE c.business_id=b.id) AS customers_count,
                (SELECT COALESCE(SUM(s.quantity),0) FROM stamps s WHERE s.business_id=b.id AND s.is_undone=0) AS stamps_given,
                (SELECT COUNT(*) FROM rewards r WHERE r.business_id=b.id AND r.status=\'redeemed\') AS rewards_redeemed,
                p.name AS plan_name, sub.status AS subscription_status, sub.trial_ends_at
            FROM businesses b
            LEFT JOIN business_users bu ON bu.business_id=b.id AND bu.user_id=? AND bu.is_active=1
            LEFT JOIN subscriptions sub ON sub.id=(SELECT id FROM subscriptions WHERE business_id=b.id ORDER BY id DESC LIMIT 1)
            LEFT JOIN plans p ON p.id=sub.plan_id';
    }

    /** Every store the user owns or belongs to (super admins see all). */
    public static function storesForUser(array $user): array
    {
        $uid = (int)$user['id'];
        if (($user['role_slug'] ?? null) === 'super_admin') {
            return DB::all(self::storeSelect() . ' ORDER BY b.id', [$uid]);
        }
        $owned = DB::all(self::storeSelect() . ' WHERE b.owner_id=? ORDER BY b.id', [$uid, $uid]);
        $member = DB::all(
            self::storeSelect() . ' WHERE bu.id IS NOT NULL ORDER BY b.id',
            [$uid]
        );
        return self::mergeStores($owned, $member);
    }

    public static function countForUser(array $user): int
    {
        return count(self::storesForUser($user));
    }

    public static function ownedCount(int $userId): int
    {
        return (int)DB::scalar('SELECT COUNT(*) FROM businesses WHERE owner_id=?', [$userId]);
    }

    /** Fetch one store only if the user may open it; null otherwise. */
    public static function accessibleStore(array $user, int $businessId): ?array
    {
        $uid = (int)$user['id'];
        $store = DB::one(self::storeSelect() . ' WHERE b.id=?', [$uid, $businessId]);
        if (!$store || !self::canOpen($store, $user)) return null;
        return $store;
    }
}
