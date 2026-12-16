<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * 30-day win-back sequence (build 20261213l, GROWTH+ 'automations' gate).
 *
 * Enrollment: a customer with an active card who has not visited for the
 * owner-configured trigger (21/30/45 days, default 30) is enrolled by cron.
 * Steps fire at day offsets 0/2/5/10/15/21/25/30 from enrollment:
 *   Day0  SMS   friendly reminder, progress only, no offer
 *   Day2  Email new menu items + progress
 *   Day5  SMS   A: double stamps for 7 days (per-customer window)
 *               B: 1 free stamp added immediately        (A/B test)
 *   Day10 Email double-stamp reminder + feedback ask
 *   Day15 SMS   1 bonus stamp already added via the loyalty engine
 *   Day21 Email reward 2 stamps early OR discount % off with a one-time
 *               promo code (expires +7 days). Subject A/B test.
 *   Day25 SMS   urgency: discount ends in 3 days (same code)
 *   Day30 Email "Should we keep your card?" + free add-on, no expiry;
 *               the customer is then marked lapsed.
 *
 * Exit: the moment the customer returns (stamp / redemption / promo-code
 * redemption / purchase logged through LoyaltyService) the enrollment is
 * closed as 'returned', future steps are cancelled, a per-customer
 * double-stamp window (7 days) is opened and a welcome-back message is
 * sent (exempt from the 48h cap, still respects opt-out + SMS quiet
 * hours, falling back to email / push / in-app).
 *
 * Rules enforced here:
 *  - SMS only to opted-in customers (sms_consent, not sms_opt_out), every
 *    SMS template ends with STOP wording; inbound STOP/HELP handled by
 *    handleInboundSms() via POST /webhooks/sms/inbound.
 *  - SMS send window (quiet hours) default 11:00-19:00 customer local
 *    time (customers.timezone, else business timezone, else
 *    America/New_York), owner-configurable. Outside the window the step
 *    is deferred, never skipped.
 *  - Frequency cap: at most 1 marketing message per customer per 48h
 *    across campaigns + this sequence + automation rules (checked against
 *    winback_messages, campaign_recipients, automation_runs and
 *    sms_queue). A capped step is deferred to the end of the cap window.
 *  - Email carries the existing one-click unsubscribe link plus a
 *    List-Unsubscribe header (email_queue.list_unsubscribe).
 *  - After Day30 the customer is lapsed (business_customers.lapsed_at):
 *    excluded from campaigns and automation rules except birthday and
 *    seasonal campaigns (max 1 seasonal per 30 days). Returning clears
 *    the lapsed flag.
 *  - A/B assignment is deterministic by customer id hash and stored on
 *    the enrollment; a return within 7 days is attributed to the last
 *    step sent before the return (winback_messages.returned_within_7d).
 *
 * Sending goes through the existing sms_queue / email_queue / PushService
 * patterns, so demo mode (no Twilio/SMTP) queues + logs instead of
 * sending. Every send attempt is recorded in winback_messages.
 * All DB entry points fail soft pre-migration (007) so stamp/redeem
 * hooks can never break the loyalty engine.
 */
class WinbackService
{
    /** Step day offset => channel. */
    public const STEPS = [
        0 => 'sms', 2 => 'email', 5 => 'sms', 10 => 'email',
        15 => 'sms', 21 => 'email', 25 => 'sms', 30 => 'email',
    ];
    public const TRIGGER_DAYS = [21, 30, 45];
    public const CAP_HOURS = 48;
    public const DOUBLE_STAMP_DAYS = 7;
    public const PROMO_EXPIRY_DAYS = 7;
    public const WELCOME_STEP = -1;

    private static bool $inReturnHook = false;

    // ---------- Pure logic (unit-tested, no DB) ----------

    public static function validTriggerDays(int $days): bool
    {
        return in_array($days, self::TRIGGER_DAYS, true);
    }

    public static function normalizeTriggerDays(int $days): int
    {
        return self::validTriggerDays($days) ? $days : 30;
    }

    /** @return int[] step day offsets in order */
    public static function stepDays(): array
    {
        return array_keys(self::STEPS);
    }

    /** Next step day after $current (-1 = none sent yet), null when done. */
    public static function nextStepDay(int $current): ?int
    {
        foreach (self::stepDays() as $day) {
            if ($day > $current) return $day;
        }
        return null;
    }

    public static function stepDueAt(int $enrolledAt, int $stepDay): int
    {
        return $enrolledAt + $stepDay * 86400;
    }

    public static function firstName(string $name): string
    {
        $parts = preg_split('/\s+/', trim($name));
        return ($parts && $parts[0] !== '') ? $parts[0] : 'there';
    }

    /** Replace {tag} merge tags; unknown tags are left untouched. */
    public static function render(string $template, array $tags): string
    {
        $replace = [];
        foreach ($tags as $key => $value) $replace['{' . $key . '}'] = (string)$value;
        return strtr($template, $replace);
    }

    /**
     * Exact message templates. $variant only affects Day5 (offer) and
     * Day21 (subject). Returns channel/subject/preview/body (unrendered).
     */
    public static function templateFor(int $stepDay, string $variant = 'A'): array
    {
        switch ($stepDay) {
            case 0:
                return ['channel' => 'sms', 'subject' => null, 'preview' => null,
                    'body' => "Hi {first_name}, it's {business}. You're {left} stamps from a free {reward}. Your card's waiting: {link} Reply STOP to opt out"];
            case 2:
                return ['channel' => 'email',
                    'subject' => 'Your {reward} is {left} stamps away',
                    'preview' => 'Plus a few new things on the menu',
                    'body' => "Hi {first_name},\n\nIt's been a little while. Your card has {stamps} stamps, so you're only {left} visits from a free {reward}.\n\nSince your last visit, we've added {menu_item_1} and {menu_item_2}. Come try them and keep stamping.\n\nView my card → {link}\n\nSee you soon,\nThe {business} team"];
            case 5:
                if ($variant === 'B') {
                    return ['channel' => 'sms', 'subject' => null, 'preview' => null,
                        'body' => "Hi {first_name}, we added 1 free stamp to your {business} card. You're now {left} away from a free {reward}: {link} STOP to opt out"];
                }
                return ['channel' => 'sms', 'subject' => null, 'preview' => null,
                    'body' => "{first_name}, double stamps on your next visit to {business}, valid through {expiry}. Just show your card: {link} STOP to opt out"];
            case 10:
                return ['channel' => 'email',
                    'subject' => 'Double stamps end {expiry}',
                    'preview' => 'And a quick question for you',
                    'body' => "Hi {first_name},\n\nQuick reminder: your double-stamp bonus ends {expiry}. One visit gets you 2 stamps, which puts you {left} closer to your {reward}.\n\nWe'd also like to know if anything kept you away. Hit reply and tell us. A real person reads every message.\n\nOpen my card → {link}"];
            case 15:
                return ['channel' => 'sms', 'subject' => null, 'preview' => null,
                    'body' => "We added 1 free stamp to your {business} card, {first_name}. You're now {left} away from a free {reward}: {link} STOP to opt out"];
            case 21:
                return ['channel' => 'email',
                    'subject' => $variant === 'B'
                        ? '{first_name}, {discount}% off + your {reward} early — 7 days only'
                        : "We'd love to see you, so here's your {reward} early",
                    'preview' => 'Our best offer, for 7 days only',
                    'body' => "Hi {first_name},\n\nWe miss you, so here's our best offer: your {reward} now at 2 stamps short, or {discount}% off your next order. Your choice.\n\nShow code {code} at the counter by {expiry}.\n\nClaim my offer → {link}"];
            case 25:
                return ['channel' => 'sms', 'subject' => null, 'preview' => null,
                    'body' => "Last 3 days, {first_name}: {discount}% off at {business} with code {code}. Ends {expiry}. {link} STOP to opt out"];
            case 30:
                return ['channel' => 'email',
                    'subject' => 'Should we keep your card, {first_name}?',
                    'preview' => 'Your {stamps} stamps are still saved',
                    'body' => "Hi {first_name},\n\nWe haven't seen you in a while, and that's okay. Your {stamps} stamps are still saved, and they'll be here whenever you're ready.\n\nIf you'd rather not hear from us, unsubscribe here. If you'd still like to hear from us, enjoy a free {addon} on your next visit, no expiry.\n\nKeep my card → {link}\n\nThanks for being part of {business},\nThe team"];
            case self::WELCOME_STEP:
                return ['channel' => 'sms', 'subject' => null, 'preview' => null,
                    'body' => "Welcome back, {first_name}! Double stamps applied at {business}. You're {left} stamps from a free {reward}: {link}"];
        }
        return ['channel' => 'email', 'subject' => null, 'preview' => null, 'body' => ''];
    }

