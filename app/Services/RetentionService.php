<?php
namespace App\Services;

use App\Core\DB;

/** Retention dashboard metrics (GROWTH+). */
class RetentionService
{
    /** Pure: percentage helper. */
    public static function percent(int $part, int $whole): float
    {
        return $whole > 0 ? round(100 * $part / $whole, 1) : 0.0;
    }

    /** Pure: attributed revenue from return visits. */
    public static function attributedRevenue(int $returnVisits, float $avgOrder): float
    {
        return round(max(0, $returnVisits) * max(0.0, $avgOrder), 2);
    }

    public static function dashboard(int $businessId, int $churnDays = 30): array
    {
        $total = (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=?', [$businessId]);
        $returned30 = (int)DB::scalar(
            'SELECT COUNT(DISTINCT customer_id) FROM stamps WHERE business_id=? AND is_undone=0
               AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
               AND customer_id IN (SELECT customer_id FROM stamps WHERE business_id=?
                   AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY))',
            [$businessId, $businessId]
        );
        $rewardsIssued = (int)DB::scalar('SELECT COUNT(*) FROM rewards WHERE business_id=?', [$businessId]);
        $rewardsRedeemed = (int)DB::scalar('SELECT COUNT(*) FROM redemptions WHERE business_id=?', [$businessId]);
        $churnRisk = DB::all(
            'SELECT c.id, c.name, c.email, c.phone, bc.last_visit_at, bc.total_visits,
                    DATEDIFF(NOW(), bc.last_visit_at) AS days_quiet
             FROM business_customers bc JOIN customers c ON c.id=bc.customer_id
             WHERE bc.business_id=? AND bc.total_visits>=2
               AND (bc.last_visit_at IS NULL OR bc.last_visit_at < DATE_SUB(NOW(), INTERVAL ? DAY))
             ORDER BY bc.last_visit_at ASC LIMIT 50',
            [$businessId, max(7, $churnDays)]
        );
        $cohorts = DB::all(
            "SELECT DATE_FORMAT(bc.joined_at,'%Y-%m') AS cohort, COUNT(*) AS joined,
                    SUM(CASE WHEN bc.last_visit_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN 1 ELSE 0 END) AS still_active
             FROM business_customers bc WHERE bc.business_id=? AND bc.joined_at IS NOT NULL
             GROUP BY cohort ORDER BY cohort DESC LIMIT 6",
            [$businessId]
        );
        $weekly = DB::all(
            "SELECT YEARWEEK(created_at,1) AS yw, COUNT(DISTINCT customer_id) AS customers,
                    COUNT(*) AS visits
             FROM stamps WHERE business_id=? AND is_undone=0
               AND created_at >= DATE_SUB(NOW(), INTERVAL 12 WEEK)
             GROUP BY yw ORDER BY yw",
            [$businessId]
        );
        return [
            'total_customers' => $total,
            'return_rate_30d' => self::percent($returned30, $total),
            'returned_30d' => $returned30,
            'redemption_rate' => self::percent($rewardsRedeemed, $rewardsIssued),
            'rewards_issued' => $rewardsIssued,
            'rewards_redeemed' => $rewardsRedeemed,
            'churn_risk' => $churnRisk,
            'cohorts' => $cohorts,
            'weekly' => $weekly,
            'campaign_roi' => self::campaignRoi($businessId),
        ];
    }

    /**
     * Campaign/automation ROI: customers who visited within 7 days after a
     * campaign send or automation message, valued at avg order (or actual
     * amount_spent when recorded).
     */
    public static function campaignRoi(int $businessId): array
    {
        $biz = DB::one('SELECT avg_order_value FROM businesses WHERE id=?', [$businessId]);
        $avgOrder = (float)($biz['avg_order_value'] ?? 12);
        $rows = [];
        try {
            $campaigns = DB::all(
                "SELECT id, name, sent_at FROM campaigns
                 WHERE business_id=? AND status='sent' AND sent_at IS NOT NULL ORDER BY sent_at DESC LIMIT 10",
                [$businessId]
            );
            foreach ($campaigns as $campaign) {
                $stats = DB::one(
                    'SELECT COUNT(DISTINCT s.customer_id) AS returned_customers,
                            COUNT(DISTINCT DATE(s.created_at), s.customer_id) AS return_visits,
                            COALESCE(SUM(s.amount_spent),0) AS recorded_revenue
                     FROM campaign_recipients cr
                     JOIN stamps s ON s.customer_id=cr.customer_id AND s.business_id=?
                       AND s.is_undone=0
                       AND s.created_at BETWEEN ? AND DATE_ADD(?, INTERVAL 7 DAY)
                     WHERE cr.campaign_id=?',
                    [$businessId, $campaign['sent_at'], $campaign['sent_at'], (int)$campaign['id']]
                );
                $recipients = (int)DB::scalar('SELECT COUNT(*) FROM campaign_recipients WHERE campaign_id=?', [(int)$campaign['id']]);
                $visits = (int)($stats['return_visits'] ?? 0);
                $recorded = (float)($stats['recorded_revenue'] ?? 0);
                $rows[] = [
                    'source' => 'Campaign: ' . $campaign['name'],
                    'sent_at' => $campaign['sent_at'],
                    'recipients' => $recipients,
                    'returned_customers' => (int)($stats['returned_customers'] ?? 0),
                    'return_visits' => $visits,
                    'revenue' => $recorded > 0 ? round($recorded, 2) : self::attributedRevenue($visits, $avgOrder),
                ];
            }
            $auto = DB::one(
                "SELECT COUNT(DISTINCT s.customer_id) AS returned_customers,
                        COUNT(DISTINCT DATE(s.created_at), s.customer_id) AS return_visits,
                        COALESCE(SUM(s.amount_spent),0) AS recorded_revenue,
                        (SELECT COUNT(*) FROM automation_runs WHERE business_id=? AND status IN ('sent','queued','applied')) AS messages
                 FROM automation_runs ar
                 JOIN stamps s ON s.customer_id=ar.customer_id AND s.business_id=ar.business_id
                   AND s.is_undone=0
                   AND s.created_at BETWEEN ar.created_at AND DATE_ADD(ar.created_at, INTERVAL 7 DAY)
                 WHERE ar.business_id=? AND ar.status IN ('sent','queued','applied')",
                [$businessId, $businessId]
            );
            if ($auto && (int)$auto['messages'] > 0) {
                $visits = (int)$auto['return_visits'];
                $recorded = (float)$auto['recorded_revenue'];
                $rows[] = [
                    'source' => 'Automation rules (all)',
                    'sent_at' => null,
                    'recipients' => (int)$auto['messages'],
                    'returned_customers' => (int)$auto['returned_customers'],
                    'return_visits' => $visits,
                    'revenue' => $recorded > 0 ? round($recorded, 2) : self::attributedRevenue($visits, $avgOrder),
                ];
            }
        } catch (\Throwable $e) { /* pre-migration */ }
        return $rows;
    }
}
