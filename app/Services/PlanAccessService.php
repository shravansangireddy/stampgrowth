<?php
namespace App\Services;

use App\Core\Auth;
use App\Core\View;

/**
 * Central route gating (build 20261220e, the REVIEWS plan).
 *
 * Before this build every plan included the stamp card, so core loyalty
 * routes needed no feature check at all — only the extras (campaigns,
 * automations, the API) guarded themselves in their controllers. REVIEWS
 * breaks that assumption, and sprinkling a new guard into forty controller
 * actions is how one POST endpoint quietly stays open. Instead the router
 * asks here, once, before any handler runs: this pattern, this shop's plan,
 * allowed or not.
 *
 * Rules that matter:
 *  - Only patterns in ROUTES are ever touched. Marketing, auth, billing,
 *    onboarding, the review pages and the public review page are not in the
 *    map, so they cannot be locked by accident.
 *  - A pattern maps to the plan_features key that unlocks it plus the
 *    upgrade-prompt key that explains it. Several screens share
 *    loyalty_program, but an owner who clicked "Customers" should read
 *    about customers, not a generic card pitch.
 *  - Existing plans keep exactly the behaviour they had. Campaigns still
 *    need email_campaigns, win-back still rides on automations with its own
 *    prompt, and LITE lands on the same upgrade page the controller used to
 *    send it to. The controller guards stay in place too: this is the net,
 *    not a replacement for the checks next to the writes.
 *  - Nobody signed in means no decision here. The controller's login
 *    redirect is the right answer for a stranger, and gating first would
 *    leak which plan a shop is on.
 *  - Staff get a plain 403 page rather than the owner upgrade page, which
 *    they cannot open. A cashier at a reviews-only shop deserves "ask the
 *    owner", not a billing screen or a bare 403.
 *
 * What this does not cover, deliberately: anything whose business comes
 * from the URL or a signed token instead of the session (public join,
 * /collect, wallet passes) and anything with no session at all (REST API,
 * MCP, cron). Those check PlanService at the point where the business is
 * known — ApiKeyService already did, and LoyaltyService now refuses new
 * memberships, stamps and redemptions as the last line.
 */
class PlanAccessService
{
    /** Route pattern => [plan_features key, upgrade-prompt key]. */
    public const ROUTES = [
        // Stamp cards and programs
        '/dashboard/programs' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/programs/{id}/delete' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/designer' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/designer/reset' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/qr' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/qr/download.png' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/qr/download.pdf' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/qr/stand' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/qr/stand.pdf' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/poster' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/poster.pdf' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/tiers' => ['loyalty_program', 'tiers'],
        // Customers, stamps and rewards. The customer CSV needs
        // customer_export in the controller as well; loyalty comes first so a
        // reviews-only shop is never told a stats upgrade would hand it a
        // customer list it does not collect.
        '/dashboard/customers' => ['loyalty_program', 'customers'],
        '/dashboard/customers/export.csv' => ['loyalty_program', 'customers'],
        '/dashboard/customers/{id}' => ['loyalty_program', 'customers'],
        '/dashboard/customers/{id}/adjust' => ['loyalty_program', 'customers'],
        '/dashboard/customers/{id}/notify' => ['loyalty_program', 'customers'],
        '/dashboard/stamps/{id}/undo' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/rewards' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/rewards/{id}/redeem' => ['loyalty_program', 'stamp_cards'],
        '/dashboard/stats' => ['advanced_stats', 'advanced_stats'],
        '/dashboard/stats/export.csv' => ['advanced_stats', 'advanced_stats'],
        '/dashboard/retention' => ['retention_dashboard', 'retention_dashboard'],
        '/dashboard/retention/export.csv' => ['retention_dashboard', 'retention_dashboard'],
        '/dashboard/case-study' => ['loyalty_program', 'stamp_cards'],
        // Staff counter
        '/dashboard/staff' => ['loyalty_program', 'staff_counter'],
        '/dashboard/staff/{id}/delete' => ['loyalty_program', 'staff_counter'],
        '/dashboard/staff/invite' => ['loyalty_program', 'staff_counter'],
        '/dashboard/staff/invite/{id}/resend' => ['loyalty_program', 'staff_counter'],
        '/dashboard/staff/invite/{id}/cancel' => ['loyalty_program', 'staff_counter'],
        '/staff' => ['loyalty_program', 'staff_counter'],
        '/staff/location-qr' => ['loyalty_program', 'staff_counter'],
        '/staff/search' => ['loyalty_program', 'staff_counter'],
        '/staff/cards' => ['loyalty_program', 'staff_counter'],
        '/staff/stamp' => ['loyalty_program', 'staff_counter'],
        '/staff/redeem' => ['loyalty_program', 'staff_counter'],
        '/staff/promo' => ['loyalty_program', 'staff_counter'],
        '/staff/promo/redeem' => ['loyalty_program', 'staff_counter'],
        // Campaigns, automations, win-back, referrals, nearby push
        '/dashboard/campaigns' => ['email_campaigns', 'email_campaigns'],
        '/dashboard/campaigns/{id}/send' => ['email_campaigns', 'email_campaigns'],
        '/dashboard/automations' => ['automations', 'automations'],
        '/dashboard/automations/{id}' => ['automations', 'automations'],
        '/dashboard/automations/winback' => ['automations', 'winback'],
        '/dashboard/automations/winback/settings' => ['automations', 'winback'],
        '/dashboard/automations/winback/promo/redeem' => ['automations', 'winback'],
        '/dashboard/referrals' => ['loyalty_program', 'referrals'],
        '/dashboard/geofence' => ['geofence', 'geofence'],
        // API keys and webhooks. Revoke/delete are in here too: the keys a
        // downgraded shop already made stop authenticating in
        // ApiKeyService, and they stay untouched until an upgrade brings
        // them back, so there is nothing here an owner needs mid-downgrade.
        '/dashboard/api-keys' => ['api_access', 'api_access'],
        '/dashboard/api-keys/{id}/revoke' => ['api_access', 'api_access'],
        '/dashboard/webhooks' => ['api_access', 'api_access'],
        '/dashboard/webhooks/{id}/delete' => ['api_access', 'api_access'],
        // Site Audit (20261227a, admin-enable 20261227b): feature on
        // every plan, but access also needs an active/trialing
        // subscription AND businesses.site_audit_enabled=1 (Super
        // Admin switch, default off). GET index passes through so the
        // controller can show the right locked reason; write routes
        // are refused here too (see guardRoute).
        '/dashboard/site-audit' => ['site_audit', 'site_audit'],
        '/dashboard/site-audit/sites' => ['site_audit', 'site_audit'],
        '/dashboard/site-audit/sites/{id}/run' => ['site_audit', 'site_audit'],
        '/dashboard/site-audit/sites/{id}/delete' => ['site_audit', 'site_audit'],
    ];

