<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\CardDesignService;
use App\Services\FeedbackService;
use App\Services\LoyaltyService;
use App\Services\PdfService;
use App\Services\ReviewService;

/**
 * Phase 2 review collection (build 20261220b): the public review page
 * behind counter QRs, NFC tags, receipts and wallet links, plus the
 * materials an owner needs to put that page in front of people.
 *
 * The public page offers the same three things to absolutely everyone, in
 * this order of ideas: a Google review, private feedback to the owner, and
 * — quite separately — the stamp card. Nothing asks how the visit went
 * before the Google button appears, no rating is ever read to decide what
 * to show, and joining is never a reward for reviewing. Those aren't
 * styling choices; they're the difference between collecting reviews and
 * filtering them, and ReviewPhase2Test guards them.
 *
 * All plans, no feature gate. A review page is a link and a QR code, and
 * charging extra for a shop to hear from its own customers would be a poor
 * look next to the honesty the rest of this feature is built on.
 */
class ReviewController
{
    /** Private feedback submissions one session may make per shop per hour. */
    public const FEEDBACK_PER_HOUR = 3;

    private function business(string $slug): ?array
    {
        return DB::one("SELECT * FROM businesses WHERE slug=? AND status='active'", [$slug]);
    }

    // ---------- Public: /review/{slug} and /review/{slug}/{location_id} ----------

    public function publicPage(array $params): void
    {
        $biz = $this->business((string)$params['slug']);
        if (!$biz) { http_response_code(404); View::render('errors/404', ['title' => 'Business not found']); return; }

        $source = ReviewService::normalizeSource($_GET['src'] ?? null);
        $locationId = isset($params['location_id']) && $params['location_id'] !== ''
            ? (int)$params['location_id'] : null;
        $locations = ReviewService::locationsFor((int)$biz['id']);
        $state = ReviewService::publicPageState($biz, $locations, $locationId);
        if ($state['mode'] === 'not_found') {
            // A location id that isn't this shop's gets a plain 404 rather
            // than a guess. Guessing is how people end up reviewing the
            // wrong shop.
            http_response_code(404);
            View::render('errors/404', ['title' => 'Location not found']);
            return;
        }

        // A row only when a Google button is really on the page. Picker and
        // not-connected views aren't asks, and counting them would pad the
        // owner's numbers.
        $request = null;
        $googleHref = null;
        if (!empty($state['google_url'])) {
            $request = ReviewService::recordPublicRequest(
                $biz,
                $state['location'] ? (int)$state['location']['id'] : null,
                $source,
                ReviewService::visitorHash(client_ip(), user_agent())
            );
            // Tracked when we can, direct when migration 012 hasn't run yet:
            // the customer still reaches Google, we just don't claim a click
            // we didn't record.
            $googleHref = $request ? '/r/' . $request['token'] : $state['google_url'];
        }
        ReviewService::rememberVisit(
            (int)$biz['id'],
            $request ? (int)$request['id'] : null,
            $state['location'] ? (int)$state['location']['id'] : null,
            $source
        );

        $customer = Auth::customer();
        $joined = $customer && (bool)DB::one(
            'SELECT id FROM business_customers WHERE business_id=? AND customer_id=?',
            [(int)$biz['id'], (int)$customer['id']]
        );

        View::render('customer/review_public', [
            'title' => 'Review ' . $biz['name'],
            'metaDescription' => 'Leave ' . $biz['name'] . ' a Google review, or tell the owner privately how your visit went.',
            'business' => $biz,
            'state' => $state,
            'source' => $source,
            'request' => $request,
            'googleHref' => $googleHref,
            // One private note per tracked ask: after sending, the form
            // becomes a thank-you instead of inviting a second copy.
            'feedbackSent' => !empty($request['feedback_id']),
            'program' => LoyaltyService::program((int)$biz['id']),
            // REVIEWS shops collect no members (20261220e). Customers simply
            // don't see a stamp card section; the owner previewing their own
            // page sees what adding one would take.
            'hasLoyalty' => \App\Services\PlanService::hasLoyalty((int)$biz['id']),
            'viewerRunsShop' => \App\Services\PlanAccessService::viewerRunsShop($biz),
            'design' => CardDesignService::design($biz),
            'joined' => (bool)$joined,
        ], 'layouts/wallet');
    }