    /** Rendered message for a step: channel/subject/preview/body. */
    public static function stepMessage(int $stepDay, string $variant, array $tags): array
    {
        $tpl = self::templateFor($stepDay, $variant);
        return [
            'channel' => $tpl['channel'],
            'subject' => $tpl['subject'] !== null ? self::render($tpl['subject'], $tags) : null,
            'preview' => $tpl['preview'] !== null ? self::render($tpl['preview'], $tags) : null,
            'body' => self::render($tpl['body'], $tags),
        ];
    }

    /**
     * Deterministic A/B assignment by customer id hash. $which is 'day5'
     * or 'day21' so the two tests are independent. A/B off => always A.
     */
    public static function variantFor(int $customerId, string $which, bool $abEnabled = true): string
    {
        if (!$abEnabled) return 'A';
        return (crc32($customerId . ':winback:' . $which) % 2 === 0) ? 'A' : 'B';
    }

    public static function resolveTimezone(?string $customerTz, ?string $businessTz): string
    {
        foreach ([$customerTz, $businessTz] as $tz) {
            if ($tz && in_array($tz, timezone_identifiers_list(), true)) return $tz;
        }
        return 'America/New_York';
    }

    /**
     * Is $now inside the allowed SMS window [startHour, endHour) in the
     * customer's local timezone? Default 11:00-19:00. A window where
     * start > end wraps past midnight.
     */
    public static function inSendWindow(int $now, string $timezone, int $startHour = 11, int $endHour = 19): bool
    {
        $tz = new \DateTimeZone(self::resolveTimezone($timezone, null));
        $hour = (int)(new \DateTimeImmutable('@' . $now))->setTimezone($tz)->format('G');
        if ($startHour === $endHour) return true; // 24h window
        if ($startHour < $endHour) return $hour >= $startHour && $hour < $endHour;
        return $hour >= $startHour || $hour < $endHour;
    }

    /** Next timestamp at which the SMS window opens (or $now if open). */
    public static function nextSendWindowStart(int $now, string $timezone, int $startHour = 11, int $endHour = 19): int
    {
        if (self::inSendWindow($now, $timezone, $startHour, $endHour)) return $now;
        $tz = new \DateTimeZone(self::resolveTimezone($timezone, null));
        $local = (new \DateTimeImmutable('@' . $now))->setTimezone($tz);
        $candidate = $local->setTime($startHour, 0, 0);
        if ($candidate->getTimestamp() <= $now) $candidate = $candidate->modify('+1 day');
        return $candidate->getTimestamp();
    }

    /**
     * 48h frequency cap: if the last marketing message was sent within
     * the cap window, returns when the next may go out; else null.
     */
    public static function cappedUntil(?int $lastMessageAt, int $now, int $capHours = self::CAP_HOURS): ?int
    {
        if ($lastMessageAt === null) return null;
        $until = $lastMessageAt + $capHours * 3600;
        return $until > $now ? $until : null;
    }

    /**
     * When a due step may actually send, combining cap + SMS quiet
     * hours. Returns $now when it may send immediately. Email ignores
     * quiet hours; the cap applies to every channel.
     */
    public static function deferUntil(
        int $now, string $channel, ?int $lastMessageAt,
        string $timezone, int $startHour = 11, int $endHour = 19
    ): int {
        $when = $now;
        $cap = self::cappedUntil($lastMessageAt, $now);
        if ($cap !== null) $when = max($when, $cap);
        if ($channel === 'sms') {
            $when = self::nextSendWindowStart($when, $timezone, $startHour, $endHour);
        }
        return $when;
    }

    public static function generatePromoCodeString(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789'; // no 0/O/1/I/L
        $code = '';
        for ($i = 0; $i < 6; $i++) $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        return 'WB-' . $code;
    }

    /** Effective promo status at $now: active|redeemed|expired|revoked. */
    public static function promoStatus(array $promo, int $now): string
    {
        if (($promo['status'] ?? '') === 'redeemed') return 'redeemed';
        if (($promo['status'] ?? '') === 'revoked') return 'revoked';
        if (!empty($promo['expires_at']) && strtotime($promo['expires_at']) < $now) return 'expired';
        return 'active';
    }

    /** Early-reward option: card within 2 stamps of the reward. */
    public static function earlyRewardEligible(int $stampsCount, int $stampsRequired): bool
    {
        return $stampsRequired > 0 && $stampsCount >= $stampsRequired - 2;
    }

    /**
     * Lapsed eligibility for other marketing. $kind: 'campaign',
     * 'seasonal', 'birthday', 'automation'. Lapsed customers only get
     * birthday messages and seasonal campaigns (max 1 per 30 days).
     */
    public static function lapsedEligible(bool $lapsed, string $kind, ?int $lastSeasonalAt, int $now): bool
    {
        if (!$lapsed) return true;
        if ($kind === 'birthday') return true;
        if ($kind === 'seasonal') {
            return $lastSeasonalAt === null || ($now - $lastSeasonalAt) >= 30 * 86400;
        }
        return false;
    }

    public static function returnedWithin7d(int $sentAt, ?int $returnedAt): bool
    {
        return $returnedAt !== null && $returnedAt >= $sentAt
            && ($returnedAt - $sentAt) <= 7 * 86400;
    }

    /** Twilio request signature: base64(HMAC-SHA1(url + sorted k.v)). */
    public static function twilioSignature(string $url, array $params, string $authToken): string
    {
        ksort($params);
        $data = $url;
        foreach ($params as $key => $value) $data .= $key . $value;
        return base64_encode(hash_hmac('sha1', $data, $authToken, true));
    }

    public static function twilioSignatureValid(string $url, array $params, string $signature, string $authToken): bool
    {
        if ($signature === '' || $authToken === '') return false;
        return hash_equals(self::twilioSignature($url, $params, $authToken), $signature);
    }

