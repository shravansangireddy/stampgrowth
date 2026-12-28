<?php
namespace App\Controllers;

use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\ReviewKitService;
use App\Services\ReviewService;

/**
 * Review kit fulfilment in the super admin (build 20261220g).
 *
 * This is the half that makes order requests honest rather than a dead end:
 * Kalyani sees each request with the shop, the pieces, the address and
 * whether a Google listing is actually waiting at the end of the kit's
 * address; she confirms a real total before payment exists; and the
 * programming sheet gives the exact NFC and QR addresses per piece, so
 * whoever writes the tags never has to reconstruct a URL by hand.
 *
 * Requests are never revenue here. The summary keeps the pipeline and the
 * paid money in separate boxes with separate words.
 */
class ReviewKitAdminController
{
    private function guard(): array { return Middleware::requireRole(['super_admin']); }

    public function index(): void
    {
        $this->guard();
        $status = trim((string)input('status'));
        if (!in_array($status, ReviewKitService::STATUSES, true)) $status = '';
        $products = ReviewKitService::products(false);
        View::render('admin/review_kits', [
            'title' => 'Review kit orders',
            'orders' => ReviewKitService::adminOrders($status, trim((string)input('q'))),
            'summary' => ReviewKitService::summary(),
            'status' => $status,
            'q' => trim((string)input('q')),
            'unconfirmedPrices' => array_values(array_filter($products,
                fn($p) => !empty($p['is_active']) && empty($p['price_confirmed']))),
            'stripeFlag' => ReviewKitService::stripeFlagOn(),
            'stripeOn' => ReviewKitService::stripeEnabled(),
        ], 'layouts/admin');
    }

    /** Order plus everything the programming sheet needs, checked live. */
    private function sheet(int $orderId): ?array
    {
        $order = ReviewKitService::adminOrder($orderId);
        if (!$order) return null;
        $biz = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$order['business_id']]);
        $locations = $biz ? ReviewService::locationsFor((int)$biz['id']) : [];
        $location = null;
        foreach ($locations as $l) {
            if (!empty($order['location_id']) && (int)$l['id'] === (int)$order['location_id']) $location = $l;
        }
        $state = $biz ? ReviewService::publicPageState($biz, $locations,
            !empty($order['location_id']) ? (int)$order['location_id'] : null) : ['mode' => 'none', 'google_url' => null];
        $names = [];
        foreach (ReviewKitService::products(false) as $p) $names[(string)$p['slug']] = (string)$p['name'];
        $items = ReviewKitService::items($orderId);
        return [
            'order' => $order,
            'business' => $biz,
            'location' => $location,
            'locationGone' => !empty($order['location_name']) && empty($order['location_id']),
            'items' => $items,
            'pieces' => ReviewKitService::physicalPieces($items, $names),
            'urls' => $biz ? ReviewKitService::programmingUrls((string)$biz['slug'],
                !empty($order['location_id']) ? (int)$order['location_id'] : null) : ['nfc' => '', 'qr' => ''],
            'state' => $state,
            'listingReady' => !empty($state['google_url']),
            'events' => ReviewKitService::events($orderId),
        ];
    }

    public function detail(array $params): void
    {
        $this->guard();
        $sheet = $this->sheet((int)$params['id']);
        if (!$sheet) { http_response_code(404); View::render('errors/404', ['title' => 'Order not found'], 'layouts/admin'); return; }
        View::render('admin/review_kit_order', $sheet + [
            'title' => 'Kit ' . $sheet['order']['order_number'],
            'stripeOn' => ReviewKitService::stripeEnabled(),
        ], 'layouts/admin');
    }

    public function programmingSheet(array $params): void
    {
        $this->guard();
        $sheet = $this->sheet((int)$params['id']);
        if (!$sheet) { http_response_code(404); View::render('errors/404', ['title' => 'Order not found'], 'layouts/admin'); return; }
        View::render('admin/review_kit_programming', $sheet + [
            'title' => 'Programming sheet ' . $sheet['order']['order_number'],
        ], 'layouts/print');
    }

    public function status(array $params): void
    {
        Csrf::guard();
        $admin = $this->guard();
        $order = ReviewKitService::adminOrder((int)$params['id']);
        if (!$order) redirect('/admin/review-kits');
        $to = trim((string)input('to_status'));
        $fields = [];
        // Blank means "not entered", which must stay different from 0.00.
        foreach (['shipping_cents' => 'shipping', 'tax_cents' => 'tax'] as $key => $field) {
            $raw = trim((string)input($field));
            if ($raw !== '') {
                $cents = ReviewKitService::parseMoney($raw);
                if ($cents === null) {
                    flash('danger', ucfirst($field) . ' should be a dollar amount like 6.95, or left blank.');
                    redirect('/admin/review-kits/' . (int)$order['id']);
                }
                $fields[$key] = $cents;
            }
        }
        foreach (['carrier', 'tracking_number', 'tracking_url'] as $field) {
            if (trim((string)input($field)) !== '') $fields[$field] = trim((string)input($field));
        }
        if ($to === 'paid') $fields['payment_method'] = 'manual';
        [$moved, $errors] = ReviewKitService::applyTransition($order, $to, 'admin', (int)$admin['id'],
            $fields, trim((string)input('internal_note')), trim((string)input('customer_note')));
        if ($errors) {
            foreach ($errors as $e) flash('danger', $e);
        } else {
            flash('success', $moved['order_number'] . ' is now '
                . ReviewKitService::STATUS_SHORT[$to] . ', and the customer has the email.');
        }
        redirect('/admin/review-kits/' . (int)$order['id']);
    }

    public function notes(array $params): void
    {
        Csrf::guard();
        $admin = $this->guard();
        $order = ReviewKitService::adminOrder((int)$params['id']);
        if (!$order) redirect('/admin/review-kits');
        DB::update('review_kit_orders', [
            'admin_notes' => mb_substr(trim((string)input('admin_notes')), 0, 4000) ?: null,
        ], 'id=?', [(int)$order['id']]);
        AuditService::log('review_kit.notes', (int)$order['business_id'], 'review_kit_order',
            (int)$order['id'], [], (int)$admin['id']);
        flash('success', 'Internal notes saved. The customer never sees these.');
        redirect('/admin/review-kits/' . (int)$order['id']);
    }

    public function products(): void
    {
        $this->guard();
        View::render('admin/review_kit_products', [
            'title' => 'Review kit products & prices',
            'products' => ReviewKitService::products(false),
            'stripeFlag' => ReviewKitService::stripeFlagOn(),
            'stripeOn' => ReviewKitService::stripeEnabled(),
        ], 'layouts/admin');
    }

    public function productSave(array $params): void
    {
        Csrf::guard();
        $admin = $this->guard();
        $errors = ReviewKitService::saveProduct((int)$params['id'], $_POST);
        if ($errors) {
            foreach ($errors as $e) flash('danger', $e);
        } else {
            AuditService::log('review_kit.product_save', null, 'review_kit_product',
                (int)$params['id'], [], (int)$admin['id']);
            flash('success', 'Saved. Orders already placed keep the price they agreed to — '
                . 'this only changes what new requests see.');
        }
        redirect('/admin/review-kit-products');
    }
}
