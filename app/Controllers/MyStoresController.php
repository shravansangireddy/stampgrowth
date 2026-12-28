<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\AutomationService;
use App\Services\CrmService;
use App\Services\MyStoresService;
use App\Services\OnboardingService;
use App\Services\ReferralService;
use App\Services\TierService;

/**
 * "My Stores" multi-store switcher (build 20261213d): store cards with
 * role ribbon + counts, click to enter, add a new store without re-running
 * the full onboarding wizard.
 */
class MyStoresController
{
    public function index(): void
    {
        $user = Middleware::requireLogin();
        if (!in_array($user['role_slug'], ['owner', 'staff', 'super_admin'], true)) {
            redirect('/wallet');
        }
        $stores = MyStoresService::storesForUser($user);
        $activeId = Auth::activeBusinessId();
        if (!$activeId && $stores) {
            $biz = Auth::business();
            $activeId = $biz ? (int)$biz['id'] : 0;
        }
        View::render('dashboard/my_stores', [
            'title' => 'My Stores',
            'user' => $user,
            'stores' => $stores,
            'activeId' => $activeId,
            'canCreate' => $user['role_slug'] === 'owner',
            'atLimit' => MyStoresService::ownedCount((int)$user['id']) >= MyStoresService::MAX_STORES_PER_USER,
            'maxStores' => MyStoresService::MAX_STORES_PER_USER,
        ], 'layouts/main');
    }

    /** POST /my-stores/{id}/open — switch the active store, then enter it. */
    public function open(array $params): void
    {
        Csrf::guard();
        $user = Middleware::requireLogin();
        if (!in_array($user['role_slug'], ['owner', 'staff', 'super_admin'], true)) {
            redirect('/wallet');
        }
        $store = MyStoresService::accessibleStore($user, (int)$params['id']);
        if (!$store) {
            flash('danger', 'That store is not on your account.');
            redirect('/my-stores');
        }
        Auth::setActiveBusiness((int)$store['id']);
        AuditService::log('store.switched', (int)$store['id'], 'business', (int)$store['id']);
        if ($user['role_slug'] === 'super_admin') redirect('/admin/businesses/' . (int)$store['id']);
        if ($user['role_slug'] === 'staff') redirect('/staff');
        // Owner account that is only staff in this store goes to the staff app.
        $label = MyStoresService::roleLabel($store, (int)$user['id'], $user['role_slug']);
        redirect($label === 'Staff' ? '/staff' : '/dashboard');
    }

    /** POST /my-stores/create — new store + program + 14-day trial, then checklist. */
    public function create(): void
    {
        Csrf::guard();
        $user = Middleware::requireRole(['owner']);
        if (MyStoresService::ownedCount((int)$user['id']) >= MyStoresService::MAX_STORES_PER_USER) {
            flash('danger', 'You have reached the limit of ' . MyStoresService::MAX_STORES_PER_USER . ' stores per account. Contact support to add more.');
            redirect('/my-stores');
        }
        $name = trim((string)input('name'));
        if ($name === '') {
            flash('danger', 'Store name is required.');
            redirect('/my-stores');
        }
        $stampsRaw = trim((string)input('stamps_required'));
        $stamps = $stampsRaw === '' ? 10 : (int)$stampsRaw;
        if (!preg_match('/^\d+$/', $stampsRaw === '' ? '10' : $stampsRaw) || $stamps < 2 || $stamps > 50) {
            flash('danger', 'Stamps required must be a whole number between 2 and 50.');
            redirect('/my-stores');
        }
        // Back-resubmit / double-click guard (20261220j): the same owner
        // creating the same-named store within two minutes is one store,
        // not two trial stores. A deliberate same-name store later is fine.
        $recent = DB::one(
            'SELECT id FROM businesses WHERE owner_id=? AND name=? AND created_at >= DATE_SUB(NOW(), INTERVAL 2 MINUTE) ORDER BY id DESC LIMIT 1',
            [(int)$user['id'], $name]);
        if ($recent) {
            Auth::setActiveBusiness((int)$recent['id']);
            flash('info', $name . ' was already created — opening it instead of making a duplicate.');
            redirect('/dashboard/checklist');
        }
        $slug = slugify($name);
        $base = $slug; $i = 2;
        while (DB::one('SELECT id FROM businesses WHERE slug=?', [$slug])) $slug = $base . '-' . $i++;
        $code = strtoupper(substr(preg_replace('/[^A-Za-z]/', '', $name), 0, 6)) ?: 'SHOP';
        $baseCode = $code; $j = 2;
        while (DB::one('SELECT id FROM businesses WHERE business_code=?', [$code])) $code = $baseCode . $j++;

        $businessId = DB::insert('businesses', [
            'owner_id' => (int)$user['id'],
            'name' => $name,
            'slug' => $slug,
            'category' => trim((string)input('category')) ?: null,
            'business_code' => $code,
        ]);
        DB::insert('business_users', ['business_id' => $businessId, 'user_id' => (int)$user['id'], 'role' => 'owner']);
        DB::insert('locations', ['business_id' => $businessId, 'name' => 'Main location']);
        DB::insert('loyalty_programs', [
            'business_id' => $businessId,
            'name' => 'Loyalty card',
            'type' => 'stamp',
            'stamps_required' => $stamps,
            'reward_description' => trim((string)input('reward_description')) ?: 'Free item',
            'welcome_bonus' => 1,
        ]);
        $plan = DB::one("SELECT * FROM plans WHERE slug='growth' AND is_active=1")
            ?? DB::one('SELECT * FROM plans WHERE is_active=1 ORDER BY sort_order LIMIT 1');
        if ($plan) {
            DB::insert('subscriptions', [
                'business_id' => $businessId,
                'plan_id' => (int)$plan['id'],
                'status' => 'trialing',
                'billing_interval' => 'monthly',
                'trial_ends_at' => date('Y-m-d H:i:s', time() + 14 * 86400),
                'current_period_start' => date('Y-m-d H:i:s'),
                'current_period_end' => date('Y-m-d H:i:s', time() + 14 * 86400),
            ]);
        }
        $newBiz = DB::one('SELECT * FROM businesses WHERE id=?', [$businessId]);
        if ($newBiz) ReferralService::ensureBusinessCode($newBiz);
        OnboardingService::ensureChecklist($businessId);
        OnboardingService::scheduleDrip($businessId);
        AutomationService::seedForBusiness($businessId);
        TierService::ensureSettings($businessId);
        CrmService::upsertLead([
            'name' => $user['name'], 'email' => $user['email'], 'business_name' => $name,
            'source' => 'my_stores', 'status' => 'trial', 'business_id' => $businessId,
        ]);
        Auth::setActiveBusiness($businessId);
        AuditService::log('business.created', $businessId, 'business', $businessId, ['via' => 'my_stores']);
        flash('success', $name . ' is ready — your 14-day free trial has started. Add a payment method in Billing (charged only after the trial ends; cancel anytime before then), then finish the quick checklist to launch.');
        redirect('/dashboard/checklist');
    }
}
