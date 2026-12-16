<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\CrmService;
use App\Services\ReferralService;
use App\Services\UpgradePromptService;

/** Super-admin growth tools: niche pages, sales CRM, case studies, prompt funnel. */
class AdminGrowthController
{
    private function guard(): array { return Middleware::requireRole(['super_admin']); }

    // ---------- Niche landing pages ----------
    public function nichePages(): void
    {
        $this->guard();
        View::render('admin/niche_pages', [
            'title' => 'Niche landing pages',
            'pages' => DB::all('SELECT * FROM niche_pages ORDER BY sort_order, title'),
            'edit' => int_input('edit') ? DB::one('SELECT * FROM niche_pages WHERE id=?', [int_input('edit')]) : null,
        ], 'layouts/admin');
    }

    public function nicheSave(): void
    {
        Csrf::guard();
        $this->guard();
        $slug = slugify((string)input('slug') ?: (string)input('title'));
        $data = [
            'slug' => $slug,
            'title' => trim((string)input('title')) ?: 'Loyalty cards',
            'headline' => trim((string)input('headline')) ?: 'Grow repeat visits',
            'subheadline' => trim((string)input('subheadline')) ?: null,
            'copy_html' => (string)input('copy_html'),
            'image_url' => trim((string)input('image_url')) ?: null,
            'testimonial_name' => trim((string)input('testimonial_name')) ?: null,
            'testimonial_business' => trim((string)input('testimonial_business')) ?: null,
            'testimonial_quote' => trim((string)input('testimonial_quote')) ?: null,
            'cta_text' => trim((string)input('cta_text')) ?: 'Start your free trial',
            'is_active' => input('is_active') ? 1 : 0,
            'sort_order' => int_input('sort_order', 0),
        ];
        $id = int_input('id');
        try {
            if ($id) DB::update('niche_pages', $data, 'id=?', [$id]);
            else DB::insert('niche_pages', $data);
            flash('success', 'Niche page saved: /for/' . $slug);
        } catch (\Throwable $e) {
            flash('danger', 'Could not save — that slug may already exist.');
        }
        redirect('/admin/niche-pages');
    }

    public function nicheDelete(array $params): void
    {
        Csrf::guard();
        $this->guard();
        DB::query('DELETE FROM niche_pages WHERE id=?', [(int)$params['id']]);
        flash('success', 'Niche page deleted.');
        redirect('/admin/niche-pages');
    }

    // ---------- Sales CRM ----------
    public function crm(): void
    {
        $this->guard();
        $status = (string)input('status', '');
        $q = trim((string)input('q'));
        $where = '1=1';
        $params = [];
        if (in_array($status, CrmService::STATUSES, true)) { $where .= ' AND l.status=?'; $params[] = $status; }
        if ($q !== '') {
            $where .= ' AND (l.name LIKE ? OR l.business_name LIKE ? OR l.email LIKE ?)';
            $like = '%' . $q . '%';
            $params = array_merge($params, [$like, $like, $like]);
        }
        View::render('admin/crm', [
            'title' => 'Sales CRM',
            'leads' => DB::all(
                "SELECT l.*, b.name AS linked_business, u.name AS assignee_name
                 FROM crm_leads l
                 LEFT JOIN businesses b ON b.id=l.business_id
                 LEFT JOIN users u ON u.id=l.assigned_to
                 WHERE $where ORDER BY l.next_follow_up_at IS NULL, l.next_follow_up_at, l.id DESC LIMIT 200",
                $params
            ),
            'status' => $status, 'q' => $q,
            'statuses' => CrmService::STATUSES,
            'reports' => CrmService::reports(),
            'admins' => DB::all("SELECT u.id, u.name FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='super_admin'"),
        ], 'layouts/admin');
    }

