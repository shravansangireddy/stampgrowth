<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AnalyticsService;
use App\Services\SupportTicketService;
use App\Services\ApiKeyService;
use App\Services\AuditService;
use App\Services\CampaignService;
use App\Services\LoyaltyService;
use App\Services\PdfService;
use App\Services\PlanService;
use App\Services\StaffInviteService;
use App\Services\PushService;
use App\Services\QrService;
use App\Services\TotpService;
use App\Services\OnboardingService;
use App\Services\ReviewService;

/** Business Owner admin dashboard. Every query is scoped by business_id. */
class DashboardController
{
    private function biz(): array { return Middleware::requireOwner(); }

    private function writable(array $biz): void { Middleware::guardWritable((int)$biz['id']); }

    public function index(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        if (!PlanService::hasLoyalty($bid)) { $this->reviewsIndex($biz); return; }
        $kpis = AnalyticsService::kpis($bid);
        $topStaff = DB::all(
            'SELECT u.name, COUNT(*) AS stamps FROM stamps s JOIN users u ON u.id=s.staff_id
             WHERE s.business_id=? AND s.is_undone=0 AND s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             GROUP BY u.id, u.name ORDER BY stamps DESC LIMIT 5',
            [$bid]
        );
        $daily = DB::all(
            "SELECT DATE(created_at) AS day, COALESCE(SUM(quantity),0) AS stamps FROM stamps
             WHERE business_id=? AND is_undone=0 AND created_at >= DATE_SUB(CURDATE(), INTERVAL 13 DAY)
             GROUP BY DATE(created_at) ORDER BY day",
            [$bid]
        );
        $heatmap = DB::all(
            'SELECT WEEKDAY(created_at) AS dow, HOUR(created_at) AS hour, COUNT(*) AS visits FROM stamps
             WHERE business_id=? AND is_undone=0 AND created_at >= DATE_SUB(NOW(), INTERVAL 90 DAY)
             GROUP BY dow, hour',
            [$bid]
        );
        $recent = DB::all(
            'SELECT s.*, c.name AS customer_name, u.name AS staff_name FROM stamps s
             JOIN customers c ON c.id=s.customer_id LEFT JOIN users u ON u.id=s.staff_id
             WHERE s.business_id=? ORDER BY s.id DESC LIMIT 10',
            [$bid]
        );
        View::render('dashboard/index', [
            'title' => 'Dashboard', 'business' => $biz, 'kpis' => $kpis,
            'topStaff' => $topStaff, 'daily' => $daily, 'heatmap' => $heatmap, 'recent' => $recent,
            'subscription' => PlanService::subscription($bid),
            'usage' => PlanService::usage($bid),
            'announcement' => Middleware::announcement(),
            'advanced' => PlanService::hasFeature($bid, 'advanced_stats'),
            'checklist' => OnboardingService::checklist($biz),
            'qr' => \App\Services\CardDesignService::qrSettings($biz),
            'joinUrl' => app_url('j/' . $biz['slug']),
            'phoneScanLink' => app_url('staff/cards'),
            'mapsCard' => (function () use ($biz, $bid) {
                $url = null; $stats = ['requests' => 0, 'clicks' => 0];
                try { $url = ReviewService::reviewUrl($biz, null); } catch (\Throwable $e) {}
                try { $stats = array_merge($stats, ReviewService::stats($bid)); } catch (\Throwable $e) {}
                return [
                    'review_url' => $url,
                    'requests' => (int)$stats['requests'],
                    'clicks' => (int)$stats['clicks'],
                    'feedback' => DB::one(
                        "SELECT COUNT(*) AS submitted, COALESCE(AVG(rating),0) AS avg_rating
                         FROM feedback WHERE business_id=? AND status='submitted'", [$bid]
                    ) ?: ['submitted' => 0, 'avg_rating' => 0],
                ];
            })(),
        ], 'layouts/app');
    }

