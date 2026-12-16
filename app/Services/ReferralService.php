<?php
namespace App\Services;

use App\Core\DB;

/**
 * Business referral bonuses (build 20261213g), customer referrals (bonus
 * stamps for both sides) and founding-member seat counting.
 *
 * Business rules:
 *  - REFERRED business: 1 MONTH FREE at signup, applied as a 30-day trial
 *    extension (14-day trial becomes 44 days; PayPal trial cycle uses
 *    trial_days=44, Stripe trial_period_days=44).
 *  - REFERRER: 6 MONTHS FREE, earned only when the referred business makes
 *    its FIRST package payment (trial end / first paid invoice) — never at
 *    signup or during trial. One bonus per referred business, idempotent.
 *  - Earned months sit in referral_bonus_ledger as a balance; 1 month is
 *    applied per renewal as a $0 invoice + 1-month period extension.
 *    Credits expire 24 months after earning. Cancel/refund of the
 *    referred first payment within 30 days revokes unapplied months.
 * Pure logic helpers are unit-tested in tests/run.php.
 */
class ReferralService
{
    public const REFERRER_BONUS_MONTHS = 6;
    public const REFERRED_BONUS_MONTHS = 1;
    public const REFERRED_BONUS_DAYS = 30;
    public const CREDIT_EXPIRY_MONTHS = 24;
    public const REVOKE_WINDOW_DAYS = 30;

    // ---------- Pure logic ----------
    /** Seats left on a limited coupon; null max = unlimited. */
    public static function seatsLeft(?int $maxRedemptions, int $timesRedeemed): ?int
    {
        if ($maxRedemptions === null || $maxRedemptions <= 0) return null;
        return max(0, $maxRedemptions - $timesRedeemed);
    }

    public static function couponHasSeat(?int $maxRedemptions, int $timesRedeemed): bool
    {
        $left = self::seatsLeft($maxRedemptions, $timesRedeemed);
        return $left === null || $left > 0;
    }

    /** One free month = referrer's current monthly plan price. */
    public static function creditAmount(float $referrerMonthlyPrice): float
    {
        return round(max(0.0, $referrerMonthlyPrice), 2);
    }

    /**
     * Public referral-program example: referring N paying businesses earns
     * N x 6 free months, worth months x the referrer's monthly plan price.
     * Returns ['businesses' => N, 'months' => free months, 'value' => $].
     */
    public static function bonusExample(int $businesses, float $monthlyPrice): array
    {
        $businesses = max(0, $businesses);
        $months = $businesses * self::REFERRER_BONUS_MONTHS;
        return [
            'businesses' => $businesses,
            'months' => $months,
            'value' => round($months * max(0.0, $monthlyPrice), 2),
        ];
    }

    /** Apply ledger credits to an invoice amount; returns [payable, applied]. */
    public static function applyCreditsToAmount(float $amount, array $creditAmounts): array
    {
        $applied = 0.0;
        foreach ($creditAmounts as $credit) {
            $use = min(max(0.0, $amount - $applied), max(0.0, (float)$credit));
            $applied += $use;
            if ($applied >= $amount) break;
        }
        return [round(max(0.0, $amount - $applied), 2), round($applied, 2)];
    }

    /** Customer referral bonus stamps (configurable per business, default 1). */
    public static function customerBonusStamps(?int $configured): int
    {
        return max(0, min(10, $configured ?? 1));
    }

    /** Pure idempotency guard: only a pending referral with a bonus rewards. */
    public static function shouldRewardCustomerReferral(string $status, int $bonusStamps): bool
    {
        return $status === 'pending' && $bonusStamps > 0;
    }

    public static function makeCode(string $prefix, string $seed): string
    {
        return $prefix . '-' . strtoupper(substr(hash('sha256', $seed . '|' . bin2hex(random_bytes(4))), 0, 8));
    }

    /** Trial length: referred signups get +30 days (1 month free). */
    public static function trialDaysFor(bool $referred): int
    {
        return TrialBillingService::TRIAL_DAYS + ($referred ? self::REFERRED_BONUS_DAYS : 0);
    }

    public static function bonusExpiresAt(int $earnedTs): string
    {
        return date('Y-m-d H:i:s', strtotime('+' . self::CREDIT_EXPIRY_MONTHS . ' months', $earnedTs));
    }

    public static function isBonusExpired(?string $expiresAt, ?int $now = null): bool
    {
        return $expiresAt !== null && $expiresAt !== '' && strtotime($expiresAt) <= ($now ?? time());
    }

