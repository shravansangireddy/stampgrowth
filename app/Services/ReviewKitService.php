<?php
namespace App\Services;

use App\Core\DB;
use App\Core\Env;

/**
 * Physical NFC/QR review kits (build 20261220g, migration 017): cards,
 * stands, stickers and plates programmed to a shop's own review page.
 *
 * The honesty constraint shapes the whole class. StampGrowth has no kit
 * supplier, inventory or fulfilment yet, so the default flow is an order
 * *request*: the owner picks pieces and a location, the request lands in
 * the admin, and a person confirms the final total (shipping and tax
 * included) before any money is discussed. Real Stripe one-time checkout
 * exists behind REVIEW_KITS_STRIPE_ENABLED, off by default, and even with
 * the flag on it only charges a total somebody confirmed — see
 * docs/review-kits-fulfillment.md. Nothing here promises shipping times,
 * free shipping, guarantees or stock, because none of those exist yet.
 *
 * Who may order: any owner whose plan includes review_collection. That is
 * every current plan, LITE included, because migration 015 gave review
 * collection to all four — a kit points at the review page a LITE shop
 * already has, and gating it higher would be inventing a restriction the
 * product doesn't have. Staff can't order (it's spending), and an account
 * with no subscription at all can't either: PlanService::plan() falls back
 * to LITE for unfinished signups, so the controller checks a subscription
 * really exists rather than trusting that fallback.
 *
 * No Google listing yet is a warning, not a block. The review page address
 * never changes, so a tag programmed today starts showing the Google
 * button the moment the listing is connected — refusing the request would
 * punish the exact shops mid-setup. The programming sheet flags it loudly
 * instead, so nobody ships a kit assuming the button is there.
 *
 * Sources: kit pieces carry ?src=kit_nfc / ?src=kit_qr rather than reusing
 * nfc/qr, so analytics can answer "is the paid kit earning its keep against
 * the free printed card?" That question is most of the reason to buy one.
 */
class ReviewKitService
{
    public const FEATURE = 'review_collection';
    public const MAX_QUANTITY = 50;
    public const CURRENCY = 'USD';

    /**
     * How long an identical open request counts as the same submission
     * (20261220h). The form key alone wasn't enough: it is minted per
     * render, so submit → order page → Back → re-rendered form carries a
     * fresh key, and live that produced two SGK numbers for one request.
     * Inside this window an identical basket/address/notes returns the
     * existing order; after it, the same basket is a deliberate reorder.
     */
    public const DUPLICATE_WINDOW_MINUTES = 30;

    public const STATUSES = ['requested', 'confirmed', 'paid', 'programmed', 'shipped', 'delivered', 'cancelled'];

