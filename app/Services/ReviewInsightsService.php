<?php
namespace App\Services;

use App\Core\DB;

/**
 * Review insights: urgency nudges, velocity metrics, and business intelligence
 * inspired by competitive analysis of TapFive's dashboard.
 *
 * Every query is scoped by business_id. Every section fails soft so a missing
 * table or migration only hides that panel, never the whole dashboard.
 *
 * Honesty rules (same as ReviewAnalyticsService):
 * - "Clicks" are Google review link opens, not finished reviews
 * - "Alerts" come from Places API polls, not from reading review text
 * - "Low ratings" means private feedback at 1–3 stars, not Google review text
 * - "Response rate" means feedback the owner replied to, not Google replies
 */
class ReviewInsightsService
{
    /**
     * Low rating alert card data: how many private feedback notes at 1–3 stars
     * are unanswered, and when the latest one arrived.
     */
    public static function lowRatingAlert(int $bid): array
    {
        $defaults = ['total' => 0, 'unanswered' => 0, 'latest_at' => null, 'responded_pct' => 0, 'one_star' => 0];
        try {
            $row = DB::one(
                "SELECT COUNT(*) AS total,
                        COALESCE(SUM(handled_at IS NULL), 0) AS unanswered,
                        COALESCE(SUM(rating = 1), 0) AS one_star,
                        MAX(created_at) AS latest_at,
                        COALESCE(SUM(handled_at IS NOT NULL), 0) AS responded
                 FROM feedback
                 WHERE business_id=? AND status='submitted' AND rating <= 3",
                [$bid]
            );
            if (!$row || !$row['total']) return $defaults;
            $total = (int)$row['total'];
            return [
                'total' => $total,
                'unanswered' => (int)$row['unanswered'],
                'one_star' => (int)$row['one_star'],
                'latest_at' => $row['latest_at'],
                'responded_pct' => $total > 0 ? (int)round((int)$row['responded'] / $total * 100) : 0,
            ];
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /**
     * Review velocity: asks/clicks per week and per month, plus trend direction.
     * Compares the last 30 days to the 30 before that.
     */
    public static function velocity(int $bid): array
    {
        $defaults = [
            'asks_this_month' => 0, 'asks_last_month' => 0, 'asks_trend' => 0.0,
            'clicks_this_month' => 0, 'clicks_last_month' => 0, 'clicks_trend' => 0.0,
            'asks_per_week' => 0.0, 'clicks_per_week' => 0.0,
            'last_7d_asks' => 0, 'last_7d_clicks' => 0,
        ];
        try {
            $row = DB::one(
                "SELECT
                    COALESCE(SUM(created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) AS asks_30,
                    COALESCE(SUM(created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
                               AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) AS asks_60_30,
                    COALESCE(SUM(clicked_at IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) AS clicks_30,
                    COALESCE(SUM(clicked_at IS NOT NULL
                               AND created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
                               AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY)), 0) AS clicks_60_30,
                    COALESCE(SUM(created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)), 0) AS asks_7,
                    COALESCE(SUM(clicked_at IS NOT NULL AND created_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)), 0) AS clicks_7
                 FROM review_requests
                 WHERE business_id=?",
                [$bid]
            );
            if (!$row) return $defaults;
            $asks30 = (int)$row['asks_30'];
            $asksPrev = (int)$row['asks_60_30'];
            $clicks30 = (int)$row['clicks_30'];
            $clicksPrev = (int)$row['clicks_60_30'];
            return [
                'asks_this_month' => $asks30,
                'asks_last_month' => $asksPrev,
                'asks_trend' => $asksPrev > 0 ? round(($asks30 - $asksPrev) / $asksPrev * 100, 1) : ($asks30 > 0 ? 100.0 : 0.0),
                'clicks_this_month' => $clicks30,
                'clicks_last_month' => $clicksPrev,
                'clicks_trend' => $clicksPrev > 0 ? round(($clicks30 - $clicksPrev) / $clicksPrev * 100, 1) : ($clicks30 > 0 ? 100.0 : 0.0),
                'asks_per_week' => round($asks30 / 30 * 7, 1),
                'clicks_per_week' => round($clicks30 / 30 * 7, 1),
                'last_7d_asks' => (int)$row['asks_7'],
                'last_7d_clicks' => (int)$row['clicks_7'],
            ];
        } catch (\Throwable $e) {
            return $defaults;
        }
    }

    /**
     * Business intelligence: rating trends, best day, streaks, monthly comparison.
     * All data comes from private feedback and review_requests — no Google data.
     */
    public static function businessIntelligence(int $bid): array
    {
        $defaults = [
            'avg_rating_30d' => 0.0, 'avg_rating_prev_30d' => 0.0, 'rating_trend' => 0.0,
            'five_star_rate' => 0, 'response_rate' => 0, 'response_rate_label' => '0/0',
            'best_day' => null, 'best_day_pct' => 0,
            'peak_month' => null, 'peak_month_asks' => 0, 'peak_month_avg' => 0.0,
            'review_streak' => 0,
            'total_feedback' => 0, 'total_responded' => 0,
            'needs_attention' => [],
        ];
        try {
            // Rating trends (current 30d vs prior 30d)
            $ratings = DB::one(
                "SELECT
                    COALESCE(AVG(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) THEN rating END), 0) AS rm30,
                    COALESCE(AVG(CASE WHEN created_at >= DATE_SUB(NOW(), INTERVAL 60 DAY)
                                        AND created_at < DATE_SUB(NOW(), INTERVAL 30 DAY) THEN rating END), 0) AS rm60_30
                 FROM feedback WHERE business_id=? AND status='submitted'",
                [$bid]
            );
            if ($ratings) {
                $defaults['avg_rating_30d'] = round((float)$ratings['rm30'], 1);
                $defaults['avg_rating_prev_30d'] = round((float)$ratings['rm60_30'], 1);
                $defaults['rating_trend'] = round((float)$ratings['rm30'] - (float)$ratings['rm60_30'], 1);
            }

            // 5-star rate + response rate
            $dist = DB::one(
                "SELECT COUNT(*) AS total,
                        COALESCE(SUM(rating = 5), 0) AS five_star,
                        COALESCE(SUM(handled_at IS NOT NULL), 0) AS responded,
                        COALESCE(SUM(handled_at IS NULL AND rating <= 3), 0) AS unanswered_low
                 FROM feedback WHERE business_id=? AND status='submitted'",
                [$bid]
            );
            if ($dist && $dist['total'] > 0) {
                $defaults['total_feedback'] = (int)$dist['total'];
                $defaults['total_responded'] = (int)$dist['responded'];
                $defaults['five_star_rate'] = (int)round((int)$dist['five_star'] / (int)$dist['total'] * 100);
                $defaults['response_rate'] = (int)round((int)$dist['responded'] / (int)$dist['total'] * 100);
                $defaults['response_rate_label'] = (int)$dist['responded'] . '/' . (int)$dist['total'];
            }

            // Best day of week for feedback
            $bestDay = DB::one(
                "SELECT DAYNAME(created_at) AS day_name, COUNT(*) AS cnt
                 FROM feedback WHERE business_id=? AND status='submitted'
                 GROUP BY DAYOFWEEK(created_at), day_name ORDER BY cnt DESC LIMIT 1",
                [$bid]
            );
            if ($bestDay && $defaults['total_feedback'] > 0) {
                $defaults['best_day'] = $bestDay['day_name'] . 's';
                $defaults['best_day_pct'] = (int)round((int)$bestDay['cnt'] / $defaults['total_feedback'] * 100);
            }

            // Peak month for asks
            $peak = DB::one(
                "SELECT DATE_FORMAT(created_at, '%M %Y') AS month_label, COUNT(*) AS asks
                 FROM review_requests WHERE business_id=?
                 GROUP BY YEAR(created_at), MONTH(created_at), month_label
                 ORDER BY asks DESC LIMIT 1",
                [$bid]
            );
            if ($peak) {
                $totalAsks = DB::scalar("SELECT COUNT(*) FROM review_requests WHERE business_id=?", [$bid]) ?: 0;
                $months = DB::scalar("SELECT COUNT(DISTINCT DATE_FORMAT(created_at, '%Y-%m')) FROM review_requests WHERE business_id=?", [$bid]) ?: 1;
                $defaults['peak_month'] = $peak['month_label'];
                $defaults['peak_month_asks'] = (int)$peak['asks'];
                $defaults['peak_month_avg'] = $months > 0 ? round((int)$peak['asks'] / $months, 1) : 0.0;
            }

            // Review streak: consecutive days with at least one feedback or ask
            $streak = DB::all(
                "SELECT DISTINCT DATE(d) AS day FROM (
                    SELECT created_at AS d FROM feedback WHERE business_id=? AND status='submitted'
                    UNION ALL
                    SELECT created_at AS d FROM review_requests WHERE business_id=?
                ) combined ORDER BY day DESC LIMIT 60",
                [$bid, $bid]
            );
            if (count($streak) > 0) {
                $streakCount = 0;
                $today = date('Y-m-d');
                foreach ($streak as $i => $row) {
                    $expected = date('Y-m-d', strtotime($today . " -{$i} days"));
                    if ($row['day'] === $expected) { $streakCount++; } else { break; }
                }
                $defaults['review_streak'] = $streakCount;
            }

            // Unanswered low ratings (up to 5 for the dashboard)
            $defaults['needs_attention'] = DB::all(
                "SELECT id, rating, comment, created_at FROM feedback
                 WHERE business_id=? AND status='submitted' AND rating <= 3 AND handled_at IS NULL
                 ORDER BY created_at DESC LIMIT 5",
                [$bid]
            ) ?: [];
        } catch (\Throwable $e) { /* fail soft */ }
        return $defaults;
    }