    /**
     * Referrer bonus earns ONLY on a real first package payment:
     * pending row + payment amount > 0. Signup/trial ($0) never earns.
     */
    public static function shouldEarnReferrerBonus(string $status, ?float $paymentAmount): bool
    {
        return $status === 'pending-payment' && ($paymentAmount === null || $paymentAmount > 0);
    }

    /** Unapplied bonus is revoked if first payment is cancelled/refunded <=30d. */
    public static function shouldRevokeBonus(?string $firstPaymentAt, int $monthsRemaining, ?int $now = null): bool
    {
        if ($monthsRemaining <= 0 || !$firstPaymentAt) return false;
        return ($now ?? time()) <= strtotime($firstPaymentAt) + self::REVOKE_WINDOW_DAYS * 86400;
    }

    public static function statusAfterApplication(int $monthsRemainingAfter): string
    {
        return $monthsRemainingAfter > 0 ? 'applying' : 'applied';
    }

    /** Balance from ledger rows (earned/applying, unexpired only). */
    public static function balanceFromRows(array $rows, ?int $now = null): int
    {
        $sum = 0;
        foreach ($rows as $row) {
            if (in_array($row['status'] ?? '', ['earned', 'applying'], true)
                && !self::isBonusExpired($row['expires_at'] ?? null, $now)) {
                $sum += max(0, (int)($row['months_remaining'] ?? 0));
            }
        }
        return $sum;
    }

    // ---------- Business referrals ----------
    public static function ensureBusinessCode(array $business): string
    {
        if (!empty($business['referral_code'])) return $business['referral_code'];
        do {
            $code = self::makeCode('REF', $business['slug'] . '|' . $business['id']);
        } while (DB::one('SELECT id FROM businesses WHERE referral_code=?', [$code]));
        DB::update('businesses', ['referral_code' => $code], 'id=?', [(int)$business['id']]);
        return $code;
    }

    public static function recordClick(array $referrer): void
    {
        try {
            DB::insert('referral_clicks', [
                'business_id' => (int)$referrer['id'],
                'referral_code' => $referrer['referral_code'],
                'ip' => client_ip(), 'device' => user_agent(),
            ]);
        } catch (\Throwable $e) { /* table may not exist pre-migration */ }
    }

    /**
     * Create the two tracking rows for a referred business (idempotent):
     * referrer 6-month bonus waiting on first payment + referred 1-month
     * bonus waiting on trial activation. Called at business creation and
     * lazily wherever tracking/payment needs the rows.
     */
    public static function ensureReferralBonuses(int $referredBusinessId): void
    {
        try {
            $referred = DB::one('SELECT id, referred_by_business_id FROM businesses WHERE id=?', [$referredBusinessId]);
            if (!$referred || empty($referred['referred_by_business_id'])) return;
            $referrerId = (int)$referred['referred_by_business_id'];
            if ($referrerId === $referredBusinessId) return;
            DB::query(
                "INSERT IGNORE INTO referral_bonus_ledger
                 (business_id, referrer_business_id, referred_business_id, type, months_total, months_remaining, status, note)
                 VALUES (?,?,?,'referrer_6mo',?,0,'pending-payment','Earned when the referred business makes its first package payment')",
                [$referrerId, $referrerId, $referredBusinessId, self::REFERRER_BONUS_MONTHS]
            );
            DB::query(
                "INSERT IGNORE INTO referral_bonus_ledger
                 (business_id, referrer_business_id, referred_business_id, type, months_total, months_remaining, status, note)
                 VALUES (?,?,?,'referred_1mo',?,0,'pending-payment','1 month free: trial extended by 30 days at signup')",
                [$referredBusinessId, $referrerId, $referredBusinessId, self::REFERRED_BONUS_MONTHS]
            );
        } catch (\Throwable $e) { /* pre-migration-006 */ }
    }

    /**
     * Trial days for a business starting checkout: 44 when it joined via
     * referral and its 1-month bonus has not been applied yet, else 14.
     * $business may be a row array or an id.
     */
    public static function trialDaysForBusiness($business): int
    {
        $biz = is_array($business) ? $business
            : DB::one('SELECT * FROM businesses WHERE id=?', [(int)$business]);
        if (!$biz || empty($biz['referred_by_business_id'])) return self::trialDaysFor(false);
        self::ensureReferralBonuses((int)$biz['id']);
        try {
            $row = DB::one(
                "SELECT status FROM referral_bonus_ledger WHERE type='referred_1mo' AND referred_business_id=?",
                [(int)$biz['id']]
            );
        } catch (\Throwable $e) { $row = null; }
        // No row (pre-migration) still honours the referred extension once.
        return self::trialDaysFor(!$row || $row['status'] === 'pending-payment');
    }

