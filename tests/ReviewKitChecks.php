<?php
/**
 * Physical review kit checks (20261220g), included by tests/run.php.
 *
 * The pins that matter here are the refusals. There's no supplier yet, so
 * the system has to be incapable of taking card money by default, incapable
 * of calling a request revenue, and incapable of quoting a delivery date —
 * and those have to stay true through copy edits, which is why half of this
 * file reads the views. The rest walks the order logic, the status machine
 * and the Stripe seam with fakes; nothing here touches the network.
 */

use App\Services\ReviewAnalyticsService;
use App\Services\ReviewKitMockup;
use App\Services\ReviewKitService;
use App\Services\ReviewService;

$root = __DIR__ . '/..';
$read = fn(string $rel) => (string)file_get_contents($root . '/' . $rel);

$catalogue = [
    ['id' => 1, 'slug' => 'nfc-card', 'name' => 'NFC Review Card', 'mockup' => 'card', 'price_cents' => 1495, 'contents_json' => null],
    ['id' => 2, 'slug' => 'counter-stand', 'name' => 'Counter Stand', 'mockup' => 'stand', 'price_cents' => 3995, 'contents_json' => null],
    ['id' => 3, 'slug' => 'sticker', 'name' => 'Review Sticker', 'mockup' => 'sticker', 'price_cents' => 1495, 'contents_json' => null],
    ['id' => 5, 'slug' => 'counter-kit', 'name' => 'Counter + Tables Kit', 'mockup' => 'bundle', 'price_cents' => 7495,
     'contents_json' => '{"counter-stand":1,"nfc-card":1,"sticker":2}'],
];

echo "Review kits: the cart and the money\n";
[$lines, $errors] = ReviewKitService::normalizeCart(['nfc-card' => '2', 'counter-kit' => '1', 'sticker' => '0'], $catalogue);
check('quantities become snapshot lines at today\'s prices',
    !$errors && count($lines) === 2
    && $lines[0]['product_name'] === 'NFC Review Card' && $lines[0]['unit_price_cents'] === 1495
    && $lines[1]['contents_json'] === '{"counter-stand":1,"nfc-card":1,"sticker":2}'
    && ReviewKitService::subtotalCents($lines) === 2 * 1495 + 7495);
check('a bundle knows what its pieces cost separately, from the catalogue',
    ReviewKitService::bundleSeparateCents($catalogue[3], $catalogue) === 3995 + 1495 + 2 * 1495
    && ReviewKitService::bundleSeparateCents($catalogue[0], $catalogue) === null);
check('an empty cart, a retired product and a silly quantity all say so',
    ReviewKitService::normalizeCart([], $catalogue)[1] !== []
    && ReviewKitService::normalizeCart(['gold-plated' => '1'], $catalogue)[1] !== []
    && ReviewKitService::normalizeCart(['nfc-card' => '999'], $catalogue)[1] !== []
    && ReviewKitService::normalizeCart(['nfc-card' => '1.5'], $catalogue)[1] !== []
    && ReviewKitService::normalizeCart(['nfc-card' => ['x']], $catalogue)[1] !== []);
$pieces = ReviewKitService::physicalPieces($lines, array_column($catalogue, 'name', 'slug'));
$bySlug = array_column($pieces, 'quantity', 'slug');
check('bundles expand into physical pieces for the packing table',
    $bySlug === ['nfc-card' => 3, 'counter-stand' => 1, 'sticker' => 2]);
check('money is cents in, dollars out, and blank is never zero',
    ReviewKitService::cents(1495) === '$14.95' && ReviewKitService::cents(0) === '$0.00'
    && ReviewKitService::cents(null) === '—'
    && ReviewKitService::parseMoney('6.95') === 695 && ReviewKitService::parseMoney('$0.00') === 0
    && ReviewKitService::parseMoney('') === null && ReviewKitService::parseMoney('free') === null
    && ReviewKitService::parseMoney('-5') === null && ReviewKitService::parseMoney('1.234') === null);

echo "Review kits: address and eligibility\n";
$good = ['ship_name' => 'Sam Demo', 'ship_address1' => '12 Main St', 'ship_city' => 'Charlotte',
         'ship_state' => 'nc', 'ship_postal_code' => '28202', 'ship_country' => 'US'];
