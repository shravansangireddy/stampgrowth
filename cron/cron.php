<?php
/**
 * LoyaltyStamp master cron.
 *
 * CLI:    php cron/cron.php [job]
 * Web:    /cron/cron.php?key=CRON_SECRET   (for shared hosting web cron)
 *
 * Jobs: scheduled campaigns, automation rules, onboarding drip emails,
 * email + SMS queues, card-expiry reminders, birthday rewards, trial-ending
 * emails, subscription grace/read-only enforcement, webhook retries,
 * tier refresh, wallet pass updates, housekeeping.
 * Run every 5 minutes; each job is idempotent.
 */
declare(strict_types=1);

$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) require $root . '/vendor/autoload.php';
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) {
        $path = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($path)) require $path;
    }
});

use App\Core\DB;
use App\Core\Env;
use App\Services\AuditService;
use App\Services\AutomationService;
use App\Services\OnboardingService;
use App\Services\SmsService;
use App\Services\TierService;
use App\Services\WalletPassService;
use App\Services\CampaignService;
use App\Services\LoyaltyService;
use App\Services\MailService;
use App\Services\PushService;
use App\Services\StripeService;
use App\Services\TrialBillingService;
use App\Services\WebhookService;
use App\Services\ReferralService;
use App\Services\WinbackService;
use App\Services\ReviewSnapshotService;
use App\Services\ReviewAlertService;
use App\Services\GoogleBusinessService;
use App\Services\PlanService;
use App\Services\PlanChangeService;

Env::load($root . '/.env');
require $root . '/app/Core/helpers.php';
date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/New_York'));

$isCli = PHP_SAPI === 'cli';
if (!$isCli) {
    $key = $_GET['key'] ?? '';
    if (!Env::get('CRON_SECRET') || !hash_equals((string)Env::get('CRON_SECRET'), (string)$key)) {
        http_response_code(403);
        exit('Forbidden');
    }
    header('Content-Type: text/plain');
}

$only = $isCli ? ($argv[1] ?? null) : ($_GET['job'] ?? null);
$results = [];

function run(string $name, ?string $only, callable $fn, array &$results): void
{
    if ($only && $only !== $name) return;
    try {
        $results[$name] = $fn();
    } catch (\Throwable $e) {
        $results[$name] = ['error' => $e->getMessage()];
        error_log("cron $name failed: " . $e->getMessage());
    }
}

// 1. Scheduled campaigns first so their emails enter the queue below.
run('campaigns', $only, fn() => CampaignService::sendDue(), $results);

// 2. Automation rules (GROWTH+): win-back, birthday, anniversary,
//    one-stamp-left, unused-reward. Queues email/SMS/push + bonus stamps.
run('automations', $only, fn() => AutomationService::runAll(), $results);

// 2b. Win-back sequence (GROWTH+): enroll quiet customers, send due
//     Day0-30 steps (quiet hours + 48h cap aware), mark Day30 lapsed.
run('winback', $only, fn() => WinbackService::runAll(), $results);

// 3. Onboarding drip emails (days 0/1/3/7/12/14; stops when paid).
run('drip_emails', $only, fn() => OnboardingService::processDrip(), $results);

// 4. Email + SMS queues (after campaigns/automations/drip so same-run delivery).
run('email_queue', $only, fn() => MailService::processQueue(200), $results);
run('sms_queue', $only, fn() => SmsService::processQueue(100), $results);

