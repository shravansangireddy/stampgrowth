<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\PlanService;
use App\Services\ReviewAlertService;
use App\Services\ReviewSnapshotService;
use App\Services\UpgradePromptService;

/**
 * Review alerts (build 20261220c, GROWTH+): the interim inbox while the
 * real Google review feed waits on Google's approval.
 *
 * The honesty line runs through the whole screen, so it's worth stating
 * once here too: we check each connected listing's public totals roughly
 * every six hours and notice when the review count or the average rating
 * moves. That's all Google's Places API gives us — no review text, no
 * stars for any individual review, and never who reviewed. Private
 * feedback customers leave here does land in the same inbox with its
 * stars, because that part is ours. Nothing on this page may dress a
 * count change up as "a new 5-star review".
 *
 * Plan gating differs from most locked screens on purpose. The GET renders
 * an upsell in place instead of Middleware::guardFeature()'s redirect to
 * the generic upgrade page, because an owner deciding whether alerts are
 * worth paying for needs the limits in front of them — counts only, every
 * few hours, text alerts not live yet — not a label and a price. The POSTs
 * keep the standard guard: there's nothing to explain to a form.
 */
class ReviewAlertsController
{
    /** Inbox tabs. 'all' passes null to the service; the rest are statuses. */
    private const FILTERS = ['new', 'snoozed', 'handled', 'all'];

    /** Snooze lengths the buttons offer, in hours. Anything else is refused. */
    private const SNOOZE_HOURS = [24, 72, 168];

    /**
     * Timezones the preferences form offers: the common US zones, plus
     * whatever the business already has (added in index()), so a shop in
     * London or Toronto never sees its own timezone silently replaced by
     * the first option in the list.
     */
    public const TIMEZONES = [
        'America/New_York', 'America/Chicago', 'America/Denver',
        'America/Phoenix', 'America/Los_Angeles', 'America/Anchorage',
        'Pacific/Honolulu',
    ];

    private function biz(): array { return Middleware::requireOwner(); }

    /** Standard gate for the writes; the GET explains instead of redirecting. */
    private function guard(array $biz): void
    {
        Middleware::guardFeature((int)$biz['id'], ReviewAlertService::FEATURE, 'Review alerts');
        Middleware::guardWritable((int)$biz['id']);
    }

    private function filter(): string
    {
        $status = (string)input('status', 'new');
        return in_array($status, self::FILTERS, true) ? $status : 'new';
    }

    private function backToInbox(string $status): void
    {
        redirect('/dashboard/review-alerts?status=' . urlencode(
            in_array($status, self::FILTERS, true) ? $status : 'new'));
    }

    /**
     * One service call, fail-soft. Before migration 013 runs the tables
     * don't exist, and the page should say that plainly rather than 500 —
     * the same courtesy the feedback page extends to a missing handled_at.
     * Returns [value, failed].
     */
    private function tryCall(callable $fn, $fallback): array
    {
        try {
            return [$fn(), false];
        } catch (\Throwable $e) {
            error_log('review alerts unavailable: ' . $e->getMessage());
            return [$fallback, true];
        }
    }

    public function index(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        $pollHours = max(1, (int)round(ReviewAlertService::POLL_SECONDS / 3600));

        if (!PlanService::hasFeature($bid, ReviewAlertService::FEATURE)) {
            UpgradePromptService::logShown($bid, ReviewAlertService::FEATURE, 'locked_feature');
            View::render('dashboard/review_alerts', [
                'title' => 'Review alerts',
                'business' => $biz,
                'locked' => true,
                'pollHours' => $pollHours,
                'placesConfigured' => ReviewSnapshotService::placesConfigured(),
            ], 'layouts/app');
            return;
        }

        $status = $this->filter();
        [$alerts, $inboxFailed] = $this->tryCall(
            fn() => ReviewAlertService::inbox($bid, $status === 'all' ? null : $status), []);
        [$summary, $summaryFailed] = $this->tryCall(
            fn() => ReviewAlertService::summary($bid, 30),
            ['total' => 0, 'new' => 0, 'snoozed' => 0, 'handled' => 0,
             'by_type' => [], 'net_count_change' => 0]);
        [$monitoring, $monitoringFailed] = $this->tryCall(
            fn() => ReviewAlertService::monitoringState($bid), []);
        [$prefs, $prefsFailed] = $this->tryCall(fn() => self::preferences($bid), ReviewAlertService::defaults());

        // Title and body come from the service so the inbox, the email and
        // the digest can never tell the owner three different stories about
        // the same count change.
        foreach ($alerts as $i => $alert) {
            try {
                $text = ReviewAlertService::alertText($alert);
            } catch (\Throwable $e) {
                $text = [];
            }
            $alerts[$i]['_title'] = $text['title'] ?? 'Review alert';
            $alerts[$i]['_body'] = $text['body'] ?? '';
        }

        $timezone = (string)($biz['timezone'] ?? '') ?: 'America/New_York';
        $timezones = self::TIMEZONES;
        if (!in_array($timezone, $timezones, true)) $timezones[] = $timezone;

        View::render('dashboard/review_alerts', [
            'title' => 'Review alerts',
            'business' => $biz,
            'locked' => false,
            'pollHours' => $pollHours,
            'placesConfigured' => ReviewSnapshotService::placesConfigured(),
            'status' => $status,
            'alerts' => $alerts,
            'summary' => $summary,
            'monitoring' => $this->withUnwatched($biz, self::listings($monitoring)),
            'prefs' => $prefs,
            'timezone' => $timezone,
            'timezones' => $timezones,
            // One banner covers the lot: if the tables aren't there yet,
            // every call fails for the same reason.
            'unavailable' => $inboxFailed || $summaryFailed || $monitoringFailed || $prefsFailed,
        ], 'layouts/app');
    }