    public const STATUS_LABELS = [
        'requested' => 'Requested — waiting for us to confirm the total',
        'confirmed' => 'Confirmed — final total agreed, payment to arrange',
        'paid' => 'Paid — waiting to be programmed',
        'programmed' => 'Programmed to your review page',
        'shipped' => 'Shipped',
        'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];

    public const STATUS_SHORT = [
        'requested' => 'Requested', 'confirmed' => 'Confirmed', 'paid' => 'Paid',
        'programmed' => 'Programmed', 'shipped' => 'Shipped', 'delivered' => 'Delivered',
        'cancelled' => 'Cancelled',
    ];

    /**
     * The only moves an order may make. Forward one real-world step at a
     * time, with two deliberate shortcuts: requested may go straight to
     * paid when payment was arranged in the same conversation that
     * confirmed the total (the shipping figure is still required), and
     * anything not yet shipped may be cancelled. Shipped orders can't be
     * cancelled here — that's a returns conversation, not a status — and
     * nothing moves backwards, because "un-programmed" isn't a thing that
     * happened.
     */
    public const TRANSITIONS = [
        'requested' => ['confirmed', 'paid', 'cancelled'],
        'confirmed' => ['paid', 'cancelled'],
        'paid' => ['programmed', 'cancelled'],
        'programmed' => ['shipped', 'cancelled'],
        'shipped' => ['delivered'],
        'delivered' => [],
        'cancelled' => [],
    ];

    /** Countries the address form offers. More can wait for a supplier. */
    public const COUNTRIES = ['US' => 'United States', 'CA' => 'Canada'];

    // ---------- Pure logic (no DB) ----------

    public static function cents(?int $cents): string
    {
        return $cents === null ? '—' : '$' . number_format($cents / 100, 2);
    }

    /** Parse an admin-entered dollar amount to cents; null when blank/invalid. */
    public static function parseMoney($value): ?int
    {
        if (!is_string($value) && !is_int($value) && !is_float($value)) return null;
        $v = trim(str_replace(['$', ','], '', (string)$value));
        if ($v === '' || !preg_match('/^\d{1,7}(\.\d{1,2})?$/', $v)) return null;
        return (int)round((float)$v * 100);
    }

    public static function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    /**
     * Everything wrong with a proposed transition, in words an admin can act
     * on. $fields may carry shipping_cents / tax_cents (ints or null),
     * carrier, tracking_number, tracking_url. The order's existing values
     * count, so confirming once doesn't mean re-typing shipping to get paid.
     */
    public static function transitionErrors(array $order, string $to, array $fields = []): array
    {
        $from = (string)($order['status'] ?? '');
        if (!in_array($to, self::STATUSES, true)) return ['That isn\'t a status an order can have.'];
        if ($to === $from) return ['This order is already ' . self::STATUS_SHORT[$to] . '.'];
        if (!self::canTransition($from, $to)) {
            $next = self::TRANSITIONS[$from] ?? [];
            return ['An order that\'s ' . (self::STATUS_SHORT[$from] ?? $from) . ' can\'t become '
                . self::STATUS_SHORT[$to] . ($next
                    ? ' — from here it can only go to ' . implode(', ', array_map(fn($s) => self::STATUS_SHORT[$s], $next)) . '.'
                    : ', because that\'s where its story ends.')];
        }
        $errors = [];
        $shipping = $fields['shipping_cents'] ?? (isset($order['shipping_cents']) && $order['shipping_cents'] !== null
            ? (int)$order['shipping_cents'] : null);
        if (in_array($to, ['confirmed', 'paid'], true) && $shipping === null) {
            $errors[] = 'Enter the shipping amount first (0.00 if you\'re really covering it). '
                . 'A confirmed total with shipping still unknown isn\'t confirmed.';
        }
        if ($to === 'shipped') {
            if (trim((string)($fields['tracking_number'] ?? $order['tracking_number'] ?? '')) === '') {
                $errors[] = 'A shipped order needs its tracking number — that\'s the whole point of telling the customer.';
            }
            if (trim((string)($fields['carrier'] ?? $order['carrier'] ?? '')) === '') {
                $errors[] = 'Name the carrier too, or the tracking number means nothing.';
            }
        }
        $url = trim((string)($fields['tracking_url'] ?? ''));
        if ($url !== '' && !preg_match('#^https://[^\s]+$#', $url)) {
            $errors[] = 'The tracking link has to be a full https:// address, or leave it blank.';
        }
        return $errors;
    }

    /**
     * Turn submitted quantities (slug => qty) into order lines against the
     * products that actually exist. Unknown slugs with a quantity are an
     * error rather than a silent drop — a stale tab ordering a retired
     * product deserves to be told. Returns [lines, errors].
     */
    public static function normalizeCart(array $quantities, array $products): array
    {
        $bySlug = [];
        foreach ($products as $p) $bySlug[(string)$p['slug']] = $p;
        $lines = [];
        $errors = [];
        foreach ($quantities as $slug => $qty) {
            $qtyRaw = is_array($qty) ? '' : trim((string)$qty);
            if ($qtyRaw === '' || $qtyRaw === '0') continue;
            if (!preg_match('/^\d{1,3}$/', $qtyRaw)) {
                $errors[] = 'Quantities have to be whole numbers.';
                continue;
            }
            $qty = (int)$qtyRaw;
            if (!isset($bySlug[(string)$slug])) {
                $errors[] = 'One of those pieces isn\'t on offer any more. Refresh the page and pick again.';
                continue;
            }
            if ($qty < 1 || $qty > self::MAX_QUANTITY) {
                $errors[] = $bySlug[(string)$slug]['name'] . ': between 1 and ' . self::MAX_QUANTITY
                    . ' per request, please. For more than that, talk to us first.';
                continue;
            }
            $p = $bySlug[(string)$slug];
            $lines[] = [
                'product_id' => isset($p['id']) ? (int)$p['id'] : null,
                'product_slug' => (string)$p['slug'],
                'product_name' => (string)$p['name'],
                'mockup' => (string)($p['mockup'] ?? 'card'),
                'contents_json' => !empty($p['contents_json'])
                    ? (is_string($p['contents_json']) ? $p['contents_json'] : json_encode($p['contents_json']))
                    : null,
                'unit_price_cents' => (int)$p['price_cents'],
                'quantity' => $qty,
            ];
        }
        if (!$lines && !$errors) $errors[] = 'Pick at least one piece — set a quantity next to something first.';
        return [$lines, array_values(array_unique($errors))];
    }

    public static function subtotalCents(array $lines): int
    {
        $sum = 0;
        foreach ($lines as $l) $sum += (int)$l['unit_price_cents'] * (int)$l['quantity'];
        return $sum;
    }

    /** What a bundle's pieces would cost separately, from today's catalogue. */
    public static function bundleSeparateCents(array $product, array $products): ?int
    {
        $contents = self::decodeContents($product['contents_json'] ?? null);
        if (!$contents) return null;
        $bySlug = [];
        foreach ($products as $p) $bySlug[(string)$p['slug']] = $p;
        $sum = 0;
        foreach ($contents as $slug => $qty) {
            if (!isset($bySlug[$slug])) return null;
            $sum += (int)$bySlug[$slug]['price_cents'] * $qty;
        }
        return $sum;
    }

    public static function decodeContents($json): array
    {
        if (is_string($json)) $json = json_decode($json, true);
        if (!is_array($json)) return [];
        $out = [];
        foreach ($json as $slug => $qty) {
            if (is_string($slug) && (int)$qty > 0) $out[$slug] = (int)$qty;
        }
        return $out;
    }

    /**
     * The physical pieces behind order lines, bundles expanded from the
     * snapshot taken at order time. $names maps slug => display name for
     * pieces inside bundles (today's catalogue is fine for a label; the
     * quantities are what the snapshot protects).
     */
    public static function physicalPieces(array $lines, array $names = []): array
    {
        $pieces = [];
        foreach ($lines as $line) {
            $contents = self::decodeContents($line['contents_json'] ?? null);
            if (!$contents) {
                $slug = (string)$line['product_slug'];
                $pieces[$slug] = ['slug' => $slug,
                    'name' => (string)$line['product_name'],
                    'quantity' => ($pieces[$slug]['quantity'] ?? 0) + (int)$line['quantity']];
                continue;
            }
            foreach ($contents as $slug => $perBundle) {
                $pieces[$slug] = ['slug' => $slug,
                    'name' => $names[$slug] ?? $pieces[$slug]['name'] ?? ucwords(str_replace('-', ' ', $slug)),
                    'quantity' => ($pieces[$slug]['quantity'] ?? 0) + $perBundle * (int)$line['quantity']];
            }
        }
        return array_values($pieces);
    }

    /**
     * Validate a shipping address. Returns [clean, errors] with clean keys
     * matching the order columns. Deliberately no card fields anywhere near
     * this — payment is arranged by a person or happens on Stripe's hosted
     * page, and StampGrowth never sees a card number.
     */
    public static function validateAddress(array $in): array
    {
        $get = fn(string $k) => trim((string)(is_array($in[$k] ?? null) ? '' : ($in[$k] ?? '')));
        $clean = [
            'ship_name' => mb_substr($get('ship_name'), 0, 160),
            'ship_company' => mb_substr($get('ship_company'), 0, 160) ?: null,
            'ship_address1' => mb_substr($get('ship_address1'), 0, 255),
            'ship_address2' => mb_substr($get('ship_address2'), 0, 255) ?: null,
            'ship_city' => mb_substr($get('ship_city'), 0, 100),
            'ship_state' => strtoupper(mb_substr($get('ship_state'), 0, 60)),
            'ship_postal_code' => strtoupper(mb_substr($get('ship_postal_code'), 0, 20)),
            'ship_country' => strtoupper($get('ship_country') ?: 'US'),
            'contact_phone' => mb_substr($get('contact_phone'), 0, 40) ?: null,
        ];
        $errors = [];
        if ($clean['ship_name'] === '') $errors[] = 'Who should the parcel be addressed to?';
        if ($clean['ship_address1'] === '') $errors[] = 'The street address is missing.';
        if ($clean['ship_city'] === '') $errors[] = 'The city is missing.';
        if (!isset(self::COUNTRIES[$clean['ship_country']])) {
            $errors[] = 'Kit requests cover US and Canadian addresses for now. '
                . 'Anywhere else, contact us and we\'ll say honestly whether we can help.';
            $clean['ship_country'] = 'US';
        }
        if (!preg_match('/^[A-Z]{2}$/', $clean['ship_state'])) {
            $errors[] = ($clean['ship_country'] === 'CA' ? 'Province' : 'State')
                . ' should be its two-letter code, like ' . ($clean['ship_country'] === 'CA' ? 'ON.' : 'NC.');
        }
        if ($clean['ship_country'] === 'US' && !preg_match('/^\d{5}(-\d{4})?$/', $clean['ship_postal_code'])) {
            $errors[] = 'That ZIP code doesn\'t look right — five digits, or five plus four.';
        }
        if ($clean['ship_country'] === 'CA'
            && !preg_match('/^[A-Z]\d[A-Z][ ]?\d[A-Z]\d$/', $clean['ship_postal_code'])) {
            $errors[] = 'That postal code doesn\'t look right — it should read like K1A 0B1.';
        }
        if ($clean['contact_phone'] !== null && !preg_match('/^[0-9+().\-\s]{7,40}$/', $clean['contact_phone'])) {
            $errors[] = 'That phone number has characters a phone number doesn\'t have.';
        }
        return [$clean, $errors];
    }

    public static function validIdempotencyKey($key): bool
    {
        return is_string($key) && (bool)preg_match('/^[A-Za-z0-9\-]{16,80}$/', $key);
    }

    /** Case/space/punctuation-insensitive text for duplicate comparison. */
    private static function duplicateText($value): string
    {
        $v = mb_strtolower(trim((string)($value ?? '')));
        $v = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $v) ?? '';
        return trim(preg_replace('/\s+/', ' ', $v) ?? '');
    }