    /**
     * POST /review/{slug}/feedback — a private note from someone who may
     * not have an account at all.
     *
     * Anonymous in the literal sense: customer_id stays NULL even when the
     * browser happens to be signed in, because the page promises the note
     * isn't attached to them. Abuse control is layered rather than clever:
     * CSRF, a honeypot, three submissions per session per shop per hour, and
     * one note per tracked review token (tokens themselves are capped per
     * visitor per day, which is the part clearing cookies doesn't reset).
     * No IP address is stored anywhere in this flow.
     */
    public function feedback(array $params): void
    {
        Csrf::guard();
        $biz = $this->business((string)$params['slug']);
        if (!$biz) { Middleware::notFound('Business not found.'); return; }
        $bid = (int)$biz['id'];
        $source = ReviewService::normalizeSource(input('source'));

        // The location is a hint from a form, so verify it belongs here.
        $locationId = int_input('location_id') ?: null;
        if ($locationId && !DB::one('SELECT id FROM locations WHERE id=? AND business_id=?', [$locationId, $bid])) {
            $locationId = null;
        }
        $back = '/review/' . $biz['slug'] . ($locationId ? '/' . $locationId : '') . '?src=' . $source;

        if (trim((string)input('website')) !== '') {
            // Honeypot. Thank the script politely and store nothing.
            flash('success', 'Thank you — your note went privately to the owner.');
            redirect($back);
        }

        $rating = int_input('rating');
        $rating = $rating >= 1 && $rating <= 5 ? $rating : null;
        $comment = substr(trim((string)input('comment')), 0, 2000);
        if ($rating === null && $comment === '') {
            flash('warning', 'Add a rating, a note, or both — whichever says it best. The Google option above works either way.');
            redirect($back);
        }

        $now = time();
        $sent = array_values(array_filter($_SESSION['review_feedback_at'][$bid] ?? [],
            fn($t) => (int)$t > $now - 3600));
        if (count($sent) >= self::FEEDBACK_PER_HOUR) {
            // A flash and a redirect rather than a bare 429: this is a
            // person on a phone, and they should land back on the page.
            flash('warning', 'That is a few notes in an hour already, so this one was not sent. The owner has the earlier ones — thank you for taking the time.');
            redirect($back);
        }

        // The tracked ask this note came from, when there is one.
        $request = null;
        $token = trim((string)input('review_token'));
        if (preg_match('/\A[a-f0-9]{48}\z/', $token)) {
            try {
                $request = DB::one(
                    "SELECT * FROM review_requests WHERE token=? AND business_id=? AND trigger_type='public_page'",
                    [$token, $bid]
                );
            } catch (\Throwable $e) { $request = null; }
        }
        if ($request && !empty($request['feedback_id'])) {
            flash('info', 'Your earlier note is already with the owner, so we did not send a second copy.');
            redirect($back);
        }

        $row = [
            'business_id' => $bid,
            'customer_id' => null,
            'token' => bin2hex(random_bytes(24)),
            'rating' => $rating,
            'comment' => $comment !== '' ? $comment : null,
            'status' => 'submitted',
            // Same meaning as Phase 0: a private comment was left. It never
            // describes routing, because there isn't any.
            'is_private' => $comment !== '' ? 1 : 0,
            'submitted_at' => date('Y-m-d H:i:s'),
        ];
        try {
            $feedbackId = DB::insert('feedback', $row + ['location_id' => $locationId, 'source' => $source]);
        } catch (\Throwable $e) {
            try {
                // 011 ran, 012 hasn't: keep the location, lose only the source.
                $feedbackId = DB::insert('feedback', $row + ['location_id' => $locationId]);
            } catch (\Throwable $e2) {
                $feedbackId = DB::insert('feedback', $row);
            }
        }
        if ($request) {
            try {
                DB::query('UPDATE review_requests SET feedback_id=? WHERE id=? AND feedback_id IS NULL',
                    [$feedbackId, (int)$request['id']]);
            } catch (\Throwable $e) { /* the note itself is saved */ }
        }
        $sent[] = $now;
        $_SESSION['review_feedback_at'][$bid] = $sent;

        $feedback = $row + ['id' => $feedbackId, 'location_id' => $locationId];
        if ($rating !== null && $rating <= 3) {
            // The owner hears about a bad visit promptly, exactly as with
            // redemption feedback. Alerting the owner changes nothing about
            // what the visitor was offered — they saw Google first.
            FeedbackService::alertOwner($feedback, $biz);
        } else {
            try {
                DB::insert('notifications', [
                    'business_id' => $bid,
                    'user_id' => (int)$biz['owner_id'],
                    'type' => 'feedback',
                    'title' => 'New private feedback from your review page',
                    'body' => substr($comment !== '' ? $comment : 'A rating with no comment.', 0, 300),
                ]);
            } catch (\Throwable $e) { /* visible in the dashboard either way */ }
        }
        flash('success', 'Thank you — your note went privately to the owner. It is not posted anywhere.');
        redirect($back);
    }

