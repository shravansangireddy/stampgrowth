<?php
namespace App\Services;

use App\Core\DB;

/**
 * Automation rules engine.
 *
 * Triggers: no_visit_days, birthday, join_anniversary, one_stamp_left,
 * reward_unused_days. Actions: sms, email, push, bonus_stamps,
 * double_stamp_window. GROWTH+ feature ('automations').
 *
 * evaluate() is pure (stats + config + now in, bool + dedupe bucket out)
 * and unit-tested. runAll() (cron) executes actions with dedupe keys so
 * a customer is never spammed twice for the same trigger period.
 */
class AutomationService
{
    public const TRIGGERS = [
        'no_visit_days' => 'No visit in N days',
        'birthday' => 'Customer birthday',
        'join_anniversary' => 'Join anniversary',
        'one_stamp_left' => 'One stamp from reward',
        'reward_unused_days' => 'Reward unused for N days',
    ];
    public const ACTIONS = [
        'sms' => 'Send SMS', 'email' => 'Send email', 'push' => 'Send push',
        'bonus_stamps' => 'Give bonus stamps', 'double_stamp_window' => 'Open double-stamp window',
    ];

    public static function prebuiltRules(): array
    {
        return [
            ['name' => 'Win back quiet customers', 'trigger_type' => 'no_visit_days',
             'trigger_config' => ['days' => 30], 'action_type' => 'email',
             'action_config' => ['subject' => 'We miss you at {{business}}',
                 'body' => '<p>Hi {{name}}, it has been a while! Pop in this week and collect your next stamp.</p>']],
            ['name' => 'Birthday bonus stamp', 'trigger_type' => 'birthday',
             'trigger_config' => [], 'action_type' => 'bonus_stamps',
             'action_config' => ['stamps' => 1]],
            ['name' => 'Join anniversary treat', 'trigger_type' => 'join_anniversary',
             'trigger_config' => [], 'action_type' => 'email',
             'action_config' => ['subject' => 'Happy loyalty anniversary, {{name}}!',
                 'body' => '<p>Thanks for being a member of {{business}} — your next stamp is on us.</p>']],
            ['name' => 'One stamp left nudge', 'trigger_type' => 'one_stamp_left',
             'trigger_config' => [], 'action_type' => 'push',
             'action_config' => ['title' => 'One stamp to go!', 'body' => 'You are 1 stamp from your reward at {{business}}.']],
            ['name' => 'Reward unused reminder', 'trigger_type' => 'reward_unused_days',
             'trigger_config' => ['days' => 7], 'action_type' => 'email',
             'action_config' => ['subject' => 'Your reward at {{business}} is waiting',
                 'body' => '<p>Hi {{name}}, your reward is still unclaimed — show your code at the counter.</p>']],
        ];
    }

    /** Seed prebuilt rules for a business (idempotent). */
    public static function seedForBusiness(int $businessId, bool $enabled = true): void
    {
        foreach (self::prebuiltRules() as $rule) {
            try {
                DB::query(
                    'INSERT IGNORE INTO automation_rules
                     (business_id,name,trigger_type,trigger_config,action_type,action_config,is_enabled)
                     VALUES (?,?,?,?,?,?,?)',
                    [$businessId, $rule['name'], $rule['trigger_type'], json_encode($rule['trigger_config']),
                     $rule['action_type'], json_encode($rule['action_config']), $enabled ? 1 : 0]
                );
            } catch (\Throwable $e) { /* pre-migration */ }
        }
    }