    /**
     * What makes two submissions the same request (pure). Pieces are
     * slug+quantity only — an admin price edit between the two submits
     * must not turn a back-resubmit into a second order — and the address
     * and notes are compared the way a person retyping them would leave
     * them, not byte for byte.
     */
    public static function orderFingerprint(int $businessId, ?int $locationId, array $lines,
                                            array $address, string $notes): string
    {
        $pieces = [];
        foreach ($lines as $line) {
            $slug = (string)($line['product_slug'] ?? '');
            if ($slug === '') continue;
            $pieces[$slug] = ($pieces[$slug] ?? 0) + (int)($line['quantity'] ?? 0);
        }
        ksort($pieces);
        $fields = [];
        foreach (['ship_name', 'ship_company', 'ship_address1', 'ship_address2', 'ship_city',
                  'ship_state', 'ship_postal_code', 'ship_country'] as $field) {
            $fields[$field] = self::duplicateText($address[$field] ?? null);
        }
        $fields['contact_phone'] = preg_replace('/\D+/', '', (string)($address['contact_phone'] ?? '')) ?? '';
        return hash('sha256', json_encode([
            'business_id' => $businessId,
            'location_id' => $locationId,
            'pieces' => $pieces,
            'address' => $fields,
            'notes' => self::duplicateText($notes),
        ], JSON_UNESCAPED_UNICODE));
    }

    /** May this account order at all? Pure, so the matrix is testable. */
    public static function eligibility(?array $subscription, bool $hasReviewCollection, bool $readOnly): array
    {
        if (!$subscription) {
            return [false, 'Finish starting your plan first — a kit points at your review page, so the page has to exist on a real plan before we can programme anything to it.'];
        }
        if (!$hasReviewCollection) {
            return [false, 'Your plan doesn\'t include the review page a kit would point at. Every current plan does, so talk to us and we\'ll sort the plan out first.'];
        }
        if ($readOnly) {
            return [false, 'Your account is read-only while billing is sorted out. Update billing first, then the kit request will go through.'];
        }
        return [true, ''];
    }

    /**
     * The exact addresses to programme and print for one order. The NFC tag
     * and the printed QR differ only in ?src=, which is how the owner's
     * analytics tell a tap from a scan — and both differ from the free
     * printed materials (nfc/qr), so the paid kit has to earn its keep in
     * the open.
     */
    public static function programmingUrls(string $slug, ?int $locationId): array
    {
        return [
            'nfc' => ReviewService::publicUrl($slug, $locationId, 'kit_nfc'),
            'qr' => ReviewService::publicUrl($slug, $locationId, 'kit_qr'),
        ];
    }

    // ---------- Stripe, behind the flag ----------

    /** The flag alone, for admin display. */
    public static function stripeFlagOn(): bool
    {
        return Env::bool('REVIEW_KITS_STRIPE_ENABLED');
    }

    /**
     * Card payment for kits may happen only when somebody deliberately
     * turned the flag on AND Stripe is configured. Default is off, and off
     * means no buttons and no API calls, not a button that errors.
     */
    public static function stripeEnabled(): bool
    {
        return self::stripeFlagOn() && StripeService::isConfigured();
    }

    public static function automaticTax(): bool
    {
        return Env::bool('REVIEW_KITS_STRIPE_AUTOMATIC_TAX');
    }

    /** May the customer pay this order by card right now? */
    public static function payable(array $order): bool
    {
        return self::stripeEnabled()
            && !empty($order['total_confirmed'])
            && in_array((string)$order['status'], ['requested', 'confirmed'], true)
            && (string)($order['payment_status'] ?? 'unpaid') === 'unpaid'
            && (int)$order['total_cents'] > 0;
    }