    /** Mark the referred 1-month bonus applied once its trial is live. */
    public static function markReferredBonusApplied(int $businessId, ?string $firstChargeAt = null): void
    {
        try {
            self::ensureReferralBonuses($businessId);
            $now = time();
            DB::query(
                "UPDATE referral_bonus_ledger
                 SET status='applied', earned_at=?, expires_at=?,
                     note=?
                 WHERE type='referred_1mo' AND referred_business_id=? AND status='pending-payment'",
                [date('Y-m-d H:i:s', $now), self::bonusExpiresAt($now),
                 '1 month free applied: trial extended by 30 days'
                    . ($firstChargeAt ? '; first charge ' . date('M j, Y', strtotime($firstChargeAt)) : ''),
                 $businessId]
            );
        } catch (\Throwable $e) { /* pre-migration-006 */ }
    }

    public static function referredBonus(int $businessId): ?array
    {
        try {
            self::ensureReferralBonuses($businessId);
            return DB::one(
                "SELECT l.*, r.name AS referrer_name, s.trial_ends_at, s.status AS sub_status
                 FROM referral_bonus_ledger l
                 LEFT JOIN businesses r ON r.id=l.referrer_business_id
                 LEFT JOIN subscriptions s ON s.business_id=l.referred_business_id
                 WHERE l.type='referred_1mo' AND l.referred_business_id=?
                 ORDER BY s.id DESC LIMIT 1",
                [$businessId]
            );
        } catch (\Throwable $e) { return null; }
    }

    /**
     * Called when a business makes a package payment (PayPal
     * PAYMENT.SALE.COMPLETED, Stripe invoice.paid / paid checkout, legacy
     * demo trial charge). The referrer's 6 MONTHS FREE are earned exactly
     * once, on the referred business's FIRST payment — the atomic
     * pending-payment -> earned claim + UNIQUE(type, referred) make
     * webhook replays and later renewals no-ops. $payment may carry
     * amount, paid_at, invoice_id, payment_id, provider. A $0 amount
     * (trial invoice) never earns the bonus.
     */
    public static function onBusinessPaid(int $referredBusinessId, ?array $payment = null): ?array
    {
        try {
            $referred = DB::one('SELECT * FROM businesses WHERE id=?', [$referredBusinessId]);
            if (!$referred || empty($referred['referred_by_business_id'])) return null;
            $referrerId = (int)$referred['referred_by_business_id'];
            if ($referrerId === $referredBusinessId) return null;
            self::ensureReferralBonuses($referredBusinessId);
            $ledger = DB::one(
                "SELECT * FROM referral_bonus_ledger WHERE type='referrer_6mo' AND referred_business_id=?",
                [$referredBusinessId]
            );
            if (!$ledger) return null;
            $amount = isset($payment['amount']) ? (float)$payment['amount'] : null;
            if (!self::shouldEarnReferrerBonus((string)$ledger['status'], $amount)) {
                return $ledger['status'] === 'pending-payment' ? null : $ledger;
            }
            // First-payment evidence: prefer the caller's payment, else the
            // earliest paid invoice on file.
            $paidAt = $payment['paid_at'] ?? null;
            $invoiceId = isset($payment['invoice_id']) ? (int)$payment['invoice_id'] : null;
            if ($amount === null || !$paidAt) {
                $first = DB::one(
                    "SELECT * FROM invoices WHERE business_id=? AND status='paid' AND amount>0
                     ORDER BY COALESCE(paid_at, created_at) ASC, id ASC LIMIT 1",
                    [$referredBusinessId]
                );
                if ($first) {
                    $amount = $amount ?? (float)$first['amount'];
                    $paidAt = $paidAt ?? ($first['paid_at'] ?? $first['created_at']);
                    $invoiceId = $invoiceId ?? (int)$first['id'];
                }
            }
            $now = $paidAt ? strtotime($paidAt) : time();
            $claimed = DB::query(
                "UPDATE referral_bonus_ledger
                 SET status='earned', months_remaining=months_total, earned_at=?,
                     expires_at=?, first_payment_at=?, first_payment_amount=?,
                     source_payment_id=?, source_invoice_id=?,
                     note='6 months free earned: referred business made its first package payment'
                 WHERE id=? AND status='pending-payment'",
                [date('Y-m-d H:i:s', $now), self::bonusExpiresAt($now),
                 date('Y-m-d H:i:s', $now), $amount,
                 isset($payment['payment_id']) ? (string)$payment['payment_id'] : null,
                 $invoiceId, (int)$ledger['id']]
            )->rowCount();
            if ($claimed === 0) {
                return DB::one('SELECT * FROM referral_bonus_ledger WHERE id=?', [(int)$ledger['id']]);
            }
            self::syncBalanceCache($referrerId);
            AuditService::log('referral.bonus_earned', $referrerId, 'referral_bonus_ledger', (int)$ledger['id'], [
                'referred_business_id' => $referredBusinessId,
                'months' => self::REFERRER_BONUS_MONTHS,
                'first_payment_amount' => $amount,
                'provider' => $payment['provider'] ?? null,
            ]);
            StripeService::emailOwner($referrerId, 'referral_credit', [
                'amount' => self::REFERRER_BONUS_MONTHS . ' months free',
                'months' => (string)self::REFERRER_BONUS_MONTHS,
                'referred' => e($referred['name']),
            ]);
            return DB::one('SELECT * FROM referral_bonus_ledger WHERE id=?', [(int)$ledger['id']]);
        } catch (\Throwable $e) {
            error_log('Referral bonus earn failed: ' . $e->getMessage());
            return null;
        }
    }