    /**
     * Pure trigger evaluation.
     * $stats: last_visit_at, birthday (Y-m-d), joined_at, stamps_count,
     *         stamps_required, reward_available_since, card_id, reward_id
     * Returns ['fire'=>bool,'bucket'=>string] — bucket feeds the dedupe key.
     */
    public static function evaluate(string $trigger, array $config, array $stats, int $now): array
    {
        switch ($trigger) {
            case 'no_visit_days':
                $days = max(1, (int)($config['days'] ?? 30));
                $last = !empty($stats['last_visit_at']) ? strtotime($stats['last_visit_at']) : null;
                if ($last === null) return ['fire' => false, 'bucket' => ''];
                $quietDays = (int)floor(($now - $last) / 86400);
                // Fire once per week while quiet (bucket = whole weeks quiet).
                return ['fire' => $quietDays >= $days, 'bucket' => 'w' . intdiv($quietDays, 7)];

            case 'birthday':
                if (empty($stats['birthday'])) return ['fire' => false, 'bucket' => ''];
                $fire = date('m-d', strtotime($stats['birthday'])) === date('m-d', $now);
                return ['fire' => $fire, 'bucket' => date('Y', $now)];

            case 'join_anniversary':
                if (empty($stats['joined_at'])) return ['fire' => false, 'bucket' => ''];
                $joined = strtotime($stats['joined_at']);
                $years = (int)date('Y', $now) - (int)date('Y', $joined);
                $fire = $years >= 1 && date('m-d', $joined) === date('m-d', $now);
                return ['fire' => $fire, 'bucket' => date('Y', $now)];

            case 'one_stamp_left':
                $required = (int)($stats['stamps_required'] ?? 0);
                $count = (int)($stats['stamps_count'] ?? 0);
                $fire = $required > 1 && $count === $required - 1;
                return ['fire' => $fire, 'bucket' => 'card' . (int)($stats['card_id'] ?? 0) . '-' . $count];

            case 'reward_unused_days':
                $days = max(1, (int)($config['days'] ?? 7));
                if (empty($stats['reward_available_since'])) return ['fire' => false, 'bucket' => ''];
                $age = (int)floor(($now - strtotime($stats['reward_available_since'])) / 86400);
                return ['fire' => $age >= $days, 'bucket' => 'reward' . (int)($stats['reward_id'] ?? 0) . '-w' . intdiv($age, 7)];
        }
        return ['fire' => false, 'bucket' => ''];
    }

    public static function dedupeKey(int $ruleId, int $customerId, string $bucket): string
    {
        return $ruleId . ':' . $customerId . ':' . $bucket;
    }