    /** Saved preferences over the defaults, ignoring nulls a partial row carries. */
    private static function preferences(int $businessId): array
    {
        $saved = array_filter((array)ReviewAlertService::preferences($businessId),
            fn($v) => $v !== null);
        return array_merge(ReviewAlertService::defaults(), $saved);
    }

    /**
     * The listings out of monitoringState(), whether the service returns
     * the list itself or wraps it with platform-level flags.
     */
    private static function listings($monitoring): array
    {
        if (!is_array($monitoring)) return [];
        foreach (['listings', 'targets', 'items'] as $key) {
            if (isset($monitoring[$key]) && is_array($monitoring[$key])) {
                return array_values(array_filter($monitoring[$key], 'is_array'));
            }
        }
        return array_values(array_filter($monitoring, 'is_array'));
    }

    /**
     * Monitoring state plus the listings that have none.
     *
     * monitoringState() only returns listings with a Place ID or a polling
     * history, which is right for cron and wrong for this page: a branch
     * nobody is watching is exactly the one the owner needs told about, and
     * an empty list would read as "all quiet" instead of "not connected".
     * The targets come from ReviewAdminController so this page, the NFC page
     * and the review page can't disagree about which listings exist.
     */
    private function withUnwatched(array $biz, array $monitoring): array
    {
        try {
            $locations = DB::all(
                'SELECT * FROM locations WHERE business_id=? AND is_active=1 ORDER BY name, id',
                [(int)$biz['id']]);
            $targets = ReviewAdminController::listingTargets($biz, $locations);
        } catch (\Throwable $e) {
            return $monitoring;
        }
        $byKey = [];
        foreach ($monitoring as $listing) {
            $byKey[(int)($listing['location_key'] ?? $listing['location_id'] ?? 0)] = $listing;
        }
        $out = [];
        foreach ($targets as $target) {
            $key = (int)$target['key'];
            if (isset($byKey[$key])) {
                $out[] = $byKey[$key] + ['label' => $target['label']];
                unset($byKey[$key]);
            } else {
                $out[] = [
                    'location_id' => $target['location_id'],
                    'location_key' => $key,
                    'location_name' => $key === 0 ? null : $target['label'],
                    'label' => $target['label'],
                    'is_main' => $key === 0,
                    'place_id' => $target['place_id'],
                ];
            }
        }
        // Anything left has polling history but no active target; showing it
        // beats silently dropping a listing the owner may be looking for.
        return array_merge($out, array_values($byKey));
    }