    public function crmCreate(): void
    {
        Csrf::guard();
        $this->guard();
        $id = CrmService::upsertLead([
            'name' => trim((string)input('name')) ?: 'Unknown',
            'business_name' => trim((string)input('business_name')) ?: null,
            'email' => trim((string)input('email')) ?: null,
            'phone' => trim((string)input('phone')) ?: null,
            'source' => 'manual',
            'status' => (string)input('status', 'lead'),
            'notes' => trim((string)input('notes')) ?: null,
        ]);
        flash('success', $id ? 'Lead saved.' : 'Could not save lead (duplicate email?).');
        redirect('/admin/crm');
    }

    public function crmView(array $params): void
    {
        $this->guard();
        $lead = DB::one(
            'SELECT l.*, b.name AS linked_business, b.slug AS linked_slug
             FROM crm_leads l LEFT JOIN businesses b ON b.id=l.business_id WHERE l.id=?',
            [(int)$params['id']]
        );
        if (!$lead) { http_response_code(404); echo 'Lead not found.'; return; }
        View::render('admin/crm_lead', [
            'title' => 'Lead — ' . $lead['name'],
            'lead' => $lead,
            'notes' => DB::all(
                'SELECT n.*, u.name AS user_name FROM crm_lead_notes n
                 LEFT JOIN users u ON u.id=n.user_id WHERE n.lead_id=? ORDER BY n.id DESC',
                [(int)$lead['id']]
            ),
            'statuses' => CrmService::STATUSES,
            'admins' => DB::all("SELECT u.id, u.name FROM users u JOIN roles r ON r.id=u.role_id WHERE r.slug='super_admin'"),
        ], 'layouts/admin');
    }

    public function crmUpdate(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $status = (string)input('status', 'lead');
        if (!in_array($status, CrmService::STATUSES, true)) $status = 'lead';
        DB::update('crm_leads', [
            'status' => $status,
            'assigned_to' => int_input('assigned_to') ?: null,
            'next_follow_up_at' => input('next_follow_up_at')
                ? date('Y-m-d H:i:s', strtotime((string)input('next_follow_up_at'))) : null,
            'phone' => trim((string)input('phone')) ?: null,
            'business_name' => trim((string)input('business_name')) ?: null,
        ], 'id=?', [(int)$params['id']]);
        flash('success', 'Lead updated.');
        redirect('/admin/crm/' . (int)$params['id']);
    }

    public function crmNote(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $note = trim((string)input('note'));
        if ($note !== '') {
            DB::insert('crm_lead_notes', [
                'lead_id' => (int)$params['id'],
                'user_id' => (int)Auth::user()['id'],
                'note' => $note,
            ]);
        }
        redirect('/admin/crm/' . (int)$params['id']);
    }

    public function crmDelete(array $params): void
    {
        Csrf::guard();
        $this->guard();
        DB::query('DELETE FROM crm_leads WHERE id=?', [(int)$params['id']]);
        flash('success', 'Lead deleted.');
        redirect('/admin/crm');
    }

    // ---------- Case studies moderation ----------
    public function caseStudies(): void
    {
        $this->guard();
        View::render('admin/case_studies', [
            'title' => 'Case studies',
            'studies' => DB::all(
                "SELECT cs.*, b.name AS business_name FROM case_studies cs
                 JOIN businesses b ON b.id=cs.business_id ORDER BY cs.id DESC"
            ),
        ], 'layouts/admin');
    }

    public function caseStudyModerate(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $action = (string)input('action');
        if ($action === 'approve') {
            DB::update('case_studies', [
                'status' => 'published', 'admin_approved_at' => date('Y-m-d H:i:s'),
            ], 'id=?', [(int)$params['id']]);
            flash('success', 'Case study published — it now appears as a testimonial.');
        } elseif ($action === 'reject') {
            DB::update('case_studies', ['status' => 'rejected'], 'id=?', [(int)$params['id']]);
            flash('success', 'Case study rejected.');
        } elseif ($action === 'unpublish') {
            DB::update('case_studies', ['status' => 'pending'], 'id=?', [(int)$params['id']]);
            flash('success', 'Case study unpublished.');
        }
        AuditService::log('case_study.' . $action, null, 'case_study', (int)$params['id']);
        redirect('/admin/case-studies');
    }