    /** Cron entry: evaluate every enabled rule for GROWTH+ businesses. */
    public static function runAll(int $maxActions = 500): array
    {
        $summary = ['rules' => 0, 'fired' => 0, 'skipped_plan' => 0, 'errors' => 0];
        try {
            $rules = DB::all(
                "SELECT r.*, b.name AS business_name, b.slug AS business_slug
                 FROM automation_rules r JOIN businesses b ON b.id=r.business_id
                 WHERE r.is_enabled=1 AND b.status='active' ORDER BY r.business_id, r.id"
            );
        } catch (\Throwable $e) {
            return $summary + ['error' => 'automation tables missing'];
        }
        $now = time();
        foreach ($rules as $rule) {
            if ($summary['fired'] >= $maxActions) break;
            $bid = (int)$rule['business_id'];
            if (!PlanService::hasFeature($bid, 'automations')) { $summary['skipped_plan']++; continue; }
            $summary['rules']++;
            try {
                $summary['fired'] += self::runRule($rule, $now, $maxActions - $summary['fired']);
                DB::update('automation_rules', ['last_run_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$rule['id']]);
            } catch (\Throwable $e) {
                $summary['errors']++;
                error_log('Automation rule ' . $rule['id'] . ' failed: ' . $e->getMessage());
            }
        }
        return $summary;
    }

    private static function runRule(array $rule, int $now, int $budget): int
    {
        $bid = (int)$rule['business_id'];
        $triggerConfig = json_decode($rule['trigger_config'] ?? '', true) ?: [];
        // bc.lapsed_at / c.sms_opt_out arrive with migration 007; fall
        // back to the pre-007 column list so rules keep running.
        $lapsedSelect = 'bc.lapsed_at,';
        $optOutSelect = 'c.sms_opt_out,';
        try {
            $hasLapsed = (int)DB::scalar(
                "SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE()
                 AND TABLE_NAME='business_customers' AND COLUMN_NAME='lapsed_at'") > 0;
            if (!$hasLapsed) { $lapsedSelect = 'NULL AS lapsed_at,'; $optOutSelect = '0 AS sms_opt_out,'; }
        } catch (\Throwable $e) { $lapsedSelect = 'NULL AS lapsed_at,'; $optOutSelect = '0 AS sms_opt_out,'; }
        $customers = DB::all(
            "SELECT c.id, c.name, c.email, c.phone, c.birthday, c.consent, c.sms_consent, $optOutSelect
                    bc.joined_at, bc.last_visit_at, $lapsedSelect
                    ca.id AS card_id, ca.stamps_count, p.stamps_required, p.id AS program_id,
                    (SELECT MIN(r.created_at) FROM rewards r WHERE r.business_id=bc.business_id
                       AND r.customer_id=c.id AND r.status='available') AS reward_available_since,
                    (SELECT r.id FROM rewards r WHERE r.business_id=bc.business_id
                       AND r.customer_id=c.id AND r.status='available' ORDER BY r.created_at LIMIT 1) AS reward_id
             FROM business_customers bc
             JOIN customers c ON c.id=bc.customer_id
             LEFT JOIN cards ca ON ca.business_id=bc.business_id AND ca.customer_id=c.id AND ca.status='active'
             LEFT JOIN loyalty_programs p ON p.id=ca.program_id
             WHERE bc.business_id=?",
            [$bid]
        );
        $fired = 0;
        foreach ($customers as $customer) {
            if ($fired >= $budget) break;
            $result = self::evaluate($rule['trigger_type'], $triggerConfig, $customer, $now);
            if (!$result['fire']) continue;
            // Lapsed customers (win-back Day30) are excluded from
            // automations except birthday rules.
            if (!empty($customer['lapsed_at']) && $rule['trigger_type'] !== 'birthday') continue;
            // 48h frequency cap across campaigns + win-back + automations
            // (message actions only; checked before the run row exists so
            // the run itself does not count against the cap).
            if (in_array($rule['action_type'], ['sms', 'email', 'push'], true)
                && WinbackService::isCapped($bid, (int)$customer['id'], $now)) continue;
            $dedupe = self::dedupeKey((int)$rule['id'], (int)$customer['id'], $result['bucket']);
            $inserted = DB::query(
                'INSERT IGNORE INTO automation_runs (rule_id,business_id,customer_id,action_type,status,dedupe_key)
                 VALUES (?,?,?,?,?,?)',
                [(int)$rule['id'], $bid, (int)$customer['id'], $rule['action_type'], 'queued', $dedupe]
            )->rowCount();
            if ($inserted === 0) continue; // already fired for this bucket
            $runId = (int)DB::pdo()->lastInsertId();
            try {
                $status = self::executeAction($rule, $customer);
                DB::update('automation_runs', ['status' => $status], 'id=?', [$runId]);
                $fired++;
            } catch (\Throwable $e) {
                DB::update('automation_runs', [
                    'status' => 'failed',
                    'details_json' => json_encode(['error' => substr($e->getMessage(), 0, 300)]),
                ], 'id=?', [$runId]);
            }
        }
        return $fired;
    }

    private static function fill(string $text, array $rule, array $customer): string
    {
        return str_replace(
            ['{{name}}', '{{business}}'],
            [e($customer['name']), e($rule['business_name'])],
            $text
        );
    }

    private static function executeAction(array $rule, array $customer): string
    {
        $bid = (int)$rule['business_id'];
        $cid = (int)$customer['id'];
        $config = json_decode($rule['action_config'] ?? '', true) ?: [];
        switch ($rule['action_type']) {
            case 'email':
                if (empty($customer['email']) || empty($customer['consent'])) return 'skipped';
                $subject = self::fill($config['subject'] ?? 'A treat from {{business}}', $rule, $customer);
                $body = self::fill($config['body'] ?? '<p>Hi {{name}}, we would love to see you at {{business}}.</p>', $rule, $customer);
                MailService::queue($customer['email'], $subject, MailService::wrap($body), $customer['name'], 'automation', (int)$rule['id']);
                return 'queued';
            case 'sms':
                if (empty($customer['phone']) || empty($customer['sms_consent'])
                    || !empty($customer['sms_opt_out'])) return 'skipped';
                $text = strip_tags(self::fill($config['body'] ?? 'Hi {{name}}, a treat is waiting at {{business}}!', $rule, $customer));
                if (!preg_match('/\bSTOP\b/i', $text)) $text .= ' Reply STOP to opt out';
                SmsService::queue($customer['phone'], $text, $bid, $cid, 'automation', (int)$rule['id']);
                return SmsService::isDemo() ? 'queued' : 'queued';
            case 'push':
                PushService::notify($cid, $bid, 'automation',
                    strip_tags(self::fill($config['title'] ?? $rule['business_name'], $rule, $customer)),
                    strip_tags(self::fill($config['body'] ?? 'A treat is waiting for you.', $rule, $customer)));
                return 'sent';
            case 'bonus_stamps':
                $program = LoyaltyService::program($bid);
                if (!$program) return 'skipped';
                LoyaltyService::addStamps($bid, $cid, (int)$program['id'],
                    max(1, (int)($config['stamps'] ?? 1)), null, null, 'automation', $rule['name'], true, 0, false);
                return 'applied';
            case 'double_stamp_window':
                $hours = max(1, (int)($config['hours'] ?? 4));
                DB::update('businesses', [
                    'double_stamp_until' => date('Y-m-d H:i:s', time() + $hours * 3600),
                ], 'id=?', [$bid]);
                PushService::notify($cid, $bid, 'double_stamps', 'Double stamps at ' . $rule['business_name'] . '!',
                    'For the next ' . $hours . ' hours every visit earns double stamps.');
                return 'applied';
        }
        return 'skipped';
    }
}