    /**
     * Areas a plan without loyalty cannot reach, for the nav and the tests.
     * Kept next to ROUTES so the locked section in the sidebar cannot drift
     * away from what the server actually refuses.
     */
    public const LOCKED_NAV = [
        'stamp_cards' => '🎴 Stamp cards & programs',
        'customers' => '👥 Customers & rewards',
        'staff_counter' => '🧑‍🤝‍🧑 Staff counter app',
        'email_campaigns' => '✉️ Campaigns',
        'winback' => '↩️ Win-back & automations',
        'referrals' => '🎁 Referrals & tiers',
        'api_access' => '🔑 API, webhooks & MCP',
    ];

    /** [feature, prompt] for a pattern, or null when the route isn't gated here. */
    public static function requirement(string $pattern): ?array
    {
        return self::ROUTES[$pattern] ?? null;
    }

    /** Pure decision, so tests can walk the whole matrix without a database. */
    public static function allowed(array $features, string $pattern): bool
    {
        $need = self::requirement($pattern);
        if ($need === null) return true;
        $value = $features[$need[0]] ?? null;
        return $value !== null && $value !== '' && (string)$value !== '0';
    }

    /**
     * Router hook. Returns quietly when the request may proceed; otherwise
     * it ends the request itself (upgrade redirect for owners, 403 page for
     * staff), exactly as Middleware::guardFeature does.
     */
    public static function guardRoute(string $pattern): void
    {
        $need = self::requirement($pattern);
        if ($need === null) return;
        try {
            $user = Auth::user();
            if (!$user || !in_array($user['role_slug'] ?? '', ['owner', 'staff'], true)) return;
            $biz = Auth::business();
            if (!$biz) return; // onboarding redirect belongs to the controller
            if ($need[0] === 'site_audit') {
                // Two-condition lock (subscription + Super Admin enable).
                // The page itself must render its locked reason, so only
                // writes are turned away here, to that locked page.
                if ($pattern === '/dashboard/site-audit') return;
                if (SiteAuditService::canUse((int)$biz['id'])) return;
                redirect('/dashboard/site-audit');
            }
            if (PlanService::hasFeature((int)$biz['id'], $need[0])) return;
        } catch (\Throwable $e) {
            // Site Audit writes fail closed: a DB hiccup must not open a
            // tool that is off by default. The locked page explains.
            if (($need[0] ?? '') === 'site_audit' && $pattern !== '/dashboard/site-audit') {
                redirect('/dashboard/site-audit');
            }
            // A database hiccup must not lock a paying shop out of its own
            // dashboard; the controller guards and LoyaltyService still run.
            return;
        }

        UpgradePromptService::logShown((int)$biz['id'], $need[1], 'locked_route');
        if (($user['role_slug'] ?? '') === 'staff') {
            http_response_code(403);
            View::render('errors/plan_locked', [
                'title' => 'Not on this shop\'s plan',
                'business' => $biz,
                'label' => UpgradePromptService::FEATURE_LABEL[$need[1]] ?? 'This area',
                'planName' => (PlanService::plan((int)$biz['id'])['name'] ?? 'its current plan'),
            ], 'layouts/main');
            exit;
        }
        redirect('/dashboard/upgrade?feature=' . urlencode($need[1]));
    }

    /**
     * Public loyalty surfaces (/b, /join, /collect) for a shop whose plan
     * has no stamp card. Renders the graceful page and ends the request when
     * the card is off; returns when the shop really runs one.
     *
     * Customers never see plan language here. "This shop doesn't run a stamp
     * card" is the truth they need, and the review page is a real next step
     * rather than a dead end that looks broken.
     */
    public static function guardPublicLoyalty(array $biz, int $status = 200): void
    {
        try {
            if (PlanService::hasLoyalty((int)$biz['id'])) return;
        } catch (\Throwable $e) {
            return;
        }
        http_response_code($status);
        View::render('customer/loyalty_unavailable', [
            'title' => $biz['name'],
            'business' => $biz,
            'reviewUrl' => '/review/' . $biz['slug'],
        ], 'layouts/wallet');
        exit;
    }

    /** True when the signed-in person owns or manages this shop (owner-only upsells). */
    public static function viewerRunsShop(array $biz): bool
    {
        try {
            $user = Auth::user();
            if (!$user) return false;
            if ((int)($biz['owner_id'] ?? 0) === (int)$user['id']) return true;
            $active = Auth::business();
            return $active && (int)$active['id'] === (int)$biz['id']
                && in_array($active['membership_role'] ?? '', ['owner', 'manager'], true);
        } catch (\Throwable $e) {
            return false;
        }
    }
}
