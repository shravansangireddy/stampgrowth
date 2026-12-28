<?php
namespace App\Services;

use App\Core\DB;

/**
 * The digital starter kit (build 20261220f): a 15-minute setup a new
 * REVIEWS shop actually lands on, instead of an empty dashboard and a
 * vague feeling that a QR code exists somewhere.
 *
 * The steps split by who can honestly know they're done. The server
 * detects the Google listing, saved alert preferences and a downloaded
 * kit from real rows; it can't see a counter card, so printing and
 * placing it, briefing staff and doing a test scan stay the owner's own
 * ticks. A test scan is the interesting middle case: scanning the QR
 * records a review ask, so an existing ask counts too, but we never
 * claim that ask was the owner — it might have been a customer who
 * found the card first, which is a fine outcome either way.
 *
 * "First Google-link click or private note" is deliberately NOT a setup
 * step. It's a milestone shown underneath, because nobody can schedule
 * a customer's behaviour inside 15 minutes, and a checklist that can't
 * reach 100% through the owner's own work just teaches people to ignore
 * it. For the same reason nothing here promises a review, a rating, or
 * a date. Clicks aren't reviews; Google doesn't tell us who finished one.
 *
 * Who sees it: REVIEWS shops land here until setup is done or dismissed.
 * GROWTH and PREMIUM can open it from the review materials page — they
 * carry the same review depth, and a counter card doesn't care which
 * plan paid for it — but their onboarding checklist and dashboard stay
 * exactly as they were. LITE has review collection without alerts, so
 * the kit's alert step would be a lie there; the controller gates on
 * review_alerts, which is precisely REVIEWS + GROWTH + PREMIUM.
 */
class ReviewsStarterKitService
{
    /** Feature that decides eligibility; see the class note. */
    public const FEATURE = 'review_alerts';

    /**
     * The six setup steps, in order. Minutes sum to 15, and a test pins
     * that, because "15-minute setup" shouldn't quietly become 25 the
     * next time someone adds a step.
     */
    public const STEPS = [
        ['key' => 'google_link', 'minutes' => 3, 'kind' => 'auto',
         'label' => 'Connect your Google listing',
         'why' => 'Without a review link or Place ID, your page has no Google button — it can only take private notes. This is step one for a reason.'],
        ['key' => 'alert_preferences', 'minutes' => 2, 'kind' => 'auto',
         'label' => 'Choose how we alert you',
         'why' => 'A private 1–3★ note should reach you while the visit is still fixable, not at the end of the week.'],
        ['key' => 'materials_downloaded', 'minutes' => 2, 'kind' => 'auto',
         'label' => 'Download your starter kit',
         'why' => 'One PDF with the counter card, the poster, receipt copy and the staff script — your shop name or logo and QR already on them.'],
        ['key' => 'counter_placed', 'minutes' => 5, 'kind' => 'manual',
         'label' => 'Print the counter card and put it where people wait',
         'why' => 'By the till, at pickup, or wherever people stand for a moment with a phone already in their hand.'],
        ['key' => 'staff_briefed', 'minutes' => 2, 'kind' => 'manual',
         'label' => 'Brief your staff with the one-line ask',
         'why' => 'The card does half the work. A person saying one honest line does the rest.'],
        ['key' => 'test_scan', 'minutes' => 1, 'kind' => 'hybrid',
         'label' => 'Scan it yourself and check the Google button',
         'why' => 'Open the page from the printed card and confirm the Google button reaches your own listing before a customer finds a problem.'],
    ];

    /** Steps only the owner can tick. Anything else in a POST is refused. */
    public const MANUAL_KEYS = ['counter_placed', 'staff_briefed', 'test_scan'];

