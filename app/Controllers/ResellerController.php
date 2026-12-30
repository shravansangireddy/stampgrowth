<?php
namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\MailService;

/**
 * Reseller / partner program (build 20261229a).
 *
 * TapFive's structural advantage over StampGrowth isn't the hardware — it's
 * the distribution. They have a field-sales reseller kit with route maps,
 * demo hardware, handoff QR codes, and a recurring commission. StampGrowth
 * has a consumer referral (6 months free), which is a different thing:
 * it rewards a customer for telling a mate, not a channel for finding
 * merchants who would never search for "digital loyalty card" on Google.
 *
 * This controller backs the public application form at /reseller-program
 * and the apply submit. Approval is a human decision — there's no
 * "create account, get kit" automation yet, and the page says so plainly.
 * Once approved, the reseller's referral code works through the existing
 * ReferralService: 6 months free per paid conversion, the same credit
 * mechanics as a customer referral, so there's no new billing surface.
 */
class ResellerController
{
    /** The public marketing page. */
    public function index(): void
    {
        View::render('marketing/reseller_program', [
            'title' => 'Partner with StampGrowth — Reseller Program',
            'metaDescription' => 'Earn recurring revenue introducing StampGrowth digital loyalty and Google review tools to local businesses in your area. Apply to become a reseller.',
        ], 'layouts/main');
    }