    /** Inbound SMS keyword classification: stop|start|help|other. */
    public static function inboundKeyword(string $body): string
    {
        $word = strtoupper(trim(preg_split('/\s+/', trim($body))[0] ?? ''));
        if (in_array($word, ['STOP', 'STOPALL', 'UNSUBSCRIBE', 'CANCEL', 'END', 'QUIT'], true)) return 'stop';
        if (in_array($word, ['START', 'UNSTOP', 'YES'], true)) return 'start';
        if (in_array($word, ['HELP', 'INFO'], true)) return 'help';
        return 'other';
    }

    // ---------- Settings ----------

    public static function defaultSettings(int $businessId): array
    {
        return [
            'business_id' => $businessId, 'is_enabled' => 0, 'trigger_days' => 30,
            'discount_percent' => 20, 'addon_text' => 'topping',
            'menu_item_1' => 'a new seasonal special', 'menu_item_2' => 'a customer favourite',
            'quiet_start_hour' => 11, 'quiet_end_hour' => 19, 'ab_enabled' => 1,
        ];
    }

    public static function settings(int $businessId): ?array
    {
        try {
            return DB::one('SELECT * FROM winback_settings WHERE business_id=?', [$businessId]);
        } catch (\Throwable $e) {
            return null; // pre-migration 007
        }
    }

