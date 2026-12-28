<?php
namespace App\Services;

use App\Core\DB;

/** Campaigns: segmentation, email queueing + web push, open/click tracking. */
class CampaignService
{
    public const SEGMENTS = [
        'all' => 'All customers',
        'inactive_30' => 'Inactive 30+ days',
        'near_reward' => 'Near a reward (1–2 stamps away)',
        'birthday_month' => 'Birthday this month',
    ];

    /** Whether migration 007 columns exist (cached per request). */
    private static ?bool $hasLapsedColumn = null;

    private static function hasLapsedColumn(): bool
    {
        if (self::$hasLapsedColumn === null) {
            try {
                self::$hasLapsedColumn = (int)DB::scalar(
                    "SELECT COUNT(*) FROM information_schema.COLUMNS
                     WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME='business_customers' AND COLUMN_NAME='lapsed_at'"
                ) > 0;
            } catch (\Throwable $e) {
                self::$hasLapsedColumn = false;
            }
        }
        return self::$hasLapsedColumn;
    }

    /**
     * Lapsed-customer exclusion (win-back Day30): lapsed customers are
     * excluded from campaigns except birthday segments and seasonal
     * campaigns (max 1 seasonal per customer per 30 days).
     */
    private static function lapsedClause(string $segment, bool $isSeasonal): string
    {
        if (!self::hasLapsedColumn()) return '';
        if ($segment === 'birthday_month') return '';
        if ($isSeasonal) {
            return " AND (bc.lapsed_at IS NULL OR NOT EXISTS (
                        SELECT 1 FROM campaign_recipients cr2
                        JOIN campaigns c2 ON c2.id=cr2.campaign_id
                        WHERE c2.business_id=bc.business_id AND c2.is_seasonal=1
                          AND cr2.customer_id=c.id
                          AND cr2.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)))";
        }
        return ' AND bc.lapsed_at IS NULL';
    }

    public static function segmentCustomers(int $businessId, string $segment, bool $isSeasonal = false): array
    {
        $lapsed = self::lapsedClause($segment, $isSeasonal);
        $base = 'SELECT c.* FROM customers c JOIN business_customers bc ON bc.customer_id=c.id AND bc.business_id=?
                 WHERE c.email IS NOT NULL AND c.email <> \'\' AND c.consent=1' . $lapsed;
        switch ($segment) {
            case 'inactive_30':
                return DB::all($base . ' AND (bc.last_visit_at IS NULL OR bc.last_visit_at < DATE_SUB(NOW(), INTERVAL 30 DAY))', [$businessId]);
            case 'near_reward':
                return DB::all(
                    'SELECT DISTINCT c.* FROM customers c
                     JOIN business_customers bc ON bc.customer_id=c.id AND bc.business_id=?
                     JOIN cards ca ON ca.customer_id=c.id AND ca.business_id=? AND ca.status=\'active\'
                     JOIN loyalty_programs p ON p.id=ca.program_id
                     WHERE c.email <> \'\' AND c.consent=1 AND p.stamps_required - ca.stamps_count BETWEEN 1 AND 2'
                     . $lapsed,
                    [$businessId, $businessId]
                );
            case 'birthday_month':
                return DB::all($base . ' AND c.birthday IS NOT NULL AND MONTH(c.birthday)=MONTH(CURDATE())', [$businessId]);
            default:
                return DB::all($base, [$businessId]);
        }
    }

    /** Queue a campaign to its segment. Returns recipient count. */
    public static function send(int $campaignId): int
    {
        $campaign = DB::one('SELECT * FROM campaigns WHERE id=?', [$campaignId]);
        if (!$campaign || $campaign['status'] === 'sent') return 0;
        // A campaign scheduled before a downgrade to REVIEWS (or LITE) must
        // not send afterwards (20261220e). It stays scheduled rather than
        // deleted, so an upgrade finds it where the owner left it.
        if (!PlanService::hasFeature((int)$campaign['business_id'], 'email_campaigns')) return 0;
        $business = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$campaign['business_id']]);
        $customers = self::segmentCustomers(
            (int)$campaign['business_id'], $campaign['segment'],
            !empty($campaign['is_seasonal'])
        );
        DB::update('campaigns', ['status' => 'sending'], 'id=?', [$campaignId]);
        $sent = 0;
        $capped = 0;
        foreach ($customers as $customer) {
            // 48h frequency cap across campaigns + win-back + automations.
            if (WinbackService::isCapped((int)$campaign['business_id'], (int)$customer['id'])) {
                $capped++;
                continue;
            }
            $openToken = bin2hex(random_bytes(16));
            $clickToken = bin2hex(random_bytes(16));
            $recipientId = DB::insert('campaign_recipients', [
                'campaign_id' => $campaignId,
                'customer_id' => (int)$customer['id'],
                'email' => $customer['email'],
                'status' => 'queued',
                'open_token' => $openToken,
                'click_token' => $clickToken,
            ]);
            $body = str_replace(
                ['{{name}}', '{{business}}', '{{unsubscribe_url}}'],
                [e($customer['name']), e($business['name']), app_url('unsubscribe/' . $customer['unsubscribe_token'])],
                $campaign['body_html']
            );
            // Rewrite links for click tracking + append open pixel.
            $body = preg_replace_callback('/href="(https?:[^"]+)"/', function ($m) use ($clickToken) {
                return 'href="' . app_url('campaign/click/' . $clickToken) . '?url=' . urlencode($m[1]) . '"';
            }, $body);
            $body .= '<img src="' . app_url('campaign/open/' . $openToken) . '" width="1" height="1" alt="">';
            MailService::queue($customer['email'], $campaign['subject'], MailService::wrap($body), $customer['name'], 'campaign', $recipientId, null,
                '<' . app_url('unsubscribe/' . $customer['unsubscribe_token']) . '>');
            DB::update('campaign_recipients', ['status' => 'sent'], 'id=?', [$recipientId]);
            // The feature list promises campaign pushes, but campaigns
            // only ever emailed. Segment customers have consent=1, and
            // PushService re-checks it before touching a lock screen.
            $pushText = trim(preg_replace('/\s+/', ' ', strip_tags(str_replace(
                ['{{name}}', '{{business}}', '{{unsubscribe_url}}'],
                [$customer['name'], $business['name'], ''],
                $campaign['body_html']
            ))));
            PushService::notify((int)$customer['id'], (int)$campaign['business_id'], 'campaign',
                $campaign['subject'],
                mb_strlen($pushText) > 180 ? mb_substr($pushText, 0, 177) . '…' : $pushText,
                '/wallet');
            $sent++;
        }
        DB::update('campaigns', ['status' => 'sent', 'sent_at' => date('Y-m-d H:i:s')], 'id=?', [$campaignId]);
        AuditService::log('campaign.sent', (int)$campaign['business_id'], 'campaign', $campaignId,
            ['recipients' => $sent, 'skipped_frequency_cap' => $capped]);
        return $sent;
    }

    public static function sendDue(): array
    {
        $due = DB::all("SELECT id FROM campaigns WHERE status='scheduled' AND scheduled_at<=NOW()");
        $total = 0;
        foreach ($due as $row) $total += self::send((int)$row['id']);
        return ['campaigns' => count($due), 'recipients' => $total];
    }
}
