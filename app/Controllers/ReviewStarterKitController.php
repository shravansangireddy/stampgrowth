<?php
namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\CardDesignService;
use App\Services\OnboardingService;
use App\Services\PdfService;
use App\Services\PlanService;
use App\Services\ReviewAlertService;
use App\Services\ReviewService;
use App\Services\ReviewsStarterKitService;

/**
 * The digital starter kit (build 20261220f).
 *
 * A new REVIEWS shop lands here from /dashboard until setup is finished or
 * dismissed, because an empty dashboard full of zeros doesn't tell anyone
 * that the Google link comes first. GROWTH and PREMIUM can open the same
 * page from their review materials; their own onboarding doesn't change.
 *
 * Gating runs on review_alerts, which is exactly REVIEWS + GROWTH +
 * PREMIUM. LITE collects reviews without alerts, so step two would send
 * it to a screen it can't use — it keeps the materials page it already
 * had. Nothing here touches loyalty routes, and PlanAccessService goes on
 * refusing those for REVIEWS exactly as before.
 */
class ReviewStarterKitController
{
    private function biz(): array
    {
        $biz = Middleware::requireOwner();
        Middleware::guardFeature((int)$biz['id'], ReviewsStarterKitService::FEATURE, 'Review alerts');
        return $biz;
    }

    /**
     * Which location the printed pieces point at. A chosen one has to be
     * this shop's; otherwise a single active location is the obvious
     * answer, and several locations get the general page, which asks
     * which shop they visited instead of guessing.
     */
    private function location(array $biz, array $locations): ?array
    {
        $locId = int_input('loc');
        if ($locId) {
            foreach ($locations as $location) {
                if ((int)$location['id'] === $locId) return $location;
            }
            flash('warning', 'That location is not part of this business, so here is your usual kit instead.');
            return count($locations) === 1 ? $locations[0] : null;
        }
        return count($locations) === 1 ? $locations[0] : null;
    }

    private function activeLocations(array $biz): array
    {
        return array_values(array_filter(ReviewService::locationsFor((int)$biz['id']),
            fn($l) => !isset($l['is_active']) || (int)$l['is_active'] === 1));
    }

    /** The four tracked addresses plus receipt copy, for one location. */
    private function urls(array $biz, ?array $location): array
    {
        $slug = (string)$biz['slug'];
        $locId = $location ? (int)$location['id'] : null;
        return [
            'qr' => ReviewService::publicUrl($slug, $locId, 'qr'),
            'nfc' => ReviewService::publicUrl($slug, $locId, 'nfc'),
            'receipt' => ReviewService::publicUrl($slug, $locId, 'receipt'),
            'link' => ReviewService::publicUrl($slug, $locId, 'link'),
            'receipt_text' => 'How did we do at ' . $biz['name']
                . ($location ? ' (' . $location['name'] . ')' : '') . "?\n"
                . "Review us on Google, or tell the owner privately:\n"
                . ReviewService::publicUrl($slug, $locId, 'receipt'),
        ];
    }

    public function index(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        $locations = $this->activeLocations($biz);
        $location = $this->location($biz, $locations);
        $prefs = ReviewAlertService::defaults();
        try { $prefs = ReviewAlertService::preferences($bid); } catch (\Throwable $e) {}
        $checklistRow = null;
        try { $checklistRow = DB::one('SELECT * FROM onboarding_checklist WHERE business_id=?', [$bid]); } catch (\Throwable $e) {}

        View::render('dashboard/starter_kit', [
            'title' => 'Your starter kit',
            'business' => $biz,
            'kit' => ReviewsStarterKitService::forBusiness($biz),
            'script' => ReviewsStarterKitService::staffScript(),
            'honesty' => ReviewsStarterKitService::honestyLines(),
            'locations' => $locations,
            'location' => $location,
            'urls' => $this->urls($biz, $location),
            'state' => ReviewService::publicPageState($biz, ReviewService::locationsFor($bid),
                $location ? (int)$location['id'] : null),
            'prefs' => $prefs,
            'hasLoyalty' => PlanService::hasLoyalty($bid),
            'dismissed' => !empty($checklistRow['dismissed_at']),
            'qr' => CardDesignService::qrSettings($biz),
            'logoFile' => DesignerController::logoFile($biz),
        ], 'layouts/app');
    }