    /**
     * One-time Checkout parameters (pure). Inline price_data from the order
     * snapshot, never a catalogue price: what they agreed to is what Stripe
     * charges, even if admin edited prices since. metadata.type is what
     * keeps the webhook away from subscriptions.
     */
    public static function checkoutParams(array $order, array $lines, string $email): array
    {
        $meta = [
            'type' => 'review_kit_order',
            'order_id' => (string)$order['id'],
            'order_number' => (string)$order['order_number'],
            'business_id' => (string)$order['business_id'],
        ];
        $items = [];
        foreach ($lines as $l) {
            $items[] = [
                'quantity' => (int)$l['quantity'],
                'price_data' => [
                    'currency' => 'usd',
                    'unit_amount' => (int)$l['unit_price_cents'],
                    'product_data' => ['name' => 'StampGrowth ' . $l['product_name']],
                ],
            ];
        }
        $shipping = (int)($order['shipping_cents'] ?? 0);
        if ($shipping > 0) {
            $items[] = ['quantity' => 1, 'price_data' => [
                'currency' => 'usd', 'unit_amount' => $shipping,
                'product_data' => ['name' => 'Shipping'],
            ]];
        }
        // Manual tax only when Stripe isn't calculating it; both at once
        // would charge tax twice.
        $tax = self::automaticTax() ? 0 : (int)($order['tax_cents'] ?? 0);
        if ($tax > 0) {
            $items[] = ['quantity' => 1, 'price_data' => [
                'currency' => 'usd', 'unit_amount' => $tax,
                'product_data' => ['name' => 'Sales tax'],
            ]];
        }
        $params = [
            'mode' => 'payment',
            'customer_email' => $email,
            'line_items' => $items,
            'metadata' => $meta,
            'payment_intent_data' => ['metadata' => $meta,
                'description' => 'StampGrowth review kit ' . $order['order_number']],
            'success_url' => app_url('dashboard/review-kits/orders/' . (int)$order['id'] . '?paid=1'),
            'cancel_url' => app_url('dashboard/review-kits/orders/' . (int)$order['id'] . '?payment=cancelled'),
            'client_reference_id' => (string)$order['order_number'],
        ];
        if (self::automaticTax()) $params['automatic_tax'] = ['enabled' => 'true'];
        return $params;
    }

    /**
     * Deterministic Stripe idempotency key for one confirmed order total.
     * Back, a second tab, or a double-click all ask Stripe for the same
     * session instead of minting completable twins; a changed total or
     * basket is a different charge and gets a different key.
     */
    public static function checkoutIdempotencyKey(array $order, array $lines, string $email): string
    {
        return 'kit-pay-' . (int)$order['id'] . '-'
            . substr(hash('sha256', json_encode(self::checkoutParams($order, $lines, $email))), 0, 32);
    }

    /**
     * Create the hosted Checkout session. Refuses before any API call when
     * the flag is off or the total isn't confirmed — $api is injectable so
     * tests can prove the refusal never touches the network.
     */
    public static function createCheckoutUrl(array $order, array $lines, string $email, ?callable $api = null): string
    {
        if (!self::stripeEnabled()) {
            throw new \RuntimeException('Card payment for review kits is not switched on.');
        }
        if (empty($order['total_confirmed'])) {
            throw new \RuntimeException('The final total for this order has not been confirmed yet.');
        }
        if (!self::payable($order)) {
            throw new \RuntimeException('This order is not waiting for payment.');
        }
        $api = $api ?: fn(string $m, string $p, array $params, ?string $key = null) =>
            StripeService::api($m, $p, $params, $key);
        $session = $api('POST', '/v1/checkout/sessions', self::checkoutParams($order, $lines, $email),
            self::checkoutIdempotencyKey($order, $lines, $email));
        if (!empty($session['id'])) {
            try {
                DB::update('review_kit_orders', ['stripe_checkout_session_id' => $session['id']],
                    'id=?', [(int)$order['id']]);
            } catch (\Throwable $e) { /* the session still works without the note */ }
        }
        return (string)$session['url'];
    }

    /**
     * Webhook entry, called first from StripeService::handleEvent. Returns
     * true when the event was a kit event (handled or deliberately ignored),
     * so subscription logic never sees it; false leaves the event exactly
     * as it was before this build.
     */
    public static function handleStripeEvent(array $event): bool
    {
        $obj = $event['data']['object'] ?? [];
        if (($obj['metadata']['type'] ?? '') !== 'review_kit_order') return false;
        $orderId = (int)($obj['metadata']['order_id'] ?? 0);
        $businessId = (int)($obj['metadata']['business_id'] ?? 0);
        try {
            $order = $orderId ? DB::one('SELECT * FROM review_kit_orders WHERE id=?', [$orderId]) : null;
        } catch (\Throwable $e) {
            return true; // pre-migration: ours, but nowhere to put it
        }
        if (!$order || (int)$order['business_id'] !== $businessId) return true;

        $type = (string)($event['type'] ?? '');
        if ($type === 'checkout.session.completed' && ($obj['mode'] ?? '') === 'payment') {
            if (($obj['payment_status'] ?? '') !== 'paid') return true;
            if (!empty($order['paid_at'])) {
                // A retry of the same payment is nothing. A second,
                // different payment intent is real money taken twice —
                // record it for a refund instead of swallowing it.
                $intent = (string)($obj['payment_intent'] ?? '');
                if ($intent !== '' && $intent !== (string)($order['stripe_payment_intent_id'] ?? '')) {
                    self::recordEvent($order, (string)$order['status'], 'stripe', null,
                        'Duplicate Stripe payment ' . $intent . ' for '
                        . self::cents((int)($obj['amount_total'] ?? 0))
                        . ' arrived after this order was already paid. Refund the duplicate in Stripe.',
                        null);
                }
                return true;
            }
            $amount = (int)($obj['amount_total'] ?? 0);
            $autoTax = (int)($obj['total_details']['amount_tax'] ?? 0);
            // Without automatic tax the charge must equal the confirmed
            // total to the cent. A mismatch is a human's problem, not
            // something to paper over by marking the order paid.
            if (!self::automaticTax() && $amount !== (int)$order['total_cents']) {
                self::recordEvent($order, (string)$order['status'], 'stripe', null,
                    'Stripe reported ' . self::cents($amount) . ' for a confirmed total of '
                    . self::cents((int)$order['total_cents']) . '. Not marked paid — check the session in Stripe.', null);
                return true;
            }
            $update = [
                'stripe_checkout_session_id' => $obj['id'] ?? $order['stripe_checkout_session_id'],
                'stripe_payment_intent_id' => $obj['payment_intent'] ?? null,
                'stripe_amount_cents' => $amount,
            ];
            if (self::automaticTax() && $autoTax > 0) {
                $update['tax_cents'] = $autoTax;
                $update['total_cents'] = $amount;
            }
            DB::update('review_kit_orders', $update, 'id=?', [$orderId]);
            $order = array_merge($order, $update);
            if (in_array((string)$order['status'], ['requested', 'confirmed'], true)) {
                self::applyTransition($order, 'paid', 'stripe', null,
                    ['payment_method' => 'stripe'], null, null);
            } else {
                // Paid after cancellation, say. Record the money honestly
                // and let a person refund it; don't resurrect the order.
                DB::update('review_kit_orders', ['payment_status' => 'paid', 'payment_method' => 'stripe',
                    'paid_at' => date('Y-m-d H:i:s')], 'id=?', [$orderId]);
                self::recordEvent($order, (string)$order['status'], 'stripe', null,
                    'Stripe payment arrived while the order was ' . $order['status']
                    . '. Money recorded; refund or reopen by hand.', null);
            }
            return true;
        }
        if ($type === 'charge.refunded') {
            if ((string)$order['payment_status'] === 'refunded') return true;
            DB::update('review_kit_orders', ['payment_status' => 'refunded'], 'id=?', [$orderId]);
            self::recordEvent($order, (string)$order['status'], 'stripe', null,
                'Stripe refund recorded. Order status left alone — a refunded shipped kit is a returns conversation.', null);
            return true;
        }
        return true;
    }

