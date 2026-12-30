<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\SupportTicketService;
use App\Services\MailService;
use App\Services\AdminReviewsService;

/** Super Admin panel: businesses, plans, coupons, metrics, tickets, settings. */
class AdminController
{
    private function guard(): array { return Middleware::requireRole(['super_admin']); }

    public function index(): void
    {
        $this->guard();
        // MRR from active subscriptions (yearly normalised to monthly).
        $mrr = (float)DB::scalar(
            "SELECT COALESCE(SUM(CASE WHEN s.billing_interval='yearly' THEN p.price_yearly/12
                                       WHEN s.billing_interval='quarterly' THEN COALESCE(p.price_quarterly, p.price_monthly*3*0.9)/3
                                       ELSE p.price_monthly END),0)
             FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.status IN ('active','past_due')"
        );
        $metrics = [
            'mrr' => $mrr,
            'arr' => $mrr * 12,
            'businesses' => (int)DB::scalar('SELECT COUNT(*) FROM businesses'),
            'customers' => (int)DB::scalar('SELECT COUNT(*) FROM customers'),
            'stamps_month' => (int)DB::scalar("SELECT COUNT(*) FROM stamps WHERE is_undone=0 AND created_at >= DATE_FORMAT(NOW(),'%Y-%m-01')"),
            'trialing' => (int)DB::scalar("SELECT COUNT(*) FROM subscriptions WHERE status='trialing'"),
            'active_subs' => (int)DB::scalar("SELECT COUNT(*) FROM subscriptions WHERE status='active'"),
            'canceled' => (int)DB::scalar("SELECT COUNT(*) FROM subscriptions WHERE status='canceled'"),
            'failed_payments' => (int)DB::scalar("SELECT COUNT(*) FROM invoices WHERE status='open' AND due_at IS NOT NULL AND due_at < NOW()"),
            'open_tickets' => (int)DB::scalar("SELECT COUNT(*) FROM support_tickets WHERE status<>'closed'"),
        ];
        $totalSubs = $metrics['active_subs'] + $metrics['canceled'] + $metrics['trialing'];
        $metrics['churn_rate'] = $totalSubs > 0 ? round(100 * $metrics['canceled'] / $totalSubs, 1) : 0;
        $converted = (int)DB::scalar("SELECT COUNT(*) FROM subscriptions WHERE status='active'");
        $everTrialed = (int)DB::scalar('SELECT COUNT(*) FROM subscriptions');
        $metrics['trial_conversion'] = $everTrialed > 0 ? round(100 * $converted / $everTrialed, 1) : 0;
        $signups = DB::all(
            "SELECT DATE(created_at) AS day, COUNT(*) AS count FROM businesses
             WHERE created_at >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) GROUP BY DATE(created_at) ORDER BY day"
        );
        $planMix = DB::all(
            'SELECT p.name, COUNT(s.id) AS subs FROM plans p LEFT JOIN subscriptions s ON s.plan_id=p.id AND s.status IN (\'active\',\'trialing\',\'past_due\')
             GROUP BY p.id, p.name ORDER BY p.sort_order'
        );
        $dueFollowUps = [];
        $promptSummary = ['shown' => 0, 'clicked' => 0, 'converted' => 0];
        try {
            $dueFollowUps = \App\Services\CrmService::dueFollowUps(8);
            foreach (\App\Services\UpgradePromptService::funnel() as $row) {
                $promptSummary['shown'] += (int)$row['shown'];
                $promptSummary['clicked'] += (int)$row['clicked'];
                $promptSummary['converted'] += (int)$row['converted'];
            }
        } catch (\Throwable $e) { /* pre-migration */ }
        View::render('admin/index', [
            'dueFollowUps' => $dueFollowUps, 'promptSummary' => $promptSummary,
            'title' => 'Super Admin', 'metrics' => $metrics, 'signups' => $signups, 'planMix' => $planMix,
            'recentBusinesses' => DB::all('SELECT b.*, u.email AS owner_email FROM businesses b JOIN users u ON u.id=b.owner_id ORDER BY b.id DESC LIMIT 8'),
            'failedInvoices' => DB::all("SELECT i.*, b.name AS business_name FROM invoices i JOIN businesses b ON b.id=i.business_id WHERE i.status='open' ORDER BY i.id DESC LIMIT 8"),
            'planBreakdown' => AdminReviewsService::planBreakdown(),
            'transitions' => AdminReviewsService::transitions(5),
            'reviewTotals' => AdminReviewsService::platformTotals(),
        ], 'layouts/admin');
    }

    public function businesses(): void
    {
        $this->guard();
        $q = trim((string)input('q'));
        $plan = trim((string)input('plan'));
        $where = '1=1'; $params = [];
        if ($plan !== '') { $where .= ' AND p.slug=?'; $params[] = $plan; }
        if ($q !== '') { $where .= ' AND (b.name LIKE ? OR b.slug LIKE ? OR u.email LIKE ?)'; $like = "%$q%"; $params = [$like, $like, $like]; }
        $businesses = DB::all(
            "SELECT b.*, u.email AS owner_email, u.name AS owner_name, p.name AS plan_name, p.slug AS plan_slug, s.status AS sub_status, s.trial_ends_at,
                    (SELECT COUNT(*) FROM business_customers bc WHERE bc.business_id=b.id) AS customers,
                    (SELECT COUNT(*) FROM locations l WHERE l.business_id=b.id AND l.is_active=1) AS locations
             FROM businesses b JOIN users u ON u.id=b.owner_id
             LEFT JOIN subscriptions s ON s.id=(SELECT MAX(id) FROM subscriptions WHERE business_id=b.id)
             LEFT JOIN plans p ON p.id=s.plan_id
             WHERE $where ORDER BY b.id DESC",
            $params
        );
        View::render('admin/businesses', ['title' => 'Businesses', 'businesses' => $businesses, 'q' => $q, 'plan' => $plan, 'plans' => DB::all('SELECT slug, name FROM plans ORDER BY sort_order')], 'layouts/admin');
    }

    public function businessView(array $params): void
    {
        $this->guard();
        $biz = DB::one('SELECT b.*, u.email AS owner_email, u.name AS owner_name FROM businesses b JOIN users u ON u.id=b.owner_id WHERE b.id=?', [(int)$params['id']]);
        if (!$biz) { Middleware::notFound('Business not found.'); return; }
        try {
            $duplicates = DB::all('SELECT * FROM stripe_duplicate_subscriptions WHERE business_id=? ORDER BY id DESC', [(int)$biz['id']]);
        } catch (\Throwable $e) { $duplicates = []; }
        View::render('admin/business_view', [
            'duplicateSubscriptions' => $duplicates,
            'title' => $biz['name'], 'business' => $biz,
            'reviews' => AdminReviewsService::businessUsage((int)$biz['id']),
            'subscription' => DB::one('SELECT s.*, p.name AS plan_name, p.slug AS plan_slug FROM subscriptions s JOIN plans p ON p.id=s.plan_id WHERE s.business_id=? ORDER BY s.id DESC LIMIT 1', [(int)$biz['id']]),
            'locations' => DB::all('SELECT * FROM locations WHERE business_id=?', [(int)$biz['id']]),
            'staff' => DB::all('SELECT u.name, u.email, bu.role FROM business_users bu JOIN users u ON u.id=bu.user_id WHERE bu.business_id=?', [(int)$biz['id']]),
            'invoices' => DB::all('SELECT * FROM invoices WHERE business_id=? ORDER BY id DESC LIMIT 10', [(int)$biz['id']]),
            'programs' => DB::all('SELECT * FROM loyalty_programs WHERE business_id=? ORDER BY id', [(int)$biz['id']]),
            'stats' => [
                'customers' => (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=?', [(int)$biz['id']]),
                'stamps' => (int)DB::scalar('SELECT COUNT(*) FROM stamps WHERE business_id=? AND is_undone=0', [(int)$biz['id']]),
                'rewards' => (int)DB::scalar('SELECT COUNT(*) FROM redemptions WHERE business_id=?', [(int)$biz['id']]),
            ],
        ], 'layouts/admin');
    }

    /**
     * Reviews tracking (20261220e): plan breakdown, plan moves, platform
     * review totals with API cost exposure, and the per-business list.
     * Defaults to REVIEWS because that's the plan with no other home in the
     * admin; ?plan=all shows everyone.
     */
    public function reviews(): void
    {
        $this->guard();
        [$plan, $q, $status, $sort] = $this->reviewFilters();
        View::render('admin/reviews', [
            'title' => 'Reviews plans & usage',
            'breakdown' => AdminReviewsService::planBreakdown(),
            'transitions' => AdminReviewsService::transitions(),
            'totals' => AdminReviewsService::platformTotals(),
            'rows' => AdminReviewsService::businesses($plan, $q, $status, $sort),
            'plan' => $plan, 'q' => $q, 'status' => $status, 'sort' => $sort,
            'plans' => DB::all('SELECT slug, name FROM plans ORDER BY sort_order'),
        ], 'layouts/admin');
    }

    public function reviewsCsv(): void
    {
        $this->guard();
        [$plan, $q, $status, $sort] = $this->reviewFilters();
        $rows = AdminReviewsService::businesses($plan, $q, $status, $sort);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="reviews-businesses-' . date('Y-m-d') . '.csv"');
        $out = fopen('php://output', 'w');
        foreach (AdminReviewsService::csvCells($rows) as $cells) {
            fputcsv($out, array_map(fn($c) => \App\Services\ReviewAnalyticsService::csvCell($c), $cells), ',', '"', '');
        }
        fclose($out);
    }

    private function reviewFilters(): array
    {
        $plan = trim((string)input('plan', 'reviews'));
        $status = trim((string)input('status'));
        if (!in_array($status, ['', 'trialing', 'active', 'past_due', 'read_only', 'canceled'], true)) $status = '';
        $sort = trim((string)input('sort', 'newest'));
        if (!isset(AdminReviewsService::SORTS[$sort])) $sort = 'newest';
        return [$plan, trim((string)input('q')), $status, $sort];
    }

    /** Super admin: edit a business program's stamps-required (2-50). */
    public function businessProgramSave(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $businessId = (int)$params['id'];
        $programId = int_input('program_id');
        $stampsRequired = DesignerController::validStampsRequired(input('stamps_required'));
        if ($stampsRequired === null) {
            flash('danger', 'Stamps required must be a whole number between 2 and 50.');
            redirect('/admin/businesses/' . $businessId);
        }
        $updated = DB::update('loyalty_programs', [
            'stamps_required' => $stampsRequired,
            'milestone_push_enabled' => input('milestone_push_enabled') ? 1 : 0,
        ], 'id=? AND business_id=?', [$programId, $businessId]);
        if ($updated) {
            AuditService::log('admin.program_stamps_required', $businessId, 'program', $programId, ['stamps_required' => $stampsRequired]);
            flash('success', 'Program updated: reward at ' . $stampsRequired . ' stamps. Existing customers keep their progress.');
        } else {
            flash('danger', 'Program not found for this business.');
        }
        redirect('/admin/businesses/' . $businessId);
    }

    public function businessSuspend(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $biz = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$params['id']]);
        if (!$biz) redirect('/admin/businesses');
        $newStatus = $biz['status'] === 'suspended' ? 'active' : 'suspended';
        DB::update('businesses', ['status' => $newStatus], 'id=?', [(int)$biz['id']]);
        AuditService::log('admin.business_' . $newStatus, (int)$biz['id'], 'business', (int)$biz['id']);
        flash('success', $biz['name'] . ' is now ' . $newStatus . '.');
        redirect('/admin/businesses/' . $biz['id']);
    }

    /**
     * Super Admin Site Audit switch (20261227b): enable/disable per
     * business, default off. Explicit enabled=1/0 from the form so a
     * double-submit cannot flip it twice. Owner/staff can never reach
     * this: guard() is super_admin only. Audited like suspend.
     */
    public function businessSiteAuditToggle(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $biz = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$params['id']]);
        $back = input('return_to') === 'list' ? '/admin/businesses' : '/admin/businesses/' . (int)$params['id'];
        if (!$biz) redirect('/admin/businesses');
        $enabled = input('enabled') === '1' ? 1 : 0;
        try {
            DB::update('businesses', ['site_audit_enabled' => $enabled], 'id=?', [(int)$biz['id']]);
        } catch (\Throwable $e) {
            flash('danger', 'Site Audit switch not saved — migration 022 may not have run yet.');
            redirect($back);
        }
        AuditService::log($enabled ? 'admin.site_audit_enabled' : 'admin.site_audit_disabled',
            (int)$biz['id'], 'business', (int)$biz['id'], ['site_audit_enabled' => $enabled]);
        flash('success', 'Site Audit is now ' . ($enabled ? 'enabled' : 'disabled') . ' for ' . $biz['name']
            . ($enabled ? '. The owner also needs an active or trialing subscription to use it.' : '.'));
        redirect($back);
    }

    public function extendTrial(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $days = max(1, int_input('days', 14));
        $sub = DB::one('SELECT * FROM subscriptions WHERE business_id=? ORDER BY id DESC LIMIT 1', [(int)$params['id']]);
        if ($sub) {
            $base = $sub['trial_ends_at'] && strtotime($sub['trial_ends_at']) > time() ? strtotime($sub['trial_ends_at']) : time();
            DB::update('subscriptions', [
                'status' => 'trialing',
                'trial_ends_at' => date('Y-m-d H:i:s', $base + $days * 86400),
                'current_period_end' => date('Y-m-d H:i:s', $base + $days * 86400),
            ], 'id=?', [(int)$sub['id']]);
            AuditService::log('admin.trial_extended', (int)$params['id'], 'subscription', (int)$sub['id'], ['days' => $days]);
            flash('success', "Trial extended by $days day(s).");
        }
        redirect('/admin/businesses/' . (int)$params['id']);
    }

    /** Impersonate a business owner (audited, banner shown, stop anytime). */
    public function impersonate(array $params): void
    {
        Csrf::guard();
        $admin = $this->guard();
        $biz = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$params['id']]);
        if (!$biz) redirect('/admin/businesses');
        $owner = DB::one('SELECT u.*, r.slug AS role_slug FROM users u JOIN roles r ON r.id=u.role_id WHERE u.id=?', [(int)$biz['owner_id']]);
        AuditService::log('admin.impersonate_start', (int)$biz['id'], 'user', (int)$owner['id'], ['admin_id' => (int)$admin['id']]);
        $_SESSION['impersonator_id'] = (int)$admin['id'];
        $_SESSION['user_id'] = (int)$owner['id'];
        Auth::setActiveBusiness((int)$biz['id']);
        session_regenerate_id(true);
        flash('warning', 'You are impersonating ' . $owner['name'] . ' (' . $biz['name'] . '). All actions are audited.');
        redirect('/dashboard');
    }

    public function stopImpersonate(): void
    {
        Csrf::guard();
        $adminId = (int)($_SESSION['impersonator_id'] ?? 0);
        if (!$adminId) redirect('/');
        AuditService::log('admin.impersonate_stop', Auth::businessId() ?: null, 'user', $adminId);
        $_SESSION['user_id'] = $adminId;
        unset($_SESSION['impersonator_id'], $_SESSION['business_id'], $_SESSION['active_business_id']);
        session_regenerate_id(true);
        flash('success', 'Impersonation ended.');
        redirect('/admin');
    }

    public function plans(): void
    {
        $this->guard();
        $plans = DB::all('SELECT * FROM plans ORDER BY sort_order');
        foreach ($plans as &$plan) {
            $plan['features'] = DB::all('SELECT * FROM plan_features WHERE plan_id=? ORDER BY id', [(int)$plan['id']]);
        }
        View::render('admin/plans', ['title' => 'Plans & feature flags', 'plans' => $plans], 'layouts/admin');
    }

    public function planSave(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $planId = (int)$params['id'];
        DB::update('plans', [
            'name' => trim((string)input('name')),
            'price_monthly' => (float)input('price_monthly'),
            'price_quarterly' => (float)input('price_quarterly'),
            'price_yearly' => (float)input('price_yearly'),
            'max_locations' => int_input('max_locations', 1),
            'max_sellers' => int_input('max_sellers', 3),
            'stripe_price_monthly' => trim((string)input('stripe_price_monthly')) ?: null,
            'stripe_price_quarterly' => trim((string)input('stripe_price_quarterly')) ?: null,
            'stripe_price_yearly' => trim((string)input('stripe_price_yearly')) ?: null,
            'is_active' => input('is_active') ? 1 : 0,
        ], 'id=?', [$planId]);
        foreach ((array)($_POST['features'] ?? []) as $key => $value) {
            // ai_reply_drafts holds a monthly allowance, not a boolean, and
            // it has its own number field below. Treating it as a checkbox
            // here quietly turned 50 drafts into 1 on every plan save.
            if ($key === 'ai_reply_drafts') continue;
            DB::query(
                'INSERT INTO plan_features (plan_id, feature_key, feature_value) VALUES (?,?,?)
                 ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value)',
                [$planId, $key, $value ? '1' : '0']
            );
        }
        if (isset($_POST['ai_reply_drafts'])) {
            DB::query(
                'INSERT INTO plan_features (plan_id, feature_key, feature_value, label) VALUES (?,?,?,?)
                 ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value)',
                [$planId, 'ai_reply_drafts', (string)max(0, min(100000, int_input('ai_reply_drafts'))),
                 'AI reply drafts per month']
            );
        }
        // Unchecked checkboxes are absent from POST: turn known flags off.
        $known = ['unlimited_stamps','basic_stats','notifications','program_changes','google_maps','role_control','advanced_stats','email_campaigns','geofence','priority_support','api_access','custom_branding','automations','retention_dashboard','review_alerts','review_monitoring','loyalty_program','review_collection','review_analytics'];
        foreach ($known as $key) {
            if (!isset($_POST['features'][$key])) {
                DB::query('UPDATE plan_features SET feature_value=\'0\' WHERE plan_id=? AND feature_key=?', [$planId, $key]);
            }
        }
        AuditService::log('admin.plan_updated', null, 'plan', $planId);
        flash('success', 'Plan updated.');
        redirect('/admin/plans');
    }

    public function coupons(): void
    {
        $this->guard();
        View::render('admin/coupons', [
            'title' => 'Coupons',
            'coupons' => DB::all('SELECT * FROM coupons ORDER BY id DESC'),
        ], 'layouts/admin');
    }

    public function couponSave(): void
    {
        Csrf::guard();
        $this->guard();
        $code = strtoupper(trim((string)input('code')));
        if ($code === '') { flash('danger', 'Coupon code required.'); redirect('/admin/coupons'); }
        try {
            DB::query(
                'INSERT INTO coupons (code, discount_percent, amount_off, duration, is_active, expires_at, max_redemptions, is_founding, founding_label)
                 VALUES (?,?,?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE discount_percent=VALUES(discount_percent),
                 amount_off=VALUES(amount_off), duration=VALUES(duration), is_active=VALUES(is_active),
                 expires_at=VALUES(expires_at), max_redemptions=VALUES(max_redemptions),
                 is_founding=VALUES(is_founding), founding_label=VALUES(founding_label)',
            [
                $code,
                int_input('discount_percent') ?: null,
                input('amount_off') !== '' ? (float)input('amount_off') : null,
                in_array(input('duration'), ['once', 'repeating', 'forever'], true) ? input('duration') : 'once',
                input('is_active') ? 1 : 0,
                input('expires_at') ? date('Y-m-d H:i:s', strtotime((string)input('expires_at'))) : null,
                int_input('max_redemptions') ?: null,
                input('is_founding') ? 1 : 0,
                trim((string)input('founding_label')) ?: null,
            ]
            );
        } catch (\Throwable $e) {
            // Pre-migration fallback (no founding columns yet).
            DB::query(
                'INSERT INTO coupons (code, discount_percent, amount_off, duration, is_active, expires_at, max_redemptions)
                 VALUES (?,?,?,?,?,?,?) ON DUPLICATE KEY UPDATE discount_percent=VALUES(discount_percent),
                 amount_off=VALUES(amount_off), duration=VALUES(duration), is_active=VALUES(is_active),
                 expires_at=VALUES(expires_at), max_redemptions=VALUES(max_redemptions)',
                [
                    $code,
                    int_input('discount_percent') ?: null,
                    input('amount_off') !== '' ? (float)input('amount_off') : null,
                    in_array(input('duration'), ['once', 'repeating', 'forever'], true) ? input('duration') : 'once',
                    input('is_active') ? 1 : 0,
                    input('expires_at') ? date('Y-m-d H:i:s', strtotime((string)input('expires_at'))) : null,
                    int_input('max_redemptions') ?: null,
                ]
            );
        }
        flash('success', 'Coupon saved.');
        redirect('/admin/coupons');
    }

    public function couponDelete(array $params): void
    {
        Csrf::guard();
        $this->guard();
        DB::query('DELETE FROM coupons WHERE id=?', [(int)$params['id']]);
        flash('success', 'Coupon deleted.');
        redirect('/admin/coupons');
    }

    /** Ticket queue: PREMIUM (priority) businesses first. */
    public function tickets(): void
    {
        $this->guard();
        $status = in_array(input('status'), ['open', 'pending', 'closed'], true) ? input('status') : '';
        $category = isset(SupportTicketService::CATEGORIES[(string)input('category')]) ? (string)input('category') : '';
        $where = '1=1'; $params = [];
        if ($status !== '') { $where .= ' AND t.status=?'; $params[] = $status; }
        if ($category !== '') { $where .= ' AND t.category=?'; $params[] = $category; }
        try {
            $tickets = DB::all(
                "SELECT t.*, b.name AS business_name, u.name AS user_name, p.slug AS plan_slug
                 FROM support_tickets t
                 LEFT JOIN businesses b ON b.id=t.business_id
                 JOIN users u ON u.id=t.user_id
                 LEFT JOIN subscriptions s ON s.id=(SELECT MAX(id) FROM subscriptions WHERE business_id=t.business_id)
                 LEFT JOIN plans p ON p.id=s.plan_id
                 WHERE $where
                 ORDER BY (t.status='closed') ASC, (p.slug='premium') DESC,
                          FIELD(t.priority,'urgent','high','normal','low'), t.created_at ASC",
                $params
            );
        } catch (\Throwable $e) {
            $tickets = []; // pre-migration 020 category filter
        }
        View::render('admin/tickets', [
            'title' => 'Support tickets', 'tickets' => $tickets,
            'status' => $status, 'category' => $category,
            'categories' => SupportTicketService::CATEGORIES,
        ], 'layouts/admin');
    }

    public function ticketView(array $params): void
    {
        $this->guard();
        $ticket = DB::one(
            'SELECT t.*, b.name AS business_name, u.name AS user_name, u.email AS user_email
             FROM support_tickets t LEFT JOIN businesses b ON b.id=t.business_id JOIN users u ON u.id=t.user_id WHERE t.id=?',
            [(int)$params['id']]
        );
        if (!$ticket) { Middleware::notFound('Ticket not found.'); return; }
        View::render('admin/ticket_view', [
            'title' => 'Ticket ' . SupportTicketService::number($ticket), 'ticket' => $ticket,
            'messages' => DB::all('SELECT tm.*, u.name FROM ticket_messages tm JOIN users u ON u.id=tm.user_id WHERE tm.ticket_id=? ORDER BY tm.id', [(int)$ticket['id']]),
        ], 'layouts/admin');
    }

    public function ticketReply(array $params): void
    {
        Csrf::guard();
        $admin = $this->guard();
        $ticket = DB::one('SELECT t.*, u.email, u.name FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?', [(int)$params['id']]);
        if (!$ticket) redirect('/admin/tickets');
        $body = trim((string)input('body'));
        DB::insert('ticket_messages', [
            'ticket_id' => (int)$ticket['id'], 'user_id' => (int)$admin['id'],
            'body' => $body, 'is_internal' => input('is_internal') ? 1 : 0,
        ]);
        DB::update('support_tickets', [
            'status' => in_array(input('status'), ['open', 'pending', 'closed'], true) ? input('status') : 'pending',
            'assigned_to' => (int)$admin['id'],
        ], 'id=?', [(int)$ticket['id']]);
        if (!input('is_internal')) {
            MailService::queue($ticket['email'], 'Re: ' . $ticket['subject'],
                MailService::wrap('<p>Hi ' . e($ticket['name']) . ',</p><p>' . nl2br(e($body)) . '</p>'), $ticket['name']);
        }
        flash('success', 'Reply sent.');
        redirect('/admin/tickets/' . $ticket['id']);
    }

    public function announcements(): void
    {
        $this->guard();
        View::render('admin/announcements', [
            'title' => 'Announcements',
            'announcements' => DB::all('SELECT * FROM announcements ORDER BY id DESC'),
        ], 'layouts/admin');
    }

    public function announcementSave(): void
    {
        Csrf::guard();
        $this->guard();
        DB::insert('announcements', [
            'title' => trim((string)input('title')),
            'body' => trim((string)input('body')),
            'is_active' => input('is_active') ? 1 : 0,
            'starts_at' => input('starts_at') ? date('Y-m-d H:i:s', strtotime((string)input('starts_at'))) : null,
            'ends_at' => input('ends_at') ? date('Y-m-d H:i:s', strtotime((string)input('ends_at'))) : null,
        ]);
        flash('success', 'Announcement saved. It shows as a banner in owner dashboards.');
        redirect('/admin/announcements');
    }

    public function announcementDelete(array $params): void
    {
        Csrf::guard();
        $this->guard();
        DB::query('DELETE FROM announcements WHERE id=?', [(int)$params['id']]);
        flash('success', 'Announcement deleted.');
        redirect('/admin/announcements');
    }

    public function emailTemplates(): void
    {
        $this->guard();
        View::render('admin/email_templates', [
            'title' => 'Email templates',
            'templates' => DB::all('SELECT * FROM email_templates ORDER BY slug'),
        ], 'layouts/admin');
    }

    public function emailTemplateSave(array $params): void
    {
        Csrf::guard();
        $this->guard();
        DB::update('email_templates', [
            'subject' => trim((string)input('subject')),
            'body_html' => (string)input('body_html'),
        ], 'id=?', [(int)$params['id']]);
        flash('success', 'Template saved.');
        redirect('/admin/email-templates');
    }

    /** Payment provider status (PayPal default; never shows secrets). */
    public function billingConfig(): void
    {
        $this->guard();
        View::render('admin/billing_config', [
            'title' => 'Billing configuration',
            'status' => \App\Services\PayPalService::status(),
            'verify' => \App\Services\TwilioVerifyService::status(),
        ], 'layouts/admin');
    }

    public function settings(): void
    {
        $this->guard();
        $rows = DB::all('SELECT * FROM settings ORDER BY `key`');
        $settings = [];
        foreach ($rows as $r) $settings[$r['key']] = $r['value'];
        View::render('admin/settings', ['title' => 'System settings', 'settings' => $settings], 'layouts/admin');
    }

    public function settingsSave(): void
    {
        Csrf::guard();
        $this->guard();
        foreach ((array)($_POST['settings'] ?? []) as $key => $value) {
            DB::query(
                'INSERT INTO settings (`key`, value) VALUES (?,?) ON DUPLICATE KEY UPDATE value=VALUES(value)',
                [$key, $value]
            );
        }
        AuditService::log('admin.settings_updated');
        flash('success', 'Settings saved.');
        redirect('/admin/settings');
    }

    public function logs(): void
    {
        $this->guard();
        $action = trim((string)input('action'));
        $where = '1=1'; $params = [];
        if ($action !== '') { $where .= ' AND a.action LIKE ?'; $params[] = '%' . $action . '%'; }
        $logs = DB::all(
            "SELECT a.*, u.name AS user_name, b.name AS business_name FROM audit_logs a
             LEFT JOIN users u ON u.id=a.user_id LEFT JOIN businesses b ON b.id=a.business_id
             WHERE $where ORDER BY a.id DESC LIMIT 200",
            $params
        );
        View::render('admin/logs', ['title' => 'Activity logs', 'logs' => $logs, 'action' => $action], 'layouts/admin');
    }

    public function contactMessages(): void
    {
        $this->guard();
        View::render('admin/contact_messages', [
            'title' => 'Contact messages',
            'messages' => DB::all('SELECT * FROM contact_messages ORDER BY id DESC LIMIT 100'),
        ], 'layouts/admin');
    }

    /**
     * Google Business Profile + AI setup status (build 20261229a).
     *
     * The operator's one-stop page for "is the Google connection pipeline
     * ready?" — what .env values are set, what Google approvals are still
     * pending, how many shops have connected, and what to fix first. No
     * secrets are shown; only presence/absence booleans.
     */
    public function googleSetup(): void
    {
        $this->guard();

        // Platform-level configuration status (no values, only booleans).
        $status = \App\Services\GoogleBusinessService::configuration();

        // AI configuration status.
        $ai = \App\Services\AiReplyService::isConfigured();
        $aiModel = trim((string)\App\Core\Env::get('AI_MODEL', ''));
        $aiBaseUrl = trim((string)\App\Core\Env::get('AI_BASE_URL', ''));

        // APP_KEY crypto readiness — required before any token can be stored.
        $cryptoReady = \App\Services\CryptoService::keyConfigured();

        // Count connections and listings (fail-soft if migration 014 hasn't run).
        $connections = 0; $listings = 0; $syncing = 0; $reviews = 0; $migrationOk = true;
        try {
            $connections = (int)DB::scalar('SELECT COUNT(*) FROM gbp_connections');
            $listings = (int)DB::scalar('SELECT COUNT(*) FROM gbp_locations');
            $syncing = (int)DB::scalar('SELECT COUNT(*) FROM gbp_locations WHERE sync_enabled=1');
            $reviews = (int)DB::scalar('SELECT COUNT(*) FROM google_reviews');
        } catch (\Throwable $e) {
            $migrationOk = false;
        }

        View::render('admin/google_setup', [
            'title' => 'Google & AI setup',
            'status' => $status,
            'aiConfigured' => $ai,
            'aiModel' => $aiModel,
            'aiBaseUrl' => $aiBaseUrl,
            'cryptoReady' => $cryptoReady,
            'migrationOk' => $migrationOk,
            'connections' => $connections,
            'listings' => $listings,
            'syncing' => $syncing,
            'reviews' => $reviews,
        ], 'layouts/admin');
    }
}