    public function preferencesSave(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->guard($biz);
        $bid = (int)$biz['id'];

        $delivery = (string)input('delivery', 'instant');
        $quietStart = self::clock(input('quiet_start'));
        $quietEnd = self::clock(input('quiet_end'));
        $quietEnabled = input('quiet_hours_enabled') ? 1 : 0;
        if ($quietEnabled && ($quietStart === null || $quietEnd === null)) {
            flash('danger', 'Quiet hours need a start and an end time, so nothing was saved.');
            $this->backToInbox($this->filter());
        }
        if ($quietEnabled && $quietStart === $quietEnd) {
            flash('danger', 'Quiet hours can\'t start and end at the same time — that would silence either nothing or everything. Pick two different times.');
            $this->backToInbox($this->filter());
        }

        // Only the service's own fields go to the service. The timezone
        // lives on the business, where win-back windows and reports already
        // read it, so it saves there below rather than growing a second
        // copy that can disagree with the first.
        $input = [
            'email_enabled' => input('email_enabled') ? 1 : 0,
            'push_enabled' => input('push_enabled') ? 1 : 0,
            'delivery' => in_array($delivery, ['instant', 'daily_digest'], true) ? $delivery : 'instant',
            'quiet_hours_enabled' => $quietEnabled,
            'weekly_report_enabled' => input('weekly_report_enabled') ? 1 : 0,
            'min_count_change' => max(1, min(100, int_input('min_count_change', 1))),
        ];
        if ($quietStart !== null) $input['quiet_start'] = $quietStart;
        if ($quietEnd !== null) $input['quiet_end'] = $quietEnd;

        try {
            $result = ReviewAlertService::savePreferences($bid, $input);
        } catch (\Throwable $e) {
            error_log('review alert preferences failed for business ' . $bid . ': ' . $e->getMessage());
            flash('danger', 'Your alert settings couldn\'t be saved just now — the database update for review alerts may not have run yet. Nothing changed.');
            $this->backToInbox($this->filter());
        }
        if ($result === false || (is_array($result) && isset($result['ok']) && !$result['ok'])) {
            flash('danger', is_array($result) && !empty($result['error'])
                ? (string)$result['error']
                : 'Your alert settings couldn\'t be saved, so nothing changed. Please try again.');
            $this->backToInbox($this->filter());
        }

        // Timezone: a real IANA name or nothing. The select only offers
        // real ones, but a hand-edited form shouldn't be able to park the
        // business in a zone DateTimeZone will choke on later.
        $timezone = trim((string)input('timezone'));
        $tzNote = '';
        if ($timezone !== '' && $timezone !== ($biz['timezone'] ?? '')) {
            if (in_array($timezone, timezone_identifiers_list(), true)) {
                DB::update('businesses', ['timezone' => $timezone], 'id=?', [$bid]);
                $tzNote = ' Your business timezone is now ' . $timezone
                    . ', which also moves quiet hours, win-back send windows and report days.';
            } else {
                $tzNote = ' The timezone you picked wasn\'t one we recognise, so that part stayed as it was.';
            }
        }

        AuditService::log('review_alerts.preferences', $bid, 'business', $bid, $input);
        flash('success', 'Alert settings saved.' . $tzNote
            . ($input['delivery'] === 'daily_digest'
                ? ' You\'ll get one digest a day instead of a message per change; the inbox here still fills in as checks run.'
                : ' Changes reach you as we spot them, roughly every '
                  . max(1, (int)round(ReviewAlertService::POLL_SECONDS / 3600)) . ' hours.'));
        $this->backToInbox($this->filter());
    }

    /** "21:30" from a time input, or null when it isn't a clock time. */
    private static function clock($value): ?string
    {
        $value = trim((string)$value);
        if (!preg_match('/^(\d{1,2}):(\d{2})(?::\d{2})?$/', $value, $m)) return null;
        $hour = (int)$m[1]; $minute = (int)$m[2];
        if ($hour > 23 || $minute > 59) return null;
        return sprintf('%02d:%02d', $hour, $minute);
    }

    public function snooze(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->guard($biz);
        $bid = (int)$biz['id'];
        $hours = int_input('hours', 24);
        if (!in_array($hours, self::SNOOZE_HOURS, true)) {
            flash('warning', 'Snoozes come in a day, three days or a week, so nothing changed.');
            $this->backToInbox($this->filter());
        }
        try {
            $done = ReviewAlertService::snooze($bid, (int)$params['id'], $hours);
        } catch (\Throwable $e) {
            $done = false;
        }
        $label = [24 => 'tomorrow', 72 => 'three days from now', 168 => 'next week'][$hours];
        flash($done ? 'success' : 'warning', $done
            ? 'Snoozed until ' . $label . '. It\'ll come back to the new pile then if you haven\'t handled it — snoozing hides the alert and holds any pending email for it, but it doesn\'t change anything on Google.'
            : 'That alert wasn\'t found in this shop, so nothing changed.');
        $this->backToInbox($this->filter());
    }

    public function handled(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->guard($biz);
        $bid = (int)$biz['id'];
        try {
            $done = ReviewAlertService::markHandled($bid, (int)$params['id'],
                isset(Auth::user()['id']) ? (int)Auth::user()['id'] : null);
        } catch (\Throwable $e) {
            $done = false;
        }
        if ($done) {
            AuditService::log('review_alerts.handled', $bid, 'review_alert', (int)$params['id']);
        }
        flash($done ? 'success' : 'warning', $done
            ? 'Marked handled. The alert stays in your history, and the next check still compares against the latest totals — handling one change doesn\'t make us miss the next.'
            : 'That alert wasn\'t found in this shop, so nothing changed.');
        $this->backToInbox($this->filter());
    }
}