    // ---------- Owner: materials and poster ----------

    /**
     * One card per place a customer might scan: the general page (which
     * asks which location when it needs to) and every active location.
     * Each card says plainly which Google listing its QR reaches, including
     * "none yet", because printing a poster is exactly the moment an owner
     * should find that out.
     */
    public function materials(): void
    {
        $biz = Middleware::requireOwner();
        $locations = array_values(array_filter(ReviewService::locationsFor((int)$biz['id']),
            fn($l) => !isset($l['is_active']) || (int)$l['is_active'] === 1));

        $cards = [$this->materialCard($biz, null, $locations)];
        foreach ($locations as $location) $cards[] = $this->materialCard($biz, $location, $locations);

        View::render('dashboard/review_materials', [
            'title' => 'Review QR & materials',
            'business' => $biz,
            'cards' => $cards,
            'hasListing' => ReviewService::hasListing($biz),
            'design' => CardDesignService::design($biz),
            'qr' => CardDesignService::qrSettings($biz),
            'logoFile' => DesignerController::logoFile($biz),
            'hasLoyalty' => \App\Services\PlanService::hasLoyalty((int)$biz['id']),
            'kitEligible' => \App\Services\PlanService::hasFeature(
                (int)$biz['id'], \App\Services\ReviewsStarterKitService::FEATURE),
        ], 'layouts/app');
    }

    private function materialCard(array $biz, ?array $location, array $locations): array
    {
        $state = ReviewService::publicPageState(
            $biz, $locations, $location ? (int)$location['id'] : null);
        $slug = (string)$biz['slug'];
        $locId = $location ? (int)$location['id'] : null;
        return [
            'location' => $location,
            'state' => $state,
            'urls' => [
                'qr' => ReviewService::publicUrl($slug, $locId, 'qr'),
                'nfc' => ReviewService::publicUrl($slug, $locId, 'nfc'),
                'receipt' => ReviewService::publicUrl($slug, $locId, 'receipt'),
                'link' => ReviewService::publicUrl($slug, $locId, 'link'),
            ],
            // Receipts are narrow and read quickly: one line of ask, one
            // line of address, nothing that sounds like a bribe.
            'receipt_text' => 'How did we do at ' . $biz['name']
                . ($location ? ' (' . $location['name'] . ')' : '') . "?\n"
                . "Review us on Google, or tell the owner privately:\n"
                . ReviewService::publicUrl($slug, $locId, 'receipt'),
        ];
    }

    /** The chosen location for a poster, or null for the general page. */
    private function posterLocation(array $biz): ?array
    {
        $locId = int_input('loc');
        if (!$locId) return null;
        $location = DB::one('SELECT * FROM locations WHERE id=? AND business_id=?', [$locId, (int)$biz['id']]);
        if (!$location) {
            flash('warning', 'That location is not part of this business, so here is your general review poster instead.');
            redirect('/dashboard/review-poster');
        }
        return $location;
    }

    public function poster(): void
    {
        $biz = Middleware::requireOwner();
        $location = $this->posterLocation($biz);
        View::render('dashboard/review_poster', [
            'title' => 'Review poster',
            'business' => $biz,
            'location' => $location,
            'state' => ReviewService::publicPageState($biz, ReviewService::locationsFor((int)$biz['id']),
                $location ? (int)$location['id'] : null),
            'reviewUrl' => ReviewService::publicUrl((string)$biz['slug'],
                $location ? (int)$location['id'] : null, 'qr'),
            'design' => CardDesignService::design($biz),
            'qr' => CardDesignService::qrSettings($biz),
            'logoFile' => DesignerController::logoFile($biz),
        ], '');
    }

    public function posterPdf(): void
    {
        $biz = Middleware::requireOwner();
        $location = $this->posterLocation($biz);
        // The starter kit detects this download (20261220f). Before now a
        // review poster download recorded nothing, so the checklist kept
        // asking owners to print a poster sitting on their counter.
        $pdf = PdfService::reviewPosterPdf($biz, $location, ReviewService::publicUrl(
            (string)$biz['slug'], $location ? (int)$location['id'] : null, 'qr'));
        \App\Services\ReviewsStarterKitService::recordDownload((int)$biz['id']);
        PdfService::downloadBytes(
            'review-poster-' . $biz['slug'] . ($location ? '-' . (int)$location['id'] : '') . '.pdf', $pdf);
    }
}
