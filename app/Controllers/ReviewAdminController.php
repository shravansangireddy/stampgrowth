<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\ReviewService;
use App\Services\ReviewSnapshotService;

/**
 * NFC tags + Google listing snapshots (build 20261220b, Phase 4).
 *
 * Both halves are on every plan, deliberately. The NFC page is materials —
 * exact URLs and plain instructions for tags the owner buys themselves.
 * Programmed kits exist now (20261220g), but the free route stays free and
 * ungated, because charging for a URL would be
 * silly. Snapshots are basic honesty about whether the public review count
 * is growing; manual entry costs us nothing, and one Places API call a week
 * per listing is cheap enough that gating it would buy more resentment than
 * revenue. The API and webhooks are where PREMIUM earns its keep.
 */
class ReviewAdminController
{
    private function biz(): array { return Middleware::requireOwner(); }

    private function writable(array $biz): void { Middleware::guardWritable((int)$biz['id']); }

    /** Active locations, name order. SELECT * so a pre-011 install still renders. */
    private function locations(int $businessId): array
    {
        return DB::all(
            'SELECT * FROM locations WHERE business_id=? AND is_active=1 ORDER BY name, id',
            [$businessId]
        );
    }

    /**
     * Every listing this page talks about (pure): the business-level one
     * first (key 0), then each location.
     *
     * Two distinctions run through the result because they answer different
     * questions. `has_listing` follows ReviewService's fallback — a location
     * without its own listing still shows the main one on the public page,
     * so its NFC tag works — while `place_id` is the listing's own and
     * nothing else's, because fetching the main listing's totals into a
     * branch's trend would invent numbers that branch never had.
     *
     * URLs come from ReviewService::publicUrl() rather than being rebuilt
     * here: the address written onto a physical tag has to be the address
     * Phase 2 actually serves, today and after any future tidy-up.
     */
    public static function listingTargets(array $business, array $locations): array
    {
        $slug = (string)($business['slug'] ?? '');
        $businessUrl = ReviewService::resolveUrl($business, null);
        $targets = [[
            'key' => 0,
            'location_id' => null,
            'label' => 'Main listing',
            'nfc_url' => ReviewService::publicUrl($slug, null, 'nfc'),
            'has_listing' => $businessUrl !== null,
            'listing_note' => $businessUrl
                ? 'The Google listing saved for the whole business.'
                : 'No Google listing is saved for the whole business yet.',
            'place_id' => ReviewSnapshotService::validPlaceId($business['google_place_id'] ?? null),
        ]];
        foreach ($locations as $location) {
            $own = ReviewService::ownLocationUrl($location);
            $targets[] = [
                'key' => (int)$location['id'],
                'location_id' => (int)$location['id'],
                'label' => (string)($location['name'] ?? 'Location'),
                'nfc_url' => ReviewService::publicUrl($slug, (int)$location['id'], 'nfc'),
                'has_listing' => $own !== null || $businessUrl !== null,
                'listing_note' => $own
                    ? 'Uses this location\'s own Google listing.'
                    : ($businessUrl
                        ? 'No listing of its own, so the page offers the main listing and says so. Connect this shop\'s own listing before you put a tag on its counter, if it has one.'
                        : 'No Google listing is connected for this location yet — connect one before putting a tag out.'),
                'place_id' => ReviewSnapshotService::validPlaceId($location['google_place_id'] ?? null),
            ];
        }
        return $targets;
    }

    public function reviewNfc(): void
    {
        $biz = $this->biz();
        $bid = (int)$biz['id'];
        $locations = $this->locations($bid);
        View::render('dashboard/review_nfc', [
            'title' => 'NFC tags & listing snapshots',
            'business' => $biz,
            'targets' => self::listingTargets($biz, $locations),
            'locations' => $locations,
            'history' => ReviewSnapshotService::history($bid),
            'placesConfigured' => ReviewSnapshotService::placesConfigured(),
            'today' => date('Y-m-d'),
        ], 'layouts/app');
    }