    /**
     * REVIEWS home (20261220e): asks, clicks, notes, alerts, listing.
     * None of the loyalty queries run — an empty stamp heatmap would make
     * a reviews-only shop look like a failing loyalty shop.
     */
    private function reviewsIndex(array $biz): void
    {
        $bid = (int)$biz['id'];
        // A REVIEWS shop that hasn't finished setup lands on the starter
        // kit (20261220f). A dashboard of zeros doesn't tell anyone the
        // Google link comes first. ?home=1 always gets the dashboard, and
        // so does dismissing the kit, because a redirect you can't escape
        // is a trap rather than onboarding.
        $checklist = OnboardingService::checklist($biz);
        if (empty($_GET['home']) && \App\Services\ReviewsStarterKitService::shouldLand(
                false, !empty($checklist['complete']), !empty($checklist['dismissed']))) {
            redirect('/dashboard/starter-kit');
        }
        $stats = ['requests' => 0, 'clicks' => 0, 'click_rate' => 0.0, 'recent' => []];
        try { $stats = array_merge($stats, ReviewService::stats($bid)); } catch (\Throwable $e) {}
        $last30 = ['asks' => 0, 'clicks' => 0];
        try {
            $row = DB::one("SELECT COUNT(*) AS asks, COALESCE(SUM(clicked_at IS NOT NULL),0) AS clicks
                              FROM review_requests WHERE business_id=?
                               AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)", [$bid]);
            if ($row) $last30 = ['asks' => (int)$row['asks'], 'clicks' => (int)$row['clicks']];
        } catch (\Throwable $e) {}
        $alerts = ['open_new' => 0, 'open_snoozed' => 0, 'total' => 0];
        try { $alerts = array_merge($alerts, \App\Services\ReviewAlertService::summary($bid, 30)); } catch (\Throwable $e) {}
        $listings = []; $snapshots = [];
        try { $listings = \App\Services\ReviewAlertService::monitoringState($bid); } catch (\Throwable $e) {}
        try { $snapshots = \App\Services\ReviewSnapshotService::latestByListing(\App\Services\ReviewSnapshotService::history($bid)); } catch (\Throwable $e) {}
        $reviewUrl = null;
        try { $reviewUrl = ReviewService::reviewUrl($biz, null); } catch (\Throwable $e) {}
        $monitoringConfigured = false; $connected = false; $places = false;
        try { $monitoringConfigured = \App\Services\GoogleBusinessService::isConfigured(); } catch (\Throwable $e) {}
        try { $connected = \App\Services\GoogleBusinessService::connection($bid) !== null; } catch (\Throwable $e) {}
        try { $places = \App\Services\ReviewSnapshotService::placesConfigured(); } catch (\Throwable $e) {}
        View::render('dashboard/index_reviews', [
            'title' => 'Dashboard', 'business' => $biz,
            'stats' => $stats, 'last30' => $last30, 'alerts' => $alerts,
            'listings' => $listings, 'snapshots' => $snapshots,
            'reviewUrl' => $reviewUrl,
            'publicUrl' => ReviewService::publicUrl($biz['slug']),
            'feedback' => DB::one(
                "SELECT COUNT(*) AS submitted, COALESCE(AVG(rating),0) AS avg_rating,
                        COALESCE(SUM(rating <= 3),0) AS low
                   FROM feedback WHERE business_id=? AND status='submitted'", [$bid]
            ) ?: ['submitted' => 0, 'avg_rating' => 0, 'low' => 0],
            'recentNotes' => DB::all(
                "SELECT rating, comment, created_at FROM feedback
                  WHERE business_id=? AND status='submitted' ORDER BY id DESC LIMIT 5", [$bid]),
            'monitoringConfigured' => $monitoringConfigured,
            'monitoringConnected' => $connected, 'placesConfigured' => $places,
            'subscription' => PlanService::subscription($bid),
            'usage' => PlanService::usage($bid),
            'announcement' => Middleware::announcement(),
            'checklist' => $checklist,
            'insights' => \App\Services\ReviewInsightsService::velocity($bid),
            'lowAlert' => \App\Services\ReviewInsightsService::lowRatingAlert($bid),
            'intel' => \App\Services\ReviewInsightsService::businessIntelligence($bid),
            'chartData' => \App\Services\ReviewInsightsService::tapsVsReviewsOverTime($bid, 30),
        ], 'layouts/app');
    }

    /** Advanced statistics (GROWTH+): cohort retention, churn risk, per-location. */
    public function stats(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        Middleware::guardFeature($bid, 'advanced_stats', 'Advanced statistics');
        $cohorts = DB::all(
            "SELECT DATE_FORMAT(bc.joined_at,'%Y-%m') AS cohort, COUNT(*) AS joined,
                    SUM(CASE WHEN bc.last_visit_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS still_active
             FROM business_customers bc WHERE bc.business_id=? AND bc.joined_at IS NOT NULL
             GROUP BY cohort ORDER BY cohort DESC LIMIT 6",
            [$bid]
        );
        $churnDays = max(7, int_input('churn_days', 30));
        $churnRisk = DB::all(
            'SELECT c.name, c.email, c.phone, bc.last_visit_at, bc.total_visits FROM business_customers bc
             JOIN customers c ON c.id=bc.customer_id
             WHERE bc.business_id=? AND bc.total_visits>=2 AND (bc.last_visit_at IS NULL OR bc.last_visit_at < DATE_SUB(NOW(), INTERVAL ? DAY))
             ORDER BY bc.last_visit_at ASC LIMIT 50',
            [$bid, $churnDays]
        );
        $perLocation = DB::all(
            'SELECT l.name, COUNT(s.id) AS stamps, COUNT(DISTINCT s.customer_id) AS customers
             FROM locations l LEFT JOIN stamps s ON s.location_id=l.id AND s.is_undone=0 AND s.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
             WHERE l.business_id=? GROUP BY l.id, l.name ORDER BY stamps DESC',
            [$bid]
        );
        $period = AnalyticsService::validPeriod((string)input('period', '30d'));
        View::render('dashboard/stats', [
            'title' => 'Statistics', 'business' => $biz,
            'cohorts' => $cohorts, 'churnRisk' => $churnRisk, 'churnDays' => $churnDays, 'perLocation' => $perLocation,
            'period' => $period, 'periodStats' => AnalyticsService::periodStats($bid, $period),
            'periods' => AnalyticsService::PERIODS,
        ], 'layouts/app');
    }

    /** Period statistics CSV (advanced stats, GROWTH+). */
    public function exportStatsCsv(): void
    {
        $biz = $this->biz();
        Middleware::guardFeature((int)$biz['id'], 'advanced_stats', 'Advanced statistics');
        $period = AnalyticsService::validPeriod((string)input('period', '30d'));
        $stats = AnalyticsService::periodStats((int)$biz['id'], $period);
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="statistics-' . $period . '.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Statistic', 'Value', 'Period', 'From', 'To']);
        $rows = [
            ['Active customers', $stats['counts']['active_customers']],
            ['New customers', $stats['counts']['new_customers']],
            ['Stamps given', $stats['counts']['stamps']],
            ['Rewards earned (full cards)', $stats['counts']['rewards_earned']],
            ['Rewards claimed', $stats['counts']['rewards_redeemed']],
            ['Average stamps per active customer', $stats['rates']['avg_stamps_per_customer']],
            ['Retention rate % (earlier members who stamped)', $stats['rates']['retention_rate']],
            ['Redemption rate % (claimed / earned in period)', $stats['rates']['redemption_rate']],
        ];
        foreach ($rows as $r) fputcsv($out, [$r[0], $r[1], $stats['label'], $stats['from'], $stats['to']]);
        fputcsv($out, []);
        fputcsv($out, ['Stamps over time', 'Stamps']);
        foreach ($stats['series'] as $point) fputcsv($out, [$point['bucket'], (int)$point['stamps']]);
        fclose($out);
        exit;
    }

    public function exportCustomersCsv(): void
    {
        $biz = $this->biz();
        Middleware::guardFeature((int)$biz['id'], 'customer_export', 'CSV export');
        $rows = DB::all(
            'SELECT c.name, c.email, c.phone, c.birthday, bc.tags, bc.total_visits, bc.joined_at, bc.last_visit_at
             FROM business_customers bc JOIN customers c ON c.id=bc.customer_id WHERE bc.business_id=? ORDER BY c.name',
            [(int)$biz['id']]
        );
        header('Content-Type: text/csv');
        header('Content-Disposition: attachment; filename="customers.csv"');
        $out = fopen('php://output', 'w');
        fputcsv($out, ['Name', 'Email', 'Phone', 'Birthday', 'Tags', 'Total visits', 'Joined', 'Last visit']);
        foreach ($rows as $r) fputcsv($out, $r);
        fclose($out);
        exit;
    }

    // ---------- Locations ----------
    public function locations(): void
    {
        $biz = $this->biz();
        View::render('dashboard/locations', [
            'title' => 'Locations', 'business' => $biz,
            'locations' => DB::all('SELECT * FROM locations WHERE business_id=? ORDER BY id', [(int)$biz['id']]),
            'usage' => PlanService::usage((int)$biz['id']),
            'mapsFeature' => PlanService::hasFeature((int)$biz['id'], 'google_maps'),
        ], 'layouts/app');
    }

    public function locationSave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $bid = (int)$biz['id'];
        $id = int_input('id');
        $stampsRequired = DesignerController::validStampsRequired(input('stamps_required', 10));
        if ($stampsRequired === null) {
            flash('danger', 'Stamps required must be a whole number between 2 and 50 (e.g. 5, 8, 10 or 12).');
            redirect('/dashboard/programs');
        }
        [$reviewUrl, $placeId] = self::googleFields('/dashboard/locations');
        $data = [
            'name' => trim((string)input('name')) ?: 'Location',
            'address' => trim((string)input('address')) ?: null,
            'city' => trim((string)input('city')) ?: null,
            'state' => trim((string)input('state')) ?: null,
            'zip' => trim((string)input('zip')) ?: null,
            'phone' => trim((string)input('phone')) ?: null,
            'lat' => input('lat') !== '' && input('lat') !== null ? (float)input('lat') : null,
            'lng' => input('lng') !== '' && input('lng') !== null ? (float)input('lng') : null,
            'google_maps_url' => PlanService::hasFeature($bid, 'google_maps') ? (trim((string)input('google_maps_url')) ?: null) : null,
            'hours_json' => json_encode(['mon_fri' => input('hours_weekday') ?: '9:00–18:00', 'sat' => input('hours_saturday') ?: '10:00–16:00', 'sun' => input('hours_sunday') ?: 'Closed']),
            'is_active' => input('is_active') ? 1 : 0,
        ];
        if ($id) {
            // Reactivation counts against the plan limit too (20261220e):
            // otherwise a REVIEWS shop could add inactive locations and
            // switch them all on. Existing active locations from a bigger
            // plan stay active and editable — we don't switch a shop's
            // listing off on downgrade — but nothing new comes on.
            if (!empty($data['is_active'])) {
                $current = DB::one('SELECT is_active FROM locations WHERE id=? AND business_id=?', [$id, $bid]);
                if ($current && empty($current['is_active']) && !PlanService::canAddLocation($bid)) {
                    Middleware::promptUpgrade($bid, 'locations');
                }
            }
            DB::update('locations', $data, 'id=? AND business_id=?', [$id, $bid]);
            flash('success', 'Location updated.');
        } else {
            if (!PlanService::canAddLocation($bid)) {
                Middleware::promptUpgrade($bid, 'locations');
            }
            $data['business_id'] = $bid;
            DB::insert('locations', $data);
            flash('success', 'Location added.');
        }
        try {
            $locId = $id ?: (int)DB::scalar('SELECT MAX(id) FROM locations WHERE business_id=?', [$bid]);
            if ($locId) {
                DB::update('locations', ['google_review_url' => $reviewUrl],
                    'id=? AND business_id=?', [$locId, $bid]);
                // Separate update so a missing google_place_id column
                // (pre-migration) cannot lose the review link above.
                try {
                    DB::update('locations', ['google_place_id' => $placeId],
                        'id=? AND business_id=?', [$locId, $bid]);
                } catch (\Throwable $e) { /* pre-migration */ }
            }
        } catch (\Throwable $e) { /* pre-migration */ }
        AuditService::log('location.saved', $bid, 'location', $id ?: null);
        redirect('/dashboard/locations');
    }

    public function locationDelete(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        DB::query('DELETE FROM locations WHERE id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        flash('success', 'Location deleted.');
        redirect('/dashboard/locations');
    }

    // ---------- Staff ----------
    public function staff(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        $staff = DB::all(
            "SELECT u.id, u.name, u.email, u.phone, u.is_active, bu.role,
                    GROUP_CONCAT(l.name SEPARATOR ', ') AS location_names,
                    GROUP_CONCAT(sl.location_id) AS location_ids
             FROM business_users bu JOIN users u ON u.id=bu.user_id
             LEFT JOIN staff_locations sl ON sl.user_id=u.id AND sl.business_id=bu.business_id
             LEFT JOIN locations l ON l.id=sl.location_id
             WHERE bu.business_id=? GROUP BY u.id, u.name, u.email, u.phone, u.is_active, bu.role ORDER BY bu.role, u.name",
            [$bid]
        );
        View::render('dashboard/staff', [
            'title' => 'Staff', 'business' => $biz, 'staff' => $staff,
            'locations' => DB::all('SELECT * FROM locations WHERE business_id=? AND is_active=1', [$bid]),
            'usage' => PlanService::usage($bid),
            'roleControl' => PlanService::hasFeature($bid, 'role_control'),
            'invitations' => StaffInviteService::pending($bid),
        ], 'layouts/app');
    }

    public function staffSave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $bid = (int)$biz['id'];
        $id = int_input('id');
        $name = trim((string)input('name'));
        $email = strtolower(trim((string)input('email')));
        $pin = trim((string)input('pin'));
        $role = input('role') === 'manager' && PlanService::hasFeature($bid, 'role_control') ? 'manager' : 'staff';
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('danger', 'Staff name and a valid email are required.');
            redirect('/dashboard/staff');
        }
        if ($pin !== '' && !preg_match('/^\d{4}$/', $pin)) {
            flash('danger', 'PIN must be exactly 4 digits.');
            redirect('/dashboard/staff');
        }
        if ($id) {
            $member = DB::one('SELECT * FROM business_users WHERE user_id=? AND business_id=?', [$id, $bid]);
            if (!$member) { flash('danger', 'Staff member not found.'); redirect('/dashboard/staff'); }
            $data = ['name' => $name, 'phone' => trim((string)input('phone')) ?: null, 'is_active' => input('is_active') ? 1 : 0];
            if ($pin !== '') $data['pin_hash'] = Auth::hashPassword($pin);
            if (input('password')) $data['password_hash'] = Auth::hashPassword((string)input('password'));
            DB::update('users', $data, 'id=?', [$id]);
            if ($member['role'] !== 'owner') DB::update('business_users', ['role' => $role], 'id=?', [(int)$member['id']]);
            $userId = $id;
            flash('success', 'Staff member updated.');
        } else {
            if (!PlanService::canAddSeller($bid)) {
                Middleware::promptUpgrade($bid, 'sellers');
            }
            $existing = DB::one('SELECT id FROM users WHERE email=?', [$email]);
            if ($existing) {
                $userId = (int)$existing['id'];
                if (DB::one('SELECT id FROM business_users WHERE business_id=? AND user_id=?', [$bid, $userId])) {
                    flash('danger', 'That person is already on your team.');
                    redirect('/dashboard/staff');
                }
            } else {
                $roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='staff'");
                $userId = DB::insert('users', [
                    'role_id' => $roleId, 'name' => $name, 'email' => $email,
                    'phone' => trim((string)input('phone')) ?: null,
                    'password_hash' => Auth::hashPassword((string)(input('password') ?: bin2hex(random_bytes(6)))),
                    'pin_hash' => $pin !== '' ? Auth::hashPassword($pin) : null,
                ]);
            }
            DB::insert('business_users', ['business_id' => $bid, 'user_id' => $userId, 'role' => $role]);
            flash('success', 'Staff member added. They can log in with email + password, or business code ' . $biz['business_code'] . ' + PIN.');
        }
        // Location assignments (locked to these locations in the staff app).
        DB::query('DELETE FROM staff_locations WHERE business_id=? AND user_id=?', [$bid, $userId]);
        foreach ((array)($_POST['location_ids'] ?? []) as $locId) {
            $loc = DB::one('SELECT id FROM locations WHERE id=? AND business_id=?', [(int)$locId, $bid]);
            if ($loc) DB::insert('staff_locations', ['business_id' => $bid, 'user_id' => $userId, 'location_id' => (int)$locId]);
        }
        AuditService::log('staff.saved', $bid, 'user', $userId);
        redirect('/dashboard/staff');
    }