    // ---------- DB: catalogue ----------

    public static function products(bool $activeOnly = true): array
    {
        try {
            return DB::all('SELECT * FROM review_kit_products'
                . ($activeOnly ? ' WHERE is_active=1' : '') . ' ORDER BY sort_order, id');
        } catch (\Throwable $e) {
            return []; // pre-migration 017: no catalogue, pages say so
        }
    }

    public static function saveProduct(int $id, array $fields): array
    {
        $errors = [];
        $name = trim((string)($fields['name'] ?? ''));
        $price = self::parseMoney($fields['price'] ?? '');
        if ($name === '') $errors[] = 'The product needs a name.';
        if ($price === null || $price < 1) $errors[] = 'Price should be a dollar amount like 14.95.';
        $contents = trim((string)($fields['contents_json'] ?? ''));
        if ($contents !== '') {
            $decoded = self::decodeContents($contents);
            if (!$decoded) $errors[] = 'Bundle contents should read like {"nfc-card":1,"sticker":2}, or stay blank for a single piece.';
            else $contents = json_encode($decoded);
        }
        $mockup = (string)($fields['mockup'] ?? 'card');
        if (!in_array($mockup, ['card', 'stand', 'sticker', 'plate', 'bundle'], true)) $mockup = 'card';
        if ($errors) return $errors;
        DB::update('review_kit_products', [
            'name' => mb_substr($name, 0, 160),
            'tagline' => mb_substr(trim((string)($fields['tagline'] ?? '')), 0, 255),
            'description' => trim((string)($fields['description'] ?? '')) ?: null,
            'mockup' => $mockup,
            'price_cents' => $price,
            'price_confirmed' => !empty($fields['price_confirmed']) ? 1 : 0,
            'contents_json' => $contents !== '' ? $contents : null,
            'is_active' => !empty($fields['is_active']) ? 1 : 0,
            'sort_order' => (int)($fields['sort_order'] ?? 0),
        ], 'id=?', [$id]);
        return [];
    }

    // ---------- DB: orders ----------

