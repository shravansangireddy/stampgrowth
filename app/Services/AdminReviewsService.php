<?php
namespace App\Services;

use App\Core\DB;

/**
 * Admin tracking for REVIEWS and for reviews usage generally (20261220e).
 *
 * Everything here reads aggregates and owner-level fields the admin panel
 * already showed (business, owner email, plan). It never reads customer
 * names, emails or phones, and it never reads private feedback comments or
 * Google review text — an admin counting asks has no business reading what
 * a customer told a shop in private.
 *
 * Queries fail soft to zeros, because the admin home must still render if
 * migration 013/014/015 hasn't run yet.
 */
class AdminReviewsService
{
    public const SORTS = [
        'newest' => 'b.id DESC',
        'asks' => 'asks_30 DESC, b.id DESC',
        'clicks' => 'clicks_30 DESC, b.id DESC',
        'feedback' => 'feedback_30 DESC, b.id DESC',
        'trial_ends' => 's.trial_ends_at IS NULL, s.trial_ends_at ASC',
        'last_activity' => 'last_activity IS NULL, last_activity DESC',
        'name' => 'b.name ASC',
    ];

    private static function safe(string $sql, array $params = []): array
    {
        try { return DB::all($sql, $params); } catch (\Throwable $e) { return []; }
    }

    private static function scalar(string $sql, array $params = []): float
    {
        try { return (float)(DB::scalar($sql, $params) ?? 0); } catch (\Throwable $e) { return 0.0; }
    }

    /** Monthly-normalised price expression, matching the admin MRR query. */
    public static function mrrExpression(): string
    {
        return "CASE WHEN s.billing_interval='yearly' THEN p.price_yearly/12
                     WHEN s.billing_interval='quarterly' THEN COALESCE(p.price_quarterly, p.price_monthly*3*0.9)/3
                     ELSE p.price_monthly END";
    }

    /**
     * Every plan, counted the same way: trials, paying, past due, canceled,
     * canceling at period end, and MRR. Counts use each business's latest
     * subscription, so a shop that moved plans isn't counted twice.
     */
    public static function planBreakdown(): array
    {
        $mrr = self::mrrExpression();
        $rows = self::safe(
            "SELECT p.id, p.slug, p.name, p.price_monthly, p.sort_order,
                    COUNT(s.id) AS businesses,
                    COALESCE(SUM(s.status='trialing'),0) AS trialing,
                    COALESCE(SUM(s.status='active'),0) AS active,
                    COALESCE(SUM(s.status='past_due'),0) AS past_due,
                    COALESCE(SUM(s.status='read_only'),0) AS read_only,
                    COALESCE(SUM(s.status='canceled'),0) AS canceled,
                    COALESCE(SUM(s.cancel_at_period_end=1 AND s.status<>'canceled'),0) AS canceling,
                    COALESCE(SUM(CASE WHEN s.status IN ('active','past_due') THEN $mrr ELSE 0 END),0) AS mrr,
                    COALESCE(SUM(CASE WHEN s.status='trialing' THEN $mrr ELSE 0 END),0) AS trial_mrr
               FROM plans p
               LEFT JOIN subscriptions s ON s.plan_id=p.id
                    AND s.id=(SELECT MAX(id) FROM subscriptions WHERE business_id=s.business_id)
              GROUP BY p.id, p.slug, p.name, p.price_monthly, p.sort_order
              ORDER BY p.sort_order, p.id"
        );
        foreach ($rows as &$r) {
            foreach (['businesses','trialing','active','past_due','read_only','canceled','canceling'] as $k) $r[$k] = (int)$r[$k];
            $r['paying'] = $r['active'] + $r['past_due'];
            $r['mrr'] = round((float)$r['mrr'], 2);
            $r['trial_mrr'] = round((float)$r['trial_mrr'], 2);
            $ever = $r['businesses'];
            $r['churn_rate'] = $ever > 0 ? round(100 * $r['canceled'] / $ever, 1) : 0.0;
        }
        return $rows;
    }