    public function staffDelete(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        DB::query("DELETE FROM business_users WHERE user_id=? AND business_id=? AND role<>'owner'", [(int)$params['id'], (int)$biz['id']]);
        DB::query('DELETE FROM staff_locations WHERE user_id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        flash('success', 'Staff member removed.');
        redirect('/dashboard/staff');
    }

    public function staffInvite(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        try {
            StaffInviteService::invite($biz, (int)Auth::id(), (string)input('name'), (string)input('email'),
                (string)input('role'), (array)($_POST['location_ids'] ?? []));
            flash('success', 'Invitation emailed. It works for ' . StaffInviteService::EXPIRY_DAYS . ' days — resend or cancel it below any time.');
        } catch (\RuntimeException $e) {
            flash('danger', $e->getMessage());
        } catch (\Throwable $e) {
            flash('danger', 'Could not send the invitation — has migration 020 been applied?');
        }
        redirect('/dashboard/staff');
    }

    public function staffInviteResend(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        try {
            StaffInviteService::resend($biz, (int)$params['id']);
            flash('success', 'Invitation resent — the old link no longer works.');
        } catch (\Throwable $e) {
            flash('danger', $e instanceof \RuntimeException ? $e->getMessage() : 'Could not resend that invitation.');
        }
        redirect('/dashboard/staff');
    }

    public function staffInviteCancel(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        try { StaffInviteService::cancel($biz, (int)$params['id']); flash('success', 'Invitation cancelled.'); }
        catch (\Throwable $e) { flash('danger', 'Could not cancel that invitation.'); }
        redirect('/dashboard/staff');
    }

    // ---------- Programs ----------
    public function programs(): void
    {
        $biz = $this->biz();
        View::render('dashboard/programs', [
            'title' => 'Loyalty programs', 'business' => $biz,
            'programs' => DB::all('SELECT * FROM loyalty_programs WHERE business_id=? ORDER BY id', [(int)$biz['id']]),
            'locations' => DB::all('SELECT * FROM locations WHERE business_id=? AND is_active=1', [(int)$biz['id']]),
        ], 'layouts/app');
    }

    public function programSave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $bid = (int)$biz['id'];
        $id = int_input('id');
        $stampsRequired = DesignerController::validStampsRequired(input('stamps_required', 10));
        if ($stampsRequired === null) {
            flash('danger', 'Stamps required must be a whole number between 2 and 50 (e.g. 5, 8, 10 or 12).');
            redirect('/dashboard/programs');
        }
        $data = [
            'name' => trim((string)input('name')) ?: 'Loyalty card',
            'type' => in_array(input('type'), ['stamp', 'points', 'tiers'], true) ? input('type') : 'stamp',
            'location_id' => int_input('location_id') ?: null,
            'stamps_required' => $stampsRequired,
            'milestone_push_enabled' => input('milestone_push_enabled') ? 1 : 0,
            'points_per_dollar' => (float)(input('points_per_dollar') ?: 1),
            'points_required' => max(10, int_input('points_required', 100)),
            'reward_description' => trim((string)input('reward_description')) ?: 'Free item',
            'expiry_days' => max(0, int_input('expiry_days', 0)),
            'max_stamps_per_day' => max(0, int_input('max_stamps_per_day', 0)),
            'cooldown_minutes' => max(0, int_input('cooldown_minutes', 0)),
            'welcome_bonus' => max(0, int_input('welcome_bonus', 0)),
            'birthday_reward' => trim((string)input('birthday_reward')) ?: null,
            'tiers_json' => json_encode(LoyaltyService::defaultTiers()),
            'is_active' => input('is_active') ? 1 : 0,
        ];
        if ($id) {
            DB::update('loyalty_programs', $data, 'id=? AND business_id=?', [$id, $bid]);
            flash('success', 'Program updated. Changes apply to new stamps immediately.');
        } else {
            $data['business_id'] = $bid;
            DB::insert('loyalty_programs', $data);
            flash('success', 'Program created.');
        }
        AuditService::log('program.saved', $bid, 'program', $id ?: null);
        redirect('/dashboard/programs');
    }

