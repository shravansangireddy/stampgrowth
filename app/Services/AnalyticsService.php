<?php
namespace App\Services;

use App\Core\DB;

/**
 * Owner analytics in one place (20261217e), extracted from the dashboard
 * controller so the MCP tools and the dashboard can never disagree.
 * Every query is scoped by business_id; customer contact details are
 * masked unless the caller explicitly holds the customers_pii scope.
 */
class AnalyticsService
{
    /** Statistics periods (20261224i): key => [label, days back]. */
    public const PERIODS = [
        '24h' => ['Last 24 hours', 1],
        '7d' => ['Last 7 days', 7],
        '30d' => ['Last 30 days', 30],
        'month' => ['This month', 0], // calendar month to date
    ];

    public static function validPeriod(?string $period): string
    {
        return $period && isset(self::PERIODS[$period]) ? $period : '30d';
    }

    /** [from, to] datetimes for a period ending now. */
    public static function periodRange(string $period, ?int $now = null): array
    {
        $now ??= time();
        $to = date('Y-m-d H:i:s', $now);
        $from = $period === 'month'
            ? date('Y-m-01 00:00:00', $now)
            : date('Y-m-d H:i:s', $now - self::PERIODS[self::validPeriod($period)][1] * 86400);
        return [$from, $to];
    }

    /**
     * Pure rate math for the period cards. Retention = share of customers
     * who were already members before the period and stamped during it.
     * Redemption = rewards redeemed in period / rewards earned in period
     * (can exceed 100% when older rewards are claimed; capped for display
     * only in the view, the raw value is returned here).
     */
    public static function periodRates(array $counts): array
    {
        $active = (int)($counts['active_customers'] ?? 0);
        $stamps = (int)($counts['stamps'] ?? 0);
        $membersBefore = (int)($counts['members_before'] ?? 0);
        $retained = (int)($counts['retained_customers'] ?? 0);
        $earned = (int)($counts['rewards_earned'] ?? 0);
        $redeemed = (int)($counts['rewards_redeemed'] ?? 0);
        return [
            'avg_stamps_per_customer' => $active > 0 ? round($stamps / $active, 1) : 0.0,
            'retention_rate' => $membersBefore > 0 ? round($retained / $membersBefore * 100, 1) : 0.0,
            'redemption_rate' => $earned > 0 ? round($redeemed / $earned * 100, 1) : 0.0,
        ];
    }

    /** Period statistics for one business (tenant-scoped). */
    public static function periodStats(int $businessId, string $period): array
    {
        $period = self::validPeriod($period);
        [$from, $to] = self::periodRange($period);
        $counts = [
            'active_customers' => (int)DB::scalar(
                'SELECT COUNT(DISTINCT customer_id) FROM stamps WHERE business_id=? AND is_undone=0 AND created_at>=? AND created_at<=?',
                [$businessId, $from, $to]),
            'new_customers' => (int)DB::scalar(
                'SELECT COUNT(*) FROM business_customers WHERE business_id=? AND joined_at>=? AND joined_at<=?',
                [$businessId, $from, $to]),
            'stamps' => (int)DB::scalar(
                'SELECT COALESCE(SUM(quantity),0) FROM stamps WHERE business_id=? AND is_undone=0 AND created_at>=? AND created_at<=?',
                [$businessId, $from, $to]),
            'rewards_earned' => (int)DB::scalar(
                'SELECT COUNT(*) FROM rewards WHERE business_id=? AND created_at>=? AND created_at<=?',
                [$businessId, $from, $to]),
            'rewards_redeemed' => (int)DB::scalar(
                'SELECT COUNT(*) FROM redemptions WHERE business_id=? AND created_at>=? AND created_at<=?',
                [$businessId, $from, $to]),
            'members_before' => (int)DB::scalar(
                'SELECT COUNT(*) FROM business_customers WHERE business_id=? AND joined_at IS NOT NULL AND joined_at<?',
                [$businessId, $from]),
            'retained_customers' => (int)DB::scalar(
                'SELECT COUNT(DISTINCT s.customer_id) FROM stamps s
                   JOIN business_customers bc ON bc.business_id=s.business_id AND bc.customer_id=s.customer_id
                  WHERE s.business_id=? AND s.is_undone=0 AND s.created_at>=? AND s.created_at<=?
                    AND bc.joined_at IS NOT NULL AND bc.joined_at<?',
                [$businessId, $from, $to, $from]),
        ];
        // Stamps over time: hourly buckets for 24h, daily otherwise.
        if ($period === '24h') {
            $series = DB::all(
                "SELECT DATE_FORMAT(created_at,'%Y-%m-%d %H:00') AS bucket, COALESCE(SUM(quantity),0) AS stamps
                   FROM stamps WHERE business_id=? AND is_undone=0 AND created_at>=? AND created_at<=?
                  GROUP BY bucket ORDER BY bucket",
                [$businessId, $from, $to]);
        } else {
            $series = DB::all(
                "SELECT DATE(created_at) AS bucket, COALESCE(SUM(quantity),0) AS stamps
                   FROM stamps WHERE business_id=? AND is_undone=0 AND created_at>=? AND created_at<=?
                  GROUP BY bucket ORDER BY bucket",
                [$businessId, $from, $to]);
        }
        return [
            'period' => $period,
            'label' => self::PERIODS[$period][0],
            'from' => $from, 'to' => $to,
            'counts' => $counts,
            'rates' => self::periodRates($counts),
            'series' => $series,
        ];
    }