    /**
     * What a plan change means, in words. REVIEWS isn't a rung on the ladder,
     * so price alone can't classify it: REVIEWS to LITE is cheaper and loses
     * the review depth, while GROWTH to REVIEWS is cheaper and loses loyalty.
     */
    public static function classify(?string $from, ?string $to): string
    {
        if ($from === null || $from === '') return 'new';
        if ($from === $to) return 'same';
        if ($from === 'reviews' && in_array($to, ['growth', 'premium'], true)) return 'reviews_upgrade';
        if ($from === 'reviews') return 'reviews_to_lite';
        if ($to === 'reviews') return 'into_reviews';
        $ladder = ['lite' => 1, 'growth' => 2, 'premium' => 3];
        if (isset($ladder[$from], $ladder[$to])) {
            return $ladder[$to] > $ladder[$from] ? 'upgrade' : 'downgrade';
        }
        return 'change';
    }

    public const CHANGE_LABELS = [
        'new' => 'New subscription',
        'reviews_upgrade' => 'REVIEWS → stamp card (upgrade)',
        'reviews_to_lite' => 'REVIEWS → LITE (loses review depth)',
        'into_reviews' => 'Stamp card → REVIEWS (loyalty locked)',
        'upgrade' => 'Upgrade',
        'downgrade' => 'Downgrade',
        'same' => 'Same plan',
        'change' => 'Plan change',
    ];

    /** Record a plan change. Fail-soft: billing must never break on tracking. */
    public static function recordPlanChange(int $businessId, ?int $fromPlanId, int $toPlanId, ?string $interval = null, string $source = 'billing'): bool
    {
        if ($fromPlanId !== null && $fromPlanId === $toPlanId) return false;
        try {
            $slugs = [];
            foreach (DB::all('SELECT id, slug FROM plans WHERE id IN (?,?)', [$fromPlanId ?? 0, $toPlanId]) as $r) {
                $slugs[(int)$r['id']] = $r['slug'];
            }
            DB::insert('subscription_plan_changes', [
                'business_id' => $businessId,
                'from_plan_id' => $fromPlanId,
                'to_plan_id' => $toPlanId,
                'from_slug' => $fromPlanId ? ($slugs[$fromPlanId] ?? null) : null,
                'to_slug' => $slugs[$toPlanId] ?? '',
                'change_type' => self::classify($fromPlanId ? ($slugs[$fromPlanId] ?? null) : null, $slugs[$toPlanId] ?? null),
                'billing_interval' => $interval,
                'source' => $source,
            ]);
            return true;
        } catch (\Throwable $e) {
            return false; // pre-015
        }
    }

