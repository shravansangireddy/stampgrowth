<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\PlanService;
use App\Services\ReviewKitService;
use App\Services\ReviewService;

/**
 * Physical review kits (build 20261220g): the public catalogue, the owner's
 * order request, and their orders.
 *
 * Anyone may browse /review-kits. Ordering needs a signed-in owner, because
 * a kit is programmed to a specific shop's review page — there's no such
 * thing as a kit for nobody in particular, and a guest checkout would have
 * to invent one. Every current plan may order, LITE included, since every
 * plan has the review page the hardware points at; staff may not, because
 * this is spending the owner's money.
 *
 * The default flow takes no payment at all. A request lands in the admin,
 * a person confirms the final total, and only then is payment arranged.
 * Stripe checkout appears here only when REVIEW_KITS_STRIPE_ENABLED is on
 * and the order's total is confirmed.
 */
class ReviewKitController
{
    public function index(): void
    {
        $products = ReviewKitService::products();
        $user = Auth::user();
        View::render('marketing/review_kits', [
            'title' => 'NFC & QR Review Kits — Tap or Scan, No App | StampGrowth',
            'metaDescription' => 'NFC cards, counter stands, stickers and plates programmed to your own StampGrowth review page. Customers tap or scan — no app, the same Google link for everyone. Kits are order requests for now: we confirm the final total including shipping before any payment.',
            'products' => $products,
            'isOwner' => ($user['role_slug'] ?? '') === 'owner',
            'stripeOn' => ReviewKitService::stripeEnabled(),
        ]);
    }

    /** Owner + a real plan with a review page. Returns [biz, user]. */
    private function owner(bool $forWrite = false): array
    {
        $biz = Middleware::requireOwner();
        $user = Auth::user();
        $bid = (int)$biz['id'];
        $subscription = null;
        $hasReviews = true;
        $readOnly = false;
        try {
            $subscription = PlanService::subscription($bid);
            $hasReviews = PlanService::hasFeature($bid, ReviewKitService::FEATURE);
            $readOnly = PlanService::isReadOnly($bid);
        } catch (\Throwable $e) { /* a DB hiccup shouldn't invent a refusal */ }
        // Reading your own orders stays allowed while read-only; placing a
        // new request doesn't.
        [$ok, $why] = ReviewKitService::eligibility($subscription, $hasReviews, $forWrite && $readOnly);
        if (!$ok) {
            flash('warning', $why);
            redirect($subscription ? '/dashboard/billing' : '/dashboard');
        }
        return [$biz, $user];
    }

    private function activeLocations(array $biz): array
    {
        return array_values(array_filter(ReviewService::locationsFor((int)$biz['id']),
            fn($l) => !isset($l['is_active']) || (int)$l['is_active'] === 1));
    }

    /** Is there a Google button waiting at the end of this kit's address? */
    private function listingConnected(array $biz, ?array $location): bool
    {
        $state = ReviewService::publicPageState($biz, ReviewService::locationsFor((int)$biz['id']),
            $location ? (int)$location['id'] : null);
        // A picker isn't readiness: a stand already standing in the shop
        // shouldn't have to ask which shop you're in.
        return !empty($state['google_url']);
    }

    public function orderForm(): void
    {
        [$biz, $user] = $this->owner();
        $products = ReviewKitService::products();
        $locations = $this->activeLocations($biz);
        $preselect = trim((string)input('product'));
        $old = $_SESSION['_kit_old'] ?? [];
        unset($_SESSION['_kit_old']);
        View::render('dashboard/review_kits', [
            'title' => 'Order a review kit',
            'business' => $biz,
            'user' => $user,
            'products' => $products,
            'locations' => $locations,
            'preselect' => in_array($preselect, array_column($products, 'slug'), true) ? $preselect : '',
            'old' => $old,
            'hasListing' => ReviewService::hasListing($biz),
            'stripeOn' => ReviewKitService::stripeEnabled(),
            // A fresh key per form render. The same form submitted twice
            // carries the same key; Back → re-render → submit again mints
            // a new one, which is why createOrder also recognises an
            // identical open request inside its duplicate window.
            'idempotencyKey' => $old['idempotency_key'] ?? bin2hex(random_bytes(16)),
            'orders' => ReviewKitService::ordersForBusiness((int)$biz['id']),
        ], 'layouts/app');
    }