    public static function maskEmail(?string $email): ?string
    {
        $email = trim((string)$email);
        if ($email === '' || !str_contains($email, '@')) return $email === '' ? null : '***';
        [$local, $domain] = explode('@', $email, 2);
        return substr($local, 0, 1) . '***@' . $domain;
    }

    public static function maskPhone(?string $phone): ?string
    {
        $digits = preg_replace('/\D+/', '', (string)$phone);
        if ($digits === '') return null;
        return '***-***-' . substr($digits, -4);
    }

    /** Apply the PII policy to a customer-shaped row, in place copy. */
    public static function presentCustomer(array $row, bool $pii): array
    {
        if (!$pii) {
            if (array_key_exists('email', $row)) $row['email'] = self::maskEmail($row['email']);
            if (array_key_exists('phone', $row)) $row['phone'] = self::maskPhone($row['phone']);
            unset($row['birthday']);
        }
        unset($row['unsubscribe_token']);
        foreach (['id','customer_id','total_visits','days_quiet','stamps_count','points_balance','visits_count'] as $k) {
            if (isset($row[$k]) && $row[$k] !== null) $row[$k] = (int)$row[$k];
        }
        return $row;
    }

    public static function business(int $bid): array
    {
        $b = DB::one('SELECT id, name, slug, timezone FROM businesses WHERE id=?', [$bid]) ?: [];
        return ['id' => (int)($b['id'] ?? $bid), 'name' => $b['name'] ?? null,
                'slug' => $b['slug'] ?? null, 'timezone' => $b['timezone'] ?? 'America/New_York'];
    }