// 3. Card expiry reminders (cards expiring in 3 days, once per card per day via notification check).
run('expiry_reminders', $only, function () {
    $cards = DB::all(
        "SELECT ca.*, b.name AS business_name, c.name AS customer_name, c.email, c.consent
         FROM cards ca JOIN businesses b ON b.id=ca.business_id JOIN customers c ON c.id=ca.customer_id
         WHERE ca.status='active' AND ca.expires_at IS NOT NULL
           AND ca.expires_at BETWEEN NOW() AND DATE_ADD(NOW(), INTERVAL 3 DAY)
           AND (ca.stamps_count > 0 OR ca.points_balance > 0)"
    );
    $sent = 0;
    $loyalty = [];
    foreach ($cards as $card) {
        // REVIEWS shops (20261220e): cards are paused, so no reminders go
        // out and nothing expires underneath the owner while the card is
        // locked. An upgrade resumes from exactly this state.
        $bid = (int)$card['business_id'];
        $loyalty[$bid] ??= PlanService::hasLoyalty($bid);
        if (!$loyalty[$bid]) continue;
        $already = DB::scalar(
            "SELECT COUNT(*) FROM notifications WHERE customer_id=? AND type='card_expiring' AND DATE(created_at)=CURDATE() AND body LIKE ?",
            [(int)$card['customer_id'], '%' . $card['business_name'] . '%']
        );
        if ($already) continue;
        PushService::notify((int)$card['customer_id'], (int)$card['business_id'], 'card_expiring',
            'Your card is about to expire',
            'Your ' . $card['business_name'] . ' card ('
            . ((int)$card['stamps_count'] > 0 ? $card['stamps_count'] . ' stamps' : $card['points_balance'] . ' points')
            . ') expires ' . date('M j', strtotime($card['expires_at'])) . '.');
        if ($card['email'] && $card['consent']) {
            [$subject, $body] = MailService::template('card_expiring', [
                'name' => e($card['customer_name']), 'business' => e($card['business_name']),
                'stamps' => (string)$card['stamps_count'],
                'expiry' => date('M j, Y', strtotime($card['expires_at'])),
            ]);
            MailService::queue($card['email'], $subject, $body, $card['customer_name']);
        }
        $sent++;
    }
    // Expire overdue cards, loyalty plans only (see above).
    $expired = $expiredRewards = 0;
    $dueBusinesses = DB::all(
        "SELECT DISTINCT business_id FROM cards WHERE status='active' AND expires_at IS NOT NULL AND expires_at < NOW()
         UNION SELECT DISTINCT business_id FROM rewards WHERE status='available' AND expires_at IS NOT NULL AND expires_at < NOW()");
    foreach ($dueBusinesses as $due) {
        $bid = (int)$due['business_id'];
        $loyalty[$bid] ??= PlanService::hasLoyalty($bid);
        if (!$loyalty[$bid]) continue;
        $expired += DB::query("UPDATE cards SET status='expired' WHERE business_id=? AND status='active' AND expires_at IS NOT NULL AND expires_at < NOW()", [$bid])->rowCount();
        $expiredRewards += DB::query("UPDATE rewards SET status='expired' WHERE business_id=? AND status='available' AND expires_at IS NOT NULL AND expires_at < NOW()", [$bid])->rowCount();
    }
    return ['reminders' => $sent, 'cards_expired' => $expired, 'rewards_expired' => $expiredRewards];
}, $results);

// 4. Birthday rewards (once per customer per business per year).
run('birthday_rewards', $only, function () {
    $rows = DB::all(
        "SELECT bc.business_id, c.id AS customer_id, c.name, c.email, c.consent, b.name AS business_name
         FROM business_customers bc
         JOIN customers c ON c.id=bc.customer_id
         JOIN businesses b ON b.id=bc.business_id
         WHERE c.birthday IS NOT NULL
           AND MONTH(c.birthday)=MONTH(CURDATE()) AND DAY(c.birthday)=DAY(CURDATE())"
    );
    $issued = 0;
    $loyalty = [];
    foreach ($rows as $row) {
        $bid = (int)$row['business_id'];
        $loyalty[$bid] ??= PlanService::hasLoyalty($bid);
        if (!$loyalty[$bid]) continue; // no card, no birthday reward
        $program = LoyaltyService::program($bid);
        if (!$program || empty($program['birthday_reward'])) continue;
        $already = DB::scalar(
            "SELECT COUNT(*) FROM stamps WHERE business_id=? AND customer_id=? AND source='birthday' AND YEAR(created_at)=YEAR(CURDATE())",
            [(int)$row['business_id'], (int)$row['customer_id']]
        );
        if ($already) continue;
        $reward = LoyaltyService::issueReward((int)$row['business_id'], (int)$row['customer_id'], $program, null, '🎂 Birthday: ' . $program['birthday_reward']);
        DB::insert('stamps', [
            'business_id' => (int)$row['business_id'], 'customer_id' => (int)$row['customer_id'],
            'program_id' => (int)$program['id'], 'quantity' => 0, 'source' => 'birthday',
            'note' => 'Birthday reward issued', 'ip' => '127.0.0.1', 'device' => 'cron',
        ]);
        PushService::notify((int)$row['customer_id'], (int)$row['business_id'], 'birthday_reward',
            'Happy birthday! 🎂', $reward['description'] . ' — code ' . $reward['code']);
        if ($row['email'] && $row['consent']) {
            [$subject, $body] = MailService::template('birthday_reward', [
                'name' => e($row['name']), 'business' => e($row['business_name']),
                'reward' => e($reward['description']), 'code' => e($reward['code']),
            ]);
            MailService::queue($row['email'], $subject, $body, $row['name']);
        }
        $issued++;
    }
    return ['issued' => $issued];
}, $results);

// 5. Trial-ending emails (day 12 = 2 days before charge, and 1 day
//    before; the drip sequence also covers day 12/14). Deduped per
//    subscription per day via audit log so 5-minute cron runs don't resend.
run('trial_ending', $only, function () {
    $sent = 0;
    foreach ([2, 1] as $days) {
        $subs = DB::all(
            "SELECT s.*, p.price_monthly, p.price_quarterly, p.price_yearly
             FROM subscriptions s JOIN plans p ON p.id=s.plan_id
             WHERE s.status='trialing'
             AND DATE(s.trial_ends_at) = DATE_ADD(CURDATE(), INTERVAL ? DAY)",
            [$days]
        );
        foreach ($subs as $sub) {
            $already = DB::scalar(
                "SELECT COUNT(*) FROM audit_logs WHERE action='subscription.trial_ending_notice'
                 AND entity_id=? AND DATE(created_at)=CURDATE()
                 AND details_json LIKE ?",
                [(int)$sub['id'], '%"days":' . $days . '%']
            );
            if ($already) continue;
            $amount = $sub['trial_charge_amount'] !== null
                ? (float)$sub['trial_charge_amount']
                : TrialBillingService::trialChargeAmount($sub, $sub['billing_interval']);
            StripeService::emailOwner((int)$sub['business_id'], 'trial_ending', [
                'days' => (string)$days,
                'trial_end' => date('M j, Y', strtotime($sub['trial_ends_at'])),
                'amount' => money($amount),
                'card' => !empty($sub['card_last4'])
                    ? ($sub['card_brand'] ?? 'Card') . ' •••• ' . $sub['card_last4'] : 'no card on file',
            ]);
            AuditService::log('subscription.trial_ending_notice', (int)$sub['business_id'],
                'subscription', (int)$sub['id'], ['days' => $days]);
            $sent++;
        }
    }
    // Past-due retry notices: 3 days and 1 day before grace ends.
    foreach ([3, 1] as $days) {
        $subs = DB::all(
            "SELECT * FROM subscriptions WHERE status='past_due'
             AND grace_ends_at IS NOT NULL
             AND DATE(grace_ends_at) = DATE_ADD(CURDATE(), INTERVAL ? DAY)",
            [$days]
        );
        foreach ($subs as $sub) {
            $already = DB::scalar(
                "SELECT COUNT(*) FROM audit_logs WHERE action='subscription.past_due_notice'
                 AND entity_id=? AND DATE(created_at)=CURDATE()
                 AND details_json LIKE ?",
                [(int)$sub['id'], '%"days":' . $days . '%']
            );
            if ($already) continue;
            StripeService::emailOwner((int)$sub['business_id'], 'payment_failed', [
                'days' => (string)$days,
                'grace_end' => date('M j, Y', strtotime($sub['grace_ends_at'])),
            ]);
            AuditService::log('subscription.past_due_notice', (int)$sub['business_id'],
                'subscription', (int)$sub['id'], ['days' => $days]);
            $sent++;
        }
    }
    return ['emails_queued' => $sent];
}, $results);

// 6. Subscription sync: FIRST charge ended LEGACY demo trials only
//    (provider='demo', grandfathered). PayPal/Stripe trials are charged
//    by the provider and synced via webhooks. Then grace
//    expiry -> read-only; trial expiry with no payment method -> read-only;
//    canceled period end -> read-only.
run('subscription_sync', $only, function () {
    // Scheduled downgrades flip at period end (20261220j); Stripe already
    // invoices the new price, this moves local features to match.
    $downgrades = PlanChangeService::applyDuePending();
    $trialCharges = TrialBillingService::processTrialEnds();
    $readOnly = 0;
    $pastDue = DB::all("SELECT * FROM subscriptions WHERE status='past_due' AND grace_ends_at IS NOT NULL AND grace_ends_at < NOW()");
    foreach ($pastDue as $sub) {
        DB::update('subscriptions', ['status' => 'read_only'], 'id=?', [(int)$sub['id']]);
        AuditService::log('subscription.read_only', (int)$sub['business_id'], 'subscription', (int)$sub['id'], ['reason' => 'grace_expired']);
        StripeService::emailOwner((int)$sub['business_id'], 'read_only', []);
        $readOnly++;
    }
    $trials = DB::all("SELECT * FROM subscriptions WHERE status='trialing' AND trial_ends_at IS NOT NULL AND trial_ends_at < NOW()");
    foreach ($trials as $sub) {
        // PayPal/Stripe subscription: the provider charges at trial end
        // and the payment webhook flips status. Give it a 3-day window
        // before read-only so a slow webhook/charge never locks a paying shop.
        $isProviderSub = in_array($sub['payment_provider'] ?? '', ['paypal', 'stripe'], true)
            || (!empty($sub['stripe_subscription_id'])
                && !str_starts_with((string)$sub['stripe_subscription_id'], 'sub_demo_'));
        if ($isProviderSub && TrialBillingService::hasPaymentMethod($sub)
            && strtotime($sub['trial_ends_at']) > time() - 3 * 86400) {
            continue;
        }
        DB::update('subscriptions', ['status' => 'read_only'], 'id=?', [(int)$sub['id']]);
        AuditService::log('subscription.trial_expired', (int)$sub['business_id'], 'subscription', (int)$sub['id']);
        StripeService::emailOwner((int)$sub['business_id'], 'trial_ended', []);
        $readOnly++;
    }
    $canceled = DB::all("SELECT * FROM subscriptions WHERE status='canceled' AND current_period_end IS NOT NULL AND current_period_end < NOW()");
    foreach ($canceled as $sub) {
        // Cancelled during trial (period ended before trial would have):
        // stays 'canceled' — no charge was made, nothing to enforce.
        if (!empty($sub['trial_ends_at'])
            && strtotime($sub['current_period_end']) < strtotime($sub['trial_ends_at'])) {
            continue;
        }
        DB::update('subscriptions', ['status' => 'read_only'], 'id=?', [(int)$sub['id']]);
        $readOnly++;
    }
    return ['downgrades_applied' => $downgrades, 'trial_charges' => $trialCharges, 'moved_to_read_only' => $readOnly];
}, $results);

// 6b. Referral bonuses: expire credits >24 months old; apply 1 free
//     month ($0 invoice) to active subscriptions at renewal when the
//     referrer has a bonus balance. Idempotent per period.
run('referral_bonuses', $only, fn() => ReferralService::processBonuses(), $results);

// 7. Webhook retries (exponential backoff handled in WebhookService).
run('webhook_retries', $only, fn() => WebhookService::retryDue(50), $results);

// 9. Tier cache refresh (Bronze/Silver/Gold, rolling 90 days).
run('tiers', $only, fn() => TierService::refreshAll(), $results);

// 10. Wallet pass live updates (Google PATCH / Apple APNs when configured).
run('pass_updates', $only, fn() => WalletPassService::processUpdates(), $results);

// 10b. Google listing snapshots (20261220b). The service holds the weekly
//      guard, the failure backoff and the per-run cap, so running this every
//      five minutes costs at most one Places API (New) call per listing per week.
//      Without GOOGLE_PLACES_API_KEY it returns straight away and snapshots
//      stay manual-only; nothing is ever scraped.
run('review_snapshots', $only, fn() => ReviewSnapshotService::refreshDue(), $results);

// 10c. Review alerts (20261220c). The service owns the six-hour polling
//      interval, the jitter, the failure backoff and the per-run cap, so a
//      five-minute cron still costs at most four Places calls a day per
//      GROWTH+ listing. Polling runs before delivery, the daily digest and
//      the Monday report, which means a change Google shows just before 8am
//      makes that morning's summary. Alert emails join the queue here and
//      leave on the next run, since email_queue drained earlier; five minutes
//      against a six-hour interval isn't worth reordering the cron for.
//      Without GOOGLE_PLACES_API_KEY nothing polls, and private feedback
//      still reaches the inbox through FeedbackService.
run('review_alerts', $only, fn() => ReviewAlertService::runCron(), $results);

// 10d. Google Business Profile review monitoring (20261220d). Sync only
//      runs when the platform credentials exist, which means Google has
//      approved access; until then this costs nothing and the interim
//      alerts above stay the watcher. The service owns which listings are
//      due, the per-run cap and the failure backoff, so a five-minute cron
//      doesn't turn into a five-minute poll of every listing. New reviews
//      found here join the alerts inbox, and their emails leave on the next
//      run for the same reason 10c gives.
run('google_review_sync', $only, function () {
    if (!class_exists(GoogleBusinessService::class) || !GoogleBusinessService::isConfigured()) {
        return ['skipped' => 'google business profile not configured'];
    }
    return GoogleBusinessService::syncDue(10);
}, $results);

// 10e. The 30-day review-content purge runs whenever the service exists,
//      configured or not. Google's terms cap how long review text may be
//      cached, and removing the platform credentials must not also remove
//      the deletion — that would leave the oldest content sitting here
//      precisely when nobody is syncing to refresh it. run() catches a
//      missing migration, so a server without 014 logs the job and moves on.
run('google_review_purge', $only, function () {
    if (!class_exists(GoogleBusinessService::class)) {
        return ['skipped' => 'google business profile service not present'];
    }
    return ['purged' => GoogleBusinessService::purgeExpiredContent()];
}, $results);

// 11. Housekeeping: prune old login attempts + API request logs.
run('housekeeping', $only, function () {
    $a = DB::query('DELETE FROM login_attempts WHERE attempted_at < DATE_SUB(NOW(), INTERVAL 30 DAY)')->rowCount();
    $b = DB::query('DELETE FROM api_requests WHERE created_at < DATE_SUB(NOW(), INTERVAL 7 DAY)')->rowCount();
    $c = DB::query('DELETE FROM otp_codes WHERE expires_at < DATE_SUB(NOW(), INTERVAL 1 DAY)')->rowCount();
    return ['login_attempts_pruned' => $a, 'api_requests_pruned' => $b, 'otp_pruned' => $c];
}, $results);

$output = json_encode(['ran_at' => date('c'), 'results' => $results], JSON_PRETTY_PRINT);
echo $output . PHP_EOL;
@file_put_contents($root . '/storage/logs/cron.log', '[' . date('Y-m-d H:i:s') . '] ' . json_encode($results) . PHP_EOL, FILE_APPEND);
