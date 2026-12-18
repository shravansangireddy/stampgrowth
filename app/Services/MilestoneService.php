<?php
namespace App\Services;

use App\Core\DB;

/**
 * Stamp/points milestone push notifications.
 *
 * When a stamp brings a card to (stamps_required - 1) — e.g. 9 of 10 — the
 * customer gets a "1 stamp to your reward" push; at stamps_required (10 of
 * 10, reward unlocked) a "Your reward is ready" push. Points programs use
 * 90% / 100% thresholds. Channels, in order:
 *   1. Web Push (VAPID) — Android + iOS PWA (installed to home screen)
 *   2. Apple/Google Wallet pass update (pass_updates queue, changeMessage)
 *   3. Email / SMS fallback via existing queues when no push subscription
 * Dedupe: one row per card + milestone + cycle in
 * milestone_notifications (unique dedupe_key), so retries/replays never
 * double-notify. The cycle matters for points: a points card keeps the
 * same id forever, so card+milestone alone silenced every milestone
 * after the first reward. Stamp cards start a fresh card per cycle.
 * Owner toggle: loyalty_programs.milestone_push_enabled (default on).
 * Consent: customers.consent gates everything; sms_consent gates SMS.
 */
class MilestoneService
{
    public const NEAR = 'near_reward';
    public const READY = 'reward_ready';

    /**
     * Pure milestone detection. $before = stamps (or points) on the card
     * before this event, $added = stamps/points just earned, $required =
     * stamps/points needed for the reward. Returns [] or [milestone].
     * A jump straight past both thresholds reports only reward_ready.
     */
    public static function detect(int $before, int $added, int $required, string $type = 'stamp'): array
    {
        if ($required <= 1 || $added <= 0) return [];
        // Count lowered below existing progress: next stamp completes the
        // card, so the reward-ready milestone fires (dedupe prevents repeats).
        if ($before >= $required) return [self::READY];
        $after = $before + $added;
        if ($after >= $required) return [self::READY];
        $nearThreshold = $type === 'points'
            ? (int)ceil($required * 0.9)
            : $required - 1;
        if ($before < $nearThreshold && $after >= $nearThreshold) return [self::NEAR];
        return [];
    }

    /** Near-reward threshold for display/tests. */
    public static function nearThreshold(int $required, string $type = 'stamp'): int
    {
        return $type === 'points' ? (int)ceil($required * 0.9) : max(1, $required - 1);
    }

    public static function dedupeKey(int $cardId, string $milestone, int $cycle = 0): string
    {
        // Cycle 0 keeps the original key shape, so rows written before
        // build 20261217b still dedupe the first cycle.
        return 'card' . $cardId . ':' . $milestone . ($cycle > 0 ? ':c' . $cycle : '');
    }

    public static function title(string $milestone, string $type = 'stamp'): string
    {
        if ($milestone === self::READY) return 'Your reward is ready';
        return $type === 'points' ? 'Almost to your reward' : '1 stamp to your reward';
    }

    public static function body(string $milestone, string $businessName, string $reward, ?string $code = null, string $type = 'stamp', int $remaining = 0): string
    {
        if ($milestone === self::READY) {
            return 'You unlocked ' . $reward . ' at ' . $businessName . '.'
                . ($code ? ' Show code ' . $code . ' at the counter.' : ' Show your card at the counter.');
        }
        if ($type === 'points') {
            return ($remaining > 0 ? 'Just ' . $remaining . ' points' : 'You are nearly there')
                . ' to ' . $reward . ' at ' . $businessName . '. See you soon!';
        }
        return 'One more visit to ' . $businessName . ' unlocks ' . $reward . '. See you soon!';
    }

    public static function alreadySent(int $cardId, string $milestone, int $cycle = 0): bool
    {
        try {
            return (bool)DB::scalar(
                'SELECT COUNT(*) FROM milestone_notifications WHERE dedupe_key=?',
                [self::dedupeKey($cardId, $milestone, $cycle)]
            );
        } catch (\Throwable $e) {
            return false; // pre-migration
        }
    }