    /** The application form. GET shows it, POST stores it. */
    public function apply(): void
    {
        $utm = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $key) {
            $v = trim((string)($_GET[$key] ?? ''));
            if ($v !== '') $utm[$key] = self::clip($v, 100);
        }
        View::render('marketing/reseller_apply', [
            'title' => 'Apply — StampGrowth Reseller Program',
            'metaDescription' => 'Apply to join the StampGrowth reseller program.',
            'utm' => $utm,
            'errors' => [],
            'input' => [],
        ], 'layouts/main');
    }

    /** Process the application. */
    public function applySubmit(): void
    {
        Csrf::guard();

        $input = [
            'contact_name' => trim((string)input('contact_name')),
            'contact_email' => trim((string)input('contact_email')),
            'contact_phone' => trim((string)input('contact_phone')),
            'company_name' => trim((string)input('company_name')),
            'website_url' => trim((string)input('website_url')),
            'territory' => trim((string)input('territory')),
            'verticals' => trim((string)input('verticals')),
            'current_book' => (int)input('current_book'),
            'reason' => trim((string)input('reason')),
        ];
        $errors = [];

        if ($input['contact_name'] === '') $errors[] = 'Your name is required.';
        if ($input['contact_email'] === '') $errors[] = 'Email is required.';
        elseif (!filter_var($input['contact_email'], FILTER_VALIDATE_EMAIL)) $errors[] = 'That email doesn\'t look right.';
        if ($input['territory'] === '') $errors[] = 'Tell us the area you\'d cover.';
        if ($input['reason'] === '') $errors[] = 'Tell us why you\'d be a good partner.';
        if ($input['current_book'] < 0 || $input['current_book'] > 99999) $input['current_book'] = 0;

        if ($input['website_url'] !== '') {
            if (!preg_match('#\Ahttps?://#i', $input['website_url'])) {
                $input['website_url'] = 'https://' . $input['website_url'];
            }
            if (!filter_var($input['website_url'], FILTER_VALIDATE_URL)) {
                $errors[] = 'That website URL doesn\'t look right.';
            }
        }

        if ($errors) {
            View::render('marketing/reseller_apply', [
                'title' => 'Apply — StampGrowth Reseller Program',
                'metaDescription' => 'Apply to join the StampGrowth reseller program.',
                'utm' => [],
                'errors' => $errors,
                'input' => $input,
            ], 'layouts/main');
            return;
        }

        $utm = [];
        foreach (['utm_source', 'utm_medium', 'utm_campaign'] as $key) {
            $v = trim((string)($_POST[$key] ?? ''));
            if ($v !== '') $utm[$key] = self::clip($v, 100);
        }

        try {
            $id = DB::insert('reseller_applications', array_merge($input, $utm, ['status' => 'new']));
        } catch (\Throwable $e) {
            error_log('reseller application failed: ' . $e->getMessage());
            flash('danger', 'Something went wrong on our side. Please try again, or email partners@stampgrowth.com directly.');
            redirect('/reseller-program/apply');
        }

        AuditService::log('reseller.application_submitted', null, 'reseller_application', (int)$id);

        // Notify the operator.
        try {
            $to = \App\Core\Env::get('CONTACT_EMAIL', '');
            if ($to !== '') {
                MailService::queue(
                    $to,
                    'New reseller application: ' . $input['contact_name'] . ($input['company_name'] ? ' (' . $input['company_name'] . ')' : ''),
                    "New reseller application #{$id}\n\nName: {$input['contact_name']}\nEmail: {$input['contact_email']}\nPhone: {$input['contact_phone']}\nCompany: {$input['company_name']}\nWebsite: {$input['website_url']}\nTerritory: {$input['territory']}\nVerticals: {$input['verticals']}\nCurrent book: {$input['current_book']}\n\nReason:\n{$input['reason']}"
                );
            }
        } catch (\Throwable $e) {
            // The application is stored; a failed notification email is our problem, not theirs.
        }

        View::render('marketing/reseller_applied', [
            'title' => 'Application received — StampGrowth Reseller Program',
            'metaDescription' => 'Thank you for applying.',
            'input' => $input,
        ], 'layouts/main');
    }

    // ------------------------------------------------------------------
    // Super Admin
    // ------------------------------------------------------------------

    public function adminIndex(): void
    {
        Middleware::requireRole(['super_admin']);
        $status = trim((string)input('status', ''));
        $where = '1=1'; $params = [];
        if ($status !== '' && in_array($status, ['new','reviewing','accepted','rejected','inactive'], true)) {
            $where .= ' AND status=?'; $params[] = $status;
        }
        $rows = DB::all(
            "SELECT r.*, u.name AS reviewer_name FROM reseller_applications r
             LEFT JOIN users u ON u.id=r.reviewed_by ORDER BY r.id DESC LIMIT 200", $params);
        View::render('admin/resellers', [
            'title' => 'Reseller applications',
            'rows' => $rows,
            'status' => $status,
        ], 'layouts/admin');
    }

    public function adminView(array $params): void
    {
        Middleware::requireRole(['super_admin']);
        $id = (int)$params['id'];
        $row = DB::one(
            'SELECT r.*, u.name AS reviewer_name FROM reseller_applications r
             LEFT JOIN users u ON u.id=r.reviewed_by WHERE r.id=?', [$id]);
        if (!$row) { flash('warning', 'Application not found.'); redirect('/admin/resellers'); }
        View::render('admin/reseller_view', [
            'title' => 'Reseller application #' . $id,
            'row' => $row,
        ], 'layouts/admin');
    }

    public function adminUpdate(array $params): void
    {
        Csrf::guard();
        Middleware::requireRole(['super_admin']);
        $id = (int)$params['id'];
        $status = trim((string)input('status'));
        if (!in_array($status, ['new','reviewing','accepted','rejected','inactive'], true)) {
            flash('warning', 'Invalid status.');
            redirect('/admin/resellers/' . $id);
        }
        DB::update('reseller_applications', [
            'status' => $status,
            'admin_notes' => trim((string)input('admin_notes')) ?: null,
            'reviewed_by' => (int)(\App\Core\Auth::user()['id'] ?? 0),
            'reviewed_at' => date('Y-m-d H:i:s'),
            'referral_code' => trim((string)input('referral_code')) ?: null,
        ], 'id=?', [$id]);
        AuditService::log('reseller.application_updated', null, 'reseller_application', $id, ['status' => $status]);
        flash('success', 'Application updated.');
        redirect('/admin/resellers/' . $id);
    }

    private static function clip(string $text, int $max): string
    {
        if (function_exists('mb_strlen')) {
            return mb_strlen($text) <= $max ? $text : mb_substr($text, 0, $max);
        }
        return strlen($text) <= $max ? $text : substr($text, 0, $max);
    }
}
