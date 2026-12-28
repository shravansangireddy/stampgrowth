<?php
namespace App\Services;

use App\Core\DB;

/**
 * Loyalty engine: stamp cards, points-per-dollar and visit tiers.
 * Pure helpers (cooldown / daily cap / reward math) are unit-tested in tests/.
 */
class LoyaltyService
{
    // ---------- Pure logic (no DB) ----------

    /** Mask a phone for list views: keep last 2 digits. */
    public static function maskPhone(?string $phone): string
    {
        $digits = preg_replace('/\D/', '', (string)$phone);
        if (strlen($digits) < 4) return $phone ? '•••' : '';
        return '••• ••• ••' . substr($digits, -2);
    }

    /** Mask an email for list views: first letter + domain. */
    public static function maskEmail(?string $email): string
    {
        $email = trim((string)$email);
        if ($email === '' || !str_contains($email, '@')) return '';
        [$local, $domain] = explode('@', $email, 2);
        return substr($local, 0, 1) . '•••@' . $domain;
    }
    public static function cooldownActive(?int $lastStampAt, int $cooldownMinutes, int $now): bool
    {
        if ($lastStampAt === null || $cooldownMinutes <= 0) return false;
        return ($now - $lastStampAt) < $cooldownMinutes * 60;
    }

    public static function exceedsDailyCap(int $stampsToday, int $quantity, int $maxPerDay): bool
    {
        if ($maxPerDay <= 0) return false; // 0 = unlimited
        return ($stampsToday + $quantity) > $maxPerDay;
    }

    /** How many full cards (rewards) a stamp total completes, and the remainder. */
    public static function cardMath(int $currentStamps, int $add, int $required): array
    {
        if ($required <= 0) $required = 10;
        $total = $currentStamps + $add;
        return ['rewards' => intdiv($total, $required), 'remainder' => $total % $required];
    }

    public static function pointsForAmount(float $amount, float $pointsPerDollar): int
    {
        return (int)floor(max(0, $amount) * max(0, $pointsPerDollar));
    }

    public static function tierForVisits(int $visits, array $tiers): string
    {
        // $tiers: [['name'=>'Bronze','visits'=>0],['name'=>'Silver','visits'=>10],...]
        $current = $tiers[0]['name'] ?? 'Member';
        foreach ($tiers as $t) if ($visits >= (int)$t['visits']) $current = $t['name'];
        return $current;
    }

    /** Progress nudge text: "3 stamps to your reward" (pure, unit-tested). */
    public static function progressNudge(int $stampsCount, int $stampsRequired, string $reward = ''): string
    {
        $remaining = max(0, $stampsRequired - $stampsCount);
        if ($remaining === 0) return 'Your reward is ready!';
        $noun = $remaining === 1 ? 'stamp' : 'stamps';
        return $remaining . ' ' . $noun . ' to your reward' . ($reward !== '' ? ' (' . $reward . ')' : '');
    }

    public static function pointsNudge(int $balance, int $required, string $reward = ''): string
    {
        $remaining = max(0, $required - $balance);
        if ($remaining === 0) return 'Your reward is ready!';
        return $remaining . ' points to your reward' . ($reward !== '' ? ' (' . $reward . ')' : '');
    }

    /** Stamp multiplier from double-stamp window + tier perk (pure). */
    public static function stampMultiplier(bool $doubleWindowActive, int $tierMultiplier): int
    {
        return max($doubleWindowActive ? 2 : 1, max(1, $tierMultiplier));
    }

    public static function defaultTiers(): array
    {
        return [
            ['name' => 'Bronze', 'visits' => 0],
            ['name' => 'Silver', 'visits' => 10],
            ['name' => 'Gold', 'visits' => 25],
            ['name' => 'Platinum', 'visits' => 50],
        ];
    }

    // ---------- DB-backed operations ----------
    public static function program(int $businessId, ?int $programId = null): ?array
    {
        if ($programId) {
            return DB::one('SELECT * FROM loyalty_programs WHERE id=? AND business_id=? AND is_active=1', [$programId, $businessId]);
        }
        return DB::one('SELECT * FROM loyalty_programs WHERE business_id=? AND is_active=1 ORDER BY id LIMIT 1', [$businessId]);
    }