    /**
     * Fire milestone notifications for a stamp event. Called after the
     * stamp transaction commits. Returns the milestone sent, or null.
     */
    public static function handle(
        array $business, array $program, array $customer, int $cardId,
        int $before, int $added, int $required, ?string $rewardCode = null, int $stampsAfter = 0, int $cycle = 0
    ): ?string {
        if (empty($program['milestone_push_enabled']) && isset($program['milestone_push_enabled'])) return null;
        if (empty($customer['consent'])) return null; // opted out of notifications
        $milestones = self::detect($before, $added, $required, $program['type'] ?? 'stamp');
        if (!$milestones) return null;
        $milestone = $milestones[0];
        $businessId = (int)$business['id'];
        $customerId = (int)$customer['id'];
        $type = $program['type'] ?? 'stamp';
        $title = self::title($milestone, $type);
        $body = self::body($milestone, $business['name'] ?? 'your shop', $program['reward_description'] ?? 'your reward', $rewardCode,
            $type, max(0, $required - ($before + $added)));

        // Claim the dedupe slot first; a duplicate key means already sent.
        try {
            DB::insert('milestone_notifications', [
                'business_id' => $businessId,
                'customer_id' => $customerId,
                'card_id' => $cardId,
                'program_id' => (int)$program['id'],
                'milestone' => $milestone,
                'channel' => 'pending',
                'delivery_status' => 'pending',
                'dedupe_key' => self::dedupeKey($cardId, $milestone, $cycle),
            ]);
        } catch (\Throwable $e) {
            return null; // already notified for this card + milestone
        }

        $channels = [];

        // 1) Web Push (VAPID) — Android + iOS PWA. PushService records the
        //    in-app notification and sends to subscriptions when configured.
        $hasSubscription = false;
        try {
            $hasSubscription = (bool)DB::scalar(
                'SELECT COUNT(*) FROM push_subscriptions WHERE customer_id=?', [$customerId]
            );
        } catch (\Throwable $e) {}
        $pushSent = PushService::notify($customerId, $businessId, 'milestone_' . $milestone, $title, $body, '/wallet');
        $statuses = [];
        if ($hasSubscription) {
            $channels[] = 'web_push';
            $statuses[] = 'web_push:' . ($pushSent > 0 ? 'sent(' . $pushSent . ')' : (PushService::configured() ? 'failed' : 'demo-no-vapid'));
        } else {
            $statuses[] = 'web_push:no-subscription';
        }

        // 2) Wallet pass update push (Apple changeMessage / Google PATCH),
        //    queued for cron with the milestone copy.
        try {
            // On reward-ready the card rolls over to a fresh remainder; the
            // pass should still show the completed count with the message.
            $passStamps = $milestone === self::READY ? max($stampsAfter, $required) : $stampsAfter;
            WalletPassService::queueUpdate($businessId, $customerId, $cardId, $passStamps, $title . ' — ' . $body, $milestone);
            $channels[] = 'wallet_pass';
            $statuses[] = 'wallet_pass:queued(apple' . (WalletPassService::appleConfigured() ? '' : '-demo')
                . ',google' . (WalletPassService::googleConfigured() ? '' : '-demo') . ')';
        } catch (\Throwable $e) {}

        // 3) Fallback when there is no push subscription: email, then SMS.
        if (!$hasSubscription) {
            if (!empty($customer['email'])) {
                MailService::queue(
                    $customer['email'],
                    $title . ' at ' . ($business['name'] ?? 'your shop'),
                    MailService::wrap('<p>' . e($body) . '</p><p><a href="' . e(app_url('wallet')) . '">Open your card</a></p>'),
                    $customer['name'] ?? '',
                    'milestone',
                    $cardId
                );
                $channels[] = 'email';
                $statuses[] = 'email:queued';
            }
            if (!empty($customer['phone']) && !empty($customer['sms_consent'])) {
                SmsService::queue(
                    $customer['phone'],
                    $title . ': ' . $body,
                    $businessId, $customerId, 'milestone', $cardId
                );
                $channels[] = 'sms';
                $statuses[] = 'sms:queued';
            }
        }
        if (!$channels) $channels[] = 'in_app';

        try {
            DB::query(
                'UPDATE milestone_notifications SET channel=?, delivery_status=? WHERE dedupe_key=?',
                [implode(',', $channels), implode('; ', $statuses), self::dedupeKey($cardId, $milestone, $cycle)]
            );
        } catch (\Throwable $e) {}
        AuditService::log('milestone.' . $milestone, $businessId, 'card', $cardId, [
            'customer_id' => $customerId, 'channels' => $channels, 'delivery_status' => implode('; ', $statuses),
        ]);
        return $milestone;
    }
}