    /**
     * The location a snapshot form named: null for the main listing, a row
     * for one of this business's locations, or false when the id isn't ours.
     * Inactive locations are accepted here even though the forms only offer
     * active ones — recording a closing shop's final numbers is legitimate,
     * and tenant scope is the check that matters.
     */
    private function snapshotLocation(int $businessId)
    {
        $locationId = int_input('location_id');
        if (!$locationId) return null;
        return DB::one('SELECT * FROM locations WHERE id=? AND business_id=?',
            [$locationId, $businessId]) ?: false;
    }

    public function snapshotCreate(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $bid = (int)$biz['id'];
        $location = $this->snapshotLocation($bid);
        if ($location === false) {
            flash('danger', 'That location isn\'t one of yours, so nothing was saved.');
            redirect('/dashboard/review-nfc');
        }
        $values = ReviewSnapshotService::validateManual(input('rating'), input('review_count'), input('captured_on'));
        if (!$values['ok']) {
            flash('danger', $values['error']);
            redirect('/dashboard/review-nfc');
        }
        try {
            ReviewSnapshotService::recordManual($bid, $location ? (int)$location['id'] : null,
                $values, Auth::user()['id'] ?? null);
        } catch (\Throwable $e) {
            error_log('manual review snapshot failed for business ' . $bid . ': ' . $e->getMessage());
            flash('danger', 'The snapshot couldn\'t be saved just now — nothing was recorded. Please try again in a few minutes.');
            redirect('/dashboard/review-nfc');
        }
        flash('success', 'Snapshot saved for ' . ($location['name'] ?? 'the main listing') . ': '
            . ($values['rating'] === null ? 'no rating yet' : number_format($values['rating'], 1) . ' stars')
            . ', ' . number_format($values['review_count']) . ' reviews.');
        redirect('/dashboard/review-nfc');
    }

    public function snapshotFetch(): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        $bid = (int)$biz['id'];
        $location = $this->snapshotLocation($bid);
        if ($location === false) {
            flash('danger', 'That location isn\'t one of yours, so nothing was fetched.');
            redirect('/dashboard/review-nfc');
        }
        // The listing's own Place ID only. A location without one gets the
        // plain explanation from the service rather than the main listing's
        // totals under its own name.
        $placeId = $location ? ($location['google_place_id'] ?? null) : ($biz['google_place_id'] ?? null);
        try {
            $result = ReviewSnapshotService::fetchNow($bid, $location ? (int)$location['id'] : null,
                $placeId, Auth::user()['id'] ?? null);
        } catch (\Throwable $e) {
            error_log('review snapshot fetch failed for business ' . $bid . ': ' . $e->getMessage());
            $result = ['ok' => false, 'error' => 'The fetch couldn\'t be saved just now. Manual entry still works.'];
        }
        if (empty($result['ok'])) {
            flash('warning', $result['error']);
        } else {
            flash('success', 'Google says ' . ($location['name'] ?? 'the main listing') . ' is at '
                . ($result['rating'] === null ? 'no rating yet' : number_format($result['rating'], 1) . ' stars')
                . ' with ' . number_format($result['review_count']) . ' reviews. Snapshot saved.');
        }
        redirect('/dashboard/review-nfc');
    }

    public function snapshotDelete(array $params): void
    {
        Csrf::guard();
        $biz = $this->biz(); $this->writable($biz);
        try {
            $deleted = ReviewSnapshotService::delete((int)$biz['id'], (int)$params['id'], Auth::user()['id'] ?? null);
        } catch (\Throwable $e) {
            $deleted = false;
        }
        flash($deleted ? 'success' : 'warning',
            $deleted ? 'Snapshot deleted. The trend now skips it.' : 'That snapshot wasn\'t found, so nothing changed.');
        redirect('/dashboard/review-nfc');
    }
}
