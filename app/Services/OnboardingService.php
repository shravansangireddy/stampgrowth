<?php
namespace App\Services;

use App\Core\DB;

/**
 * Onboarding checklist (auto-detected items + progress) and the
 * day 0/1/3/7/12/14 email drip.
 *
 * Drip logic: rows are scheduled when the business is created. Cron sends
 * due rows via the email queue. Remaining rows are cancelled once the
 * business pays (subscription active) — paid customers don't need trial
 * nudges — and skipped once the checklist is 100% complete (except the
 * day-12/14 trial-ending reminders, which still send while trialing).
 */
class OnboardingService
{
    public const DRIP_DAYS = [0, 1, 3, 7, 12, 14];

    public static function ensureChecklist(int $businessId): void
    {
        try {
            DB::query('INSERT IGNORE INTO onboarding_checklist (business_id) VALUES (?)', [$businessId]);
        } catch (\Throwable $e) { /* pre-migration */ }
    }

    /** Checklist items with done flags + overall percent. */
    public static function checklist(array $business): array
    {
        $bid = (int)$business['id'];
        self::ensureChecklist($bid);
        $row = null;
        try { $row = DB::one('SELECT * FROM onboarding_checklist WHERE business_id=?', [$bid]); } catch (\Throwable $e) {}
        $customers = (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=?', [$bid]);
        $hasCard = false;
        try {
            $sub = PlanService::subscription($bid);
            $hasCard = TrialBillingService::hasPaymentMethod($sub);
        } catch (\Throwable $e) { /* pre-migration */ }
        $items = [
            ['key' => 'payment', 'label' => 'Add payment method (charged only after trial)',
             'href' => '/dashboard/billing/payment-method', 'done' => $hasCard],
            ['key' => 'logo', 'label' => 'Upload your logo', 'href' => '/dashboard/branding',
             'done' => !empty($business['logo_path'])],
            ['key' => 'location', 'label' => 'Add your first location', 'href' => '/dashboard/locations',
             'done' => (int)DB::scalar('SELECT COUNT(*) FROM locations WHERE business_id=? AND is_active=1', [$bid]) > 0],
            ['key' => 'program', 'label' => 'Create your loyalty program', 'href' => '/dashboard/programs',
             'done' => (int)DB::scalar('SELECT COUNT(*) FROM loyalty_programs WHERE business_id=? AND is_active=1', [$bid]) > 0],
            ['key' => 'poster', 'label' => 'Print your QR poster', 'href' => '/dashboard/poster',
             'done' => !empty($row['poster_downloaded_at']) || !empty($business['poster_downloaded_at'])],
            ['key' => 'customers', 'label' => 'Get your first 10 customers (' . min($customers, 10) . '/10)', 'href' => '/dashboard/customers',
             'done' => $customers >= 10],
        ];
        $done = count(array_filter($items, fn($i) => $i['done']));
        $percent = (int)round(100 * $done / count($items));
        if ($percent === 100 && $row && empty($row['completed_at'])) {
            try { DB::update('onboarding_checklist', ['completed_at' => date('Y-m-d H:i:s')], 'business_id=?', [$bid]); } catch (\Throwable $e) {}
        }
        return [
            'items' => $items, 'done' => $done, 'total' => count($items),
            'percent' => $percent, 'dismissed' => !empty($row['dismissed_at']),
            'complete' => $percent === 100,
        ];
    }

    public static function markPosterDownloaded(int $businessId): void
    {
        self::ensureChecklist($businessId);
        try {
            DB::query('UPDATE onboarding_checklist SET poster_downloaded_at=COALESCE(poster_downloaded_at, NOW()) WHERE business_id=?', [$businessId]);
            DB::query('UPDATE businesses SET poster_downloaded_at=COALESCE(poster_downloaded_at, NOW()) WHERE id=?', [$businessId]);
        } catch (\Throwable $e) { /* pre-migration */ }
    }

    /** Schedule the drip sequence for a new business (idempotent). */
    public static function scheduleDrip(int $businessId): void
    {
        foreach (self::DRIP_DAYS as $day) {
            try {
                DB::query(
                    'INSERT IGNORE INTO drip_emails (business_id, day_offset, template_slug, scheduled_at) VALUES (?,?,?,?)',
                    [$businessId, $day, 'drip_day_' . $day, date('Y-m-d H:i:s', time() + $day * 86400)]
                );
            } catch (\Throwable $e) { /* pre-migration */ }
        }
    }

    /** Cron: send due drip emails, applying stop/adjust rules. */
    public static function processDrip(int $limit = 100): array
    {
        $sent = $skipped = 0;
        try {
            $rows = DB::all(
                "SELECT d.*, b.name AS business_name, b.slug, u.email AS owner_email, u.name AS owner_name
                 FROM drip_emails d
                 JOIN businesses b ON b.id=d.business_id
                 JOIN users u ON u.id=b.owner_id
                 WHERE d.status='scheduled' AND d.scheduled_at<=NOW() ORDER BY d.scheduled_at LIMIT " . (int)$limit
            );
        } catch (\Throwable $e) {
            return ['sent' => 0, 'skipped' => 0, 'error' => 'drip table missing'];
        }
        foreach ($rows as $row) {
            $bid = (int)$row['business_id'];
            $sub = PlanService::subscription($bid);
            $paid = $sub && $sub['status'] === 'active';
            $biz = DB::one('SELECT * FROM businesses WHERE id=?', [$bid]);
            $complete = $biz ? self::checklist($biz)['complete'] : false;
            $isTrialReminder = in_array((int)$row['day_offset'], [12, 14], true);

            if ($paid) {
                DB::update('drip_emails', ['status' => 'cancelled', 'skip_reason' => 'business paid'], 'id=?', [(int)$row['id']]);
                $skipped++;
                continue;
            }
            if ($complete && !$isTrialReminder && (int)$row['day_offset'] > 0) {
                DB::update('drip_emails', ['status' => 'skipped', 'skip_reason' => 'checklist complete'], 'id=?', [(int)$row['id']]);
                $skipped++;
                continue;
            }
            [$subject, $body] = MailService::template($row['template_slug'], [
                'name' => e($row['owner_name']), 'business' => e($row['business_name']),
                'dashboard_url' => app_url('dashboard'), 'billing_url' => app_url('dashboard/billing'),
                'subject' => 'Getting started with LoyaltyStamp',
                'body' => '<p>Hi ' . e($row['owner_name']) . ',</p><p>Your LoyaltyStamp dashboard is ready.</p>',
            ]);
            MailService::queue($row['owner_email'], $subject, $body, $row['owner_name'], 'drip', (int)$row['id']);
            DB::update('drip_emails', ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$row['id']]);
            $sent++;
        }
        return ['sent' => $sent, 'skipped' => $skipped];
    }
}