    /**
     * The engine's own plan check (20261220e). Routes, the API and cron all
     * check earlier with friendlier answers; this one exists so a path
     * nobody thought of — a stale QR, an old webhook retry, a future
     * endpoint — still cannot collect a member or move a stamp for a shop
     * on REVIEWS. Reads stay open, because a downgrade keeps the data.
     */
    public static function assertLoyaltyPlan(int $businessId): void
    {
        if (!PlanService::hasLoyalty($businessId)) {
            throw new \RuntimeException('This shop is on the REVIEWS plan, which covers Google reviews rather than a stamp card. Nothing was changed — the owner can switch to a loyalty plan in Billing, and any cards and customers from before are still there.');
        }
    }

    public static function ensureMembership(int $businessId, int $customerId): array
    {
        $row = DB::one('SELECT * FROM business_customers WHERE business_id=? AND customer_id=?', [$businessId, $customerId]);
        // An existing membership is history, and history stays readable.
        if ($row) return $row;
        self::assertLoyaltyPlan($businessId);
        $id = DB::insert('business_customers', ['business_id' => $businessId, 'customer_id' => $customerId, 'joined_at' => date('Y-m-d H:i:s')]);
        $customerRow = DB::one('SELECT * FROM customers WHERE id=?', [$customerId]);
        if ($customerRow) ReferralService::ensureCustomerCode($customerRow);
        AuditService::log('customer.joined', $businessId, 'customer', $customerId);
        // Welcome bonus on the primary program.
        $program = self::program($businessId);
        if ($program && (int)$program['welcome_bonus'] > 0) {
            self::addStamps($businessId, $customerId, (int)$program['id'], (int)$program['welcome_bonus'], null, null, 'welcome', 'Welcome bonus', true);
        } elseif ($program) {
            self::activeCard($businessId, $customerId, $program);
        }
        return DB::one('SELECT * FROM business_customers WHERE id=?', [$id]);
    }

    public static function activeCard(int $businessId, int $customerId, array $program): array
    {
        $card = DB::one(
            "SELECT * FROM cards WHERE business_id=? AND customer_id=? AND program_id=? AND status='active' ORDER BY id DESC LIMIT 1",
            [$businessId, $customerId, (int)$program['id']]
        );
        if ($card && (!$card['expires_at'] || strtotime($card['expires_at']) >= time())) return $card;
        if ($card) DB::update('cards', ['status' => 'expired'], 'id=?', [(int)$card['id']]);
        $id = DB::insert('cards', [
            'business_id' => $businessId,
            'customer_id' => $customerId,
            'program_id' => (int)$program['id'],
            'status' => 'active',
            'expires_at' => (int)$program['expiry_days'] > 0 ? date('Y-m-d H:i:s', time() + (int)$program['expiry_days'] * 86400) : null,
        ]);
        return DB::one('SELECT * FROM cards WHERE id=?', [$id]);
    }