    public function programDelete(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        DB::query('DELETE FROM loyalty_programs WHERE id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        flash('success', 'Program deleted.');
        redirect('/dashboard/programs');
    }

    // ---------- Customers ----------
    public function customers(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        $q = trim((string)input('q'));
        $where = 'bc.business_id=?';
        $params = [$bid];
        if ($q !== '') {
            $where .= ' AND (c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR bc.tags LIKE ?)';
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like, $like]);
        }
        $customers = DB::all(
            "SELECT c.*, bc.tags, bc.notes, bc.total_visits, bc.last_visit_at, bc.joined_at,
                    (SELECT COALESCE(SUM(quantity),0) FROM stamps s WHERE s.business_id=bc.business_id AND s.customer_id=c.id AND s.is_undone=0) AS total_stamps,
                    (SELECT COUNT(*) FROM rewards r WHERE r.business_id=bc.business_id AND r.customer_id=c.id AND r.status='available') AS available_rewards,
                    (SELECT COUNT(*) FROM push_subscriptions ps WHERE ps.customer_id=c.id) AS push_devices
             FROM business_customers bc JOIN customers c ON c.id=bc.customer_id
             WHERE $where ORDER BY bc.last_visit_at DESC LIMIT 200",
            $params
        );
        View::render('dashboard/customers', [
            'title' => 'Customers', 'business' => $biz, 'customers' => $customers, 'q' => $q,
            'programs' => DB::all('SELECT * FROM loyalty_programs WHERE business_id=? AND is_active=1', [$bid]),
            'reviewLatest' => (function () use ($bid) {
                try { return ReviewService::latestByCustomer($bid); } catch (\Throwable $e) { return []; }
            })(),
        ], 'layouts/app');
    }

    public function customerSave(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        DB::update('business_customers', [
            'tags' => trim((string)input('tags')) ?: null,
            'notes' => trim((string)input('notes')) ?: null,
        ], 'business_id=? AND customer_id=?', [(int)$biz['id'], (int)$params['id']]);
        flash('success', 'Customer updated.');
        redirect('/dashboard/customers');
    }

    /** Manual stamp adjustment with a required reason (owner). */
    public function customerAdjust(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $reason = trim((string)input('reason'));
        if ($reason === '') { flash('danger', 'A reason is required for manual adjustments.'); redirect('/dashboard/customers'); }
        try {
            LoyaltyService::addStamps(
                (int)$biz['id'], (int)$params['id'], int_input('program_id'),
                max(1, int_input('quantity', 1)), (int)Auth::user()['id'], null,
                'manual', $reason, true, 0, false // adjustment, not a visit
            );
            flash('success', 'Stamps adjusted: ' . $reason);
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
        }
        redirect('/dashboard/customers');
    }

    /**
     * Send one customer a direct StampGrowth wallet (PWA) notification.
     * Membership in *this* business is the authorization: the customer row
     * only exists for the query when business_customers links them to the
     * owner's active store, so an id from another tenant is simply not
     * found. Consent and subscription checks live in PushService, and every
     * outcome — including refusals — is audit-logged and told to the owner
     * plainly. Native Apple/Google Wallet passes can't carry this yet
     * (signing is demo-mode); it goes to the wallet app on their phone.
     */
    public function customerNotify(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $bid = (int)$biz['id'];
        $cid = (int)$params['id'];
        $customer = DB::one(
            'SELECT c.id, c.name, c.consent FROM business_customers bc JOIN customers c ON c.id=bc.customer_id
             WHERE bc.business_id=? AND bc.customer_id=?',
            [$bid, $cid]
        );
        if (!$customer) {
            AuditService::log('customer.direct_push_denied', $bid, 'customer', $cid, ['reason' => 'not_a_member_of_this_business']);
            flash('danger', 'That customer does not belong to ' . $biz['name'] . ', so nothing was sent.');
            redirect('/dashboard/customers');
        }
        $message = PushService::validateMessage((string)input('title'), (string)input('message'));
        if ($message['error'] !== null) {
            flash('danger', $message['error']);
            redirect('/dashboard/customers');
        }
        if (PushService::rateLimited(PushService::recentCount('direct', 24, $cid, $bid), PushService::DIRECT_LIMIT_CUSTOMER_DAY)) {
            flash('warning', $customer['name'] . ' has already had ' . PushService::DIRECT_LIMIT_CUSTOMER_DAY
                . ' direct notifications from you in the last 24 hours. The limit keeps customers from turning notifications off altogether — try again tomorrow.');
            redirect('/dashboard/customers');
        }
        if (PushService::rateLimited(PushService::recentCount('direct', 24, null, $bid), PushService::DIRECT_LIMIT_BUSINESS_DAY)) {
            flash('warning', 'Your shop has reached ' . PushService::DIRECT_LIMIT_BUSINESS_DAY
                . ' direct notifications in 24 hours. For a message to many customers, use a campaign instead.');
            redirect('/dashboard/customers');
        }
        $result = PushService::sendDirect($cid, $bid, 'direct', $message['title'], $message['body'], '/wallet');
        AuditService::log('customer.direct_push', $bid, 'customer', $cid,
            $result + ['title' => $message['title']]);
        $name = $customer['name'];
        [$flashType, $flashMessage] = match ($result['status']) {
            'sent' => ['success', 'Notification sent to ' . $name . ' — accepted by '
                . $result['sent'] . ' device' . ($result['sent'] === 1 ? '' : 's') . '.'],
            'partial' => ['warning', 'Notification reached ' . $result['sent'] . ' of ' . $result['devices']
                . ' of ' . $name . "'s devices. The rest did not accept it, usually an expired browser subscription."],
            'no_subscription' => ['warning', $name . ' has not enabled wallet notifications on any device yet, so nothing was sent. '
                . 'They can turn them on in their StampGrowth wallet — on iPhone that means opening it from the home screen first.'],
            'no_consent' => ['warning', $name . ' unsubscribed from notifications, so nothing was sent. Only they can turn them back on.'],
            'not_configured' => ['danger', 'Push is not configured on the server right now, so nothing was sent.'],
            default => ['danger', 'The push service did not accept the notification for ' . $name
                . '. It is saved in their wallet notifications, but their lock screen will not show it — their subscription may have expired.'],
        };
        flash($flashType, $flashMessage);
        redirect('/dashboard/customers');
    }

    public function undoStamp(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        try {
            LoyaltyService::undoStamp((int)$biz['id'], (int)$params['id'], (int)Auth::user()['id']);
            flash('success', 'Stamp undone.');
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
        }
        redirect('/dashboard');
    }

    // ---------- Rewards ----------
    public function rewards(): void
    {
        $biz = $this->biz();
        $rewards = DB::all(
            'SELECT r.*, c.name AS customer_name FROM rewards r JOIN customers c ON c.id=r.customer_id
             WHERE r.business_id=? ORDER BY r.id DESC LIMIT 200',
            [(int)$biz['id']]
        );
        View::render('dashboard/rewards', ['title' => 'Rewards', 'business' => $biz, 'rewards' => $rewards], 'layouts/app');
    }

    public function rewardRedeem(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        try {
            $reward = LoyaltyService::redeemReward((int)$biz['id'], (int)$params['id'], null, (int)Auth::user()['id'], null);
            flash('success', 'Reward redeemed.' . (!empty($reward['feedback_url'])
                ? ' Ask the customer to rate their visit: ' . $reward['feedback_url'] : ''));
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
        }
        redirect('/dashboard/rewards');
    }

    // ---------- Campaigns ----------
    public function campaigns(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        Middleware::guardFeature($bid, 'email_campaigns', 'Email campaigns');
        $campaigns = DB::all(
            'SELECT c.*,
                    (SELECT COUNT(*) FROM campaign_recipients cr WHERE cr.campaign_id=c.id) AS recipients,
                    (SELECT COUNT(*) FROM campaign_recipients cr WHERE cr.campaign_id=c.id AND cr.opened_at IS NOT NULL) AS opens,
                    (SELECT COUNT(*) FROM campaign_recipients cr WHERE cr.campaign_id=c.id AND cr.clicked_at IS NOT NULL) AS clicks
             FROM campaigns c WHERE c.business_id=? ORDER BY c.id DESC',
            [$bid]
        );
        $segmentCounts = [];
        foreach (array_keys(CampaignService::SEGMENTS) as $segment) {
            $segmentCounts[$segment] = count(CampaignService::segmentCustomers($bid, $segment));
        }
        View::render('dashboard/campaigns', [
            'title' => 'Email campaigns', 'business' => $biz,
            'campaigns' => $campaigns, 'segments' => CampaignService::SEGMENTS, 'segmentCounts' => $segmentCounts,
        ], 'layouts/app');
    }

    public function campaignSave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $bid = (int)$biz['id'];
        Middleware::guardFeature($bid, 'email_campaigns', 'Email campaigns');
        $action = input('action'); // draft | schedule | send_now
        $data = [
            'business_id' => $bid,
            'name' => trim((string)input('name')) ?: 'Campaign',
            'subject' => trim((string)input('subject')) ?: 'A treat for you',
            'body_html' => (string)input('body_html'),
            'segment' => array_key_exists((string)input('segment'), CampaignService::SEGMENTS) ? input('segment') : 'all',
            'created_by' => (int)Auth::user()['id'],
        ];
        // Seasonal campaigns may reach lapsed customers (max 1/30 days).
        $isSeasonal = input('is_seasonal') ? 1 : 0;
        if ($action === 'schedule' && input('scheduled_at')) {
            $data['status'] = 'scheduled';
            $data['scheduled_at'] = date('Y-m-d H:i:s', strtotime((string)input('scheduled_at')));
        } else {
            $data['status'] = 'draft';
        }
        try {
            $id = DB::insert('campaigns', $data + ['is_seasonal' => $isSeasonal]);
        } catch (\Throwable $e) { // pre-migration 007 column
            $id = DB::insert('campaigns', $data);
        }
        if ($action === 'send_now') {
            $count = CampaignService::send($id);
            flash('success', "Campaign queued to $count customer(s). Emails go out via the cron queue.");
        } elseif ($data['status'] === 'scheduled') {
            flash('success', 'Campaign scheduled for ' . $data['scheduled_at'] . '.');
        } else {
            flash('success', 'Campaign saved as draft.');
        }
        redirect('/dashboard/campaigns');
    }

    public function campaignSend(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $campaign = DB::one('SELECT * FROM campaigns WHERE id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        if (!$campaign) { flash('danger', 'Campaign not found.'); redirect('/dashboard/campaigns'); }
        $count = CampaignService::send((int)$campaign['id']);
        flash('success', "Campaign queued to $count customer(s).");
        redirect('/dashboard/campaigns');
    }

    // ---------- Branding / poster / API keys / settings ----------
    public function branding(): void
    {
        $biz = $this->biz();
        View::render('dashboard/branding', [
            'title' => 'Branding', 'business' => $biz,
            'customBranding' => PlanService::hasFeature((int)$biz['id'], 'custom_branding'),
            // Logo alone is wider than custom branding (20261220h): the
            // starter kit puts it on the counter card, so REVIEWS/GROWTH
            // shops must be able to add one after onboarding too.
            'canUploadLogo' => PlanService::canUploadLogo((int)$biz['id']),
            'isReviewsOnly' => PlanService::planSlug((int)$biz['id']) === 'reviews',
            'locations' => DB::all('SELECT * FROM locations WHERE business_id=? AND is_active=1', [(int)$biz['id']]),
        ], 'layouts/app');
    }

    public function brandingSave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $data = [
            'name' => trim((string)input('name')) ?: $biz['name'],
            'category' => trim((string)input('category')) ?: null,
            'description' => trim((string)input('description')) ?: null,
        ];
        if (PlanService::hasFeature((int)$biz['id'], 'custom_branding')) {
            foreach (['primary_color', 'secondary_color'] as $field) {
                if (preg_match('/^#[0-9a-fA-F]{6}$/', (string)input($field))) $data[$field] = input($field);
            }
            $data['custom_domain'] = trim((string)input('custom_domain')) ?: null;
        }
        if (PlanService::canUploadLogo((int)$biz['id'])) {
            $logo = OnboardingController::handleLogoUpload();
            if ($logo) $data['logo_path'] = $logo;
        }
        $websiteUrl = \App\Services\BusinessSetupService::normalizeWebsiteUrl((string)input('website_url'));
        if ($websiteUrl === false) {
            flash('danger', 'That website address does not look right — use something like https://yourshop.com. Nothing was saved.');
            redirect('/dashboard/branding');
        }
        [$reviewUrl, $placeId] = self::googleFields('/dashboard/branding');
        try {
            $data['google_review_url'] = $reviewUrl;
            $data['avg_order_value'] = max(0, (float)input('avg_order_value', $biz['avg_order_value'] ?? 12));
            $data['referral_bonus_stamps'] = max(0, min(5, int_input('referral_bonus_stamps', 1)));
        } catch (\Throwable $e) {}
        try {
            DB::update('businesses', $data, 'id=?', [(int)$biz['id']]);
        } catch (\Throwable $e) {
            unset($data['google_review_url'], $data['avg_order_value'], $data['referral_bonus_stamps']);
            DB::update('businesses', $data, 'id=?', [(int)$biz['id']]);
        }
        // Separate update: a missing google_place_id column (pre-migration)
        // must not roll back the branding save above.
        try { DB::update('businesses', ['website_url' => $websiteUrl], 'id=?', [(int)$biz['id']]); }
        catch (\Throwable $e) { /* pre-migration 023 */ }
        try { DB::update('businesses', ['google_place_id' => $placeId], 'id=?', [(int)$biz['id']]); }
        catch (\Throwable $e) { /* pre-migration */ }
        AuditService::log('branding.updated', (int)$biz['id']);
        flash('success', 'Branding saved.');
        redirect('/dashboard/branding');
    }

    /** Printable QR poster (print CSS) + generated PDF variant. */
    public function poster(): void
    {
        $biz = $this->biz();
        $locationId = int_input('location_id');
        $location = $locationId
            ? DB::one('SELECT * FROM locations WHERE id=? AND business_id=?', [$locationId, (int)$biz['id']])
            : DB::one('SELECT * FROM locations WHERE business_id=? AND is_active=1 ORDER BY id LIMIT 1', [(int)$biz['id']]);
        $program = LoyaltyService::program((int)$biz['id']);
        OnboardingService::markPosterDownloaded((int)$biz['id']);
        View::render('dashboard/poster', [
            'title' => 'QR poster', 'business' => $biz, 'location' => $location, 'program' => $program,
            'joinUrl' => app_url('j/' . $biz['slug']),
            'design' => \App\Services\CardDesignService::design($biz),
            'qr' => \App\Services\CardDesignService::qrSettings($biz),
            'logoFile' => DesignerController::logoFile($biz),
            'format' => input('format') === 'tent' ? 'tent' : 'a4',
        ], '');
    }

    public function posterPdf(): void
    {
        $biz = $this->biz();
        $program = LoyaltyService::program((int)$biz['id']);
        $format = input('format') === 'tent' ? 'tent' : 'a4';
        OnboardingService::markPosterDownloaded((int)$biz['id']);
        PdfService::downloadBytes(
            ($format === 'tent' ? 'table-tent-' : 'poster-') . $biz['slug'] . '.pdf',
            PdfService::posterPdf($biz, $program, app_url('j/' . $biz['slug']), $format)
        );
    }

    public function apiKeys(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        Middleware::guardFeature($bid, 'api_access', 'REST API access');
        View::render('dashboard/api_keys', [
            'title' => 'API keys & webhooks', 'business' => $biz,
            'keys' => DB::all('SELECT * FROM api_keys WHERE business_id=? ORDER BY id DESC', [$bid]),
            'webhooks' => DB::all('SELECT * FROM webhooks WHERE business_id=? ORDER BY id DESC', [$bid]),
            'newKey' => $_SESSION['new_api_key'] ?? null,
        ], 'layouts/app');
        unset($_SESSION['new_api_key']);
    }

    public function apiKeyCreate(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        Middleware::guardFeature((int)$biz['id'], 'api_access', 'REST API access');
        $raw = 'ls_live_' . bin2hex(random_bytes(24));
        $scopes = ApiKeyService::parseScopes((array)($_POST['scopes'] ?? []));
        if (!$scopes) $scopes = ['analytics']; // safest useful default
        $row = [
            'business_id' => (int)$biz['id'],
            'name' => trim((string)input('name')) ?: 'API key',
            'key_hash' => hash('sha256', $raw),
            'key_prefix' => substr($raw, 0, 12),
        ];
        if (ApiKeyService::hasScopesColumn()) $row['scopes'] = implode(',', $scopes);
        DB::insert('api_keys', $row);
        $_SESSION['new_api_key'] = $raw; // shown once
        AuditService::log('api_key.created', (int)$biz['id'], null, null, ['scopes' => $scopes]);
        flash('success', 'API key created. Copy it now — it will not be shown again.');
        redirect('/dashboard/api-keys');
    }

    public function apiKeyRevoke(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        DB::update('api_keys', ['is_active' => 0], 'id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        flash('success', 'API key revoked.');
        redirect('/dashboard/api-keys');
    }

    public function webhookCreate(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        Middleware::guardFeature((int)$biz['id'], 'api_access', 'Webhooks');
        $url = trim((string)input('url'));
        if (!filter_var($url, FILTER_VALIDATE_URL)) { flash('danger', 'Enter a valid webhook URL.'); redirect('/dashboard/api-keys'); }
        // The shared allowlist (WebhookService::EVENTS), so the checkboxes,
        // the API and the docs can't offer different events. Nothing ticked
        // still means the historical stamp/reward pair.
        $events = \App\Services\WebhookService::normalizeEvents((array)($_POST['events'] ?? []));
        DB::insert('webhooks', [
            'business_id' => (int)$biz['id'], 'url' => $url,
            'secret' => 'whsec_' . bin2hex(random_bytes(16)),
            'events' => implode(',', $events),
        ]);
        flash('success', 'Webhook added.');
        redirect('/dashboard/api-keys');
    }

    public function webhookDelete(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        DB::query('DELETE FROM webhooks WHERE id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        flash('success', 'Webhook deleted.');
        redirect('/dashboard/api-keys');
    }

    public function settings(): void
    {
        $biz = $this->biz();
        View::render('dashboard/settings', [
            'title' => 'Settings', 'business' => $biz, 'user' => Auth::user(),
            'totpSecret' => $_SESSION['pending_totp_secret'] ?? null,
        ], 'layouts/app');
    }

    public function settingsSave(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        $user = Auth::user();
        $data = ['name' => trim((string)input('name')) ?: $user['name'], 'phone' => trim((string)input('phone')) ?: null];
        if (input('password')) {
            if (strlen((string)input('password')) < 8) { flash('danger', 'Password must be at least 8 characters.'); redirect('/dashboard/settings'); }
            $data['password_hash'] = Auth::hashPassword((string)input('password'));
        }
        DB::update('users', $data, 'id=?', [(int)$user['id']]);
        DB::update('businesses', ['timezone' => trim((string)input('timezone')) ?: $biz['timezone']], 'id=?', [(int)$biz['id']]);
        flash('success', 'Settings saved.');
        redirect('/dashboard/settings');
    }

    public function totpSetup(): void
    {
        Csrf::guard();
        Middleware::requireOwner();
        $_SESSION['pending_totp_secret'] = TotpService::generateSecret();
        redirect('/dashboard/settings');
    }

    public function totpEnable(): void
    {
        Csrf::guard();
        Middleware::requireOwner();
        $secret = $_SESSION['pending_totp_secret'] ?? '';
        if (!$secret || !TotpService::verify($secret, (string)input('code'))) {
            flash('danger', 'Invalid code. Check your authenticator app and try again.');
            redirect('/dashboard/settings');
        }
        DB::update('users', ['totp_secret' => $secret, 'totp_enabled' => 1], 'id=?', [(int)Auth::user()['id']]);
        unset($_SESSION['pending_totp_secret']);
        flash('success', 'Two-factor authentication enabled.');
        redirect('/dashboard/settings');
    }

    public function totpDisable(): void
    {
        Csrf::guard();
        Middleware::requireOwner();
        DB::update('users', ['totp_secret' => null, 'totp_enabled' => 0], 'id=?', [(int)Auth::user()['id']]);
        flash('success', 'Two-factor authentication disabled.');
        redirect('/dashboard/settings');
    }

    // ---------- Support tickets (owner side) ----------
    public function tickets(): void
    {
        $biz = $this->biz();
        $priority = PlanService::hasFeature((int)$biz['id'], 'priority_support');
        $status = in_array(input('status'), ['open', 'pending', 'closed'], true) ? input('status') : '';
        $category = isset(SupportTicketService::CATEGORIES[(string)input('category')]) ? (string)input('category') : '';
        $where = 'business_id=?'; $params = [(int)$biz['id']];
        if ($status !== '') { $where .= ' AND status=?'; $params[] = $status; }
        if ($category !== '') {
            try {
                $tickets = DB::all("SELECT * FROM support_tickets WHERE $where AND category=? ORDER BY id DESC", [...$params, $category]);
            } catch (\Throwable $e) { $tickets = []; } // pre-migration 020: no categories yet
        } else {
            $tickets = DB::all("SELECT * FROM support_tickets WHERE $where ORDER BY id DESC", $params);
        }
        View::render('dashboard/tickets', [
            'title' => 'Support', 'business' => $biz, 'prioritySupport' => $priority,
            'tickets' => $tickets, 'status' => $status, 'category' => $category,
            'categories' => SupportTicketService::CATEGORIES,
        ], 'layouts/app');
    }

    public function ticketCreate(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        $priority = PlanService::hasFeature((int)$biz['id'], 'priority_support') ? 'high' : 'normal';
        $data = [
            'business_id' => (int)$biz['id'],
            'user_id' => (int)Auth::user()['id'],
            'subject' => trim((string)input('subject')) ?: 'Support request',
            'body' => trim((string)input('body')),
            'priority' => $priority,
            'status' => 'open',
        ];
        $category = SupportTicketService::validCategory((string)input('category'));
        try {
            $id = DB::insert('support_tickets', $data + ['category' => $category]);
        } catch (\Throwable $e) {
            $id = DB::insert('support_tickets', $data); // pre-migration 020
        }
        $ticket = DB::one('SELECT * FROM support_tickets WHERE id=?', [$id]) ?: ($data + ['id' => $id, 'category' => $category]);
        try { SupportTicketService::notifyNewTicket($ticket, $biz, (string)Auth::user()['email']); } catch (\Throwable $e) {}
        DB::insert('ticket_messages', ['ticket_id' => $id, 'user_id' => (int)Auth::user()['id'], 'body' => trim((string)input('body'))]);
        flash('success', 'Ticket ' . SupportTicketService::number($ticket) . ' opened' . ($priority === 'high' ? ' with PREMIUM priority' : '') . '. We will reply by email.');
        redirect('/dashboard/support');
    }

    public function ticketReply(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz();
        $ticket = DB::one('SELECT * FROM support_tickets WHERE id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        if (!$ticket) { flash('danger', 'Ticket not found.'); redirect('/dashboard/support'); }
        DB::insert('ticket_messages', ['ticket_id' => (int)$ticket['id'], 'user_id' => (int)Auth::user()['id'], 'body' => trim((string)input('body'))]);
        DB::update('support_tickets', ['status' => 'open'], 'id=?', [(int)$ticket['id']]);
        flash('success', 'Reply sent.');
        redirect('/dashboard/support');
    }

    public function ticketView(array $params): void
    {
        $biz = $this->biz();
        $ticket = DB::one('SELECT * FROM support_tickets WHERE id=? AND business_id=?', [(int)$params['id'], (int)$biz['id']]);
        if (!$ticket) { Middleware::notFound('Ticket not found.'); return; }
        View::render('dashboard/ticket_view', [
            'title' => 'Ticket ' . SupportTicketService::number($ticket), 'business' => $biz, 'ticket' => $ticket,
            'messages' => DB::all('SELECT tm.*, u.name FROM ticket_messages tm JOIN users u ON u.id=tm.user_id WHERE tm.ticket_id=? AND tm.is_internal=0 ORDER BY tm.id', [(int)$ticket['id']]),
        ], 'layouts/app');
    }
    /**
     * Validate the Google review link + Place ID from a form. A non-empty
     * link that is not a Google link stops the whole save with a clear
     * error, so a typo can never silently replace a working link.
     * Returns [?string $url, ?string $placeId].
     */
    private static function googleFields(string $backTo): array
    {
        $urlInput = trim((string)input('google_review_url'));
        $url = $urlInput === '' ? null : ReviewService::validateReviewUrl($urlInput);
        if ($urlInput !== '' && $url === null) {
            flash('danger', 'That Google review link does not look like a Google link (g.page, google.com/maps or maps.app.goo.gl), so nothing was saved. Copy the review link from your Google Business Profile and try again.');
            redirect($backTo);
        }
        $placeId = trim((string)input('google_place_id')) ?: null;
        if ($placeId !== null && !preg_match('/^[A-Za-z0-9_\-]{5,255}$/', $placeId)) {
            flash('danger', 'That Google Place ID does not look right — it is a short code like ChIJ… with no spaces or web address in it. Nothing was saved.');
            redirect($backTo);
        }
        return [$url, $placeId];
    }
}