    public static function ensureSettings(int $businessId): array
    {
        $row = self::settings($businessId);
        if ($row) return $row;
        $defaults = self::defaultSettings($businessId);
        try {
            DB::query(
                'INSERT IGNORE INTO winback_settings
                 (business_id,is_enabled,trigger_days,discount_percent,addon_text,menu_item_1,menu_item_2,quiet_start_hour,quiet_end_hour,ab_enabled)
                 VALUES (?,?,?,?,?,?,?,?,?,?)',
                [$businessId, 0, 30, 20, 'topping', $defaults['menu_item_1'], $defaults['menu_item_2'], 11, 19, 1]
            );
            return self::settings($businessId) ?: $defaults;
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /** Validate + persist owner settings. Returns the saved row. */
    public static function saveSettings(int $businessId, array $input): array
    {
        self::ensureSettings($businessId);
        $data = [
            'is_enabled' => !empty($input['is_enabled']) ? 1 : 0,
            'trigger_days' => self::normalizeTriggerDays((int)($input['trigger_days'] ?? 30)),
            'discount_percent' => max(1, min(90, (int)($input['discount_percent'] ?? 20))),
            'addon_text' => trim((string)($input['addon_text'] ?? '')) ?: 'topping',
            'menu_item_1' => trim((string)($input['menu_item_1'] ?? '')) ?: 'a new seasonal special',
            'menu_item_2' => trim((string)($input['menu_item_2'] ?? '')) ?: 'a customer favourite',
            'quiet_start_hour' => max(0, min(23, (int)($input['quiet_start_hour'] ?? 11))),
            'quiet_end_hour' => max(0, min(23, (int)($input['quiet_end_hour'] ?? 19))),
            'ab_enabled' => !empty($input['ab_enabled']) ? 1 : 0,
        ];
        DB::update('winback_settings', $data, 'business_id=?', [$businessId]);
        AuditService::log('winback.settings_saved', $businessId, 'business', $businessId, $data);
        return self::settings($businessId) ?: array_merge(self::defaultSettings($businessId), $data);
    }

    // ---------- Merge tags / context ----------

    /**
     * Fresh context for one enrollment: business, customer, membership,
     * active card + program. Card/program may be null if the card was
     * completed/expired after enrollment (tags fall back gracefully).
     */
    private static function context(array $enrollment): ?array
    {
        $bid = (int)$enrollment['business_id'];
        $cid = (int)$enrollment['customer_id'];
        $business = DB::one('SELECT * FROM businesses WHERE id=?', [$bid]);
        $customer = DB::one('SELECT * FROM customers WHERE id=?', [$cid]);
        if (!$business || !$customer) return null;
        $membership = DB::one(
            'SELECT * FROM business_customers WHERE business_id=? AND customer_id=?', [$bid, $cid]
        );
        $card = null;
        $program = null;
        if (!empty($enrollment['card_id'])) {
            $card = DB::one('SELECT * FROM cards WHERE id=?', [(int)$enrollment['card_id']]);
        }
        if (!$card || $card['status'] !== 'active') {
            $card = DB::one(
                "SELECT * FROM cards WHERE business_id=? AND customer_id=? AND status='active' ORDER BY id DESC LIMIT 1",
                [$bid, $cid]
            ) ?: $card;
        }
        if ($card) $program = DB::one('SELECT * FROM loyalty_programs WHERE id=?', [(int)$card['program_id']]);
        if (!$program) $program = LoyaltyService::program($bid);
        return [
            'business' => $business, 'customer' => $customer,
            'membership' => $membership, 'card' => $card, 'program' => $program,
        ];
    }

    private static function tags(array $ctx, array $settings, array $extra = []): array
    {
        $card = $ctx['card'];
        $program = $ctx['program'];
        $stamps = $card ? (int)$card['stamps_count'] : 0;
        $required = $program ? max(1, (int)$program['stamps_required']) : 10;
        return array_merge([
            'first_name' => self::firstName($ctx['customer']['name']),
            'business' => $ctx['business']['name'],
            'stamps' => (string)$stamps,
            'left' => (string)max(0, $required - $stamps),
            // Templates already say "free {reward}"; strip a leading
            // "Free " from descriptions like "Free single scoop".
            'reward' => preg_replace('/^free\s+/i', '', $program['reward_description'] ?? 'item'),
            'link' => app_url('wallet'),
            'expiry' => '',
            'code' => '',
            'discount' => (string)(int)$settings['discount_percent'],
            'addon' => $settings['addon_text'],
            'menu_item_1' => $settings['menu_item_1'],
            'menu_item_2' => $settings['menu_item_2'],
        ], $extra);
    }

    /** Sample-data preview of every step (+ welcome-back) for the UI. */
    public static function previewMessages(array $settings, string $businessName): array
    {
        $tags = [
            'first_name' => 'Alex', 'business' => $businessName, 'stamps' => '6',
            'left' => '4', 'reward' => 'single scoop', 'link' => app_url('wallet'),
            'expiry' => date('M j', time() + 7 * 86400), 'code' => 'WB-ABC234',
            'discount' => (string)(int)$settings['discount_percent'],
            'addon' => $settings['addon_text'],
            'menu_item_1' => $settings['menu_item_1'],
            'menu_item_2' => $settings['menu_item_2'],
        ];
        $out = [];
        foreach (self::stepDays() as $day) {
            $variant = 'A';
            $out[] = ['day' => $day, 'variant' => $variant] + self::stepMessage($day, $variant, $tags);
            if ($day === 5 || $day === 21) {
                $out[] = ['day' => $day, 'variant' => 'B'] + self::stepMessage($day, 'B', $tags);
            }
        }
        $out[] = ['day' => self::WELCOME_STEP, 'variant' => 'A']
            + self::stepMessage(self::WELCOME_STEP, 'A', $tags);
        return $out;
    }

    // ---------- Frequency cap (message logs) ----------

    /**
     * Last marketing message timestamp for a customer at a business,
     * across win-back messages, campaign recipients, automation runs and
     * other queued SMS. Win-back/automation SMS rows are excluded from
     * sms_queue because they are already counted via their own logs.
     */
    public static function lastMessageAt(int $businessId, int $customerId): ?int
    {
        $queries = [
            ["SELECT MAX(UNIX_TIMESTAMP(wm.sent_at)) FROM winback_messages wm
              JOIN winback_enrollments we ON we.id=wm.enrollment_id
              WHERE we.business_id=? AND we.customer_id=? AND wm.sent_at IS NOT NULL", [$businessId, $customerId]],
            ["SELECT MAX(UNIX_TIMESTAMP(cr.created_at)) FROM campaign_recipients cr
              JOIN campaigns c ON c.id=cr.campaign_id
              WHERE c.business_id=? AND cr.customer_id=?", [$businessId, $customerId]],
            ["SELECT MAX(UNIX_TIMESTAMP(created_at)) FROM automation_runs
              WHERE business_id=? AND customer_id=? AND status IN ('sent','queued','applied')", [$businessId, $customerId]],
            ["SELECT MAX(UNIX_TIMESTAMP(created_at)) FROM sms_queue
              WHERE business_id=? AND customer_id=?
                AND (related_type IS NULL OR related_type NOT IN ('winback','automation','sms_join'))",
                [$businessId, $customerId]],
        ];
        $last = null;
        foreach ($queries as [$sql, $params]) {
            try {
                $value = DB::scalar($sql, $params);
                if ($value !== null) $last = max($last ?? 0, (int)$value);
            } catch (\Throwable $e) { /* table/column pre-migration */ }
        }
        return $last;
    }

    public static function isCapped(int $businessId, int $customerId, ?int $now = null): bool
    {
        return self::cappedUntil(self::lastMessageAt($businessId, $customerId), $now ?? time()) !== null;
    }

    // ---------- Enrollment ----------

    /**
     * Enroll quiet customers for every enabled, GROWTH+ business.
     * Eligible: last visit at least trigger_days ago, has an active
     * card, not lapsed, no active enrollment, and not already put
     * through the sequence for this same absence.
     */
    public static function enrollEligible(int $maxEnroll = 500): array
    {
        $summary = ['businesses' => 0, 'enrolled' => 0, 'skipped_plan' => 0, 'errors' => 0];
        try {
            $allSettings = DB::all(
                "SELECT ws.*, b.name AS business_name FROM winback_settings ws
                 JOIN businesses b ON b.id=ws.business_id
                 WHERE ws.is_enabled=1 AND b.status='active'"
            );
        } catch (\Throwable $e) {
            return $summary + ['error' => 'winback tables missing (run migration 007)'];
        }
        foreach ($allSettings as $settings) {
            if ($summary['enrolled'] >= $maxEnroll) break;
            $bid = (int)$settings['business_id'];
            if (!PlanService::hasFeature($bid, 'automations')) { $summary['skipped_plan']++; continue; }
            $summary['businesses']++;
            $trigger = self::normalizeTriggerDays((int)$settings['trigger_days']);
            try {
                $rows = DB::all(
                    "SELECT bc.customer_id, bc.last_visit_at, MIN(ca.id) AS card_id
                     FROM business_customers bc
                     JOIN cards ca ON ca.business_id=bc.business_id AND ca.customer_id=bc.customer_id AND ca.status='active'
                     WHERE bc.business_id=?
                       AND bc.lapsed_at IS NULL
                       AND bc.last_visit_at IS NOT NULL
                       AND bc.last_visit_at <= DATE_SUB(NOW(), INTERVAL ? DAY)
                       AND NOT EXISTS (SELECT 1 FROM winback_enrollments we
                                       WHERE we.business_id=bc.business_id AND we.customer_id=bc.customer_id
                                         AND (we.status='active' OR we.enrolled_at >= bc.last_visit_at))
                     GROUP BY bc.customer_id, bc.last_visit_at
                     ORDER BY bc.last_visit_at ASC
                     LIMIT " . (int)($maxEnroll - $summary['enrolled']),
                    [$bid, $trigger]
                );
            } catch (\Throwable $e) {
                $summary['errors']++;
                error_log('winback enroll query failed: ' . $e->getMessage());
                continue;
            }
            foreach ($rows as $row) {
                $cid = (int)$row['customer_id'];
                try {
                    DB::insert('winback_enrollments', [
                        'business_id' => $bid,
                        'customer_id' => $cid,
                        'card_id' => (int)$row['card_id'],
                        'enrolled_at' => date('Y-m-d H:i:s'),
                        'last_visit_at' => $row['last_visit_at'],
                        'current_step' => -1,
                        'status' => 'active',
                        'variant_day5' => self::variantFor($cid, 'day5', !empty($settings['ab_enabled'])),
                        'variant_day21' => self::variantFor($cid, 'day21', !empty($settings['ab_enabled'])),
                        'next_step_at' => date('Y-m-d H:i:s'),
                    ]);
                    $summary['enrolled']++;
                } catch (\Throwable $e) {
                    $summary['errors']++;
                }
            }
        }
        return $summary;
    }

    // ---------- Cron: send due steps ----------

    /** Cron entry point: enroll, detect returns, send due steps. */
    public static function runAll(int $maxSteps = 500): array
    {
        $summary = ['enrolled' => 0, 'sent' => 0, 'skipped' => 0, 'deferred' => 0,
                    'returned' => 0, 'lapsed' => 0, 'errors' => 0];
        $enroll = self::enrollEligible($maxSteps);
        $summary['enrolled'] = $enroll['enrolled'] ?? 0;
        if (isset($enroll['error'])) return $summary + ['error' => $enroll['error']];

        // Return sweep: catches visits logged outside the stamp/redeem
        // hooks (e.g. a purchase imported straight into last_visit_at).
        try {
            $returned = DB::all(
                "SELECT we.* FROM winback_enrollments we
                 JOIN business_customers bc ON bc.business_id=we.business_id AND bc.customer_id=we.customer_id
                 WHERE we.status='active' AND bc.last_visit_at IS NOT NULL AND bc.last_visit_at > we.enrolled_at
                 LIMIT 200"
            );
            foreach ($returned as $enrollment) {
                if (self::onReturn((int)$enrollment['business_id'], (int)$enrollment['customer_id'], 'visit_detected')) {
                    $summary['returned']++;
                }
            }
        } catch (\Throwable $e) { $summary['errors']++; }

        try {
            $due = DB::all(
                "SELECT we.* FROM winback_enrollments we
                 JOIN winback_settings ws ON ws.business_id=we.business_id AND ws.is_enabled=1
                 JOIN businesses b ON b.id=we.business_id AND b.status='active'
                 WHERE we.status='active' AND we.next_step_at IS NOT NULL AND we.next_step_at<=NOW()
                 ORDER BY we.next_step_at ASC LIMIT " . (int)$maxSteps
            );
        } catch (\Throwable $e) {
            return $summary + ['error' => 'winback tables missing (run migration 007)'];
        }
        foreach ($due as $enrollment) {
            if (!PlanService::hasFeature((int)$enrollment['business_id'], 'automations')) continue;
            try {
                $result = self::processEnrollment($enrollment);
                if (isset($summary[$result])) $summary[$result]++;
            } catch (\Throwable $e) {
                $summary['errors']++;
                error_log('winback step failed for enrollment ' . $enrollment['id'] . ': ' . $e->getMessage());
                // Retry in an hour rather than hammering every cron run.
                try {
                    DB::update('winback_enrollments',
                        ['next_step_at' => date('Y-m-d H:i:s', time() + 3600)],
                        'id=? AND status=?', [(int)$enrollment['id'], 'active']);
                } catch (\Throwable $ignored) {}
            }
        }
        return $summary;
    }

    /**
     * Process the next due step of one enrollment.
     * Returns sent|skipped|deferred|returned|lapsed.
     */
    public static function processEnrollment(array $enrollment, ?int $now = null): string
    {
        $now = $now ?? time();
        $bid = (int)$enrollment['business_id'];
        $cid = (int)$enrollment['customer_id'];
        $settings = self::ensureSettings($bid);
        $ctx = self::context($enrollment);
        if (!$ctx) {
            DB::update('winback_enrollments', ['status' => 'completed', 'next_step_at' => null],
                'id=?', [(int)$enrollment['id']]);
            return 'skipped';
        }
        // Returned since enrollment (hook normally beats cron to this).
        $membership = $ctx['membership'];
        if ($membership && !empty($membership['last_visit_at'])
            && strtotime($membership['last_visit_at']) > strtotime($enrollment['enrolled_at'])) {
            self::onReturn($bid, $cid, 'visit_detected');
            return 'returned';
        }

        $stepDay = self::nextStepDay((int)$enrollment['current_step']);
        if ($stepDay === null) {
            DB::update('winback_enrollments', ['status' => 'completed', 'next_step_at' => null],
                'id=?', [(int)$enrollment['id']]);
            return 'skipped';
        }
        $variant = $stepDay === 5 ? ($enrollment['variant_day5'] ?? 'A')
            : ($stepDay === 21 ? ($enrollment['variant_day21'] ?? 'A') : 'A');
        $channel = self::STEPS[$stepDay];
        $customer = $ctx['customer'];
        $timezone = self::resolveTimezone($customer['timezone'] ?? null, $ctx['business']['timezone'] ?? null);

        // Consent gate: a step whose channel the customer never opted
        // into is recorded as skipped and the sequence moves on (the
        // offer itself is still applied below so it is waiting in their
        // wallet if they visit).
        $skipStatus = null;
        if ($channel === 'sms') {
            if (!empty($customer['sms_opt_out'])) $skipStatus = 'skipped_opt_out';
            elseif (empty($customer['sms_consent']) || empty($customer['phone'])) $skipStatus = 'skipped_no_consent';
        } else {
            if (empty($customer['consent']) || empty($customer['email'])) $skipStatus = 'skipped_no_consent';
        }

        if ($skipStatus === null) {
            // Quiet hours + 48h cap: defer, never skip.
            $defer = self::deferUntil(
                $now, $channel, self::lastMessageAt($bid, $cid), $timezone,
                (int)$settings['quiet_start_hour'], (int)$settings['quiet_end_hour']
            );
            if ($defer > $now) {
                DB::update('winback_enrollments',
                    ['next_step_at' => date('Y-m-d H:i:s', $defer)],
                    'id=? AND status=?', [(int)$enrollment['id'], 'active']);
                return 'deferred';
            }
        }

        // Apply the step's offer BEFORE rendering so {left}/{expiry}/
        // {code} reflect reality.
        $extra = self::applyOffer($enrollment, $ctx, $settings, $stepDay, $variant, $now);
        $ctx = self::context($enrollment) ?: $ctx; // refresh card after bonus stamps
        $message = self::stepMessage($stepDay, $variant, self::tags($ctx, $settings, $extra));

        if ($skipStatus !== null) {
            self::recordMessage($enrollment, $stepDay, $channel, $variant, $skipStatus, null, $message['body']);
            $result = 'skipped';
        } elseif ($channel === 'sms') {
            SmsService::queue($customer['phone'], $message['body'], $bid, $cid, 'winback', (int)$enrollment['id']);
            self::recordMessage($enrollment, $stepDay, $channel, $variant,
                SmsService::isDemo() ? 'demo' : 'queued', $now, $message['body']);
            $result = 'sent';
        } else {
            $unsubscribeUrl = app_url('unsubscribe/' . $customer['unsubscribe_token']);
            MailService::queue(
                $customer['email'], (string)$message['subject'],
                MailService::wrap(self::emailHtml($message, $unsubscribeUrl)),
                $customer['name'], 'winback', (int)$enrollment['id'], null,
                '<' . $unsubscribeUrl . '>'
            );
            self::recordMessage($enrollment, $stepDay, $channel, $variant, 'queued', $now, $message['body']);
            $result = 'sent';
        }

        // Advance (or finish + lapse after Day30).
        if ($stepDay === 30) {
            DB::query(
                'UPDATE business_customers SET lapsed_at=NOW() WHERE business_id=? AND customer_id=? AND lapsed_at IS NULL',
                [$bid, $cid]
            );
            DB::update('winback_enrollments', [
                'current_step' => 30, 'status' => 'lapsed', 'next_step_at' => null,
            ], 'id=?', [(int)$enrollment['id']]);
            AuditService::log('winback.lapsed', $bid, 'customer', $cid,
                ['enrollment_id' => (int)$enrollment['id']]);
            return 'lapsed';
        }
        $nextDay = self::nextStepDay($stepDay);
        DB::update('winback_enrollments', [
            'current_step' => $stepDay,
            'next_step_at' => $nextDay === null ? null
                : date('Y-m-d H:i:s', self::stepDueAt(strtotime($enrollment['enrolled_at']), $nextDay)),
            'status' => $nextDay === null ? 'completed' : 'active',
        ], 'id=?', [(int)$enrollment['id']]);
        return $result;
    }

    /**
     * Apply a step's offer; returns extra merge tags (expiry/code).
     * Bonus stamps go through LoyaltyService with source 'automation'
     * and countAsVisit=false so they respect card/reward logic without
     * looking like a return visit.
     */
    private static function applyOffer(
        array $enrollment, array $ctx, array $settings,
        int $stepDay, string $variant, int $now
    ): array {
        $bid = (int)$enrollment['business_id'];
        $cid = (int)$enrollment['customer_id'];
        switch ($stepDay) {
            case 5:
                if ($variant === 'B') {
                    self::bonusStamp($bid, $cid, $ctx, 'Win-back Day 5 free stamp (variant B)');
                    return [];
                }
                $until = $now + self::DOUBLE_STAMP_DAYS * 86400;
                self::openDoubleStampWindow($bid, $cid, $until);
                return ['expiry' => date('M j', $until)];
            case 10:
                $until = !empty($ctx['membership']['double_stamp_until'])
                    ? strtotime($ctx['membership']['double_stamp_until'])
                    : strtotime($enrollment['enrolled_at']) + 12 * 86400; // Day5 + 7d
                return ['expiry' => date('M j', $until)];
            case 15:
                self::bonusStamp($bid, $cid, $ctx, 'Win-back Day 15 bonus stamp');
                return [];
            case 21:
            case 25:
                $promo = self::ensurePromoCode($enrollment, $settings, $now);
                return [
                    'code' => $promo['code'],
                    'expiry' => date('M j', strtotime($promo['expires_at'])),
                ];
        }
        return [];
    }

    private static function bonusStamp(int $bid, int $cid, array $ctx, string $note): void
    {
        $program = $ctx['program'] ?: LoyaltyService::program($bid);
        if (!$program) return;
        LoyaltyService::addStamps($bid, $cid, (int)$program['id'], 1, null, null,
            'automation', $note, true, 0, false);
    }

    /** Per-customer double-stamp window (business_customers). */
    public static function openDoubleStampWindow(int $bid, int $cid, int $until): void
    {
        try {
            DB::query(
                'UPDATE business_customers
                 SET double_stamp_until=GREATEST(COALESCE(double_stamp_until, ?), ?)
                 WHERE business_id=? AND customer_id=?',
                [date('Y-m-d H:i:s', $until), date('Y-m-d H:i:s', $until), $bid, $cid]
            );
        } catch (\Throwable $e) { /* pre-migration column */ }
    }

    /** Record a send attempt (one row per enrollment+step+channel). */
    private static function recordMessage(
        array $enrollment, int $stepDay, string $channel, string $variant,
        string $status, ?int $sentAt, string $body
    ): void {
        try {
            DB::query(
                'INSERT INTO winback_messages
                 (enrollment_id,step_day,channel,variant,status,sent_at,body)
                 VALUES (?,?,?,?,?,?,?)
                 ON DUPLICATE KEY UPDATE status=VALUES(status), sent_at=VALUES(sent_at), body=VALUES(body)',
                [(int)$enrollment['id'], $stepDay, $channel, $variant, $status,
                 $sentAt ? date('Y-m-d H:i:s', $sentAt) : null, substr($body, 0, 1000)]
            );
        } catch (\Throwable $e) {
            error_log('winback message log failed: ' . $e->getMessage());
        }
    }

    /** Plain-text template body -> email HTML with preview + unsubscribe. */
    private static function emailHtml(array $message, string $unsubscribeUrl): string
    {
        $html = '';
        if (!empty($message['preview'])) {
            $html .= '<div style="display:none;max-height:0;overflow:hidden">'
                . e($message['preview']) . '</div>';
        }
        foreach (preg_split("/\n\n+/", trim($message['body'])) as $paragraph) {
            $text = e(trim($paragraph));
            // Linkify the card link and the Day30 "unsubscribe here".
            $text = preg_replace(
                '#(https?://[^\s<]+)#',
                '<a href="$1">$1</a>', $text
            );
            $text = str_replace(
                'unsubscribe here',
                '<a href="' . e($unsubscribeUrl) . '">unsubscribe here</a>', $text
            );
            $html .= '<p>' . nl2br($text) . '</p>';
        }
        $html .= '<p style="color:#888;font-size:12px">Don\'t want these emails? '
            . '<a href="' . e($unsubscribeUrl) . '">Unsubscribe</a></p>';
        return $html;
    }

    // ---------- Exit on return ----------

    /**
     * The customer came back (stamp/redemption/purchase). Closes any
     * active enrollment as 'returned', cancels future steps, clears the
     * lapsed flag, opens a 7-day per-customer double-stamp window and
     * sends the welcome-back message. Returns the closed enrollment or
     * null when there was nothing active. Never throws: hooks in the
     * loyalty engine must not break stamping (incl. pre-migration).
     */
    public static function onReturn(int $businessId, int $customerId, string $source = 'stamp'): ?array
    {
        if (self::$inReturnHook) return null;
        self::$inReturnHook = true;
        try {
            // Returning always un-lapses, sequence or not.
            try {
                DB::query(
                    'UPDATE business_customers SET lapsed_at=NULL WHERE business_id=? AND customer_id=? AND lapsed_at IS NOT NULL',
                    [$businessId, $customerId]
                );
            } catch (\Throwable $e) { /* pre-migration */ }

            $enrollment = DB::one(
                "SELECT * FROM winback_enrollments
                 WHERE business_id=? AND customer_id=? AND status='active'
                 ORDER BY id DESC LIMIT 1",
                [$businessId, $customerId]
            );
            if (!$enrollment) return null;

            $now = time();
            DB::update('winback_enrollments', [
                'status' => 'returned',
                'returned_at' => date('Y-m-d H:i:s', $now),
                'next_step_at' => null,
            ], 'id=?', [(int)$enrollment['id']]);

            // Attribute the return to the last step sent within 7 days.
            $lastStep = DB::one(
                'SELECT * FROM winback_messages
                 WHERE enrollment_id=? AND sent_at IS NOT NULL AND step_day>=0
                 ORDER BY sent_at DESC LIMIT 1',
                [(int)$enrollment['id']]
            );
            if ($lastStep && self::returnedWithin7d(strtotime($lastStep['sent_at']), $now)) {
                DB::update('winback_messages', ['returned_within_7d' => 1],
                    'id=?', [(int)$lastStep['id']]);
            }

            self::openDoubleStampWindow($businessId, $customerId,
                $now + self::DOUBLE_STAMP_DAYS * 86400);
            AuditService::log('winback.returned', $businessId, 'customer', $customerId, [
                'enrollment_id' => (int)$enrollment['id'], 'source' => $source,
                'attributed_step' => $lastStep['step_day'] ?? null,
            ]);
            self::sendWelcomeBack($enrollment, $now);
            $enrollment['status'] = 'returned';
            $enrollment['returned_at'] = date('Y-m-d H:i:s', $now);
            return $enrollment;
        } catch (\Throwable $e) {
            error_log('winback onReturn failed: ' . $e->getMessage());
            return null;
        } finally {
            self::$inReturnHook = false;
        }
    }

    /**
     * Welcome-back message: exempt from the 48h cap, but SMS still
     * respects opt-out/consent and quiet hours — outside the window (or
     * without SMS consent) it falls back to email, then push/in-app.
     */
    private static function sendWelcomeBack(array $enrollment, int $now): void
    {
        $bid = (int)$enrollment['business_id'];
        $cid = (int)$enrollment['customer_id'];
        $settings = self::ensureSettings($bid);
        $ctx = self::context($enrollment);
        if (!$ctx) return;
        $customer = $ctx['customer'];
        $message = self::stepMessage(self::WELCOME_STEP, 'A', self::tags($ctx, $settings));
        $timezone = self::resolveTimezone($customer['timezone'] ?? null, $ctx['business']['timezone'] ?? null);

        if (!empty($customer['phone']) && !empty($customer['sms_consent'])
            && empty($customer['sms_opt_out'])
            && self::inSendWindow($now, $timezone,
                (int)$settings['quiet_start_hour'], (int)$settings['quiet_end_hour'])) {
            SmsService::queue($customer['phone'], $message['body'], $bid, $cid,
                'winback', (int)$enrollment['id']);
            self::recordMessage($enrollment, self::WELCOME_STEP, 'sms', 'A',
                SmsService::isDemo() ? 'demo' : 'queued', $now, $message['body']);
            return;
        }
        if (!empty($customer['email']) && !empty($customer['consent'])) {
            $unsubscribeUrl = app_url('unsubscribe/' . $customer['unsubscribe_token']);
            MailService::queue(
                $customer['email'],
                'Welcome back to ' . $ctx['business']['name'] . '!',
                MailService::wrap(self::emailHtml(
                    ['preview' => 'Double stamps applied', 'body' => $message['body']],
                    $unsubscribeUrl
                )),
                $customer['name'], 'winback', (int)$enrollment['id'], null,
                '<' . $unsubscribeUrl . '>'
            );
            self::recordMessage($enrollment, self::WELCOME_STEP, 'email', 'A',
                'queued', $now, $message['body']);
            return;
        }
        PushService::notify($cid, $bid, 'winback_welcome',
            'Welcome back to ' . $ctx['business']['name'] . '!', $message['body']);
        self::recordMessage($enrollment, self::WELCOME_STEP, 'push', 'A',
            'sent', $now, $message['body']);
    }

    // ---------- Promo codes ----------

    /** The enrollment's Day21 code, generating it on first use. */
    private static function ensurePromoCode(array $enrollment, array $settings, int $now): array
    {
        if (!empty($enrollment['promo_code_id'])) {
            $existing = DB::one('SELECT * FROM promo_codes WHERE id=?',
                [(int)$enrollment['promo_code_id']]);
            if ($existing) return $existing;
        }
        // Expiry anchored to Day21 + 7 days (= Day28) even if the step
        // itself was deferred, so Day25 "ends in 3 days" stays true.
        $expiry = self::stepDueAt(strtotime($enrollment['enrolled_at']), 21)
            + self::PROMO_EXPIRY_DAYS * 86400;
        if ($expiry <= $now) $expiry = $now + self::PROMO_EXPIRY_DAYS * 86400;
        $promo = self::createPromoCode(
            (int)$enrollment['business_id'], (int)$enrollment['customer_id'],
            (int)$enrollment['id'], (int)$settings['discount_percent'],
            $expiry, 'early_reward',
            'Win-back Day 21: reward 2 stamps early OR '
                . (int)$settings['discount_percent'] . '% off (customer choice)'
        );
        DB::update('winback_enrollments', ['promo_code_id' => (int)$promo['id']],
            'id=?', [(int)$enrollment['id']]);
        return $promo;
    }

    public static function createPromoCode(
        int $businessId, ?int $customerId, ?int $enrollmentId,
        int $discountPercent, int $expiresAt, string $type = 'discount',
        string $note = ''
    ): array {
        for ($attempt = 0; $attempt < 10; $attempt++) {
            $code = self::generatePromoCodeString();
            try {
                $id = DB::insert('promo_codes', [
                    'business_id' => $businessId,
                    'customer_id' => $customerId,
                    'enrollment_id' => $enrollmentId,
                    'code' => $code,
                    'type' => $type,
                    'discount_percent' => max(0, min(90, $discountPercent)),
                    'status' => 'active',
                    'expires_at' => date('Y-m-d H:i:s', $expiresAt),
                    'note' => $note ?: null,
                ]);
                return DB::one('SELECT * FROM promo_codes WHERE id=?', [$id]);
            } catch (\Throwable $e) {
                if ($attempt === 9) throw $e; // unique-code collision x10
            }
        }
        throw new \RuntimeException('Could not generate a unique promo code.');
    }

    /** Tenant-scoped lookup for the staff/owner redeem page. */
    public static function lookupPromo(int $businessId, string $code): ?array
    {
        try {
            $promo = DB::one(
                'SELECT pc.*, c.name AS customer_name FROM promo_codes pc
                 LEFT JOIN customers c ON c.id=pc.customer_id
                 WHERE pc.business_id=? AND pc.code=?',
                [$businessId, strtoupper(trim($code))]
            );
        } catch (\Throwable $e) {
            return null;
        }
        if (!$promo) return null;
        $promo['effective_status'] = self::promoStatus($promo, time());
        // Early-reward eligibility against the customer's current card.
        $promo['early_reward_eligible'] = false;
        $promo['stamps_count'] = null;
        $promo['stamps_required'] = null;
        if ($promo['customer_id']) {
            $card = DB::one(
                "SELECT ca.stamps_count, p.stamps_required FROM cards ca
                 JOIN loyalty_programs p ON p.id=ca.program_id
                 WHERE ca.business_id=? AND ca.customer_id=? AND ca.status='active'
                 ORDER BY ca.id DESC LIMIT 1",
                [$businessId, (int)$promo['customer_id']]
            );
            if ($card) {
                $promo['stamps_count'] = (int)$card['stamps_count'];
                $promo['stamps_required'] = (int)$card['stamps_required'];
                $promo['early_reward_eligible'] = self::earlyRewardEligible(
                    (int)$card['stamps_count'], (int)$card['stamps_required']);
            }
        }
        return $promo;
    }

    /**
     * Redeem a promo code once. $redeemAs: 'discount' | 'early_reward'
     * | 'auto' (early reward when the card is within 2 stamps of the
     * reward, else discount). Early-reward redemption issues the reward
     * through the loyalty engine and starts a fresh card, exactly like
     * completing the card. Expired/reused codes are rejected. Throws
     * RuntimeException with a staff-friendly message on rejection
     * (the code is NOT consumed when early_reward is chosen but the
     * card is not close enough — staff can retry as discount).
     */
    public static function redeemPromo(
        int $businessId, string $code, ?int $staffId, string $redeemAs = 'auto'
    ): array {
        $promo = self::lookupPromo($businessId, $code);
        if (!$promo) throw new \RuntimeException('Code not found for this business.');
        $status = $promo['effective_status'];
        if ($status === 'redeemed') throw new \RuntimeException('This code has already been redeemed.');
        if ($status === 'revoked') throw new \RuntimeException('This code has been revoked.');
        if ($status === 'expired') {
            DB::update('promo_codes', ['status' => 'expired'], 'id=?', [(int)$promo['id']]);
            throw new \RuntimeException('This code expired on '
                . date('M j, Y', strtotime($promo['expires_at'])) . '.');
        }

        $useEarlyReward = $redeemAs === 'early_reward'
            || ($redeemAs === 'auto' && $promo['type'] === 'early_reward'
                && $promo['early_reward_eligible']);
        if ($redeemAs === 'early_reward' && !$promo['early_reward_eligible']) {
            throw new \RuntimeException(
                'Early reward needs the card within 2 stamps of the reward'
                . ($promo['stamps_count'] !== null
                    ? ' (currently ' . $promo['stamps_count'] . ' of ' . $promo['stamps_required'] . ')'
                    : '')
                . '. Redeem as the ' . (int)$promo['discount_percent'] . '% discount instead.');
        }

        $reward = null;
        if ($useEarlyReward) {
            $customerId = (int)$promo['customer_id'];
            $card = DB::one(
                "SELECT ca.*, p.reward_description FROM cards ca
                 JOIN loyalty_programs p ON p.id=ca.program_id
                 WHERE ca.business_id=? AND ca.customer_id=? AND ca.status='active'
                 ORDER BY ca.id DESC LIMIT 1",
                [$businessId, $customerId]
            );
            $program = $card
                ? DB::one('SELECT * FROM loyalty_programs WHERE id=?', [(int)$card['program_id']])
                : LoyaltyService::program($businessId);
            if (!$program) throw new \RuntimeException('No loyalty program found for this business.');
            $reward = LoyaltyService::issueReward($businessId, $customerId, $program,
                $card ? (int)$card['id'] : null,
                $program['reward_description'] . ' (win-back early reward)');
            if ($card) {
                // Card completes early: close it and start a fresh one.
                DB::update('cards', [
                    'status' => 'completed', 'completed_at' => date('Y-m-d H:i:s'),
                ], 'id=?', [(int)$card['id']]);
                DB::insert('cards', [
                    'business_id' => $businessId, 'customer_id' => $customerId,
                    'program_id' => (int)$program['id'], 'stamps_count' => 0,
                    'visits_count' => 0, 'status' => 'active',
                    'expires_at' => (int)$program['expiry_days'] > 0
                        ? date('Y-m-d H:i:s', time() + (int)$program['expiry_days'] * 86400) : null,
                ]);
            }
        }

        DB::update('promo_codes', [
            'status' => 'redeemed',
            'redeemed_at' => date('Y-m-d H:i:s'),
            'redeemed_by' => $staffId,
            'redeemed_as' => $useEarlyReward ? 'early_reward' : 'discount',
            'reward_id' => $reward ? (int)$reward['id'] : null,
        ], 'id=? AND status=?', [(int)$promo['id'], 'active']);
        AuditService::log('promo.redeemed', $businessId, 'promo_code', (int)$promo['id'], [
            'code' => $promo['code'], 'customer_id' => $promo['customer_id'],
            'redeemed_as' => $useEarlyReward ? 'early_reward' : 'discount',
            'discount_percent' => (int)$promo['discount_percent'],
            'reward_id' => $reward['id'] ?? null,
        ], $staffId);

        // Showing up to redeem is a return visit.
        if ($promo['customer_id']) {
            try {
                DB::query(
                    'UPDATE business_customers SET last_visit_at=NOW() WHERE business_id=? AND customer_id=?',
                    [$businessId, (int)$promo['customer_id']]
                );
            } catch (\Throwable $e) {}
            self::onReturn($businessId, (int)$promo['customer_id'], 'promo_redeemed');
        }

        $redeemed = self::lookupPromo($businessId, $code);
        $redeemed['reward'] = $reward;
        $redeemed['redeemed_as'] = $useEarlyReward ? 'early_reward' : 'discount';
        return $redeemed;
    }

    // ---------- Inbound SMS (STOP / HELP / START) ----------

    /**
     * Handle a Twilio-style inbound SMS (From/Body). STOP opts the
     * customer out everywhere and closes active enrollments as
     * 'opted_out'; START opts back in; HELP queues the help text.
     * Returns ['keyword'=>..., 'customer_id'=>?int, 'reply'=>?string].
     */
    public static function handleInboundSms(string $from, string $body): array
    {
        $keyword = self::inboundKeyword($body);
        $normalized = SmsService::normalizePhone($from);
        $customer = null;
        if ($normalized !== '') {
            $last10 = substr(preg_replace('/\D/', '', $normalized), -10);
            $candidates = DB::all(
                'SELECT * FROM customers WHERE phone IS NOT NULL AND phone LIKE ?',
                ['%' . $last10]
            );
            foreach ($candidates as $row) {
                if (SmsService::normalizePhone($row['phone']) === $normalized) {
                    $customer = $row;
                    break;
                }
            }
        }
        $reply = null;
        if ($customer) {
            $cid = (int)$customer['id'];
            if ($keyword === 'stop') {
                try {
                    DB::update('customers', ['sms_opt_out' => 1, 'sms_consent' => 0], 'id=?', [$cid]);
                } catch (\Throwable $e) {
                    DB::update('customers', ['sms_consent' => 0], 'id=?', [$cid]);
                }
                try {
                    DB::query(
                        "UPDATE winback_enrollments SET status='opted_out', next_step_at=NULL
                         WHERE customer_id=? AND status='active'",
                        [$cid]
                    );
                } catch (\Throwable $e) { /* pre-migration */ }
                AuditService::log('sms.opted_out', null, 'customer', $cid, ['from' => $normalized]);
                // No confirmation SMS: carriers send the STOP receipt,
                // and texting after STOP is exactly what they opted out of.
            } elseif ($keyword === 'start') {
                try {
                    DB::update('customers', ['sms_opt_out' => 0, 'sms_consent' => 1], 'id=?', [$cid]);
                } catch (\Throwable $e) {
                    DB::update('customers', ['sms_consent' => 1], 'id=?', [$cid]);
                }
                AuditService::log('sms.opted_in', null, 'customer', $cid, ['from' => $normalized]);
                $reply = 'You are opted back in to loyalty texts. Reply STOP to opt out, HELP for help.';
            } elseif ($keyword === 'help') {
                $reply = 'LoyaltyStamp: loyalty card updates from your favourite shops. '
                    . 'Msg & data rates may apply. Reply STOP to opt out.';
            }
            if ($reply !== null) {
                SmsService::queue($customer['phone'], $reply, null, $cid, 'winback_help', null);
            }
        } else {
            error_log("[SMS inbound] unknown sender $normalized: $body");
        }
        return [
            'keyword' => $keyword,
            'customer_id' => $customer ? (int)$customer['id'] : null,
            'reply' => $reply,
        ];
    }

    // ---------- Tracking dashboard ----------

    public static function stats(int $businessId): array
    {
        $empty = [
            'counts' => ['enrolled' => 0, 'active' => 0, 'returned' => 0,
                         'lapsed' => 0, 'opted_out' => 0, 'completed' => 0],
            'steps' => [], 'ab' => [], 'recent' => [],
        ];
        try {
            foreach (DB::all(
                'SELECT status, COUNT(*) AS n FROM winback_enrollments WHERE business_id=? GROUP BY status',
                [$businessId]
            ) as $row) {
                $empty['counts']['enrolled'] += (int)$row['n'];
                if (isset($empty['counts'][$row['status']])) {
                    $empty['counts'][$row['status']] = (int)$row['n'];
                }
            }
            $stepRows = DB::all(
                "SELECT wm.step_day, wm.channel,
                        SUM(wm.sent_at IS NOT NULL) AS sent,
                        SUM(wm.returned_within_7d) AS returned
                 FROM winback_messages wm
                 JOIN winback_enrollments we ON we.id=wm.enrollment_id
                 WHERE we.business_id=? AND wm.step_day>=0
                 GROUP BY wm.step_day, wm.channel ORDER BY wm.step_day",
                [$businessId]
            );
            $byStep = [];
            foreach ($stepRows as $row) $byStep[(int)$row['step_day']] = $row;
            foreach (self::STEPS as $day => $channel) {
                $sent = (int)($byStep[$day]['sent'] ?? 0);
                $returned = (int)($byStep[$day]['returned'] ?? 0);
                $empty['steps'][] = [
                    'day' => $day, 'channel' => $channel, 'sent' => $sent,
                    'returned' => $returned,
                    'rate' => $sent > 0 ? round(100 * $returned / $sent, 1) : null,
                ];
            }
            foreach ([5, 21] as $day) {
                foreach (['A', 'B'] as $variant) {
                    $row = DB::one(
                        "SELECT SUM(wm.sent_at IS NOT NULL) AS sent,
                                SUM(wm.returned_within_7d) AS returned
                         FROM winback_messages wm
                         JOIN winback_enrollments we ON we.id=wm.enrollment_id
                         WHERE we.business_id=? AND wm.step_day=? AND wm.variant=?",
                        [$businessId, $day, $variant]
                    );
                    $sent = (int)($row['sent'] ?? 0);
                    $returned = (int)($row['returned'] ?? 0);
                    $empty['ab'][] = [
                        'day' => $day, 'variant' => $variant, 'sent' => $sent,
                        'returned' => $returned,
                        'rate' => $sent > 0 ? round(100 * $returned / $sent, 1) : null,
                    ];
                }
            }
            $empty['recent'] = DB::all(
                'SELECT we.*, c.name AS customer_name, c.email AS customer_email
                 FROM winback_enrollments we
                 JOIN customers c ON c.id=we.customer_id
                 WHERE we.business_id=? ORDER BY we.id DESC LIMIT 25',
                [$businessId]
            );
        } catch (\Throwable $e) { /* pre-migration: zeros */ }
        return $empty;
    }
}