    /**
     * Add stamps/points. Throws RuntimeException with a friendly message on
     * cooldown / daily-cap violations. Returns summary incl. rewards issued.
     * $countAsVisit=false for bonus stamps (win-back/automation/referral/
     * manual adjustment): card logic still applies, but last_visit_at is
     * untouched and the win-back exit hook does not fire.
     */
    public static function addStamps(
        int $businessId, int $customerId, int $programId, int $quantity,
        ?int $staffId, ?int $locationId, string $source = 'search',
        string $note = '', bool $skipAntiFraud = false, float $amountSpent = 0,
        bool $countAsVisit = true
    ): array {
        self::assertLoyaltyPlan($businessId);
        $program = DB::one('SELECT * FROM loyalty_programs WHERE id=? AND business_id=?', [$programId, $businessId]);
        if (!$program) throw new \RuntimeException('Loyalty program not found for this business.');
        self::ensureMembership($businessId, $customerId);

        if (!$skipAntiFraud) {
            $last = DB::scalar(
                'SELECT UNIX_TIMESTAMP(MAX(created_at)) FROM stamps WHERE business_id=? AND customer_id=? AND is_undone=0 AND source NOT IN (\'welcome\',\'birthday\',\'manual\')',
                [$businessId, $customerId]
            );
            if (self::cooldownActive($last ? (int)$last : null, (int)$program['cooldown_minutes'], time())) {
                throw new \RuntimeException('Cooldown active: this customer was stamped recently. Please wait a few minutes.');
            }
            $today = (int)DB::scalar(
                'SELECT COALESCE(SUM(quantity),0) FROM stamps WHERE business_id=? AND customer_id=? AND is_undone=0 AND DATE(created_at)=CURDATE()',
                [$businessId, $customerId]
            );
            if (self::exceedsDailyCap($today, $quantity, (int)$program['max_stamps_per_day'])) {
                throw new \RuntimeException('Daily stamp limit reached for this customer (' . (int)$program['max_stamps_per_day'] . '/day).');
            }
        }

        // Double-stamp window (shop-wide automation window OR the
        // per-customer win-back window) + Gold/Silver tier multiplier.
        $multiplier = 1;
        if ($program['type'] === 'stamp' && in_array($source, ['scan', 'search', 'location_qr', 'api'], true)) {
            try {
                $bizRow = DB::one('SELECT double_stamp_until FROM businesses WHERE id=?', [$businessId]);
                $doubleActive = !empty($bizRow['double_stamp_until']) && strtotime($bizRow['double_stamp_until']) > time();
                if (!$doubleActive) {
                    try {
                        $memberRow = DB::one(
                            'SELECT double_stamp_until FROM business_customers WHERE business_id=? AND customer_id=?',
                            [$businessId, $customerId]
                        );
                        $doubleActive = !empty($memberRow['double_stamp_until'])
                            && strtotime($memberRow['double_stamp_until']) > time();
                    } catch (\Throwable $e) { /* pre-migration 007 column */ }
                }
                $tier = TierService::refresh($businessId, $customerId);
                $multiplier = self::stampMultiplier($doubleActive, (int)($tier['multiplier'] ?? 1));
            } catch (\Throwable $e) { $multiplier = 1; }
            if ($multiplier > 1) {
                $quantity *= $multiplier;
                $note = trim($note . ' (' . $multiplier . 'x stamps)');
            }
        }

        $result = DB::transaction(function () use ($businessId, $customerId, $program, $quantity, $staffId, $locationId, $source, $note, $amountSpent, $countAsVisit) {
            $card = self::activeCard($businessId, $customerId, $program);
            $originalCardId = (int)$card['id'];
            $beforeStamps = (int)$card['stamps_count'];
            $beforePoints = (int)$card['points_balance'];
            // Reward cycle this event belongs to. A points card keeps its
            // id across rewards, so the count of rewards already issued
            // on it is what separates cycle 2's milestones from cycle 1's.
            $milestoneCycle = $program['type'] === 'points'
                ? (int)DB::scalar('SELECT COUNT(*) FROM rewards WHERE card_id=?', [$originalCardId])
                : 0;
            $points = 0;
            $rewardsIssued = [];

            if ($program['type'] === 'points') {
                $points = $amountSpent > 0
                    ? self::pointsForAmount($amountSpent, (float)$program['points_per_dollar'])
                    : $quantity;
                $balance = (int)$card['points_balance'] + $points;
                $required = max(1, (int)$program['points_required']);
                while ($balance >= $required) {
                    $balance -= $required;
                    $rewardsIssued[] = self::issueReward($businessId, $customerId, $program, (int)$card['id']);
                }
                DB::update('cards', ['points_balance' => $balance, 'visits_count' => (int)$card['visits_count'] + 1], 'id=?', [(int)$card['id']]);
                $card['points_balance'] = $balance;
                $quantity = 0;
            } elseif ($program['type'] === 'tiers') {
                $visits = (int)$card['visits_count'] + max(1, $quantity);
                $tiers = json_decode($program['tiers_json'] ?? '', true) ?: self::defaultTiers();
                $tier = self::tierForVisits($visits, $tiers);
                DB::update('cards', ['visits_count' => $visits, 'tier' => $tier, 'stamps_count' => $visits], 'id=?', [(int)$card['id']]);
                if ($tier !== ($card['tier'] ?? 'Bronze')) {
                    $rewardsIssued[] = self::issueReward($businessId, $customerId, $program, (int)$card['id'], $tier . ' tier reward: ' . $program['reward_description']);
                }
            } else { // stamp card
                $math = self::cardMath((int)$card['stamps_count'], $quantity, (int)$program['stamps_required']);
                for ($i = 0; $i < $math['rewards']; $i++) {
                    $rewardsIssued[] = self::issueReward($businessId, $customerId, $program, (int)$card['id']);
                }
                if ($math['rewards'] > 0) {
                    // Full card auto-completes and a fresh card starts with the remainder.
                    DB::update('cards', ['status' => 'completed', 'completed_at' => date('Y-m-d H:i:s'), 'stamps_count' => (int)$program['stamps_required']], 'id=?', [(int)$card['id']]);
                    $newId = DB::insert('cards', [
                        'business_id' => $businessId, 'customer_id' => $customerId, 'program_id' => (int)$program['id'],
                        'stamps_count' => $math['remainder'], 'visits_count' => 1, 'status' => 'active',
                        'expires_at' => (int)$program['expiry_days'] > 0 ? date('Y-m-d H:i:s', time() + (int)$program['expiry_days'] * 86400) : null,
                    ]);
                    $card = DB::one('SELECT * FROM cards WHERE id=?', [$newId]);
                } else {
                    DB::update('cards', ['stamps_count' => $math['remainder'], 'visits_count' => (int)$card['visits_count'] + 1], 'id=?', [(int)$card['id']]);
                    $card['stamps_count'] = $math['remainder'];
                }
            }

            $stampId = DB::insert('stamps', [
                'card_id' => (int)$card['id'],
                'business_id' => $businessId,
                'customer_id' => $customerId,
                'program_id' => (int)$program['id'],
                'location_id' => $locationId,
                'staff_id' => $staffId,
                'quantity' => $quantity,
                'points' => $points,
                'amount_spent' => $amountSpent,
                'source' => $source,
                'note' => $note ?: null,
                'ip' => client_ip(),
                'device' => user_agent(),
            ]);
            if ($countAsVisit) {
                DB::query('UPDATE business_customers SET last_visit_at=NOW(), total_visits=total_visits+1 WHERE business_id=? AND customer_id=?', [$businessId, $customerId]);
            }
            AuditService::log('stamp.created', $businessId, 'stamp', $stampId, [
                'customer_id' => $customerId, 'quantity' => $quantity, 'points' => $points,
                'source' => $source, 'location_id' => $locationId, 'staff_id' => $staffId,
            ], $staffId);
            WebhookService::dispatch($businessId, 'stamp.created', [
                'stamp_id' => $stampId, 'customer_id' => $customerId, 'quantity' => $quantity,
                'points' => $points, 'program_id' => (int)$program['id'],
            ]);

            $customer = DB::one('SELECT * FROM customers WHERE id=?', [$customerId]);
            $business = DB::one('SELECT name FROM businesses WHERE id=?', [$businessId]);
            if ($customer && $customer['email'] && $customer['consent']) {
                [$subject, $body] = MailService::template('stamp_added', [
                    'name' => e($customer['name']), 'business' => e($business['name'] ?? ''),
                    'stamps' => (string)($card['stamps_count'] ?? ''), 'required' => (string)$program['stamps_required'],
                    'remaining' => (string)max(0, (int)$program['stamps_required'] - (int)($card['stamps_count'] ?? 0)),
                    'nudge' => self::progressNudge((int)($card['stamps_count'] ?? 0), (int)$program['stamps_required'], $program['reward_description']),
                ]);
                MailService::queue($customer['email'], $subject, $body, $customer['name'], 'stamp', $stampId);
            }
            // Milestone push (9th/10th stamp, 90%/100% points) replaces the
            // generic stamp/reward pushes so customers get one clear alert.
            $milestone = null;
            if (in_array($program['type'], ['stamp', 'points'], true)) {
                $detected = MilestoneService::detect(
                    $program['type'] === 'points' ? $beforePoints : $beforeStamps,
                    $program['type'] === 'points' ? $points : $quantity,
                    $program['type'] === 'points' ? (int)$program['points_required'] : (int)$program['stamps_required'],
                    $program['type']
                );
                $milestoneEnabled = !isset($program['milestone_push_enabled']) || !empty($program['milestone_push_enabled']);
                if ($detected && $milestoneEnabled && $customer && !empty($customer['consent'])
                    && !MilestoneService::alreadySent($originalCardId, $detected[0], $milestoneCycle)) {
                    $milestone = $detected[0];
                }
            }
            if (!$milestone) PushService::notify($customerId, $businessId, 'stamp_added', 'Stamp added!',
                'You collected a stamp at ' . ($business['name'] ?? 'your favourite shop') . '. '
                . ($program['type'] === 'points'
                    ? self::pointsNudge((int)($card['points_balance'] ?? 0), (int)$program['points_required'], $program['reward_description'])
                    : self::progressNudge((int)($card['stamps_count'] ?? 0), (int)$program['stamps_required'], $program['reward_description'])));
            foreach ($rewardsIssued as $reward) {
                if (!$milestone) PushService::notify($customerId, $businessId, 'reward_ready', 'Reward ready!',
                    $reward['description'] . ' — code ' . $reward['code']);
                if ($customer && $customer['email'] && $customer['consent']) {
                    [$subject, $body] = MailService::template('reward_ready', [
                        'name' => e($customer['name']), 'business' => e($business['name'] ?? ''),
                        'reward' => e($reward['description']), 'code' => e($reward['code']),
                    ]);
                    MailService::queue($customer['email'], $subject, $body, $customer['name'], 'reward', (int)$reward['id']);
                }
            }

            return [
                'stamp_id' => $stampId,
                'card' => DB::one('SELECT * FROM cards WHERE id=?', [(int)$card['id']]),
                'rewards' => $rewardsIssued,
                'points' => $points,
                'milestone' => $milestone,
                'milestone_card_id' => $originalCardId,
                'milestone_before' => $program['type'] === 'points' ? $beforePoints : $beforeStamps,
                'milestone_added' => $program['type'] === 'points' ? $points : $quantity,
                'milestone_cycle' => $milestoneCycle,
            ];
        });
        $result['multiplier'] = $multiplier;
        // Post-stamp hooks (outside the transaction): tier cache, wallet
        // pass live update, customer-referral first-stamp bonus.
        try { TierService::refresh($businessId, $customerId); } catch (\Throwable $e) {}
        $milestoneSent = null;
        if (!empty($result['milestone'])) {
            try {
                $bizRow = DB::one('SELECT * FROM businesses WHERE id=?', [$businessId]);
                $customerRow = DB::one('SELECT * FROM customers WHERE id=?', [$customerId]);
                if ($bizRow && $customerRow) {
                    $milestoneSent = MilestoneService::handle(
                        $bizRow, $program, $customerRow, (int)$result['milestone_card_id'],
                        (int)$result['milestone_before'], (int)$result['milestone_added'],
                        $program['type'] === 'points' ? (int)$program['points_required'] : (int)$program['stamps_required'],
                        $result['rewards'][0]['code'] ?? null,
                        (int)$result['card']['stamps_count'],
                        (int)($result['milestone_cycle'] ?? 0)
                    );
                    // A big add can complete a card and land the fresh one
                    // already 1 stamp (or 90% of points) from the next
                    // reward — 8+11 on a 10-card leaves 9/10. That near
                    // milestone belongs to the new card/cycle and would
                    // otherwise never fire, because the next stamp goes
                    // straight to reward-ready.
                    $requiredNow = $program['type'] === 'points'
                        ? (int)$program['points_required'] : (int)$program['stamps_required'];
                    $remainder = $program['type'] === 'points'
                        ? (int)$result['card']['points_balance'] : (int)$result['card']['stamps_count'];
                    if ($milestoneSent === MilestoneService::READY && !empty($result['rewards'])
                        && MilestoneService::detect(0, $remainder, $requiredNow, $program['type']) === [MilestoneService::NEAR]) {
                        MilestoneService::handle(
                            $bizRow, $program, $customerRow, (int)$result['card']['id'],
                            0, $remainder, $requiredNow, null, (int)$result['card']['stamps_count'],
                            $program['type'] === 'points'
                                ? (int)($result['milestone_cycle'] ?? 0) + count($result['rewards']) : 0
                        );
                    }
                }
            } catch (\Throwable $e) {}
        }
        $result['milestone_sent'] = $milestoneSent;
        if (!$milestoneSent) {
            try {
                WalletPassService::queueUpdate($businessId, $customerId, (int)$result['card']['id'], (int)$result['card']['stamps_count']);
            } catch (\Throwable $e) {}
        }
        if (in_array($source, ['scan', 'search', 'location_qr', 'api'], true)) {
            $realStamps = (int)DB::scalar(
                "SELECT COUNT(*) FROM stamps WHERE business_id=? AND customer_id=? AND is_undone=0
                   AND source IN ('scan','search','location_qr','api')",
                [$businessId, $customerId]
            );
            if ($realStamps === 1) {
                ReferralService::onCustomerFirstStamp($businessId, $customerId, $programId);
            }
        }
        // Win-back exit hook: a real visit (stamp/purchase) stops the
        // sequence and sends the welcome-back message. Bonus stamps
        // (countAsVisit=false) never trigger it. Fail-soft by design.
        if ($countAsVisit && in_array($source, ['scan', 'search', 'location_qr', 'api'], true)) {
            $result['winback'] = WinbackService::onReturn($businessId, $customerId, 'stamp');
        }
        // Google review ask (migration 011), real visits only. A welcome,
        // birthday, referral or win-back bonus isn't a visit anyone can
        // review, and a manual correction at the till isn't either. The
        // customer gets the same neutral choice of Google or private
        // feedback whatever they'd rate us, and nothing about the stamp or
        // reward depends on answering.
        $result['review_request'] = null;
        if ($countAsVisit && in_array($source, ['scan', 'search', 'location_qr', 'api'], true)) {
            try {
                if (!empty($result['rewards'])) {
                    // A reward landing is the best moment to ask, and it works
                    // for points and tiers too, which have no stamp count to
                    // take a milestone from. It also wins outright: a card
                    // completing usually crosses a stamp milestone in the same
                    // breath, and that's still one visit and one ask.
                    $result['review_request'] = ReviewService::createIfEligible(
                        $businessId, $customerId, $locationId, 'reward_unlocked',
                        (int)$result['rewards'][0]['id']
                    );
                } elseif ($program['type'] === 'stamp' && $quantity > 0) {
                    $bizRow = DB::one('SELECT * FROM businesses WHERE id=?', [$businessId]);
                    $milestoneStamps = isset($bizRow['review_milestone_stamps'])
                        ? (int)$bizRow['review_milestone_stamps']
                        : ReviewService::DEFAULT_MILESTONE_STAMPS;
                    // Lifetime real stamps at this business, stamp programs
                    // only — points rows carry quantity 0 and tier rows carry
                    // visits, and neither is a stamp. Undone stamps don't
                    // count. $quantity here is what actually landed, double-
                    // stamp multiplier included, so subtracting it from the
                    // new total is the total before this visit.
                    $lifetime = (int)DB::scalar(
                        "SELECT COALESCE(SUM(s.quantity),0) FROM stamps s
                           JOIN loyalty_programs p ON p.id = s.program_id AND p.type='stamp'
                          WHERE s.business_id=? AND s.customer_id=? AND s.is_undone=0
                            AND s.source IN ('scan','search','location_qr','api')",
                        [$businessId, $customerId]
                    );
                    if (ReviewService::milestoneReached($lifetime - $quantity, $quantity, $milestoneStamps)) {
                        $result['review_request'] = ReviewService::createIfEligible(
                            $businessId, $customerId, $locationId, 'milestone', (int)$result['stamp_id']
                        );
                    }
                }
            } catch (\Throwable $e) {
                // createIfEligible() already swallows its own failures; this
                // covers the milestone arithmetic above it. Either way the
                // stamp is committed and stays that way.
            }
        }
        return $result;
    }