    /** Transition counts (all time and 30 days) plus the latest moves. */
    public static function transitions(int $recent = 15): array
    {
        $counts = [];
        foreach (self::safe(
            "SELECT change_type, COUNT(*) AS total,
                    COALESCE(SUM(created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)),0) AS last30
               FROM subscription_plan_changes GROUP BY change_type"
        ) as $r) {
            $counts[$r['change_type']] = ['total' => (int)$r['total'], 'last30' => (int)$r['last30']];
        }
        $moves = self::safe(
            "SELECT c.*, b.name AS business_name, u.email AS owner_email
               FROM subscription_plan_changes c
               JOIN businesses b ON b.id=c.business_id
               JOIN users u ON u.id=b.owner_id
              ORDER BY c.id DESC LIMIT " . max(1, min(100, $recent))
        );
        return [
            'counts' => $counts,
            'reviews_upgrades' => $counts['reviews_upgrade'] ?? ['total' => 0, 'last30' => 0],
            'into_reviews' => $counts['into_reviews'] ?? ['total' => 0, 'last30' => 0],
            'recent' => $moves,
            'tracking_since' => self::safe('SELECT MIN(created_at) AS t FROM subscription_plan_changes')[0]['t'] ?? null,
        ];
    }

    /** One Places call, counted by day. Fail-soft and content-free. */
    public static function recordApiCall(string $api, bool $ok): void
    {
        try {
            DB::query(
                'INSERT INTO review_api_usage (day, api, calls, failures) VALUES (CURDATE(), ?, 1, ?)
                 ON DUPLICATE KEY UPDATE calls=calls+1, failures=failures+VALUES(failures)',
                [$api, $ok ? 0 : 1]
            );
        } catch (\Throwable $e) { /* pre-015 */ }
    }

    /**
     * Platform review totals and API cost exposure. Clicks stay clicks.
     * Places calls only exist from the day 20261220e shipped, because
     * nothing counted them before — the view says so rather than implying
     * a quiet history.
     */
    public static function platformTotals(): array
    {
        $asks = fn(string $where) => (int)self::scalar("SELECT COUNT(*) FROM review_requests WHERE $where");
        $month = date('Y-m');
        $places = ['calls_30' => 0, 'failures_30' => 0, 'calls_month' => 0, 'since' => null];
        foreach (self::safe(
            "SELECT COALESCE(SUM(CASE WHEN day >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) THEN calls END),0) AS calls_30,
                    COALESCE(SUM(CASE WHEN day >= DATE_SUB(CURDATE(), INTERVAL 29 DAY) THEN failures END),0) AS failures_30,
                    COALESCE(SUM(CASE WHEN DATE_FORMAT(day,'%Y-%m')=? THEN calls END),0) AS calls_month,
                    MIN(day) AS since
               FROM review_api_usage WHERE api='places'", [$month]
        ) as $r) {
            $places = ['calls_30' => (int)$r['calls_30'], 'failures_30' => (int)$r['failures_30'],
                       'calls_month' => (int)$r['calls_month'], 'since' => $r['since']];
        }
        $alerts = ['total_30' => 0, 'emailed_30' => 0, 'open' => 0, 'by_type' => []];
        foreach (self::safe(
            "SELECT alert_type, COUNT(*) AS n, COALESCE(SUM(emailed_at IS NOT NULL),0) AS emailed
               FROM review_alerts WHERE created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) GROUP BY alert_type"
        ) as $r) {
            $alerts['by_type'][$r['alert_type']] = (int)$r['n'];
            $alerts['total_30'] += (int)$r['n'];
            $alerts['emailed_30'] += (int)$r['emailed'];
        }
        $alerts['open'] = (int)self::scalar("SELECT COUNT(*) FROM review_alerts WHERE status='new'");
        return [
            'asks_30' => $asks("created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
            'clicks_30' => $asks("clicked_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
            'asks_total' => $asks('1=1'),
            'clicks_total' => $asks('clicked_at IS NOT NULL'),
            'feedback_30' => (int)self::scalar("SELECT COUNT(*) FROM feedback WHERE status='submitted' AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
            'feedback_low_30' => (int)self::scalar("SELECT COUNT(*) FROM feedback WHERE status='submitted' AND rating<=3 AND created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
            'alerts' => $alerts,
            'places' => $places + [
                'configured' => ReviewSnapshotService::placesConfigured(),
                'listings_tracked' => (int)self::scalar('SELECT COUNT(*) FROM review_monitoring_state'),
                'listings_failing' => (int)self::scalar('SELECT COUNT(*) FROM review_monitoring_state WHERE consecutive_failures > 0'),
                'snapshots_places_30' => (int)self::scalar("SELECT COUNT(*) FROM review_snapshots WHERE source='places_api' AND captured_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
                'snapshots_manual_30' => (int)self::scalar("SELECT COUNT(*) FROM review_snapshots WHERE source='manual' AND captured_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"),
                // The guardrails themselves, read from the code that enforces them.
                'poll_cron_limit' => ReviewAlertService::CRON_LIMIT,
                'snapshot_cron_limit' => ReviewSnapshotService::CRON_LIMIT,
                'fetch_now_throttle_hours' => (int)round(ReviewSnapshotService::FETCH_NOW_THROTTLE_SECONDS / 3600),
            ],
            'google' => [
                'configured' => GoogleBusinessService::isConfigured(),
                'connected' => (int)self::scalar("SELECT COUNT(*) FROM gbp_connections WHERE status='connected'"),
                'revoked' => (int)self::scalar("SELECT COUNT(*) FROM gbp_connections WHERE status<>'connected'"),
                'listings_syncing' => (int)self::scalar('SELECT COUNT(*) FROM gbp_locations WHERE sync_enabled=1'),
                'reviews_stored' => (int)self::scalar('SELECT COUNT(*) FROM google_reviews'),
            ],
            'ai' => [
                'configured' => AiReplyService::isConfigured(),
                'drafts_month' => (int)self::scalar('SELECT COALESCE(SUM(drafts_used),0) FROM ai_draft_usage WHERE `month`=?', [$month]),
                'shops_month' => (int)self::scalar('SELECT COUNT(*) FROM ai_draft_usage WHERE `month`=? AND drafts_used>0', [$month]),
                'drafts_total' => (int)self::scalar('SELECT COALESCE(SUM(drafts_used),0) FROM ai_draft_usage'),
                'month' => $month,
            ],
        ];
    }

    /**
     * Businesses with their reviews usage, filterable by plan and status.
     * Subqueries rather than joins, so a shop with three locations and forty
     * asks is still one row.
     */
    public static function businesses(string $plan = 'reviews', string $q = '', string $status = '', string $sort = 'newest', int $onlyId = 0): array
    {
        $where = ['1=1']; $params = [];
        if ($plan !== '' && $plan !== 'all') { $where[] = 'p.slug=?'; $params[] = $plan; }
        if ($status !== '') { $where[] = 's.status=?'; $params[] = $status; }
        if ($onlyId > 0) { $where[] = 'b.id=?'; $params[] = $onlyId; }
        if ($q !== '') {
            $where[] = '(b.name LIKE ? OR b.slug LIKE ? OR u.email LIKE ?)';
            $like = "%$q%"; array_push($params, $like, $like, $like);
        }
        $order = self::SORTS[$sort] ?? self::SORTS['newest'];
        $month = date('Y-m');
        $sql = "SELECT b.id, b.name, b.slug, b.status AS business_status, b.created_at,
                       u.email AS owner_email, u.name AS owner_name,
                       p.slug AS plan_slug, p.name AS plan_name,
                       s.status AS sub_status, s.trial_ends_at, s.current_period_end,
                       s.billing_interval, s.cancel_at_period_end,
                       CASE WHEN (b.google_place_id IS NOT NULL AND b.google_place_id<>'')
                              OR EXISTS (SELECT 1 FROM locations lx WHERE lx.business_id=b.id AND lx.google_place_id IS NOT NULL AND lx.google_place_id<>'')
                            THEN 1 ELSE 0 END AS place_id_set,
                       CASE WHEN (b.google_review_url IS NOT NULL AND b.google_review_url<>'')
                              OR EXISTS (SELECT 1 FROM locations ly WHERE ly.business_id=b.id AND ly.google_review_url IS NOT NULL AND ly.google_review_url<>'')
                            THEN 1 ELSE 0 END AS review_link_set,
                       (SELECT GROUP_CONCAT(l.name ORDER BY l.id SEPARATOR ', ') FROM locations l WHERE l.business_id=b.id AND l.is_active=1) AS location_names,
                       (SELECT COUNT(*) FROM locations l WHERE l.business_id=b.id AND l.is_active=1) AS locations,
                       (SELECT COUNT(*) FROM review_requests r WHERE r.business_id=b.id AND r.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS asks_30,
                       (SELECT COUNT(*) FROM review_requests r WHERE r.business_id=b.id AND r.clicked_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS clicks_30,
                       (SELECT COUNT(*) FROM feedback f WHERE f.business_id=b.id AND f.status='submitted' AND f.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS feedback_30,
                       (SELECT COUNT(*) FROM review_alerts a WHERE a.business_id=b.id AND a.status='new') AS alerts_open,
                       (SELECT COUNT(*) FROM business_customers bc WHERE bc.business_id=b.id) AS customers_kept,
                       (SELECT COUNT(*) FROM review_requests r WHERE r.business_id=b.id) AS asks_total,
                       (SELECT COUNT(*) FROM review_requests r WHERE r.business_id=b.id AND r.clicked_at IS NOT NULL) AS clicks_total,
                       (SELECT COUNT(*) FROM feedback f WHERE f.business_id=b.id AND f.status='submitted') AS feedback_total,
                       CASE WHEN b.poster_downloaded_at IS NOT NULL
                              OR EXISTS (SELECT 1 FROM onboarding_checklist oc WHERE oc.business_id=b.id AND oc.poster_downloaded_at IS NOT NULL)
                            THEN 1 ELSE 0 END AS materials_downloaded,
                       (SELECT oc.dismissed_at FROM onboarding_checklist oc WHERE oc.business_id=b.id) AS kit_dismissed_at,
                       GREATEST(COALESCE((SELECT MAX(r.created_at) FROM review_requests r WHERE r.business_id=b.id), '1970-01-01'),
                                COALESCE((SELECT MAX(f.created_at) FROM feedback f WHERE f.business_id=b.id), '1970-01-01'),
                                COALESCE((SELECT MAX(a.created_at) FROM review_alerts a WHERE a.business_id=b.id), '1970-01-01')) AS last_activity_raw
                  FROM businesses b
                  JOIN users u ON u.id=b.owner_id
                  LEFT JOIN subscriptions s ON s.id=(SELECT MAX(id) FROM subscriptions WHERE business_id=b.id)
                  LEFT JOIN plans p ON p.id=s.plan_id
                 WHERE " . implode(' AND ', $where) . "
                 ORDER BY " . str_replace('last_activity', 'last_activity_raw', $order);
        $rows = self::safe($sql, $params);
        if (!$rows) return [];
        $ids = array_map(fn($r) => (int)$r['id'], $rows);
        $in = implode(',', $ids);
        // 013/014 tables separately, so a missing migration costs a column,
        // not the whole list.
        $prefs = []; $conn = []; $ai = []; $poll = []; $ticks = []; $downloads = [];
        foreach (self::safe("SELECT business_id, step_key, source, completed_at FROM onboarding_step_completions WHERE business_id IN ($in)") as $r) {
            if ($r['source'] === 'manual') $ticks[(int)$r['business_id']][(string)$r['step_key']] = (string)$r['completed_at'];
            if ($r['step_key'] === 'materials_downloaded') $downloads[(int)$r['business_id']] = true;
        }
        foreach (self::safe("SELECT business_id, email_enabled, delivery FROM review_alert_preferences WHERE business_id IN ($in)") as $r) $prefs[(int)$r['business_id']] = $r;
        foreach (self::safe("SELECT business_id, status FROM gbp_connections WHERE business_id IN ($in)") as $r) $conn[(int)$r['business_id']] = $r['status'];
        foreach (self::safe("SELECT business_id, drafts_used FROM ai_draft_usage WHERE `month`=? AND business_id IN ($in)", [$month]) as $r) $ai[(int)$r['business_id']] = (int)$r['drafts_used'];
        foreach (self::safe("SELECT business_id, MAX(last_polled_at) AS last_polled_at, MAX(consecutive_failures) AS failures FROM review_monitoring_state WHERE business_id IN ($in) GROUP BY business_id") as $r) $poll[(int)$r['business_id']] = $r;
        foreach ($rows as &$r) {
            $id = (int)$r['id'];
            $r['last_activity'] = str_starts_with((string)$r['last_activity_raw'], '1970') ? null : $r['last_activity_raw'];
            $r['click_rate_30'] = (int)$r['asks_30'] > 0 ? round(100 * (int)$r['clicks_30'] / (int)$r['asks_30'], 1) : null;
            // No preferences row means defaults, and defaults have email on.
            $r['alerts_on'] = isset($prefs[$id]) ? (bool)$prefs[$id]['email_enabled'] : true;
            $r['alert_delivery'] = $prefs[$id]['delivery'] ?? 'instant';
            $r['google_status'] = $conn[$id] ?? null;
            $r['ai_used'] = $ai[$id] ?? 0;
            $r['ai_limit'] = (int)(PlanService::FEATURE_MATRIX[$r['plan_slug'] ?? '']['ai_reply_drafts'] ?? 0);
            try { $r['ai_limit'] = AiReplyService::limitFor($id); } catch (\Throwable $e) {}
            $r['last_polled_at'] = $poll[$id]['last_polled_at'] ?? null;
            $r['poll_failures'] = (int)($poll[$id]['failures'] ?? 0);
            // Starter-kit progress (20261220f), from the kit's own state
            // function so admin can't disagree with what the owner sees.
            // A shop stuck at step one is the one worth an email, which is
            // why the next step travels with the row rather than a percent
            // on its own. Google counts as connected on a Place ID or a
            // link here; the kit validates the shape, this list doesn't
            // re-litigate values the write path already checked.
            $r['starter_kit'] = ReviewsStarterKitService::state([
                'google_link' => !empty($r['place_id_set']) || !empty($r['review_link_set']),
                'alert_preferences' => isset($prefs[$id]),
                'materials_downloaded' => !empty($r['materials_downloaded']) || !empty($downloads[$id]),
                'asks' => (int)$r['asks_total'], 'clicks' => (int)$r['clicks_total'],
                'feedback' => (int)$r['feedback_total'],
            ], $ticks[$id] ?? []);
        }
        return $rows;
    }

    /** Reviews usage for one business, whatever plan it's on. */
    public static function businessUsage(int $businessId): array
    {
        $row = self::businesses('all', '', '', 'newest', $businessId)[0] ?? [];
        return $row + [
            'asks_total' => (int)self::scalar('SELECT COUNT(*) FROM review_requests WHERE business_id=?', [$businessId]),
            'clicks_total' => (int)self::scalar('SELECT COUNT(*) FROM review_requests WHERE business_id=? AND clicked_at IS NOT NULL', [$businessId]),
            'feedback_total' => (int)self::scalar("SELECT COUNT(*) FROM feedback WHERE business_id=? AND status='submitted'", [$businessId]),
            'feedback_low' => (int)self::scalar("SELECT COUNT(*) FROM feedback WHERE business_id=? AND status='submitted' AND rating<=3", [$businessId]),
            'snapshots' => (int)self::scalar('SELECT COUNT(*) FROM review_snapshots WHERE business_id=?', [$businessId]),
            'google_reviews' => (int)self::scalar('SELECT COUNT(*) FROM google_reviews WHERE business_id=?', [$businessId]),
            'changes' => self::safe('SELECT * FROM subscription_plan_changes WHERE business_id=? ORDER BY id DESC LIMIT 10', [$businessId]),
        ];
    }

    /** CSV cells for the admin list. Owner-level only, same as the page. */
    public static function csvCells(array $rows): array
    {
        $cells = [['Business', 'Slug', 'Owner email', 'Plan', 'Subscription', 'Interval', 'Trial ends',
                   'Locations', 'Place ID set', 'Review link set', 'Asks 30d', 'Google link clicks 30d',
                   'Click rate 30d %', 'Private feedback 30d', 'Open alerts', 'Alerts email on',
                   'Google monitoring', 'AI drafts this month', 'AI limit', 'Customers kept', 'Last activity',
                   'Starter kit steps done', 'Starter kit next step', 'First click or note']];
        foreach ($rows as $r) {
            $cells[] = [
                $r['name'], $r['slug'], $r['owner_email'], $r['plan_name'] ?? '', $r['sub_status'] ?? '',
                $r['billing_interval'] ?? '', $r['trial_ends_at'] ?? '', (int)$r['locations'],
                !empty($r['place_id_set']) ? 'yes' : 'no', !empty($r['review_link_set']) ? 'yes' : 'no',
                (int)$r['asks_30'], (int)$r['clicks_30'], $r['click_rate_30'] ?? '', (int)$r['feedback_30'],
                (int)$r['alerts_open'], !empty($r['alerts_on']) ? 'yes' : 'no',
                $r['google_status'] ?? 'not connected', (int)$r['ai_used'], (int)$r['ai_limit'],
                (int)$r['customers_kept'], $r['last_activity'] ?? '',
                isset($r['starter_kit']) ? $r['starter_kit']['done'] . '/' . $r['starter_kit']['total'] : '',
                $r['starter_kit']['next']['label'] ?? (isset($r['starter_kit']) ? 'setup complete' : ''),
                !empty($r['starter_kit']['milestone']['done']) ? 'yes' : 'no',
            ];
        }
        return $cells;
    }
}