    /**
     * Referred business cancelled/refunded. Before any payment the pending
     * bonus is revoked; within 30 days of the first payment the UNAPPLIED
     * months are revoked (months already used stay used).
     */
    public static function onReferredCancelledOrRefunded(int $referredBusinessId, string $reason = 'cancelled', ?int $now = null): ?array
    {
        try {
            $ledger = DB::one(
                "SELECT * FROM referral_bonus_ledger WHERE type='referrer_6mo' AND referred_business_id=?",
                [$referredBusinessId]
            );
            if (!$ledger) return null;
            $now = $now ?? time();
            $revoke = $ledger['status'] === 'pending-payment'
                || (in_array($ledger['status'], ['earned', 'applying'], true)
                    && self::shouldRevokeBonus($ledger['first_payment_at'] ?? null,
                        (int)$ledger['months_remaining'], $now));
            if (!$revoke) return $ledger;
            $claimed = DB::query(
                "UPDATE referral_bonus_ledger SET status='revoked', months_remaining=0, note=?
                 WHERE id=? AND status IN ('pending-payment','earned','applying')",
                ['Revoked: referred business ' . $reason
                    . ($ledger['status'] === 'pending-payment'
                        ? ' before its first package payment'
                        : ' within ' . self::REVOKE_WINDOW_DAYS . ' days of its first payment'),
                 (int)$ledger['id']]
            )->rowCount();
            if ($claimed > 0) {
                self::syncBalanceCache((int)$ledger['business_id']);
                AuditService::log('referral.bonus_revoked', (int)$ledger['business_id'],
                    'referral_bonus_ledger', (int)$ledger['id'],
                    ['referred_business_id' => $referredBusinessId, 'reason' => $reason]);
            }
            return DB::one('SELECT * FROM referral_bonus_ledger WHERE id=?', [(int)$ledger['id']]);
        } catch (\Throwable $e) {
            error_log('Referral bonus revoke failed: ' . $e->getMessage());
            return null;
        }
    }

    /** Free-month balance available to apply (ledger is source of truth). */
    public static function bonusBalance(int $businessId): int
    {
        try {
            $rows = DB::all(
                "SELECT status, months_remaining, expires_at FROM referral_bonus_ledger
                 WHERE business_id=? AND type='referrer_6mo'",
                [$businessId]
            );
            return self::balanceFromRows($rows);
        } catch (\Throwable $e) { return 0; }
    }

    public static function syncBalanceCache(int $businessId): int
    {
        $balance = self::bonusBalance($businessId);
        try {
            DB::query('UPDATE subscriptions SET bonus_months_balance=? WHERE business_id=?',
                [$balance, $businessId]);
        } catch (\Throwable $e) { /* pre-migration-006 */ }
        return $balance;
    }