    public function placeOrder(): void
    {
        Csrf::guard();
        [$biz, $user] = $this->owner(true);
        $products = ReviewKitService::products();
        if (!$products) {
            flash('danger', 'Kit ordering isn\'t open yet — the catalogue hasn\'t been set up. '
                . 'Your free printable QR and starter kit work today.');
            redirect('/dashboard/review-kits');
        }
        $quantities = is_array(input('qty')) ? input('qty') : [];
        [$lines, $cartErrors] = ReviewKitService::normalizeCart($quantities, $products);
        [$address, $addressErrors] = ReviewKitService::validateAddress($_POST);

        // The location has to be this shop's. Several locations and none
        // chosen is an error rather than a guess: a stand programmed to the
        // wrong listing is worse than a question.
        $locations = $this->activeLocations($biz);
        $locationId = int_input('location_id');
        $location = null;
        $locationErrors = [];
        if ($locationId) {
            foreach ($locations as $l) if ((int)$l['id'] === $locationId) $location = $l;
            if (!$location) $locationErrors[] = 'That location isn\'t part of this business.';
        } elseif (count($locations) === 1) {
            $location = $locations[0];
        } elseif (count($locations) > 1) {
            $locationErrors[] = 'Choose which location this kit is for — each piece is programmed to that shop\'s own listing, so we won\'t guess.';
        }

        $key = (string)input('idempotency_key');
        if (!ReviewKitService::validIdempotencyKey($key)) {
            $locationErrors[] = 'That form had gone stale. Look it over and send it again.';
            $key = bin2hex(random_bytes(16));
        }

        $errors = array_merge($cartErrors, $locationErrors, $addressErrors);
        if ($errors) {
            $_SESSION['_kit_old'] = $_POST + ['idempotency_key' => $key];
            foreach ($errors as $error) flash('danger', $error);
            redirect('/dashboard/review-kits');
        }

        $listing = $this->listingConnected($biz, $location);
        try {
            [$order, $created] = ReviewKitService::createOrder($biz, $user, $location, $lines,
                $address, trim((string)input('customer_notes')), $key, $listing);
        } catch (\Throwable $e) {
            error_log('kit order failed: ' . $e->getMessage());
            $_SESSION['_kit_old'] = $_POST + ['idempotency_key' => $key];
            flash('danger', 'We couldn\'t save that request just now, and nothing was charged. Try again in a minute.');
            redirect('/dashboard/review-kits');
        }
        if ($created) {
            try {
                ReviewKitService::emailNewOrder($order, ReviewKitService::items((int)$order['id']), $biz, $user);
            } catch (\Throwable $e) {
                error_log('kit order email failed: ' . $e->getMessage());
            }
            flash('success', 'Request ' . $order['order_number'] . ' is in. Nothing has been charged — '
                . 'we\'ll confirm the final total, shipping included, before any payment.');
        } else {
            flash('info', 'That request was already in as ' . $order['order_number']
                . ', so we didn\'t make a second one.');
        }
        redirect('/dashboard/review-kits/orders/' . (int)$order['id'] . '?placed=1');
    }

    public function orders(): void
    {
        [$biz] = $this->owner();
        View::render('dashboard/review_kit_orders', [
            'title' => 'Your review kit orders',
            'business' => $biz,
            'orders' => ReviewKitService::ordersForBusiness((int)$biz['id']),
        ], 'layouts/app');
    }

    public function orderDetail(array $params): void
    {
        [$biz] = $this->owner();
        $order = ReviewKitService::orderForBusiness((int)$biz['id'], (int)$params['id']);
        if (!$order) {
            http_response_code(404);
            View::render('errors/404', ['title' => 'Order not found', 'business' => $biz], 'layouts/app');
            return;
        }
        View::render('dashboard/review_kit_order', [
            'title' => 'Review kit ' . $order['order_number'],
            'business' => $biz,
            'order' => $order,
            'items' => ReviewKitService::items((int)$order['id']),
            'events' => ReviewKitService::events((int)$order['id']),
            'payable' => ReviewKitService::payable($order),
            'placed' => (string)input('placed') === '1',
        ], 'layouts/app');
    }

    /** The owner may withdraw a request nobody has acted on yet. */
    public function cancel(array $params): void
    {
        Csrf::guard();
        [$biz, $user] = $this->owner();
        $order = ReviewKitService::orderForBusiness((int)$biz['id'], (int)$params['id']);
        if (!$order) redirect('/dashboard/review-kits/orders');
        if (!in_array((string)$order['status'], ['requested', 'confirmed'], true)
            || !empty($order['paid_at'])) {
            flash('warning', 'This one has moved past the point where cancelling here is honest — '
                . 'reply to any of our emails and a person will sort it out.');
            redirect('/dashboard/review-kits/orders/' . (int)$order['id']);
        }
        [, $errors] = ReviewKitService::applyTransition($order, 'cancelled', 'customer', (int)$user['id']);
        flash($errors ? 'danger' : 'success',
            $errors[0] ?? 'Cancelled. Nothing was charged, and your printable QR keeps working.');
        redirect('/dashboard/review-kits/orders/' . (int)$order['id']);
    }

    /**
     * Card payment, only when the flag is on and a person confirmed the
     * total. With the flag off this route refuses plainly and makes no
     * Stripe call — there's no button to reach it from either.
     */
    public function pay(array $params): void
    {
        Csrf::guard();
        [$biz, $user] = $this->owner(true);
        $order = ReviewKitService::orderForBusiness((int)$biz['id'], (int)$params['id']);
        if (!$order) redirect('/dashboard/review-kits/orders');
        if (!ReviewKitService::stripeEnabled()) {
            flash('warning', 'Card payment for kits isn\'t switched on. We arrange payment with you '
                . 'directly once the final total is confirmed — nothing has been charged.');
            redirect('/dashboard/review-kits/orders/' . (int)$order['id']);
        }
        if (!ReviewKitService::payable($order)) {
            flash('warning', empty($order['total_confirmed'])
                ? 'The final total isn\'t confirmed yet, so there\'s nothing honest to charge. We\'ll email you when it is.'
                : 'This order isn\'t waiting for payment.');
            redirect('/dashboard/review-kits/orders/' . (int)$order['id']);
        }
        try {
            $url = ReviewKitService::createCheckoutUrl($order,
                ReviewKitService::items((int)$order['id']), (string)$user['email']);
        } catch (\Throwable $e) {
            error_log('kit checkout failed: ' . $e->getMessage());
            flash('danger', 'Stripe wouldn\'t open a checkout just now, and nothing was charged. Try again shortly.');
            redirect('/dashboard/review-kits/orders/' . (int)$order['id']);
        }
        redirect($url);
    }
}