    /**
     * Pure state from signals, so the dashboard, the admin list and the
     * tests all read the same answer.
     *
     * $signals: google_link, alert_preferences, materials_downloaded
     * (bools), asks, clicks, feedback (counts). $manual: step key =>
     * completed_at string, for rows the owner ticked themselves.
     */
    public static function state(array $signals, array $manual = []): array
    {
        $asks = max(0, (int)($signals['asks'] ?? 0));
        $clicks = max(0, (int)($signals['clicks'] ?? 0));
        $feedback = max(0, (int)($signals['feedback'] ?? 0));

        $steps = [];
        foreach (self::STEPS as $step) {
            $key = $step['key'];
            $done = false; $via = null; $at = null;
            if ($step['kind'] === 'auto') {
                $done = !empty($signals[$key]);
                $via = $done ? 'auto' : null;
            } elseif ($key === 'test_scan' && $asks > 0 && empty($manual[$key])) {
                // Somebody reached the page and saw a Google button. That's
                // the thing the test scan was checking, whoever did it.
                $done = true; $via = 'auto';
            } elseif (!empty($manual[$key])) {
                $done = true; $via = 'manual'; $at = (string)$manual[$key];
            }
            $steps[] = $step + [
                'done' => $done,
                'done_via' => $via,
                'completed_at' => $at,
                'href' => '/dashboard/starter-kit#step-' . $key,
            ];
        }

        $doneCount = count(array_filter($steps, fn($s) => $s['done']));
        $next = null;
        foreach ($steps as $s) if (!$s['done']) { $next = $s; break; }

        return [
            'steps' => $steps,
            'done' => $doneCount,
            'total' => count($steps),
            'percent' => (int)round(100 * $doneCount / count($steps)),
            'complete' => $doneCount === count($steps),
            'minutes_total' => array_sum(array_column(self::STEPS, 'minutes')),
            'minutes_left' => array_sum(array_map(
                fn($s) => $s['done'] ? 0 : $s['minutes'], $steps)),
            'next' => $next,
            // Not a step, on purpose. See the class note.
            'milestone' => [
                'key' => 'first_signal',
                'label' => 'First Google-link click or private note',
                'done' => $clicks > 0 || $feedback > 0,
                'asks' => $asks, 'clicks' => $clicks, 'feedback' => $feedback,
            ],
            'signals' => [
                'google_link' => !empty($signals['google_link']),
                'alert_preferences' => !empty($signals['alert_preferences']),
                'materials_downloaded' => !empty($signals['materials_downloaded']),
                'asks' => $asks, 'clicks' => $clicks, 'feedback' => $feedback,
            ],
        ];
    }

