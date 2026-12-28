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
        if (!PlanService::hasLoyalty($bid)) {
            // REVIEWS shops get the starter kit's six steps (20261220f),
            // read from the kit itself rather than a second list here.
            // Two checklists for one shop would disagree within a build,
            // and the dashboard card would be the one lying. The first
            // click or note stays a milestone in the kit, not an item
            // here, so this can reach 100% through the owner's own work.
            $kit = ReviewsStarterKitService::forBusiness($business);
            $items = array_map(fn($step) => [
                'key' => $step['key'],
                'label' => $step['label'] . ' (' . $step['minutes'] . ' min)',
                'href' => $step['href'],
                'done' => $step['done'],
            ], $kit['steps']);
            return self::summarise($items, $row, $bid) + ['starter_kit' => $kit];
        }
        $items = [
            ['key' => 'payment', 'label' => 'Add payment method (charged only after trial)',
             'href' => '/dashboard/billing/payment-method', 'done' => $hasCard],
            ['key' => 'logo', 'label' => 'Upload your logo', 'href' => '/dashboard/branding',
             'done' => !empty($business['logo_path'])],
            ['key' => 'location', 'label' => 'Add your first location', 'href' => '/dashboard/locations',
             'done' => (int)DB::scalar('SELECT COUNT(*) FROM locations WHERE business_id=? AND is_active=1', [$bid]) > 0],
            ['key' => 'program', 'label' => 'Create your loyalty program', 'href' => '/dashboard/programs',
             'done' => (int)DB::scalar('SELECT COUNT(*) FROM loyalty_programs WHERE business_id=? AND is_active=1', [$bid]) > 0],
            ['key' => 'website', 'label' => 'Add your website', 'href' => '/dashboard/branding',
             'done' => !empty($business['website_url'])],
            ['key' => 'location_details', 'label' => 'Add location address & phone', 'href' => '/dashboard/locations',
             'done' => (int)DB::scalar("SELECT COUNT(*) FROM locations WHERE business_id=? AND is_active=1 AND address IS NOT NULL AND address<>'' AND phone IS NOT NULL AND phone<>''", [$bid]) > 0],
            ['key' => 'google_place', 'label' => 'Connect Google reviews (Place ID)', 'href' => '/dashboard/branding',
             'done' => !empty($business['google_place_id']) || !empty($business['google_review_url'])
                 || (int)DB::scalar("SELECT COUNT(*) FROM locations WHERE business_id=? AND (google_place_id IS NOT NULL OR google_review_url IS NOT NULL)", [$bid]) > 0],
            ['key' => 'poster', 'label' => 'Print your QR poster', 'href' => '/dashboard/poster',
             'done' => !empty($row['poster_downloaded_at']) || !empty($business['poster_downloaded_at'])],
            ['key' => 'customers', 'label' => 'Get your first 10 customers (' . min($customers, 10) . '/10)', 'href' => '/dashboard/customers',
             'done' => $customers >= 10],
        ];
        return self::summarise($items, $row, $bid);
    }

    private static function summarise(array $items, ?array $row, int $bid): array
    {
        $done = count(array_filter($items, fn($i) => $i['done']));
        $percent = (int)round(100 * $done / count($items));
        if ($percent === 100 && $row && empty($row['completed_at'])) {
            try { DB::update('onboarding_checklist', ['completed_at' => date('Y-m-d H:i:s')], 'business_id=?', [$bid]); } catch (\Throwable $e) {}
        } elseif ($percent < 100 && $row && !empty($row['completed_at'])) {
            // Unticking a physical step (20261220f) has to un-complete the
            // checklist too, or the stored date keeps claiming a setup the
            // owner just told us isn't in place.
            try { DB::update('onboarding_checklist', ['completed_at' => null], 'business_id=?', [$bid]); } catch (\Throwable $e) {}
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

    /**
     * Reviews-only drip copy: QR, private notes, analytics. No stamps.
     *
     * Day 0 is the welcome email (20261220f), so it carries the same six
     * steps the starter kit shows, read from the kit rather than retyped
     * here, plus this shop's own review link. It also repeats the honesty
     * limits in the first email a customer ever gets from us. That's the
     * cheapest moment to say monitoring isn't live yet, and the most
     * expensive one to have skipped.
     */
    public static function reviewsDrip(int $day, array $row): array
    {
        $name = e($row['owner_name'] ?? 'there');
        $business = e($row['business_name'] ?? 'your shop');
        $dash = app_url('dashboard'); $billing = app_url('dashboard/billing');
        $kit = app_url('dashboard/starter-kit');
        $review = !empty($row['slug'])
            ? ReviewService::publicUrl((string)$row['slug'], null, 'link') : $dash;
        $steps = '';
        foreach (ReviewsStarterKitService::STEPS as $i => $step) {
            $steps .= '<li><strong>' . e($step['label']) . '</strong> (' . (int)$step['minutes']
                . ' min) — ' . e($step['why']) . '</li>';
        }
        $honesty = ReviewsStarterKitService::honestyLines();
        $welcome = "<p>Hi $name,</p>"
            . "<p>Welcome to StampGrowth. $business is on REVIEWS, so there's no hardware to buy and nothing to wait for — your starter kit is digital (a programmed tap-or-scan kit is there later, if the numbers ever justify one), and setup takes about fifteen minutes.</p>"
            . "<p><strong>Your review page:</strong> <a href=\"$review\">$review</a><br>"
            . "Everyone who opens it sees the same Google review link and the same option to leave you a private note, whatever rating they leave with us. We don't screen anyone, and nothing is offered in exchange for a review.</p>"
            . "<p><strong>The 15-minute setup</strong> — the kit ticks off what it can detect itself, and leaves the physical bits for you:</p>"
            . "<ol>$steps</ol>"
            . "<p><a href=\"$kit\"><strong>Open your starter kit</strong></a> — it starts with your Google listing, because without that link your page has no Google button. The same page has your one-click PDF (counter card, poster, receipt copy and the staff script, with your shop name or logo and QR already on them).</p>"
            . "<p><strong>Straight with you from the first email.</strong> " . e($honesty['today']) . ' '
            . e($honesty['waiting']) . "</p>"
            . "<p>" . e($honesty['clicks']) . ' ' . e($honesty['promise']) . "</p>"
            . "<p>Stuck on the Google link? Reply to this email or use Support in your dashboard and we'll walk you through finding it.</p>";
        $copy = [
            0 => ['Welcome — your ' . ($row['business_name'] ?? 'shop') . ' starter kit is ready', $welcome],
            1 => ['Put the QR where people wait',
                  "<p>Hi $name,</p><p>The counter card, a poster by the till and the receipt link do the asking for you. Each one is tracked separately, so you'll see which placement earns its spot.</p><p>Your <a href=\"$kit\">starter kit</a> shows what's left, and it shouldn't take long. Your review page is <a href=\"$review\">$review</a>.</p>"],
            3 => ['Private notes are the early warning',
                  "<p>Hi $name,</p><p>Unhappy customers get the same Google link as everyone else — we don't screen anyone. The private note sits beside it, and a 1-3 star note alerts you straight away.</p><p>If staff haven't had the two-minute brief yet, the <a href=\"$kit#step-staff_briefed\">one-line ask is in your starter kit</a>, including what to say when someone's unhappy.</p>"],
            7 => ['Halfway through your trial',
                  "<p>Hi $name,</p><p>Your dashboard shows asks, Google-link clicks by placement, and private notes so far. Clicks aren't reviews, and we never report them as if they were.</p><p><a href=\"$dash\">Open your dashboard</a></p>"],
            12 => ['Your trial ends in 2 days — card charged then',
                   "<p>Hi $name,</p><p>Your trial ends in 2 days. The card you added at signup will be charged then and your review page stays up — or cancel before then in <a href=\"$billing\">Billing</a> and you will not be charged.</p>"],
            14 => ['Last day of your free trial',
                   "<p>Hi $name,</p><p>Today is the last day of your trial. Your card on file will be charged as the trial ends — cancel now in <a href=\"$billing\">Billing</a> if you do not want to continue, and you will not be charged.</p>"],
        ];
        [$subject, $body] = $copy[$day] ?? $copy[0];
        return ['subject' => $subject, 'body' => $body];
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
            if (!$sub) {
                // Business created, checkout not finished (20261220f). The
                // plan isn't known yet and PlanService defaults to LITE, so
                // sending day 0 now could welcome a REVIEWS shop to its
                // stamp card. Leave the row scheduled; the next cron run
                // after the subscription lands sends the right email.
                continue;
            }
            $paid = $sub['status'] === 'active';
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
            // REVIEWS shops never get the stamp-card drip (20261220e). An
            // admin can add drip_day_N_reviews templates to override these.
            $reviews = !PlanService::hasLoyalty($bid);
            $slug = $row['template_slug'] . ($reviews ? '_reviews' : '');
            $fallback = $reviews ? self::reviewsDrip((int)$row['day_offset'], $row) : [
                'subject' => 'Getting started with StampGrowth',
                'body' => '<p>Hi ' . e($row['owner_name']) . ',</p><p>Your StampGrowth dashboard is ready.</p>',
            ];
            [$subject, $body] = MailService::template($slug, [
                'name' => e($row['owner_name']), 'business' => e($row['business_name']),
                'dashboard_url' => app_url('dashboard'), 'billing_url' => app_url('dashboard/billing'),
                'starter_kit_url' => app_url('dashboard/starter-kit'),
                'review_url' => !empty($row['slug'])
                    ? ReviewService::publicUrl((string)$row['slug'], null, 'link') : '',
            ] + $fallback);
            MailService::queue($row['owner_email'], $subject, $body, $row['owner_name'], 'drip', (int)$row['id']);
            DB::update('drip_emails', ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$row['id']]);
            $sent++;
        }
        return ['sent' => $sent, 'skipped' => $skipped];
    }
}