    public static function issueReward(int $businessId, int $customerId, array $program, ?int $cardId, ?string $description = null): array
    {
        self::assertLoyaltyPlan($businessId);
        $code = strtoupper(substr(bin2hex(random_bytes(4)), 0, 8));
        $id = DB::insert('rewards', [
            'business_id' => $businessId,
            'customer_id' => $customerId,
            'program_id' => (int)$program['id'],
            'card_id' => $cardId,
            'code' => $code,
            'description' => $description ?? $program['reward_description'],
            'status' => 'available',
            'expires_at' => date('Y-m-d H:i:s', time() + 90 * 86400),
        ]);
        AuditService::log('reward.issued', $businessId, 'reward', $id, ['customer_id' => $customerId]);
        return DB::one('SELECT * FROM rewards WHERE id=?', [$id]);
    }

    /** Redeem by reward id or one-time code. Tenant-scoped. */
    public static function redeemReward(int $businessId, ?int $rewardId, ?string $code, ?int $staffId, ?int $locationId): array
    {
        self::assertLoyaltyPlan($businessId);
        $reward = $rewardId
            ? DB::one('SELECT * FROM rewards WHERE id=? AND business_id=?', [$rewardId, $businessId])
            : DB::one('SELECT * FROM rewards WHERE code=? AND business_id=?', [strtoupper(trim((string)$code)), $businessId]);
        if (!$reward) throw new \RuntimeException('Reward not found for this business.');
        if ($reward['status'] !== 'available') throw new \RuntimeException('This reward is already ' . $reward['status'] . '.');
        if ($reward['expires_at'] && strtotime($reward['expires_at']) < time()) {
            DB::update('rewards', ['status' => 'expired'], 'id=?', [(int)$reward['id']]);
            throw new \RuntimeException('This reward has expired.');
        }
        DB::transaction(function () use ($reward, $businessId, $staffId, $locationId) {
            DB::update('rewards', ['status' => 'redeemed', 'redeemed_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$reward['id']]);
            DB::insert('redemptions', [
                'reward_id' => (int)$reward['id'], 'business_id' => $businessId,
                'customer_id' => (int)$reward['customer_id'], 'staff_id' => $staffId,
                'location_id' => $locationId, 'code' => $reward['code'],
                'ip' => client_ip(), 'device' => user_agent(),
            ]);
        });
        $feedbackToken = FeedbackService::createForRedemption($reward, $locationId);
        AuditService::log('reward.redeemed', $businessId, 'reward', (int)$reward['id'], ['customer_id' => (int)$reward['customer_id']], $staffId);
        WebhookService::dispatch($businessId, 'reward.redeemed', [
            'reward_id' => (int)$reward['id'], 'customer_id' => (int)$reward['customer_id'], 'code' => $reward['code'],
        ]);
        // Redemption is a return visit: refresh last_visit_at and stop
        // any active win-back sequence (welcome-back message included).
        try {
            DB::query('UPDATE business_customers SET last_visit_at=NOW() WHERE business_id=? AND customer_id=?',
                [$businessId, (int)$reward['customer_id']]);
        } catch (\Throwable $e) {}
        WinbackService::onReturn($businessId, (int)$reward['customer_id'], 'redemption');
        $redeemed = DB::one('SELECT * FROM rewards WHERE id=?', [(int)$reward['id']]);
        $redeemed['feedback_token'] = $feedbackToken;
        $redeemed['feedback_url'] = $feedbackToken ? app_url('feedback/' . $feedbackToken) : null;
        return $redeemed;
    }

    /** Undo a stamp within 5 minutes (owner permission enforced by caller). */
    public static function undoStamp(int $businessId, int $stampId, int $actorId): void
    {
        $stamp = DB::one('SELECT * FROM stamps WHERE id=? AND business_id=? AND is_undone=0', [$stampId, $businessId]);
        if (!$stamp) throw new \RuntimeException('Stamp not found.');
        if (time() - strtotime($stamp['created_at']) > 300) {
            throw new \RuntimeException('Stamps can only be undone within 5 minutes.');
        }
        DB::transaction(function () use ($stamp) {
            DB::update('stamps', ['is_undone' => 1], 'id=?', [(int)$stamp['id']]);
            DB::query(
                'UPDATE cards SET stamps_count=GREATEST(0, stamps_count-?), points_balance=GREATEST(0, points_balance-?) WHERE id=?',
                [(int)$stamp['quantity'], (int)$stamp['points'], (int)$stamp['card_id']]
            );
        });
        AuditService::log('stamp.undone', $businessId, 'stamp', $stampId, [], $actorId);
    }
}