    /**
     * Create a request, or return the one this submission already made.
     * Returns [order, created]. Two guards, because one wasn't enough:
     * the form's idempotency key catches a double-click and a resubmitted
     * cached form, and an identical open request inside
     * DUPLICATE_WINDOW_MINUTES catches Back → re-rendered form → submit
     * again, where the fresh render minted a fresh key (the live
     * 20261220g twins). A different basket, or the same basket after the
     * window, is a deliberate order and goes through.
     *
     * Everything runs in one transaction behind a lock on the business
     * row, so two submits racing each other serialise instead of both
     * passing the checks. Flat shipping applies only when card payment is
     * switched on and REVIEW_KITS_FLAT_SHIPPING_CENTS is set — in request
     * mode shipping stays NULL, because nobody has quoted it yet.
     */
    public static function createOrder(array $biz, array $user, ?array $location, array $lines,
                                       array $address, string $notes, string $idempotencyKey,
                                       bool $listingConnected): array
    {
        $subtotal = self::subtotalCents($lines);
        $shipping = null;
        $flat = Env::get('REVIEW_KITS_FLAT_SHIPPING_CENTS');
        if (self::stripeEnabled() && $flat !== null && preg_match('/^\d{1,7}$/', trim((string)$flat))) {
            $shipping = (int)trim((string)$flat);
        }
        $businessId = (int)$biz['id'];
        $locationId = $location ? (int)$location['id'] : null;
        $fingerprint = self::orderFingerprint($businessId, $locationId, $lines, $address, $notes);

        return DB::transaction(function () use ($biz, $user, $location, $lines, $address, $notes,
                                                $idempotencyKey, $listingConnected, $subtotal, $shipping,
                                                $businessId, $locationId, $fingerprint) {
            // Serialise order creation per shop. Without this, two racing
            // submits with different keys both see "no duplicate yet".
            DB::one('SELECT id FROM businesses WHERE id=? FOR UPDATE', [$businessId]);

            $existing = DB::one('SELECT * FROM review_kit_orders WHERE business_id=? AND idempotency_key=?',
                [$businessId, $idempotencyKey]);
            if ($existing) return [$existing, false];

            $recent = DB::all(
                "SELECT * FROM review_kit_orders
                  WHERE business_id=? AND status IN ('requested','confirmed')
                    AND payment_status='unpaid'
                    AND created_at >= NOW() - INTERVAL " . self::DUPLICATE_WINDOW_MINUTES . " MINUTE
                  ORDER BY id DESC",
                [$businessId]);
            foreach ($recent as $candidate) {
                $candidateFingerprint = self::orderFingerprint(
                    $businessId,
                    isset($candidate['location_id']) && $candidate['location_id'] !== null
                        ? (int)$candidate['location_id'] : null,
                    self::items((int)$candidate['id']),
                    $candidate,
                    (string)($candidate['customer_notes'] ?? ''));
                if (hash_equals($fingerprint, $candidateFingerprint)) return [$candidate, false];
            }

            $id = null;
            for ($try = 0; $try < 5 && $id === null; $try++) {
                try {
                    $id = DB::insert('review_kit_orders', $address + [
                        'order_number' => self::newOrderNumber(),
                        'business_id' => $businessId,
                        'user_id' => (int)$user['id'],
                        'location_id' => $locationId,
                        'location_name' => $location ? (string)$location['name'] : null,
                        'status' => 'requested',
                        'items_subtotal_cents' => $subtotal,
                        'shipping_cents' => $shipping,
                        'tax_cents' => null,
                        'total_cents' => $subtotal + ($shipping ?? 0),
                        'total_confirmed' => $shipping !== null ? 1 : 0,
                        'listing_connected' => $listingConnected ? 1 : 0,
                        'contact_email' => (string)$user['email'],
                        'customer_notes' => $notes !== '' ? mb_substr($notes, 0, 2000) : null,
                        'idempotency_key' => $idempotencyKey,
                    ]);
                } catch (\PDOException $e) {
                    // A same-key twin that somehow beat the lock is the
                    // existing order, not an error to show the owner.
                    if (str_contains($e->getMessage(), 'uq_kit_order_idempotency')) {
                        $twin = DB::one('SELECT * FROM review_kit_orders WHERE business_id=? AND idempotency_key=?',
                            [$businessId, $idempotencyKey]);
                        if ($twin) return [$twin, false];
                        throw $e;
                    }
                    // Order-number collision: draw another number.
                    if (!str_contains($e->getMessage(), 'order_number')) throw $e;
                }
            }
            if ($id === null) throw new \RuntimeException('Could not allocate an order number.');
            foreach ($lines as $line) DB::insert('review_kit_order_items', $line + ['order_id' => $id]);
            DB::insert('review_kit_order_events', [
                'order_id' => $id, 'from_status' => null, 'to_status' => 'requested',
                'actor_type' => 'customer', 'actor_user_id' => (int)$user['id'],
            ]);
            return [DB::one('SELECT * FROM review_kit_orders WHERE id=?', [$id]), true];
        });
    }