[$clean, $errors] = ReviewKitService::validateAddress($good);
check('a real US address passes and tidies itself', !$errors && $clean['ship_state'] === 'NC');
check('ZIP, state, city and country are all really checked',
    ReviewKitService::validateAddress(array_merge($good, ['ship_postal_code' => '282']))[1] !== []
    && ReviewKitService::validateAddress(array_merge($good, ['ship_state' => 'North Carolina']))[1] !== []
    && ReviewKitService::validateAddress(array_merge($good, ['ship_city' => '']))[1] !== []
    && ReviewKitService::validateAddress(array_merge($good, ['ship_country' => 'FR']))[1] !== []
    && ReviewKitService::validateAddress(array_merge($good, ['contact_phone' => '<script>']))[1] !== []);
check('Canadian addresses get Canadian rules',
    ReviewKitService::validateAddress(['ship_name' => 'Sam', 'ship_address1' => '1 Elgin St',
        'ship_city' => 'Ottawa', 'ship_state' => 'ON', 'ship_postal_code' => 'K1A 0B1',
        'ship_country' => 'CA'])[1] === []);
check('every plan with a review page may order, unfinished signups may not',
    ReviewKitService::eligibility(['status' => 'trialing'], true, false)[0] === true
    && ReviewKitService::eligibility(null, true, false)[0] === false
    && ReviewKitService::eligibility(['status' => 'active'], false, false)[0] === false
    && ReviewKitService::eligibility(['status' => 'read_only'], true, true)[0] === false
    && \App\Services\PlanService::FEATURE_MATRIX['lite']['review_collection'] === '1'
    && \App\Services\PlanService::FEATURE_MATRIX['reviews']['review_collection'] === '1');
check('idempotency keys have to look like keys',
    ReviewKitService::validIdempotencyKey(bin2hex(random_bytes(16)))
    && !ReviewKitService::validIdempotencyKey('') && !ReviewKitService::validIdempotencyKey('short')
    && !ReviewKitService::validIdempotencyKey("'; DROP TABLE--"));
// 20261220h: the back-resubmit guard. A re-rendered form mints a fresh key,
// so identical content has to recognise itself — across line order, casing
// and punctuation, but not across a genuinely different basket or address.
$fpAddress = ['ship_name' => 'Sam Demo', 'ship_company' => 'Sam Demo Shop',
    'ship_address1' => '12 Main St.', 'ship_address2' => null, 'ship_city' => 'Charlotte',
    'ship_state' => 'NC', 'ship_postal_code' => '28202', 'ship_country' => 'US',
    'contact_phone' => '(704) 555-0100'];
$fp = ReviewKitService::orderFingerprint(7, 3, $lines, $fpAddress, 'Market stall on Saturdays.');
check('duplicate fingerprint survives line order, casing and punctuation',
    $fp === ReviewKitService::orderFingerprint(7, 3, array_reverse($lines),
        array_merge($fpAddress, ['ship_name' => 'sam  demo', 'ship_address1' => '12 main st',
            'contact_phone' => '7045550100']),
        'market stall on saturdays')
    && ReviewKitService::DUPLICATE_WINDOW_MINUTES === 30);
check('duplicate fingerprint separates different baskets, shops and addresses',
    $fp !== ReviewKitService::orderFingerprint(7, 3,
        ReviewKitService::normalizeCart(['sticker' => '1'], $catalogue)[0], $fpAddress, 'Market stall on Saturdays.')
    && $fp !== ReviewKitService::orderFingerprint(8, 3, $lines, $fpAddress, 'Market stall on Saturdays.')
    && $fp !== ReviewKitService::orderFingerprint(7, 4, $lines, $fpAddress, 'Market stall on Saturdays.')
    && $fp !== ReviewKitService::orderFingerprint(7, 3, $lines,
        array_merge($fpAddress, ['ship_address1' => '99 Other St']), 'Market stall on Saturdays.'));
check('order numbers are unambiguous and dated',
    (bool)preg_match('/^SGK-\d{8}-[ABCDEFGHJKMNPQRSTUVWXYZ23456789]{6}$/', ReviewKitService::newOrderNumber()));

echo "Review kits: the status machine\n";
$order = ['status' => 'requested', 'shipping_cents' => null, 'tax_cents' => null];
check('the flow runs requested to delivered, one real step at a time',
    ReviewKitService::canTransition('requested', 'confirmed')
    && ReviewKitService::canTransition('confirmed', 'paid')
    && ReviewKitService::canTransition('paid', 'programmed')
    && ReviewKitService::canTransition('programmed', 'shipped')
    && ReviewKitService::canTransition('shipped', 'delivered'));
check('nothing skips fulfilment, goes backwards, or cancels after shipping',
    !ReviewKitService::canTransition('requested', 'programmed')
    && !ReviewKitService::canTransition('requested', 'shipped')
    && !ReviewKitService::canTransition('paid', 'shipped')
    && !ReviewKitService::canTransition('programmed', 'paid')
    && !ReviewKitService::canTransition('shipped', 'cancelled')
    && ReviewKitService::TRANSITIONS['delivered'] === []
    && ReviewKitService::TRANSITIONS['cancelled'] === []);