    /** Bonus tracking rows + applications for the owner referrals page. */
    public static function tracking(int $businessId): array
    {
        $empty = ['ledger' => [], 'applications' => [], 'balance' => 0,
                  'months_earned' => 0, 'months_applied' => 0, 'paid_conversions' => 0];
        try {
            $ledger = DB::all(
                "SELECT l.*, b.name AS referred_name, b.created_at AS referred_signup_at,
                        s.status AS referred_sub_status
                 FROM referral_bonus_ledger l
                 JOIN businesses b ON b.id=l.referred_business_id
                 LEFT JOIN subscriptions s ON s.id=(
                     SELECT MAX(id) FROM subscriptions WHERE business_id=b.id)
                 WHERE l.business_id=? AND l.type='referrer_6mo'
                 ORDER BY l.created_at DESC, l.id DESC",
                [$businessId]
            );
            $applications = DB::all(
                'SELECT a.*, b.name AS referred_name
                 FROM referral_credit_applications a
                 JOIN referral_bonus_ledger l ON l.id=a.ledger_id
                 JOIN businesses b ON b.id=l.referred_business_id
                 WHERE a.business_id=? ORDER BY a.created_at DESC, a.id DESC',
                [$businessId]
            );
            $earned = $applied = $paid = 0;
            foreach ($ledger as $row) {
                if (in_array($row['status'], ['earned', 'applying', 'applied'], true)) {
                    $earned += (int)$row['months_total'];
                    $paid++;
                }
            }
            foreach ($applications as $app) $applied += (int)$app['months_applied'];
            return ['ledger' => $ledger, 'applications' => $applications,
                    'balance' => self::balanceFromRows($ledger),
                    'months_earned' => $earned, 'months_applied' => $applied,
                    'paid_conversions' => $paid];
        } catch (\Throwable $e) { return $empty; }
    }