    /**
     * Daily taps/clicks vs feedback over time for the chart.
     * Returns arrays of [date => asks, date => clicks, date => feedback_count].
     */
    public static function tapsVsReviewsOverTime(int $bid, int $days = 30): array
    {
        $defaults = ['labels' => [], 'asks' => [], 'clicks' => [], 'feedback' => []];
        try {
            $from = date('Y-m-d', strtotime("-{$days} days"));
            $rows = DB::all(
                "SELECT DATE(created_at) AS day,
                        COUNT(*) AS asks,
                        COALESCE(SUM(clicked_at IS NOT NULL), 0) AS clicks
                 FROM review_requests
                 WHERE business_id=? AND created_at >= ?
                 GROUP BY DATE(created_at) ORDER BY day",
                [$bid, $from]
            );
            $fbRows = DB::all(
                "SELECT DATE(created_at) AS day, COUNT(*) AS cnt
                 FROM feedback
                 WHERE business_id=? AND status='submitted' AND created_at >= ?
                 GROUP BY DATE(created_at) ORDER BY day",
                [$bid, $from]
            );
            $fbMap = [];
            foreach ($fbRows as $r) { $fbMap[$r['day']] = (int)$r['cnt']; }
            $labels = []; $asks = []; $clicks = []; $fbData = [];
            for ($i = $days - 1; $i >= 0; $i--) {
                $day = date('Y-m-d', strtotime("-{$i} days"));
                $labels[] = date('M j', strtotime($day));
                $asks[] = 0;
                $clicks[] = 0;
                $fbData[] = $fbMap[$day] ?? 0;
            }
            foreach ($rows as $r) {
                $idx = array_search(date('M j', strtotime($r['day'])), $labels);
                if ($idx !== false) {
                    $asks[$idx] = (int)$r['asks'];
                    $clicks[$idx] = (int)$r['clicks'];
                }
            }
            return ['labels' => $labels, 'asks' => $asks, 'clicks' => $clicks, 'feedback' => $fbData];
        } catch (\Throwable $e) {
            return $defaults;
        }
    }
}