    /**
     * Step one, saved from the kit itself.
     *
     * This writes only the two Google fields. The feedback page's settings
     * form also carries review_enabled and the cooldown, so posting a kit
     * form there would have switched review asks off through a checkbox
     * that was never on the page.
     *
     * A single-location shop's fields go on the business, which is where
     * onboarding put them and where every fallback already looks. Owners
     * with several shops get sent to Locations for per-shop listings,
     * because one business-level link can't speak for three counters.
     */
    public function googleLink(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        Middleware::guardWritable((int)$biz['id']);
        $urlInput = trim((string)input('google_review_url'));
        $placeId = trim((string)input('google_place_id')) ?: null;
        $url = $urlInput === '' ? null : ReviewService::validateReviewUrl($urlInput);

        if ($urlInput !== '' && $url === null) {
            flash('danger', 'That doesn\'t look like a Google review link (g.page, google.com/maps or maps.app.goo.gl), so nothing was saved. Copy the link Google gives you under "Get more reviews", or use your Place ID instead.');
            redirect('/dashboard/starter-kit#step-google_link');
        }
        if ($placeId !== null && ReviewService::urlFromPlaceId($placeId) === null) {
            flash('danger', 'That Place ID doesn\'t look right — it\'s a code like ChIJ… with letters, numbers, dashes and underscores, and no spaces or web address in it. Nothing was saved.');
            redirect('/dashboard/starter-kit#step-google_link');
        }
        if ($url === null && $placeId === null) {
            flash('warning', 'Paste your Google review link, your Place ID, or both. Your page can\'t show a Google button until one of them is here.');
            redirect('/dashboard/starter-kit#step-google_link');
        }
        try {
            DB::update('businesses', [
                'google_review_url' => $url,
                'google_place_id' => $placeId,
            ], 'id=?', [(int)$biz['id']]);
        } catch (\Throwable $e) {
            flash('danger', 'We couldn\'t save that just now. Nothing changed — please try again in a moment.');
            redirect('/dashboard/starter-kit#step-google_link');
        }
        AuditService::log('review.google_link_saved', (int)$biz['id']);
        flash('success', $placeId !== null
            ? 'Google listing connected. Your review page now shows the Google button to everyone, and the Place ID is what monitoring will need later.'
            : 'Google review link saved. Your page now shows the Google button to everyone. Add the Place ID too when you have a minute — monitoring will need it.');
        redirect('/dashboard/starter-kit#step-alert_preferences');
    }

    /**
     * Step two in one click, for owners who don't want to think about
     * digests on day one. These are the service's own defaults, saved
     * explicitly so the step means "I chose this" rather than "a row
     * happened to appear".
     */
    public function alerts(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        Middleware::guardWritable((int)$biz['id']);
        $defaults = ReviewAlertService::defaults();
        try {
            ReviewAlertService::savePreferences((int)$biz['id'], [
                'email_enabled' => 1,
                'push_enabled' => (int)$defaults['push_enabled'],
                'delivery' => 'instant',
                'quiet_hours_enabled' => 0,
                'weekly_report_enabled' => 1,
                'min_count_change' => 1,
            ]);
        } catch (\Throwable $e) {
            flash('danger', 'We couldn\'t save your alert choices just now. Nothing changed — please try again.');
            redirect('/dashboard/starter-kit#step-alert_preferences');
        }
        flash('success', 'Alerts set: private notes reach you straight away, plus a weekly summary. Quiet hours and digests are in Review alerts whenever you want them.');
        redirect('/dashboard/starter-kit#step-materials_downloaded');
    }

    /** The owner's own ticks. Auto steps are refused by the service. */
    public function step(): void
    {
        Csrf::guard();
        $biz = $this->biz();
        Middleware::guardWritable((int)$biz['id']);
        $key = (string)input('step');
        $done = (string)input('done') === '1';
        if (!in_array($key, ReviewsStarterKitService::MANUAL_KEYS, true)) {
            flash('warning', 'That step ticks itself off from real data, so it can\'t be ticked by hand.');
            redirect('/dashboard/starter-kit');
        }
        if (!ReviewsStarterKitService::setManual((int)$biz['id'], $key, $done)) {
            flash('danger', 'We couldn\'t save that tick just now — the database update for the starter kit may not have run yet. Please try again shortly.');
            redirect('/dashboard/starter-kit#step-' . $key);
        }
        // Re-read through the checklist so completed_at follows the tick.
        $fresh = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$biz['id']]) ?: $biz;
        $kit = ReviewsStarterKitService::forBusiness($fresh);
        try { OnboardingService::checklist($fresh); } catch (\Throwable $e) {}
        flash('success', !$done ? 'Unticked. It\'s back on your list whenever you\'re ready.'
            : ($kit['complete']
                ? 'Setup is done. Your card is on the counter, staff know the line, and the Google button works — the dashboard is yours from here.'
                : 'Done — ' . $kit['done'] . ' of ' . $kit['total'] . ' steps, about ' . $kit['minutes_left'] . ' minutes left.'));
        redirect('/dashboard/starter-kit' . ($kit['next'] ? '#step-' . $kit['next']['key'] : ''));
    }

    public function kitPdf(): void
    {
        $biz = $this->biz();
        $locations = $this->activeLocations($biz);
        $location = $this->location($biz, $locations);
        $pdf = PdfService::starterKitPdf($biz, $location, $this->urls($biz, $location),
            ReviewService::hasListing($biz));
        ReviewsStarterKitService::recordDownload((int)$biz['id']);
        PdfService::downloadBytes('starter-kit-' . $biz['slug']
            . ($location ? '-' . (int)$location['id'] : '') . '.pdf', $pdf);
    }

    public function counterCardPdf(): void
    {
        $biz = $this->biz();
        $locations = $this->activeLocations($biz);
        $location = $this->location($biz, $locations);
        $urls = $this->urls($biz, $location);
        $pdf = PdfService::reviewCounterCardPdf($biz, $location, $urls['qr']);
        ReviewsStarterKitService::recordDownload((int)$biz['id']);
        PdfService::downloadBytes('review-counter-card-' . $biz['slug']
            . ($location ? '-' . (int)$location['id'] : '') . '.pdf', $pdf);
    }
}