    /**
     * Apply ONE free month to a business's renewal: atomic ledger claim,
     * $0 invoice, current period extended by 1 month, application history.
     *  - Stripe: also posts a customer-balance credit = monthly plan price
     *    so Stripe's own next invoice comes to $0.
     *  - PayPal: PayPal Subscriptions has no API to skip/shift the next
     *    billing date on an existing subscription (revise only changes
     *    plan/quantity), so the credit is ledgered locally, the local
     *    period is extended, and an admin alert is audit-logged so the
     *    PayPal charge for that month can be refunded/skipped manually.
     *  - Legacy demo: $0 invoice only; cron renewal uses the extension.
     * Never double-applies: atomic decrement + UNIQUE(ledger, period_start).
     */
    public static function applyBonusMonth(int $businessId, ?int $now = null, string $source = 'cron'): ?array
    {
        $now = $now ?? time();
        try {
            $sub = PlanService::subscription($businessId);
            if (!$sub || !in_array($sub['status'], ['active', 'trialing'], true)) return null;
            if (!empty($sub['cancel_at_period_end'])) return null;
            $periodStart = $sub['current_period_end'] ?: date('Y-m-d H:i:s', $now);
            $ledger = DB::one(
                "SELECT * FROM referral_bonus_ledger
                 WHERE business_id=? AND type='referrer_6mo'
                   AND status IN ('earned','applying') AND months_remaining>0
                   AND (expires_at IS NULL OR expires_at>?)
                 ORDER BY COALESCE(expires_at,'9999-12-31'), id LIMIT 1",
                [$businessId, date('Y-m-d H:i:s', $now)]
            );
            if (!$ledger) return null;
            if (DB::one('SELECT id FROM referral_credit_applications WHERE ledger_id=? AND period_start=?',
                    [(int)$ledger['id'], $periodStart])) {
                return null; // this period already credited
            }
            $claimed = DB::query(
                "UPDATE referral_bonus_ledger
                 SET months_remaining=months_remaining-1,
                     status=IF(months_remaining-1>0,'applying','applied')
                 WHERE id=? AND months_remaining>0 AND status IN ('earned','applying')
                   AND (expires_at IS NULL OR expires_at>?)",
                [(int)$ledger['id'], date('Y-m-d H:i:s', $now)]
            )->rowCount();
            if ($claimed === 0) return null; // concurrent run won

            $provider = $sub['payment_provider'] ?? 'demo';
            $monthly = (float)($sub['price_monthly'] ?? 0);
            $periodEnd = date('Y-m-d H:i:s', strtotime('+1 month', strtotime($periodStart)));
            $note = 'Referral bonus month applied (' . $source . ')';
            if ($provider === 'stripe' && StripeService::isConfigured() && !empty($sub['stripe_customer_id'])) {
                try {
                    StripeService::api('POST', '/v1/customers/' . $sub['stripe_customer_id'] . '/balance_transactions', [
                        'amount' => -(int)round($monthly * 100),
                        'currency' => 'usd',
                        'description' => 'LoyaltyStamp referral bonus: 1 month free',
                    ]);
                    $note .= '; Stripe customer balance credited ' . money($monthly);
                } catch (\Throwable $e) {
                    $note .= '; Stripe balance credit failed: ' . substr($e->getMessage(), 0, 140);
                }
            } elseif ($provider === 'paypal') {
                // PayPal cannot shift the next billing date via API — alert
                // admin (audit log + billing-config/referrals visibility).
                $note .= '; PayPal billing date cannot be shifted via API — admin to refund/skip this month at PayPal';
                AuditService::log('referral.paypal_credit_admin_alert', $businessId,
                    'referral_bonus_ledger', (int)$ledger['id'],
                    ['amount' => $monthly, 'period_start' => $periodStart,
                     'paypal_subscription_id' => $sub['paypal_subscription_id'] ?? null]);
            }
            $invoiceId = DB::insert('invoices', [
                'business_id' => $businessId,
                'subscription_id' => (int)$sub['id'],
                'amount' => 0,
                'currency' => 'USD',
                'status' => 'paid',
                'description' => 'Referral bonus — 1 month free ('
                    . self::REFERRER_BONUS_MONTHS . '-month referral reward)',
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'paid_at' => date('Y-m-d H:i:s', $now),
            ]);
            $appId = DB::insert('referral_credit_applications', [
                'ledger_id' => (int)$ledger['id'],
                'business_id' => $businessId,
                'invoice_id' => $invoiceId,
                'months_applied' => 1,
                'amount_credited' => $monthly,
                'provider' => $provider,
                'period_start' => $periodStart,
                'period_end' => $periodEnd,
                'note' => $note,
            ]);
            $update = ['current_period_end' => $periodEnd];
            if ($sub['status'] === 'trialing') $update['trial_ends_at'] = $periodEnd;
            DB::update('subscriptions', $update, 'id=?', [(int)$sub['id']]);
            self::syncBalanceCache($businessId);
            AuditService::log('referral.bonus_month_applied', $businessId,
                'referral_bonus_ledger', (int)$ledger['id'],
                ['invoice_id' => $invoiceId, 'amount_credited' => $monthly,
                 'provider' => $provider, 'source' => $source]);
            return DB::one('SELECT * FROM referral_credit_applications WHERE id=?', [$appId]);
        } catch (\Throwable $e) {
            error_log('Referral bonus apply failed: ' . $e->getMessage());
            return null;
        }
    }

    /** Expire earned credits older than 24 months. Returns rows expired. */
    public static function expireBonuses(?int $now = null): int
    {
        try {
            $rows = DB::all(
                "SELECT id, business_id FROM referral_bonus_ledger
                 WHERE status IN ('earned','applying') AND expires_at IS NOT NULL AND expires_at<=?",
                [date('Y-m-d H:i:s', $now ?? time())]
            );
            foreach ($rows as $row) {
                DB::query(
                    "UPDATE referral_bonus_ledger SET status='expired', months_remaining=0,
                     note='Expired: credits expire 24 months after earning'
                     WHERE id=? AND status IN ('earned','applying')",
                    [(int)$row['id']]
                );
                self::syncBalanceCache((int)$row['business_id']);
                AuditService::log('referral.bonus_expired', (int)$row['business_id'],
                    'referral_bonus_ledger', (int)$row['id']);
            }
            return count($rows);
        } catch (\Throwable $e) { return 0; }
    }

    /**
     * Cron: expire old credits, then apply 1 free month to every active
     * subscription whose renewal is due within 2 days and that has a
     * bonus balance. Idempotent per period (see applyBonusMonth).
     */
    public static function processBonuses(?int $now = null): array
    {
        $now = $now ?? time();
        $expired = self::expireBonuses($now);
        $applied = 0;
        try {
            $due = DB::all(
                "SELECT s.business_id FROM subscriptions s
                 WHERE s.status='active' AND s.cancel_at_period_end=0
                   AND s.current_period_end IS NOT NULL
                   AND s.current_period_end<=?
                 GROUP BY s.business_id",
                [date('Y-m-d H:i:s', $now + 2 * 86400)]
            );
            foreach ($due as $row) {
                if (self::bonusBalance((int)$row['business_id']) > 0
                    && self::applyBonusMonth((int)$row['business_id'], $now, 'cron')) {
                    $applied++;
                }
            }
        } catch (\Throwable $e) { /* pre-migration-006 */ }
        return ['expired' => $expired, 'applied' => $applied];
    }

