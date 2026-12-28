<?php
namespace App\Middleware;

use App\Core\Auth;
use App\Core\DB;
use App\Services\PlanService;
use App\Core\View;
use App\Services\UpgradePromptService;

/** Role / tenant / plan middleware helpers, called at the top of controllers. */
class Middleware
{
    public static function requireLogin(): array
    {
        $user = Auth::user();
        if (!$user) { flash('warning', 'Please log in to continue.'); redirect('/login'); }
        return $user;
    }

    public static function requireRole(array $roles): array
    {
        $user = self::requireLogin();
        if (!in_array($user['role_slug'], $roles, true)) {
            $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
            if ($path === '/wallet' || str_starts_with($path, '/wallet/')) {
                self::forbidden(
                    'Customer cards need a customer login',
                    'You are signed in with a store or admin account, so there are no customer cards here. Log in as a customer to open your cards, or head back to your own area.',
                    self::homeLinks($user['role_slug'] ?? '')
                );
            }
            self::forbidden(
                'You do not have access to this area',
                'You are signed in, but this page belongs to a different kind of account.',
                self::homeLinks($user['role_slug'] ?? '')
            );
        }
        return $user;
    }

    /** Links back to the area the signed-in role actually owns. */
    private static function homeLinks(string $role): array
    {
        $links = match ($role) {
            'super_admin' => [['/admin', 'Admin panel'], ['/my-stores', 'My Stores']],
            'owner' => [['/dashboard', 'Merchant dashboard'], ['/my-stores', 'My Stores']],
            'staff' => [['/staff', 'Staff app'], ['/my-stores', 'My Stores']],
            'customer' => [['/wallet', 'My cards']],
            default => [],
        };
        $links[] = ['/customer/login', 'Customer login'];
        $links[] = ['/', 'Go home'];
        return $links;
    }

    /** Styled 403 page in the site layout (20261224h); ends the request. */
    public static function forbidden(string $heading, string $message, array $links = [['/', 'Go home']]): never
    {
        http_response_code(403);
        View::render('errors/403', [
            'title' => $heading . ' — StampGrowth',
            'heading' => $heading, 'message' => $message, 'links' => $links,
            'noindex' => true,
        ], 'layouts/main');
        exit;
    }

    /** Styled 404 page in the site layout; caller returns after this. */
    public static function notFound(string $message = 'That page could not be found.'): void
    {
        http_response_code(404);
        View::render('errors/404', [
            'title' => 'Page not found — StampGrowth',
            'message' => $message, 'noindex' => true,
        ], 'layouts/main');
    }

    /** Owner/staff must belong to a business; suspended businesses are blocked. */
    public static function requireBusiness(): array
    {
        self::requireRole(['owner', 'staff']);
        $biz = Auth::business();
        if (!$biz) { flash('warning', 'Finish setting up your business first.'); redirect('/onboarding'); }
        if ($biz['status'] === 'suspended') {
            self::forbidden(
                'This business account is suspended',
                'Please contact support and we will help you sort it out.',
                [['/contact', 'Contact support'], ['/', 'Go home']]
            );
        }
        return $biz;
    }

    public static function requireOwner(): array
    {
        $user = self::requireRole(['owner']);
        $biz = self::requireBusiness();
        // Multi-store guard: an owner account that is only *staff* in the
        // active store must not get that store's full admin (billing etc.).
        $isStoreOwner = (int)$biz['owner_id'] === (int)$user['id'];
        if (!$isStoreOwner && !in_array($biz['membership_role'] ?? '', ['owner', 'manager'], true)) {
            flash('warning', 'You are staff in ' . $biz['name'] . ' — here is the staff app for that store.');
            redirect('/staff');
        }
        return $biz;
    }

    /**
     * Read-only mode: after the 7-day payment grace period expires, writes are
     * blocked everywhere except billing. Call before any mutating owner action.
     */
    public static function guardWritable(int $businessId): void
    {
        if (PlanService::isReadOnly($businessId)) {
            flash('danger', 'Your account is read-only because payment failed and the 7-day grace period ended. Please update billing to continue.');
            redirect('/dashboard/billing');
        }
    }

    /**
     * Feature gate: logs an upgrade prompt and shows the prompt page.
     * $promptFeature (20261217g) names what the owner actually clicked
     * when several screens share one plan feature — win-back is gated by
     * 'automations', but its upgrade page should talk about win-back, and
     * the funnel should not credit the click to automation rules.
     */
    public static function guardFeature(int $businessId, string $feature, string $label, ?string $promptFeature = null): void
    {
        if (!PlanService::hasFeature($businessId, $feature)) {
            $prompt = $promptFeature !== null && isset(UpgradePromptService::FEATURE_LABEL[$promptFeature])
                ? $promptFeature : $feature;
            UpgradePromptService::logShown($businessId, $prompt, 'locked_feature');
            redirect('/dashboard/upgrade?feature=' . urlencode($prompt));
        }
    }

    /** Plan-limit hit: log prompt and show the upgrade page. */
    public static function promptUpgrade(int $businessId, string $feature): void
    {
        UpgradePromptService::logShown($businessId, $feature, 'plan_limit');
        redirect('/dashboard/upgrade?feature=' . urlencode($feature));
    }

    public static function announcement(): ?array
    {
        try {
            return DB::one("SELECT * FROM announcements WHERE is_active=1 AND (starts_at IS NULL OR starts_at<=NOW()) AND (ends_at IS NULL OR ends_at>=NOW()) ORDER BY id DESC LIMIT 1");
        } catch (\Throwable $e) {
            return null;
        }
    }
}
