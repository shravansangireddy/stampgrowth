<?php
namespace App\Services;

use App\Core\DB;

/** Auto-generated owner case studies from real loyalty data. */
class CaseStudyService
{
    /** Repeat-visit rate etc. for first-30-days vs last-30-days windows. */
    public static function metrics(int $businessId): array
    {
        $window = function (string $from, string $to) use ($businessId) {
            $row = DB::one(
                'SELECT COUNT(DISTINCT customer_id) AS customers,
                        COUNT(DISTINCT CASE WHEN visits>=2 THEN customer_id END) AS repeaters,
                        COALESCE(SUM(visits),0) AS visits
                 FROM (SELECT customer_id, COUNT(DISTINCT DATE(created_at)) AS visits
                       FROM stamps WHERE business_id=? AND is_undone=0
                         AND created_at >= ? AND created_at < ?
                       GROUP BY customer_id) t',
                [$businessId, $from, $to]
            );
            $customers = (int)($row['customers'] ?? 0);
            return [
                'customers' => $customers,
                'repeat_rate' => $customers > 0 ? round(100 * (int)$row['repeaters'] / $customers, 1) : 0.0,
                'visits' => (int)($row['visits'] ?? 0),
                'avg_visits' => $customers > 0 ? round((int)$row['visits'] / $customers, 2) : 0.0,
            ];
        };
        $biz = DB::one('SELECT created_at FROM businesses WHERE id=?', [$businessId]);
        $start = $biz ? strtotime($biz['created_at']) : time() - 90 * 86400;
        $first = $window(date('Y-m-d H:i:s', $start), date('Y-m-d H:i:s', $start + 30 * 86400));
        $last = $window(date('Y-m-d H:i:s', time() - 30 * 86400), date('Y-m-d H:i:s', time() + 86400));
        return [
            'first_30d' => $first,
            'last_30d' => $last,
            'repeat_rate_change' => round($last['repeat_rate'] - $first['repeat_rate'], 1),
            'rewards_redeemed' => (int)DB::scalar('SELECT COUNT(*) FROM redemptions WHERE business_id=?', [$businessId]),
            'stamps_total' => (int)DB::scalar('SELECT COALESCE(SUM(quantity),0) FROM stamps WHERE business_id=? AND is_undone=0', [$businessId]),
            'active_customers_30d' => (int)DB::scalar(
                'SELECT COUNT(*) FROM business_customers WHERE business_id=? AND last_visit_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)',
                [$businessId]
            ),
            'total_customers' => (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=?', [$businessId]),
        ];
    }

    public static function summaryText(array $business, array $m): string
    {
        return sprintf(
            "%s joined LoyaltyStamp to replace paper punch cards with a phone-friendly stamp card. "
            . "In the last 30 days, %d customers were active and the repeat-visit rate reached %s%% "
            . "(%s points vs their first 30 days). Customers have collected %d stamps and redeemed %d rewards so far, "
            . "averaging %s visits each in the last month.",
            $business['name'],
            $m['active_customers_30d'],
            rtrim(rtrim(number_format($m['last_30d']['repeat_rate'], 1), '0'), '.'),
            ($m['repeat_rate_change'] >= 0 ? '+' : '') . rtrim(rtrim(number_format($m['repeat_rate_change'], 1), '0'), '.'),
            $m['stamps_total'],
            $m['rewards_redeemed'],
            rtrim(rtrim(number_format($m['last_30d']['avg_visits'], 2), '0'), '.')
        );
    }

    /** Published case studies for marketing pages (testimonial source). */
    public static function published(int $limit = 6): array
    {
        try {
            return DB::all(
                "SELECT cs.*, b.name AS business_name, b.category
                 FROM case_studies cs JOIN businesses b ON b.id=cs.business_id
                 WHERE cs.status='published' ORDER BY cs.admin_approved_at DESC LIMIT " . (int)$limit
            );
        } catch (\Throwable $e) {
            return [];
        }
    }
}