    /** Super-admin manual adjustment (+/- months) with audit log. */
    public static function adminAdjust(int $ledgerId, int $deltaMonths, string $note, ?int $adminUserId = null): ?array
    {
        $ledger = DB::one('SELECT * FROM referral_bonus_ledger WHERE id=?', [$ledgerId]);
        if (!$ledger || $deltaMonths === 0) return $ledger;
        $remaining = max(0, (int)$ledger['months_remaining'] + $deltaMonths);
        $total = max($remaining, (int)$ledger['months_total'] + max(0, $deltaMonths));
        $status = $ledger['status'];
        if ($remaining > 0 && in_array($status, ['applied', 'expired', 'revoked', 'pending-payment'], true)) {
            $status = 'earned';
        } elseif ($remaining === 0 && in_array($status, ['earned', 'applying'], true)) {
            $status = 'applied';
        }
        DB::update('referral_bonus_ledger', [
            'months_total' => $total,
            'months_remaining' => $remaining,
            'status' => $status,
            'earned_at' => $ledger['earned_at'] ?: date('Y-m-d H:i:s'),
            'expires_at' => $ledger['expires_at'] ?: self::bonusExpiresAt(time()),
            'note' => 'Admin adjustment ' . ($deltaMonths > 0 ? '+' : '') . $deltaMonths
                . ' month(s): ' . $note,
        ], 'id=?', [$ledgerId]);
        self::syncBalanceCache((int)$ledger['business_id']);
        AuditService::log('referral.bonus_admin_adjust', (int)$ledger['business_id'],
            'referral_bonus_ledger', $ledgerId,
            ['delta_months' => $deltaMonths, 'note' => $note], $adminUserId);
        return DB::one('SELECT * FROM referral_bonus_ledger WHERE id=?', [$ledgerId]);
    }

    /** Super-admin revoke of unapplied months, with audit log. */
    public static function adminRevoke(int $ledgerId, string $note, ?int $adminUserId = null): ?array
    {
        $ledger = DB::one('SELECT * FROM referral_bonus_ledger WHERE id=?', [$ledgerId]);
        if (!$ledger) return null;
        DB::update('referral_bonus_ledger', [
            'status' => 'revoked', 'months_remaining' => 0,
            'note' => 'Revoked by admin: ' . $note,
        ], 'id=?', [$ledgerId]);
        self::syncBalanceCache((int)$ledger['business_id']);
        AuditService::log('referral.bonus_admin_revoke', (int)$ledger['business_id'],
            'referral_bonus_ledger', $ledgerId, ['note' => $note], $adminUserId);
        return DB::one('SELECT * FROM referral_bonus_ledger WHERE id=?', [$ledgerId]);
    }

    /**
     * Consume earned ledger credits against a legacy demo invoice amount.
     * Returns the credit total applied (marks rows applied).
     */
    public static function consumeDemoCredits(int $businessId, float $invoiceAmount): float
    {
        try {
            $credits = DB::all(
                "SELECT * FROM referral_credits WHERE referrer_business_id=? AND status='earned' ORDER BY id",
                [$businessId]
            );
            if (!$credits) return 0.0;
            [, $applied] = self::applyCreditsToAmount($invoiceAmount, array_column($credits, 'amount'));
            $remaining = $applied;
            foreach ($credits as $credit) {
                if ($remaining <= 0) break;
                $use = min($remaining, (float)$credit['amount']);
                if ($use >= (float)$credit['amount']) {
                    DB::update('referral_credits', ['status' => 'applied', 'applied_at' => date('Y-m-d H:i:s')], 'id=?', [(int)$credit['id']]);
                } else {
                    // Partial use: reduce the remaining ledger balance.
                    DB::update('referral_credits', ['amount' => round((float)$credit['amount'] - $use, 2)], 'id=?', [(int)$credit['id']]);
                }
                $remaining -= $use;
            }
            return $applied;
        } catch (\Throwable $e) {
            return 0.0;
        }
    }