check('confirming without a shipping figure is refused in words',
    ReviewKitService::transitionErrors($order, 'confirmed') !== []
    && str_contains(ReviewKitService::transitionErrors($order, 'confirmed')[0], 'shipping')
    && ReviewKitService::transitionErrors($order, 'confirmed', ['shipping_cents' => 0]) === []
    && ReviewKitService::transitionErrors(array_merge($order, ['shipping_cents' => 695]), 'paid') === []);
$programmed = ['status' => 'programmed', 'shipping_cents' => 695, 'tax_cents' => null];
check('shipped needs a carrier and tracking, and the link has to be https',
    count(ReviewKitService::transitionErrors($programmed, 'shipped')) === 2
    && ReviewKitService::transitionErrors($programmed, 'shipped',
        ['carrier' => 'USPS', 'tracking_number' => '9400']) === []
    && ReviewKitService::transitionErrors($programmed, 'shipped',
        ['carrier' => 'USPS', 'tracking_number' => '9400', 'tracking_url' => 'javascript:alert(1)']) !== []);
check('a refused move explains where the order can actually go',
    str_contains(ReviewKitService::transitionErrors($order, 'shipped')[0], 'Confirmed'));

echo "Review kits: Stripe stays off until somebody means it\n";
$oldFlag = getenv('REVIEW_KITS_STRIPE_ENABLED');
$oldKey = getenv('STRIPE_SECRET_KEY');
putenv('REVIEW_KITS_STRIPE_ENABLED=false');
putenv('STRIPE_SECRET_KEY=sk_test_fake_for_checks');
$confirmedOrder = ['id' => 7, 'order_number' => 'SGK-20261220-ABC234', 'business_id' => 3,
    'status' => 'confirmed', 'payment_status' => 'unpaid', 'total_confirmed' => 1,
    'items_subtotal_cents' => 7495, 'shipping_cents' => 695, 'tax_cents' => null, 'total_cents' => 8190];
$apiCalls = 0;
$fake = function () use (&$apiCalls) { $apiCalls++; return ['id' => 'cs_fake', 'url' => 'https://checkout.example.test/x']; };
$threw = false;
try { ReviewKitService::createCheckoutUrl($confirmedOrder, $lines, 'sam@example.com', $fake); }
catch (\RuntimeException $e) { $threw = true; }
check('flag off: checkout refuses before any API call, even fully configured',
    $threw && $apiCalls === 0 && !ReviewKitService::stripeEnabled()
    && !ReviewKitService::payable($confirmedOrder));
putenv('REVIEW_KITS_STRIPE_ENABLED=true');
$threw = false;
try {
    ReviewKitService::createCheckoutUrl(array_merge($confirmedOrder,
        ['total_confirmed' => 0, 'status' => 'requested']), $lines, 'sam@example.com', $fake);
} catch (\RuntimeException $e) { $threw = true; }
check('flag on: an unconfirmed total still cannot be charged', $threw && $apiCalls === 0);
$url = ReviewKitService::createCheckoutUrl($confirmedOrder, $lines, 'sam@example.com', $fake);
check('flag on and total confirmed: one hosted session, nothing more',
    $url === 'https://checkout.example.test/x' && $apiCalls === 1);
$params = ReviewKitService::checkoutParams($confirmedOrder, $lines, 'sam@example.com');
$charged = 0;
foreach ($params['line_items'] as $i) $charged += $i['quantity'] * $i['price_data']['unit_amount'];
check('checkout charges the snapshot plus shipping, to the cent',
    $params['mode'] === 'payment' && $charged === 2 * 1495 + 7495 + 695
    && $params['metadata']['type'] === 'review_kit_order'
    && $params['payment_intent_data']['metadata']['type'] === 'review_kit_order'
    && !isset($params['subscription_data']) && !isset($params['discounts']));
check('kit checkout carries a deterministic Stripe idempotency key',
    ReviewKitService::checkoutIdempotencyKey($confirmedOrder, $lines, 'sam@example.com')
        === ReviewKitService::checkoutIdempotencyKey($confirmedOrder, $lines, 'sam@example.com')
    && ReviewKitService::checkoutIdempotencyKey($confirmedOrder, $lines, 'sam@example.com')
        !== ReviewKitService::checkoutIdempotencyKey(
            array_merge($confirmedOrder, ['total_cents' => 8191, 'shipping_cents' => 696]),
            $lines, 'sam@example.com')
    && str_contains($read('app/Services/StripeService.php'), "'Idempotency-Key: '"));