    public static function newOrderNumber(): string
    {
        $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 6; $i++) $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        return 'SGK-' . date('Ymd') . '-' . $code;
    }

    public static function items(int $orderId): array
    {
        try {
            return DB::all('SELECT * FROM review_kit_order_items WHERE order_id=? ORDER BY id', [$orderId]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function events(int $orderId): array
    {
        try {
            return DB::all('SELECT * FROM review_kit_order_events WHERE order_id=? ORDER BY id', [$orderId]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function ordersForBusiness(int $businessId): array
    {
        try {
            return DB::all('SELECT o.*, (SELECT COALESCE(SUM(quantity),0) FROM review_kit_order_items i WHERE i.order_id=o.id) AS line_quantity
                            FROM review_kit_orders o WHERE o.business_id=? ORDER BY o.id DESC', [$businessId]);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function orderForBusiness(int $businessId, int $orderId): ?array
    {
        try {
            return DB::one('SELECT * FROM review_kit_orders WHERE id=? AND business_id=?', [$orderId, $businessId]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    public static function adminOrders(string $status = '', string $q = ''): array
    {
        $where = '1=1';
        $params = [];
        if (in_array($status, self::STATUSES, true)) { $where .= ' AND o.status=?'; $params[] = $status; }
        if ($q !== '') {
            $where .= ' AND (o.order_number LIKE ? OR b.name LIKE ? OR o.contact_email LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        try {
            return DB::all("SELECT o.*, b.name AS business_name, b.slug AS business_slug,
                              (SELECT COALESCE(SUM(quantity),0) FROM review_kit_order_items i WHERE i.order_id=o.id) AS line_quantity
                            FROM review_kit_orders o JOIN businesses b ON b.id=o.business_id
                            WHERE $where ORDER BY o.id DESC LIMIT 200", $params);
        } catch (\Throwable $e) {
            return [];
        }
    }

    public static function adminOrder(int $orderId): ?array
    {
        try {
            return DB::one('SELECT o.*, b.name AS business_name, b.slug AS business_slug, b.google_place_id, b.google_review_url
                            FROM review_kit_orders o JOIN businesses b ON b.id=o.business_id WHERE o.id=?', [$orderId]);
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Admin numbers, with requests kept firmly out of revenue. A request is
     * somebody raising a hand; revenue starts when paid_at exists, and a
     * refund takes it back out again.
     */
    public static function summary(): array
    {
        $empty = ['counts' => array_fill_keys(self::STATUSES, 0), 'open_requests' => 0,
                  'requested_value_cents' => 0, 'paid_revenue_cents' => 0,
                  'paid_orders' => 0, 'pieces_paid' => 0, 'available' => false];
        try {
            $rows = DB::all('SELECT status, COUNT(*) AS n FROM review_kit_orders GROUP BY status');
            $out = $empty;
            $out['available'] = true;
            foreach ($rows as $r) $out['counts'][(string)$r['status']] = (int)$r['n'];
            $out['open_requests'] = $out['counts']['requested'];
            $out['requested_value_cents'] = (int)DB::scalar(
                "SELECT COALESCE(SUM(items_subtotal_cents),0) FROM review_kit_orders WHERE status IN ('requested','confirmed')");
            $paid = DB::one("SELECT COALESCE(SUM(total_cents),0) AS revenue, COUNT(*) AS n
                             FROM review_kit_orders WHERE paid_at IS NOT NULL AND payment_status='paid'
                               AND status <> 'cancelled'");
            $out['paid_revenue_cents'] = (int)($paid['revenue'] ?? 0);
            $out['paid_orders'] = (int)($paid['n'] ?? 0);
            $out['pieces_paid'] = (int)DB::scalar(
                "SELECT COALESCE(SUM(i.quantity),0) FROM review_kit_order_items i
                 JOIN review_kit_orders o ON o.id=i.order_id
                 WHERE o.paid_at IS NOT NULL AND o.payment_status='paid' AND o.status <> 'cancelled'");
            return $out;
        } catch (\Throwable $e) {
            return $empty;
        }
    }

    private static function recordEvent(array $order, string $to, string $actorType, ?int $actorId,
                                        ?string $internal, ?string $customer): void
    {
        DB::insert('review_kit_order_events', [
            'order_id' => (int)$order['id'],
            'from_status' => (string)$order['status'],
            'to_status' => $to,
            'actor_type' => $actorType,
            'actor_user_id' => $actorId,
            'internal_note' => $internal !== null && trim($internal) !== '' ? mb_substr(trim($internal), 0, 2000) : null,
            'customer_note' => $customer !== null && trim($customer) !== '' ? mb_substr(trim($customer), 0, 2000) : null,
        ]);
    }

    /**
     * Move an order, stamp the times, write history and tell the customer.
     * Returns [order|null, errors]. The status check runs against the row as
     * it is in the database now, not the copy a form was rendered from, so
     * two admins can't both win.
     */
    public static function applyTransition(array $order, string $to, string $actorType, ?int $actorId,
                                           array $fields = [], ?string $internal = null,
                                           ?string $customerNote = null, bool $emailCustomer = true): array
    {
        $fresh = DB::one('SELECT * FROM review_kit_orders WHERE id=?', [(int)$order['id']]);
        if (!$fresh) return [null, ['That order doesn\'t exist any more.']];
        // Stripe already wrote its ids onto the row; keep the caller's copy
        // of anything fresher than the read for the email, but decide on $fresh.
        $errors = self::transitionErrors($fresh, $to, $fields);
        if ($errors) return [null, $errors];

        $now = date('Y-m-d H:i:s');
        $update = ['status' => $to];
        $shipping = $fields['shipping_cents'] ?? ($fresh['shipping_cents'] !== null ? (int)$fresh['shipping_cents'] : null);
        $tax = array_key_exists('tax_cents', $fields) && $fields['tax_cents'] !== null
            ? (int)$fields['tax_cents']
            : ($fresh['tax_cents'] !== null ? (int)$fresh['tax_cents'] : null);
        if (in_array($to, ['confirmed', 'paid'], true)) {
            $update['shipping_cents'] = $shipping;
            $update['tax_cents'] = $tax;
            $update['total_cents'] = (int)$fresh['items_subtotal_cents'] + (int)$shipping + (int)($tax ?? 0);
            $update['total_confirmed'] = 1;
            if (empty($fresh['confirmed_at'])) $update['confirmed_at'] = $now;
        }
        if ($to === 'paid') {
            $update['paid_at'] = $fresh['paid_at'] ?: $now;
            $update['payment_status'] = 'paid';
            $update['payment_method'] = $fields['payment_method'] ?? ($fresh['payment_method'] ?: 'manual');
        }
        if ($to === 'programmed') $update['programmed_at'] = $now;
        if ($to === 'shipped') {
            $update['shipped_at'] = $now;
            $update['carrier'] = mb_substr(trim((string)($fields['carrier'] ?? $fresh['carrier'] ?? '')), 0, 80);
            $update['tracking_number'] = mb_substr(trim((string)($fields['tracking_number'] ?? $fresh['tracking_number'] ?? '')), 0, 120);
            $url = trim((string)($fields['tracking_url'] ?? ''));
            if ($url !== '') $update['tracking_url'] = mb_substr($url, 0, 500);
        }
        if ($to === 'delivered') $update['delivered_at'] = $now;
        if ($to === 'cancelled') $update['cancelled_at'] = $now;

        $changed = DB::update('review_kit_orders', $update, 'id=? AND status=?',
            [(int)$fresh['id'], (string)$fresh['status']]);
        if (!$changed) return [null, ['Someone else just moved this order. Reload and look again before acting.']];
        self::recordEvent($fresh, $to, $actorType, $actorId, $internal, $customerNote);
        $order = array_merge($fresh, $update);
        AuditService::log('review_kit.' . $to, (int)$order['business_id'], 'review_kit_order',
            (int)$order['id'], ['from' => $fresh['status'], 'actor' => $actorType], $actorId);
        if ($emailCustomer) {
            try { self::emailStatus($order, $customerNote); }
            catch (\Throwable $e) { error_log('kit status email failed: ' . $e->getMessage()); }
        }
        return [$order, []];
    }

    // ---------- Email ----------

    private static function linesHtml(array $lines): string
    {
        $html = '<ul>';
        foreach ($lines as $l) {
            $html .= '<li>' . (int)$l['quantity'] . ' × ' . e($l['product_name'])
                . ' — ' . e(self::cents((int)$l['unit_price_cents'] * (int)$l['quantity'])) . '</li>';
        }
        return $html . '</ul>';
    }

    private static function totalsHtml(array $order): string
    {
        $html = '<p>Pieces: <strong>' . e(self::cents((int)$order['items_subtotal_cents'])) . '</strong><br>';
        if (!empty($order['total_confirmed'])) {
            $html .= 'Shipping: ' . e(self::cents((int)($order['shipping_cents'] ?? 0))) . '<br>';
            if (($order['tax_cents'] ?? null) !== null) $html .= 'Tax: ' . e(self::cents((int)$order['tax_cents'])) . '<br>';
            $html .= 'Final total: <strong>' . e(self::cents((int)$order['total_cents'])) . '</strong></p>';
        } else {
            $html .= 'Shipping and any tax aren\'t in that number yet. We\'ll confirm the final '
                . 'total with you before any payment — nothing has been charged, and this request '
                . 'doesn\'t commit you until you\'ve seen that total.</p>';
        }
        return $html;
    }

    private static function orderUrl(array $order): string
    {
        return app_url('dashboard/review-kits/orders/' . (int)$order['id']);
    }

    /** Confirmation to the owner, and the heads-up to Kalyani's inbox. */
    public static function emailNewOrder(array $order, array $lines, array $biz, array $user): void
    {
        $where = $order['location_name'] ? ' for ' . $order['location_name'] : '';
        $body = '<p>Hi ' . e($user['name']) . ',</p>'
            . '<p>We\'ve got your review kit request <strong>' . e($order['order_number']) . '</strong> for '
            . e($biz['name']) . e($where) . '. Every piece will be programmed to your own review page, '
            . 'so a tap or a scan opens the same Google-review-or-private-note choice your printed QR does.</p>'
            . self::linesHtml($lines) . self::totalsHtml($order)
            . (empty($order['listing_connected'])
                ? '<p>One thing worth doing meanwhile: your Google listing isn\'t connected yet, so your review '
                  . 'page takes private notes but has no Google button. The kit\'s address never changes, so '
                  . 'connecting the listing later switches the button on without touching the hardware.</p>' : '')
            . '<p><a href="' . e(self::orderUrl($order)) . '">See your request in the dashboard</a>. '
            . 'We\'ll email you at each step, and we won\'t quote you a shipping date we haven\'t actually got.</p>';
        MailService::queue((string)$order['contact_email'],
            'Your review kit request ' . $order['order_number'] . ' — StampGrowth',
            MailService::wrap($body), (string)$user['name'], 'review_kit_order', (int)$order['id']);

        $admin = trim((string)Env::get('CONTACT_EMAIL', ''));
        if (!filter_var($admin, FILTER_VALIDATE_EMAIL)) $admin = 'stampgrowth@gmail.com';
        $body = '<p><strong>' . e($biz['name']) . '</strong> requested a review kit'
            . e($where) . ' — ' . e($order['order_number']) . '.</p>'
            . self::linesHtml($lines) . self::totalsHtml($order)
            . '<p>Ship to: ' . e($order['ship_name']) . ', ' . e($order['ship_address1']) . ', '
            . e($order['ship_city']) . ' ' . e($order['ship_state']) . ' ' . e($order['ship_postal_code'])
            . ' ' . e($order['ship_country']) . '<br>Contact: ' . e($order['contact_email'])
            . (empty($order['listing_connected']) ? '<br><strong>No Google listing connected yet.</strong>' : '')
            . '</p><p><a href="' . e(app_url('admin/review-kits/' . (int)$order['id'])) . '">Open it in the admin</a> '
            . 'to confirm the total. No payment has been taken.</p>';
        MailService::queue($admin, 'Review kit request ' . $order['order_number'] . ' — ' . $biz['name'],
            MailService::wrap($body), 'StampGrowth', 'review_kit_order', (int)$order['id'],
            null, null, (string)$order['contact_email'], (string)$user['name']);
    }

    /** One email per status change, saying only what that status means. */
    public static function statusEmail(array $order, ?string $customerNote = null): array
    {
        $n = e($order['order_number']);
        $lines = [
            'confirmed' => ['Your review kit total is confirmed — ' . $order['order_number'],
                '<p>We\'ve confirmed your review kit <strong>' . $n . '</strong>, shipping included. '
                . (self::payable($order)
                    ? 'You can pay by card from the order page in your dashboard — Stripe hosts that page, so we never see your card.'
                    : 'We\'ll arrange payment with you directly; reply to this email if we haven\'t already.')
                . '</p>' . self::totalsHtml($order)],
            'paid' => ['Payment received for your review kit — ' . $order['order_number'],
                '<p>Your review kit <strong>' . $n . '</strong> is paid for. Next step is programming every '
                . 'piece to your review page, and we\'ll tell you when that\'s done rather than guessing a date now.</p>'
                . self::totalsHtml($order)],
            'programmed' => ['Your review kit is programmed — ' . $order['order_number'],
                '<p>Every piece of <strong>' . $n . '</strong> now opens your own review page — the tap and '
                . 'the QR both, and your analytics will tell them apart. It\'s being packed next; tracking '
                . 'follows when it actually ships.</p>'],
            'shipped' => ['Your review kit has shipped — ' . $order['order_number'],
                '<p><strong>' . $n . '</strong> is on its way with ' . e($order['carrier'] ?? 'the carrier')
                . ', tracking <strong>' . e($order['tracking_number'] ?? '') . '</strong>.'
                . (!empty($order['tracking_url']) ? ' <a href="' . e($order['tracking_url']) . '">Track it</a>.' : '')
                . '</p><p>When it lands, put the pieces where people already wait and test one tap with your own phone.</p>'],
            'delivered' => ['Your review kit was delivered — ' . $order['order_number'],
                '<p><strong>' . $n . '</strong> shows as delivered. Test a tap and a scan yourself — both should '
                . 'open your review page with the Google link and the private note side by side. '
                . 'If a piece doesn\'t read, reply to this email and we\'ll sort it out.</p>'],
            'cancelled' => ['Your review kit request was cancelled — ' . $order['order_number'],
                '<p><strong>' . $n . '</strong> is cancelled, so nothing further will happen with it'
                . (!empty($order['paid_at']) ? ' — and because it was paid, we\'ll be in touch about the refund rather than leaving you to chase it' : '')
                . '. Your free printable QR and starter kit keep working exactly as before.</p>'],
        ];
        [$subject, $body] = $lines[(string)$order['status']]
            ?? ['Your review kit ' . $order['order_number'], '<p>Your review kit <strong>' . $n . '</strong> has an update.</p>'];
        if ($customerNote !== null && trim($customerNote) !== '') {
            $body .= '<p>' . nl2br(e(trim($customerNote))) . '</p>';
        }
        $body .= '<p><a href="' . e(self::orderUrl($order)) . '">See the order in your dashboard</a></p>';
        return [$subject, MailService::wrap($body)];
    }

    public static function emailStatus(array $order, ?string $customerNote = null): void
    {
        [$subject, $body] = self::statusEmail($order, $customerNote);
        MailService::queue((string)$order['contact_email'], $subject, $body, '',
            'review_kit_order', (int)$order['id']);
    }
}