    /** Saved manual ticks, key => completed_at. Empty before migration 016. */
    public static function manualSteps(int $businessId): array
    {
        $out = [];
        try {
            $rows = DB::all(
                "SELECT step_key, completed_at FROM onboarding_step_completions
                  WHERE business_id=? AND source='manual'", [$businessId]);
            foreach ($rows as $r) $out[(string)$r['step_key']] = (string)$r['completed_at'];
        } catch (\Throwable $e) { /* pre-016: nothing ticked yet is the truth */ }
        return $out;
    }

    /** Real signals for one shop. Every read fails soft on its own. */
    public static function signalsFor(array $business): array
    {
        $bid = (int)$business['id'];
        $scalar = function (string $sql) use ($bid): int {
            try { return (int)DB::scalar($sql, [$bid]); } catch (\Throwable $e) { return 0; }
        };
        $google = false;
        try { $google = ReviewService::hasListing($business); } catch (\Throwable $e) {}
        $downloaded = !empty($business['poster_downloaded_at'])
            || $scalar('SELECT COUNT(*) FROM onboarding_checklist WHERE business_id=? AND poster_downloaded_at IS NOT NULL') > 0
            || $scalar("SELECT COUNT(*) FROM onboarding_step_completions WHERE business_id=? AND step_key='materials_downloaded'") > 0;
        return [
            'google_link' => $google,
            'alert_preferences' => $scalar('SELECT COUNT(*) FROM review_alert_preferences WHERE business_id=?') > 0,
            'materials_downloaded' => $downloaded,
            'asks' => $scalar('SELECT COUNT(*) FROM review_requests WHERE business_id=?'),
            'clicks' => $scalar('SELECT COUNT(*) FROM review_requests WHERE business_id=? AND clicked_at IS NOT NULL'),
            'feedback' => $scalar("SELECT COUNT(*) FROM feedback WHERE business_id=? AND status='submitted'"),
        ];
    }

    public static function forBusiness(array $business): array
    {
        return self::state(self::signalsFor($business), self::manualSteps((int)$business['id']));
    }

    /**
     * Tick or untick one of the owner's own steps. Auto steps aren't
     * tickable — a shop that could tick "Google listing connected" by
     * hand would print a card with no Google button behind it.
     */
    public static function setManual(int $businessId, string $key, bool $done): bool
    {
        if (!in_array($key, self::MANUAL_KEYS, true)) return false;
        try {
            if ($done) {
                DB::query(
                    "INSERT INTO onboarding_step_completions (business_id, step_key, source, completed_at)
                     VALUES (?,?, 'manual', NOW())
                     ON DUPLICATE KEY UPDATE source='manual',
                        completed_at=COALESCE(completed_at, NOW())",
                    [$businessId, $key]);
            } else {
                // Only the owner's tick comes off. If an ask exists, the
                // test-scan step still reads as done, which is correct.
                DB::query(
                    "DELETE FROM onboarding_step_completions
                      WHERE business_id=? AND step_key=? AND source='manual'",
                    [$businessId, $key]);
            }
            return true;
        } catch (\Throwable $e) {
            return false; // pre-016
        }
    }

    /**
     * A kit, counter card or poster download. Records the kit step and
     * the older poster flag together, so the two can't disagree about
     * whether this shop ever printed anything.
     */
    public static function recordDownload(int $businessId): void
    {
        OnboardingService::markPosterDownloaded($businessId);
        try {
            DB::query(
                "INSERT IGNORE INTO onboarding_step_completions (business_id, step_key, source, completed_at)
                 VALUES (?, 'materials_downloaded', 'auto', NOW())", [$businessId]);
        } catch (\Throwable $e) { /* pre-016: the poster flag still stuck */ }
    }

    /**
     * Should a REVIEWS shop opening /dashboard land on the kit instead?
     * Only while setup is unfinished and the owner hasn't dismissed it,
     * and never for a shop that runs a stamp card.
     */
    public static function shouldLand(bool $hasLoyalty, bool $complete, bool $dismissed): bool
    {
        return !$hasLoyalty && !$complete && !$dismissed;
    }

    /**
     * What staff can actually say.
     *
     * The rules underneath every line: invite everyone rather than
     * picking out the happy ones, ask how the visit went and never for a
     * particular rating, offer nothing in exchange, and never route an
     * unhappy customer away from Google. The private note is a second
     * option on the same page, not a detour — staff saying "tell us
     * privately instead" would rebuild the gating we removed from the
     * software, out loud, at the counter.
     */
    public static function staffScript(): array
    {
        return [
            'say' => [
                ['The one-liner (every customer, at handoff)',
                 '"Thanks for coming in. If you\'ve got thirty seconds, the code here lets you review us on Google, or leave the owner a private note. Either one helps, and no worries at all if you\'d rather not."'],
                ['The short version, when there\'s a queue',
                 '"Mind telling us how we did? The code\'s right here — Google or a private note, your pick."'],
                ['A regular you\'ve asked before',
                 '"You\'ve probably seen our code already, so I won\'t keep asking. It\'s here whenever a visit\'s worth commenting on, good or bad."'],
                ['Someone says they already reviewed you',
                 '"Thank you, that genuinely helps. No need to do anything else."'],
                ['Someone is unhappy',
                 '"I\'m sorry, that\'s not the visit we wanted you to have. Let me fix what I can right now, and I can get the owner involved too. The code here is yours to use either way — you can review us on Google, or send the owner a private note, or both. The private note isn\'t instead of Google; it\'s just the faster way to reach a person."'],
                ['Someone asks what they get for it',
                 '"Nothing\'s tied to it — no discount or freebie for a review, because Google doesn\'t allow that and it wouldn\'t be an honest review. It just helps other people find us, and helps us hear what to fix."'],
                ['Someone doesn\'t want to',
                 '"Of course, no problem at all. Thanks for coming in."'],
            ],
            'rules' => [
                'Ask everyone the same way. Picking out the customers who seem happy is exactly what Google calls review gating, and people notice.',
                'Ask how the visit went. Never ask for five stars, a good rating, or a positive review.',
                'Offer nothing in exchange — no discount, free item, stamp, entry or upgrade, before or after.',
                'Never steer an unhappy customer away from Google. Private feedback sits beside the Google link, not in front of it.',
                'One ask, then let it go. Don\'t watch them scan, don\'t check their phone, and don\'t ask what they wrote.',
                'Staff and family shouldn\'t review the shop. Google removes conflict-of-interest reviews, and it isn\'t worth the listing.',
            ],
            'never' => [
                '"Give us five stars and we\'ll take 10% off."',
                '"Only leave a Google review if it\'s a good one."',
                '"Don\'t put that on Google — just tell us privately."',
                '"Show me the review and I\'ll add a free stamp."',
            ],
        ];
    }

    /** The honesty limits, one copy for the kit page, the PDF and the welcome email. */
    public static function honestyLines(): array
    {
        return [
            'today' => 'Working today: your review page, counter QR and posters, private feedback with alerts, and analytics that show which placement people actually scan.',
            'waiting' => 'Still waiting on Google: automatic checks of your rating and review count, new Google reviews in this dashboard with replies from here, and AI reply drafts. Google hasn\'t approved our Business Profile access yet, so those aren\'t live. They\'re included in your plan and switch on when the approval and keys are in place — we won\'t give you a date Google hasn\'t given us.',
            'clicks' => 'A click means someone opened Google. It isn\'t a review, because Google doesn\'t tell anyone who finished one, and our numbers never call it that.',
            'promise' => 'We can\'t promise a first review, a rating, or a Maps position. What setup does is put an honest ask in front of every customer; what they write stays theirs.',
        ];
    }
}