check('paid, cancelled and refunded orders are not payable again',
    !ReviewKitService::payable(array_merge($confirmedOrder, ['status' => 'paid']))
    && !ReviewKitService::payable(array_merge($confirmedOrder, ['status' => 'cancelled']))
    && !ReviewKitService::payable(array_merge($confirmedOrder, ['payment_status' => 'refunded'])));
putenv('REVIEW_KITS_STRIPE_ENABLED=' . ($oldFlag === false ? 'false' : $oldFlag));
putenv('STRIPE_SECRET_KEY=' . ($oldKey === false ? '' : $oldKey));
check('the webhook only claims events that say they are kit events',
    ReviewKitService::handleStripeEvent(['type' => 'checkout.session.completed',
        'data' => ['object' => ['metadata' => ['business_id' => '3', 'plan_id' => '2']]]]) === false
    && ReviewKitService::handleStripeEvent(['type' => 'invoice.paid',
        'data' => ['object' => []]]) === false
    && str_contains($read('app/Services/StripeService.php'),
        'if (ReviewKitService::handleStripeEvent($event)) return;'));
check('.env.example documents the flag, off, with the reasons',
    str_contains($read('.env.example'), 'REVIEW_KITS_STRIPE_ENABLED=false')
    && str_contains($read('.env.example'), 'ORDER REQUESTS by default')
    && str_contains($read('docs/review-kits-fulfillment.md'), 'Switching on Stripe checkout'));

echo "Review kits: sources, mockups and honest copy\n";
check('kit taps and scans are their own sources, labelled for owners',
    ReviewService::normalizeSource('kit_nfc') === 'kit_nfc'
    && ReviewService::normalizeSource('kit_qr') === 'kit_qr'
    && ReviewAnalyticsService::sourceLabel('kit_nfc') === 'Review kit tap'
    && ReviewAnalyticsService::sourceLabel('kit_qr') === 'Review kit QR scan'
    && str_contains(ReviewKitService::programmingUrls('demo-shop', 4)['nfc'], '/review/demo-shop/4?src=kit_nfc')
    && str_contains(ReviewKitService::programmingUrls('demo-shop', null)['qr'], '/review/demo-shop?src=kit_qr'));
$svgs = '';
foreach (['card', 'stand', 'sticker', 'plate', 'bundle'] as $kind) {
    $svgs .= ReviewKitMockup::svg($kind, 'Demo ' . $kind);
}
check('our own mockups: labelled, real QR, plain words, no logo and no rating ask',
    substr_count($svgs, 'DESIGN MOCKUP') === 5
    && str_contains($svgs, 'How did') && str_contains($svgs, 'Tap or scan')
    && str_contains($svgs, 'Review us on Google') && str_contains($svgs, 'No app')
    && str_contains($svgs, '<path d="M')
    && !preg_match('/5[- ]?star|five stars|google\.com\/images|<image|tapfive/i', $svgs));

$public = $read('app/Views/marketing/review_kits.php');
$form = $read('app/Views/dashboard/review_kits.php');
check('prices come from the database; no view knows a number',
    !preg_match('/14\.95|29\.95|39\.95|74\.95|59\.95|1495|3995|7495|5995/', $public . $form
        . $read('app/Views/admin/review_kit_products.php'))
    && str_contains($public, "ReviewKitService::cents((int)\$p['price_cents'])"));
check('the public page promises no dates, stock, free shipping or guarantees',
    !preg_match('/free shipping|money-back|money back guarantee|in stock|ships in|delivered in|business days|aggregateRating/i', $public)
    && str_contains($public, 'PreOrder')
    && str_contains($public, 'order requests')
    && str_contains($public, 'confirmed with you before any payment')
    && str_contains($public, 'design mockups, not photographs of stock'));
check('the 30-second video is responsive, captioned and never autoplays',
    str_contains($public, '/assets/video/review-kits-30s.mp4')
    && str_contains($public, 'poster="/assets/video/review-kits-poster.jpg"')
    && str_contains($public, 'controls preload="none" playsinline')
    && str_contains($public, 'ratio ratio-16x9')
    && str_contains($public, 'Video transcript')
    && !str_contains($public, 'autoplay')
    && is_file($root . '/public/assets/video/review-kits-30s.mp4')
    && is_file($root . '/public/assets/video/review-kits-poster.jpg'));