    // ---------- Upgrade prompt funnel ----------
    public function promptFunnel(): void
    {
        $this->guard();
        View::render('admin/prompt_funnel', [
            'title' => 'Upgrade prompt funnel',
            'funnel' => UpgradePromptService::funnel(),
            'labels' => UpgradePromptService::FEATURE_LABEL,
        ], 'layouts/admin');
    }

    // ---------- Referral bonuses (build 20261213g) ----------
    public function referrals(): void
    {
        $this->guard();
        $ledger = [];
        $applications = [];
        $totals = ['pending' => 0, 'earned_months' => 0, 'remaining' => 0, 'applied_months' => 0];
        try {
            $ledger = DB::all(
                "SELECT l.*, b.name AS beneficiary_name, r.name AS referrer_name,
                        f.name AS referred_name, f.created_at AS referred_signup_at
                 FROM referral_bonus_ledger l
                 JOIN businesses b ON b.id=l.business_id
                 LEFT JOIN businesses r ON r.id=l.referrer_business_id
                 JOIN businesses f ON f.id=l.referred_business_id
                 ORDER BY l.created_at DESC, l.id DESC LIMIT 500"
            );
            $applications = DB::all(
                'SELECT a.*, b.name AS business_name
                 FROM referral_credit_applications a
                 JOIN businesses b ON b.id=a.business_id
                 ORDER BY a.created_at DESC, a.id DESC LIMIT 200'
            );
            foreach ($ledger as $row) {
                if ($row['status'] === 'pending-payment') $totals['pending']++;
                if (in_array($row['status'], ['earned', 'applying', 'applied'], true)) {
                    $totals['earned_months'] += (int)$row['months_total'];
                }
                if (in_array($row['status'], ['earned', 'applying'], true)) {
                    $totals['remaining'] += (int)$row['months_remaining'];
                }
            }
            foreach ($applications as $app) $totals['applied_months'] += (int)$app['months_applied'];
        } catch (\Throwable $e) { /* pre-migration-006 */ }
        View::render('admin/referrals', [
            'title' => 'Referral bonuses',
            'ledger' => $ledger, 'applications' => $applications, 'totals' => $totals,
        ], 'layouts/admin');
    }

    public function referralAdjust(array $params): void
    {
        Csrf::guard();
        $admin = $this->guard();
        $delta = int_input('delta_months');
        $note = trim((string)input('note')) ?: 'manual adjustment';
        if ($delta === 0 || abs($delta) > 24) {
            flash('danger', 'Enter a non-zero adjustment between -24 and +24 months.');
            redirect('/admin/referrals');
        }
        $row = ReferralService::adminAdjust((int)$params['id'], $delta, $note, (int)$admin['id']);
        flash($row ? 'success' : 'danger',
            $row ? 'Bonus adjusted: ' . $row['months_remaining'] . ' month(s) remaining (' . $row['status'] . ').'
                 : 'Bonus row not found.');
        redirect('/admin/referrals');
    }

    public function referralRevoke(array $params): void
    {
        Csrf::guard();
        $admin = $this->guard();
        $row = ReferralService::adminRevoke((int)$params['id'],
            trim((string)input('note')) ?: 'revoked by admin', (int)$admin['id']);
        flash($row ? 'success' : 'danger', $row ? 'Bonus revoked.' : 'Bonus row not found.');
        redirect('/admin/referrals');
    }

    /** Apply one free month now (same path cron uses at renewal). */
    public function referralApply(array $params): void
    {
        Csrf::guard();
        $this->guard();
        $ledger = DB::one('SELECT * FROM referral_bonus_ledger WHERE id=?', [(int)$params['id']]);
        if (!$ledger) { flash('danger', 'Bonus row not found.'); redirect('/admin/referrals'); }
        $app = ReferralService::applyBonusMonth((int)$ledger['business_id'], null, 'admin');
        flash($app ? 'success' : 'warning',
            $app ? 'Applied 1 free month — $0 invoice #' . $app['invoice_id'] . ' created, period extended.'
                 : 'Nothing applied (no balance, inactive subscription, or this period already credited).');
        redirect('/admin/referrals');
    }
}