    public static function businessStats(int $businessId): array
    {
        $safe = function (string $sql, array $p = []) {
            try { return (int)DB::scalar($sql, $p); } catch (\Throwable $e) { return 0; }
        };
        return [
            'clicks' => $safe('SELECT COUNT(*) FROM referral_clicks WHERE business_id=?', [$businessId]),
            'signups' => $safe('SELECT COUNT(*) FROM businesses WHERE referred_by_business_id=?', [$businessId]),
            'credits_earned' => $safe('SELECT COUNT(*) FROM referral_credits WHERE referrer_business_id=?', [$businessId]),
            'paid_conversions' => $safe("SELECT COUNT(*) FROM referral_bonus_ledger WHERE business_id=? AND type='referrer_6mo' AND status IN ('earned','applying','applied')", [$businessId]),
            'bonus_months_balance' => self::bonusBalance($businessId),
            'bonus_months_earned' => $safe("SELECT COALESCE(SUM(months_total),0) FROM referral_bonus_ledger WHERE business_id=? AND type='referrer_6mo' AND status IN ('earned','applying','applied')", [$businessId]),
            'credits_balance' => (float)(function () use ($businessId) {
                try { return DB::scalar("SELECT COALESCE(SUM(amount),0) FROM referral_credits WHERE referrer_business_id=? AND status='earned'", [$businessId]); }
                catch (\Throwable $e) { return 0; }
            })(),
        ];
    }

    // ---------- Customer referrals ----------
    public static function ensureCustomerCode(array $customer): string
    {
        if (!empty($customer['referral_code'])) return $customer['referral_code'];
        do {
            $code = self::makeCode('CUST', (string)$customer['id']);
        } while (DB::one('SELECT id FROM customers WHERE referral_code=?', [$code]));
        DB::update('customers', ['referral_code' => $code], 'id=?', [(int)$customer['id']]);
        return $code;
    }

    /** Record attribution when a referred customer joins a business. */
    public static function attributeCustomerJoin(int $businessId, int $customerId, ?string $refCode): void
    {
        if (!$refCode) return;
        try {
            $referrer = DB::one('SELECT * FROM customers WHERE referral_code=?', [strtoupper(trim($refCode))]);
            if (!$referrer || (int)$referrer['id'] === $customerId) return;
            $biz = DB::one('SELECT referral_bonus_stamps FROM businesses WHERE id=?', [$businessId]);
            DB::query(
                'INSERT IGNORE INTO customer_referrals (business_id, referrer_customer_id, referred_customer_id, bonus_stamps) VALUES (?,?,?,?)',
                [$businessId, (int)$referrer['id'], $customerId, self::customerBonusStamps(isset($biz['referral_bonus_stamps']) ? (int)$biz['referral_bonus_stamps'] : null)]
            );
            DB::query('UPDATE business_customers SET referred_by_customer_id=? WHERE business_id=? AND customer_id=? AND referred_by_customer_id IS NULL',
                [(int)$referrer['id'], $businessId, $customerId]);
            DB::query('UPDATE customers SET referred_by_customer_id=? WHERE id=? AND referred_by_customer_id IS NULL',
                [(int)$referrer['id'], $customerId]);
        } catch (\Throwable $e) { /* pre-migration */ }
    }

    /**
     * On the referred customer's first real stamp, both sides earn the
     * bonus. Idempotent via customer_referrals.status transition.
     */
    public static function onCustomerFirstStamp(int $businessId, int $customerId, int $programId): void
    {
        try {
            $row = DB::one(
                "SELECT * FROM customer_referrals WHERE business_id=? AND referred_customer_id=? AND status='pending'",
                [$businessId, $customerId]
            );
            if (!$row || !self::shouldRewardCustomerReferral((string)$row['status'], (int)$row['bonus_stamps'])) return;
            $claimed = DB::query(
                "UPDATE customer_referrals SET status='rewarded', rewarded_at=NOW() WHERE id=? AND status='pending'",
                [(int)$row['id']]
            )->rowCount();
            if ($claimed === 0) return; // another request already rewarded
            foreach ([(int)$row['referrer_customer_id'], $customerId] as $cid) {
                LoyaltyService::addStamps($businessId, $cid, $programId, (int)$row['bonus_stamps'], null, null,
                    'referral', 'Referral bonus', true, 0, false);
            }
            AuditService::log('customer_referral.rewarded', $businessId, 'customer_referral', (int)$row['id']);
        } catch (\Throwable $e) {
            error_log('Customer referral bonus failed: ' . $e->getMessage());
        }
    }
}