check('compliance survives the hardware: everyone, no rating ask, clicks are not reviews',
    str_contains($public, 'same Google link for everyone')
    && str_contains($public, 'nothing offered in exchange for a review')
    && str_contains($public, 'clicks aren\'t reviews')
    && str_contains($public, 'waiting on Google')
    && !preg_match('/5[- ]?star|five-star|happy customers (go|are sent)/i', $public));
check('no card fields anywhere near the order form',
    !preg_match('/card_number|card-number|cvc|cvv|expiry|autocomplete="cc-/i', $form)
    && str_contains($form, 'No card details here, ever.')
    && str_contains($form, 'idempotency_key'));
$stale = [];
foreach (array_merge(glob($root . '/app/Views/*/*.php') ?: [], glob($root . '/app/Services/*.php') ?: [],
                     glob($root . '/app/Controllers/*.php') ?: []) as $file) {
    $body = (string)file_get_contents($file);
    foreach (["don't sell or ship", "doesn't sell or ship", "don't sell tags", 'None to buy',
              "We don't sell", "don\\'t sell tags"] as $claim) {
        if (str_contains($body, $claim)) $stale[] = basename($file) . ': ' . $claim;
    }
}
check('no copy anywhere still says we don\'t sell tags', $stale === []);
foreach ($stale as $s) echo "        still there: $s\n";
$comparison = \App\Services\ComparisonData::get('tapfive');
$hardwareRow = null;
foreach ($comparison['rows'] as $row) if ($row[0] === 'Hardware') $hardwareRow = $row;
check('TapFive comparison admits order requests without claiming we ship today',
    $hardwareRow !== null && str_contains($hardwareRow[1], 'order request')
    && str_contains($hardwareRow[2], 'shipped from stock')
    && str_contains(implode(' ', $comparison['they_win']), 'they win that today')
    && !preg_match('/we ship|shipped to you by us/i', $hardwareRow[1]));
check('routes, sitemap, nav and dashboard links all exist',
    str_contains($read('config/routes.php'), "'/review-kits'")
    && str_contains($read('config/routes.php'), "'/admin/review-kits/{id}/programming-sheet'")
    && str_contains($read('app/Controllers/HomeController.php'), "'review-kits'")
    && str_contains($read('app/Views/layouts/main.php'), '/review-kits')
    && substr_count($read('app/Views/layouts/app.php'), '/dashboard/review-kits') === 2
    && str_contains($read('app/Views/layouts/admin.php'), '/admin/review-kits')
    && str_contains($read('app/Views/dashboard/starter_kit.php'), '/dashboard/review-kits')
    && str_contains($read('app/Views/dashboard/review_materials.php'), '/dashboard/review-kits'));
check('owner-only ordering, admin auth and CSRF on every write',
    str_contains($read('app/Controllers/ReviewKitController.php'), 'Middleware::requireOwner()')
    && substr_count($read('app/Controllers/ReviewKitController.php'), 'Csrf::guard()') === 3
    && substr_count($read('app/Controllers/ReviewKitAdminController.php'), 'Csrf::guard()') === 3
    && str_contains($read('app/Controllers/ReviewKitAdminController.php'), "requireRole(['super_admin'])")
    && !isset(\App\Services\PlanAccessService::ROUTES['/dashboard/review-kits']));
$migration = $read('database/migrations/017_review_kit_orders.sql');
check('migration 017 is idempotent and can\'t overwrite Kalyani\'s prices',
    substr_count($migration, 'CREATE TABLE IF NOT EXISTS review_kit') === 4
    && str_contains($migration, 'INSERT IGNORE INTO review_kit_products')
    && !preg_match('/ON DUPLICATE KEY UPDATE|DROP TABLE|DELETE FROM/i', $migration)
    && str_contains($migration, 'price_confirmed TINYINT(1) NOT NULL DEFAULT 0')
    && str_contains($migration, 'uq_kit_order_idempotency')
    && str_contains($migration, 'shipping_cents INT UNSIGNED NULL'));
check('requests are never revenue in the admin summary',
    str_contains($read('app/Services/ReviewKitService.php'), "paid_at IS NOT NULL AND payment_status='paid'")
    && str_contains($read('app/Views/admin/review_kits.php'), "That's a pipeline, not revenue."));
[$subject, $body] = ReviewKitService::statusEmail(array_merge($confirmedOrder,
    ['status' => 'shipped', 'carrier' => 'USPS', 'tracking_number' => '9400', 'tracking_url' => null,
     'contact_email' => 'sam@example.com']), 'One box, everything in it.');
check('status emails say only what the status means, tracking included',
    str_contains($subject, 'shipped') && str_contains($body, '9400')
    && str_contains($body, 'One box, everything in it.'));
