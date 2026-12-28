<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\PlanService;
use App\Services\SiteAuditService;

/**
 * Website Site Audit dashboard (build 20261227a).
 *
 * Subscribed members only, enabled per business by Super Admin
 * (Kalyani, 2026-12-27; default off, migration 022). Access needs
 * BOTH trialing/active subscription AND site_audit_enabled=1. The
 * locked page distinguishes the reason: not subscribed gets the
 * upgrade path; subscribed but not enabled gets "ask us to switch
 * it on" with a contact link and no upgrade push. Writes are refused
 * server-side here, in PlanAccessService and again in the service.
 * Super admin gets a read-only view across businesses.
 */
class SiteAuditController
{
    public function index(): void
    {
        $user = Middleware::requireLogin();
        if (($user['role_slug'] ?? '') === 'super_admin') {
            $sites = [];
            try {
                $sites = DB::all(
                    'SELECT s.*, b.name AS business_name,
                            (SELECT r.score FROM site_audit_runs r WHERE r.site_id=s.id AND r.status=\'completed\' ORDER BY r.id DESC LIMIT 1) AS last_score,
                            (SELECT r.status FROM site_audit_runs r WHERE r.site_id=s.id ORDER BY r.id DESC LIMIT 1) AS last_status,
                            (SELECT r.created_at FROM site_audit_runs r WHERE r.site_id=s.id ORDER BY r.id DESC LIMIT 1) AS last_run_at
                     FROM site_audit_sites s JOIN businesses b ON b.id=s.business_id ORDER BY s.id DESC LIMIT 100'
                );
            } catch (\Throwable $e) { /* pre-migration: empty admin view */ }
            View::render('dashboard/site_audit', [
                'title' => 'Site Audit', 'business' => null, 'adminView' => true,
                'locked' => false, 'sites' => $sites, 'run' => null, 'issues' => [], 'pages' => [],
            ], 'layouts/app');
            return;
        }

        $biz = Middleware::requireOwner();
        $bid = (int)$biz['id'];
        $access = $this->access($bid);
        if ($access !== 'allowed') {
            View::render('dashboard/site_audit', [
                'title' => 'Site Audit', 'business' => $biz, 'adminView' => false,
                'locked' => true, 'lockReason' => $access,
                'sites' => [], 'run' => null, 'issues' => [], 'pages' => [],
                'subscription' => PlanService::subscription($bid),
            ], 'layouts/app');
            return;
        }

        $run = null; $issues = []; $pages = [];
        $runId = (int)($_GET['run'] ?? 0);
        if ($runId > 0) {
            $run = SiteAuditService::runFor($bid, $runId);
            if ($run) {
                $issues = SiteAuditService::issuesFor($bid, $runId);
                $pages = SiteAuditService::pagesFor($bid, $runId);
            }
        }
        View::render('dashboard/site_audit', [
            'title' => 'Site Audit', 'business' => $biz, 'adminView' => false,
            'locked' => false, 'sites' => SiteAuditService::sitesFor($bid),
            'run' => $run, 'issues' => $issues, 'pages' => $pages,
            'rate' => SiteAuditService::runRateState($bid),
        ], 'layouts/app');
    }

    public function addSite(): void
    {
        Csrf::guard();
        $biz = $this->memberBusiness();
        $bid = (int)$biz['id'];
        $url = SiteAuditService::normalizeUrl((string)input('url'));
        if ($url === null || SiteAuditService::fetchableIp($url) === null) {
            flash('danger', 'Enter a public website address, like https://yourshop.com. Private or internal addresses cannot be audited.');
            redirect('/dashboard/site-audit');
        }
        $count = (int)DB::scalar('SELECT COUNT(*) FROM site_audit_sites WHERE business_id=?', [$bid]);
        if ($count >= SiteAuditService::MAX_SITES_PER_BUSINESS) {
            flash('warning', 'You can audit up to ' . SiteAuditService::MAX_SITES_PER_BUSINESS . ' websites. Remove one before adding another.');
            redirect('/dashboard/site-audit');
        }
        $existing = DB::one('SELECT id FROM site_audit_sites WHERE business_id=? AND url=?', [$bid, $url]);
        if ($existing) {
            flash('info', 'That website is already on your list.');
            redirect('/dashboard/site-audit');
        }
        DB::insert('site_audit_sites', [
            'business_id' => $bid, 'url' => $url,
            'host' => strtolower((string)parse_url($url, PHP_URL_HOST)),
            'created_by' => (int)Auth::user()['id'],
        ]);
        flash('success', 'Website added. Run an audit whenever you are ready.');
        redirect('/dashboard/site-audit');
    }

    public function deleteSite(array $params): void
    {
        Csrf::guard();
        $biz = $this->memberBusiness();
        DB::query('DELETE FROM site_audit_sites WHERE id=? AND business_id=?',
            [(int)$params['id'], (int)$biz['id']]);
        flash('success', 'Website removed, with its audit history.');
        redirect('/dashboard/site-audit');
    }

    public function run(array $params): void
    {
        Csrf::guard();
        $biz = $this->memberBusiness();
        $bid = (int)$biz['id'];
        $limit = SiteAuditService::rateLimitError(SiteAuditService::runRateState($bid));
        if ($limit !== null) {
            flash('warning', $limit);
            redirect('/dashboard/site-audit');
        }
        // Bounded synchronous crawl (25 pages max). Give it room on
        // shared hosting; the run row records running/completed/failed.
        @set_time_limit(180);
        $result = SiteAuditService::runAudit($bid, (int)$params['id']);
        if ($result['status'] === 'completed') {
            flash('success', 'Audit finished — health score ' . (int)$result['score'] . ' out of 100.');
            redirect('/dashboard/site-audit?run=' . (int)$result['run_id']);
        }
        flash('danger', (string)$result['error']);
        redirect($result['run_id'] > 0
            ? '/dashboard/site-audit?run=' . (int)$result['run_id']
            : '/dashboard/site-audit');
    }

    /** Owner business, or the locked page flow with the right reason. */
    private function memberBusiness(): array
    {
        $biz = Middleware::requireOwner();
        $access = $this->access((int)$biz['id']);
        if ($access !== 'allowed') {
            flash('warning', $access === 'not_enabled'
                ? "Site Audit isn't enabled for your business yet. Contact support and ask us to switch it on."
                : 'Site Audit is available to subscribed members. Start or resume a plan to use it.');
            redirect('/dashboard/site-audit');
        }
        return $biz;
    }

    /** 'allowed' | 'not_subscribed' | 'not_enabled'; fail closed. */
    private function access(int $businessId): string
    {
        try {
            if (!PlanService::hasFeature($businessId, 'site_audit')) return 'not_subscribed';
            return SiteAuditService::accessForBusiness($businessId);
        } catch (\Throwable $e) {
            return 'not_subscribed'; // a DB hiccup must not open the tool
        }
    }
}