    /** The dashboard KPI set, plus a caller-chosen window. */
    public static function kpis(int $bid, int $days = 30): array
    {
        $days = max(1, min(365, $days));
        $kpis = [
            'total_customers' => (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=?', [$bid]),
            'active_30' => (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=? AND last_visit_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)', [$bid]),
            'stamps_today' => (int)DB::scalar('SELECT COALESCE(SUM(quantity),0) FROM stamps WHERE business_id=? AND is_undone=0 AND DATE(created_at)=CURDATE()', [$bid]),
            'stamps_week' => (int)DB::scalar('SELECT COALESCE(SUM(quantity),0) FROM stamps WHERE business_id=? AND is_undone=0 AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)', [$bid]),
            'stamps_month' => (int)DB::scalar('SELECT COALESCE(SUM(quantity),0) FROM stamps WHERE business_id=? AND is_undone=0 AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)', [$bid]),
            'rewards_redeemed' => (int)DB::scalar('SELECT COUNT(*) FROM redemptions WHERE business_id=?', [$bid]),
            'rewards_available' => (int)DB::scalar("SELECT COUNT(*) FROM rewards WHERE business_id=? AND status='available'", [$bid]),
            'stamps_total' => (int)DB::scalar('SELECT COALESCE(SUM(quantity),0) FROM stamps WHERE business_id=? AND is_undone=0', [$bid]),
            'returning_customers' => (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=? AND total_visits>=2', [$bid]),
            'rewards_earned' => (int)DB::scalar('SELECT COUNT(*) FROM rewards WHERE business_id=?', [$bid]),
        ];
        $repeat = DB::one(
            'SELECT COUNT(*) AS total, SUM(CASE WHEN total_visits>=2 THEN 1 ELSE 0 END) AS repeaters FROM business_customers WHERE business_id=?',
            [$bid]
        ) ?: ['total' => 0, 'repeaters' => 0];
        $kpis['repeat_rate'] = $repeat['total'] > 0 ? round(100 * (int)$repeat['repeaters'] / (int)$repeat['total'], 1) : 0;
        if ($days !== 30) {
            $kpis['window_days'] = $days;
            $kpis['stamps_window'] = (int)DB::scalar(
                'SELECT COALESCE(SUM(quantity),0) FROM stamps WHERE business_id=? AND is_undone=0 AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)',
                [$bid, $days]);
            $kpis['active_customers_window'] = (int)DB::scalar(
                'SELECT COUNT(DISTINCT customer_id) FROM stamps WHERE business_id=? AND is_undone=0 AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)',
                [$bid, $days]);
            $kpis['new_customers_window'] = (int)DB::scalar(
                'SELECT COUNT(*) FROM business_customers WHERE business_id=? AND joined_at >= DATE_SUB(NOW(), INTERVAL ? DAY)',
                [$bid, $days]);
            $kpis['redemptions_window'] = (int)DB::scalar(
                'SELECT COUNT(*) FROM redemptions WHERE business_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)',
                [$bid, $days]);
        } else {
            $kpis['window_days'] = 30;
            $kpis['new_customers_window'] = (int)DB::scalar(
                'SELECT COUNT(*) FROM business_customers WHERE business_id=? AND joined_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)', [$bid]);
        }
        $kpis['near_reward_customers'] = (int)DB::scalar(
            "SELECT COUNT(DISTINCT ca.customer_id) FROM cards ca JOIN loyalty_programs p ON p.id=ca.program_id
             WHERE ca.business_id=? AND ca.status='active' AND p.type='stamp'
               AND p.stamps_required - ca.stamps_count BETWEEN 1 AND 2", [$bid]);
        return $kpis;
    }

    public static function churnRisk(int $bid, int $days = 30, int $limit = 25, bool $pii = false): array
    {
        $days = max(7, min(365, $days));
        $limit = max(1, min(50, $limit));
        $rows = DB::all(
            'SELECT c.id, c.name, c.email, c.phone, bc.last_visit_at, bc.total_visits,
                    DATEDIFF(NOW(), bc.last_visit_at) AS days_quiet
             FROM business_customers bc JOIN customers c ON c.id=bc.customer_id
             WHERE bc.business_id=? AND bc.total_visits>=2
               AND (bc.last_visit_at IS NULL OR bc.last_visit_at < DATE_SUB(NOW(), INTERVAL ? DAY))
             ORDER BY bc.last_visit_at ASC LIMIT ' . $limit,
            [$bid, $days]
        );
        return array_map(fn($r) => self::presentCustomer($r, $pii), $rows);
    }

    /**
     * Visits by local hour and weekday. Stamp timestamps are stored in
     * the database clock (UTC on Hostinger), so shift by the business
     * timezone's current offset — otherwise a Charlotte coffee shop
     * looks busiest at noon UTC. DST edges inside a long window can be
     * off by an hour; the response says which timezone was used.
     */
    public static function busiestHours(int $bid, int $days = 90): array
    {
        $days = max(7, min(365, $days));
        $tzName = self::business($bid)['timezone'];
        try { $tz = new \DateTimeZone($tzName); } catch (\Throwable $e) { $tz = new \DateTimeZone('America/New_York'); $tzName = 'America/New_York'; }
        $offset = intdiv($tz->getOffset(new \DateTime('now', new \DateTimeZone('UTC'))), 3600);
        $local = 'DATE_ADD(created_at, INTERVAL ' . $offset . ' HOUR)';
        $byHour = DB::all(
            "SELECT HOUR($local) AS hour, COUNT(*) AS visits, COALESCE(SUM(quantity),0) AS stamps
             FROM stamps WHERE business_id=? AND is_undone=0 AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY hour ORDER BY hour", [$bid, $days]);
        $byDay = DB::all(
            "SELECT WEEKDAY($local) AS dow, COUNT(*) AS visits
             FROM stamps WHERE business_id=? AND is_undone=0 AND created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
             GROUP BY dow ORDER BY dow", [$bid, $days]);
        $names = ['Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'];
        $hours = [];
        foreach ($byHour as $r) $hours[] = ['hour' => (int)$r['hour'], 'label' => sprintf('%02d:00', (int)$r['hour']),
                                            'visits' => (int)$r['visits'], 'stamps' => (int)$r['stamps']];
        $sorted = $hours;
        usort($sorted, fn($a, $b) => $b['visits'] <=> $a['visits']);
        $active = array_values(array_filter($hours, fn($h) => $h['visits'] > 0));
        usort($active, fn($a, $b) => $a['visits'] <=> $b['visits']);
        return [
            'window_days' => $days, 'timezone' => $tzName,
            'by_hour' => $hours,
            'by_weekday' => array_map(fn($r) => ['weekday' => $names[(int)$r['dow']] ?? (string)$r['dow'], 'visits' => (int)$r['visits']], $byDay),
            'busiest_hours' => array_slice($sorted, 0, 3),
            'slowest_active_hours' => array_slice($active, 0, 3),
            'note' => 'Visits are stamp events. Hours with no visits are omitted, so check opening hours before calling an omitted hour slow.',
        ];
    }

    public static function programs(int $bid): array
    {
        $rows = DB::all(
            "SELECT p.id, p.name, p.type, p.stamps_required, p.points_per_dollar, p.points_required,
                    p.reward_description, p.expiry_days, p.max_stamps_per_day, p.cooldown_minutes,
                    p.welcome_bonus, p.birthday_reward, p.milestone_push_enabled, p.is_active,
                    (SELECT COUNT(*) FROM cards ca WHERE ca.program_id=p.id AND ca.status='active') AS active_cards,
                    (SELECT COUNT(*) FROM rewards r WHERE r.program_id=p.id AND r.status='available') AS rewards_waiting
             FROM loyalty_programs p WHERE p.business_id=? ORDER BY p.is_active DESC, p.id", [$bid]);
        foreach ($rows as &$r) {
            foreach (['id','stamps_required','points_required','expiry_days','max_stamps_per_day','cooldown_minutes','welcome_bonus','active_cards','rewards_waiting'] as $k) $r[$k] = (int)$r[$k];
            $r['points_per_dollar'] = (float)$r['points_per_dollar'];
            $r['milestone_push_enabled'] = (bool)$r['milestone_push_enabled'];
            $r['is_active'] = (bool)$r['is_active'];
        }
        return $rows;
    }

    public static function searchCustomers(int $bid, string $query, int $limit = 10, bool $pii = false): array
    {
        $limit = max(1, min(25, $limit));
        $like = '%' . addcslashes($query, '%_\\') . '%';
        // Without the PII scope, don't let the tool become an oracle for
        // guessing emails/phones one search at a time: name/tags only.
        $where = $pii
            ? '(c.name LIKE ? OR c.email LIKE ? OR c.phone LIKE ? OR bc.tags LIKE ?)'
            : '(c.name LIKE ? OR bc.tags LIKE ?)';
        $params = $pii ? [$bid, $like, $like, $like, $like] : [$bid, $like, $like];
        $rows = DB::all(
            "SELECT c.id, c.name, c.email, c.phone, bc.tags, bc.total_visits, bc.joined_at, bc.last_visit_at,
                    DATEDIFF(NOW(), bc.last_visit_at) AS days_quiet
             FROM business_customers bc JOIN customers c ON c.id=bc.customer_id
             WHERE bc.business_id=? AND $where
             ORDER BY bc.total_visits DESC LIMIT " . $limit, $params);
        foreach ($rows as &$r) {
            $r = self::presentCustomer($r, $pii);
            $r['active_cards'] = array_map(function ($c) {
                foreach (['program_id','stamps_count','stamps_required','points_balance','points_required','visits_count'] as $k) $c[$k] = (int)$c[$k];
                return $c;
            }, DB::all(
                "SELECT ca.program_id, p.name AS program, p.type, ca.stamps_count, p.stamps_required,
                        ca.points_balance, p.points_required, ca.visits_count, ca.tier, ca.expires_at
                 FROM cards ca JOIN loyalty_programs p ON p.id=ca.program_id
                 WHERE ca.business_id=? AND ca.customer_id=? AND ca.status='active'",
                [$bid, (int)$r['id']]));
            $r['rewards_waiting'] = (int)DB::scalar(
                "SELECT COUNT(*) FROM rewards WHERE business_id=? AND customer_id=? AND status='available'",
                [$bid, (int)$r['id']]);
        }
        return $rows;
    }

    public static function segmentCounts(int $bid): array
    {
        $out = [];
        foreach (CampaignService::SEGMENTS as $key => $label) {
            $out[] = ['segment' => $key, 'label' => $label,
                      'reachable_customers' => count(CampaignService::segmentCustomers($bid, $key))];
        }
        return ['segments' => $out,
                'note' => 'Counts are customers a campaign could actually reach: consented, with an email, lapsed customers excluded where the campaign rules exclude them. Phone-only members are not in campaign segments yet.'];
    }

    public static function retentionSummary(int $bid, int $churnDays = 30): array
    {
        $d = RetentionService::dashboard($bid, max(7, min(365, $churnDays)));
        return [
            'total_customers' => $d['total_customers'],
            'returned_30d' => $d['returned_30d'],
            'return_rate_30d_percent' => $d['return_rate_30d'],
            'rewards_issued' => $d['rewards_issued'],
            'rewards_redeemed' => $d['rewards_redeemed'],
            'redemption_rate_percent' => $d['redemption_rate'],
            'churn_risk_count' => count($d['churn_risk']),
            'churn_days' => max(7, min(365, $churnDays)),
            'cohorts' => array_map(fn($c) => ['cohort' => $c['cohort'], 'joined' => (int)$c['joined'], 'still_active' => (int)$c['still_active']], $d['cohorts']),
            'weekly' => array_map(fn($w) => ['year_week' => (int)$w['yw'], 'customers' => (int)$w['customers'], 'visits' => (int)$w['visits']], $d['weekly']),
            'campaign_roi' => $d['campaign_roi'],
        ];
    }
}
