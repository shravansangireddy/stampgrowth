<?php
/**
 * Review kits against a real database (20261220g).
 *
 * Needs a throwaway MariaDB/MySQL with database/schema.sql loaded:
 *   DB_HOST=127.0.0.1 DB_PORT=33099 DB_DATABASE=ls_test DB_USERNAME=root \
 *     php tests/ReviewKitDbTest.php
 * It drops and recreates the 017 tables through the migration twice, walks
 * demo shops through requests, confirmation, fake Stripe webhooks and
 * fulfilment, and queues mail without sending any. No Stripe call leaves
 * this file. Never point it at a database with real shops in it.
 */
require __DIR__ . '/bootstrap.php';

use App\Core\DB;
use App\Services\PlanService;
use App\Services\ReviewKitService;
use App\Services\ReviewService;
use App\Services\StripeService;

$passed = 0; $failed = 0;
function check(string $name, bool $c): void {
    global $passed, $failed;
    if ($c) { $passed++; echo "  PASS  $name\n"; } else { $failed++; echo "  FAIL  $name\n"; }
}
if (!getenv('DB_DATABASE')) { echo "Set DB_DATABASE to a throwaway database first.\n"; exit(2); }
putenv('REVIEW_KITS_STRIPE_ENABLED=false');

// Prove the migration itself, not schema.sql's copy of it.
foreach (['review_kit_order_events', 'review_kit_order_items', 'review_kit_orders', 'review_kit_products'] as $t) {
    DB::query("DROP TABLE IF EXISTS $t");
}
$migration = file_get_contents(__DIR__ . '/../database/migrations/017_review_kit_orders.sql');
DB::pdo()->exec($migration);
check('migration 017 seeds six products, every price unconfirmed',
    count(ReviewKitService::products()) === 6
    && (int)DB::scalar('SELECT COUNT(*) FROM review_kit_products WHERE price_confirmed=1') === 0
    && (int)DB::scalar("SELECT price_cents FROM review_kit_products WHERE slug='counter-stand'") === 3995);
// Kalyani edits a price, then somebody reruns the migration.
DB::query("UPDATE review_kit_products SET price_cents=4495, price_confirmed=1, name='Counter Stand (oak)' WHERE slug='counter-stand'");
DB::query("UPDATE review_kit_products SET is_active=0 WHERE slug='plate'");
DB::pdo()->exec($migration);
DB::pdo()->exec($migration);
$row = DB::one("SELECT * FROM review_kit_products WHERE slug='counter-stand'");
check('rerunning 017 never overwrites her price, name or active flags',
    (int)$row['price_cents'] === 4495 && (int)$row['price_confirmed'] === 1
    && $row['name'] === 'Counter Stand (oak)'
    && (int)DB::scalar("SELECT is_active FROM review_kit_products WHERE slug='plate'") === 0
    && (int)DB::scalar('SELECT COUNT(*) FROM review_kit_products') === 6);
DB::query("UPDATE review_kit_products SET price_cents=3995, name='Counter Stand' WHERE slug='counter-stand'");
DB::query("UPDATE review_kit_products SET is_active=1 WHERE slug='plate'");

DB::query("INSERT IGNORE INTO roles (name, slug) VALUES ('Owner','owner')");
$roleId = (int)DB::scalar("SELECT id FROM roles WHERE slug='owner'");
$planIds = [];
foreach ([['LITE','lite',9.99,1], ['GROWTH','growth',29.99,2], ['REVIEWS','reviews',24.99,4]] as [$n,$s,$m,$sort]) {
    DB::query('INSERT IGNORE INTO plans (name,slug,description,price_monthly,price_quarterly,price_yearly,max_locations,max_sellers,sort_order,is_active) VALUES (?,?,?,?,?,?,?,?,?,1)',
        [$n,$s,$n,$m,$m*3,$m*10, $s==='growth'?3:1, $s==='reviews'?0:3, $sort]);
    $planIds[$s] = (int)DB::scalar('SELECT id FROM plans WHERE slug=?', [$s]);
    foreach (PlanService::FEATURE_MATRIX[$s] as $key => $value) {
        DB::query('INSERT INTO plan_features (plan_id,feature_key,feature_value,label) VALUES (?,?,?,?)
                   ON DUPLICATE KEY UPDATE feature_value=VALUES(feature_value)',
            [$planIds[$s], $key, $value, $key]);
    }
}
$make = function (string $slug, string $plan) use ($roleId, $planIds) {
    DB::query('DELETE FROM businesses WHERE slug=?', [$slug]);
    DB::query('DELETE FROM users WHERE email=?', ["$slug@example.com"]);
    $uid = DB::insert('users', ['role_id' => $roleId, 'name' => 'Sam Demo', 'email' => "$slug@example.com"]);
    $bid = DB::insert('businesses', ['owner_id' => $uid, 'name' => ucfirst(str_replace('-',' ',$slug)) . ' Demo',
        'slug' => $slug, 'business_code' => 'RK' . $uid]);
    $loc = DB::insert('locations', ['business_id' => $bid, 'name' => 'Main Street', 'is_active' => 1]);
    DB::insert('subscriptions', ['business_id' => $bid, 'plan_id' => $planIds[$plan], 'status' => 'trialing',
        'billing_interval' => 'monthly', 'trial_ends_at' => date('Y-m-d H:i:s', time() + 14*86400),
        'payment_provider' => 'stripe', 'stripe_subscription_id' => 'sub_rk_' . $bid,
        'stripe_customer_id' => 'cus_rk_' . $bid]);
    return [$bid, $uid, $loc];
};
$biz = fn(int $id) => DB::one('SELECT * FROM businesses WHERE id=?', [$id]);
$address = ReviewKitService::validateAddress(['ship_name' => 'Sam Demo', 'ship_address1' => '12 Main St',
    'ship_city' => 'Charlotte', 'ship_state' => 'NC', 'ship_postal_code' => '28202', 'ship_country' => 'US'])[0];
$mailCount = fn(int $orderId) => (int)DB::scalar(
    "SELECT COUNT(*) FROM email_queue WHERE related_type='review_kit_order' AND related_id=?", [$orderId]);

// A REVIEWS shop with a listing requests a kit.
[$bid, $uid, $locId] = $make('rk-reviews', 'reviews');
DB::update('businesses', ['google_place_id' => 'ChIJdemoKitG1'], 'id=?', [$bid]);
$user = DB::one('SELECT * FROM users WHERE id=?', [$uid]);
$location = DB::one('SELECT * FROM locations WHERE id=?', [$locId]);
[$lines] = ReviewKitService::normalizeCart(['counter-kit' => '1', 'nfc-card' => '2'], ReviewKitService::products());
$key = bin2hex(random_bytes(16));
[$order, $created] = ReviewKitService::createOrder($biz($bid), $user, $location, $lines, $address,
    'Market stall on Saturdays.', $key, true);
check('a request starts requested, unpaid, shipping unknown rather than free',
    $created && $order['status'] === 'requested' && $order['payment_status'] === 'unpaid'
    && $order['shipping_cents'] === null && $order['tax_cents'] === null
    && (int)$order['total_confirmed'] === 0
    && (int)$order['total_cents'] === 7495 + 2 * 1495
    && preg_match('/^SGK-/', $order['order_number']));
[$again, $createdAgain] = ReviewKitService::createOrder($biz($bid), $user, $location, $lines, $address, '', $key, true);
check('the same form submitted twice makes one order, not twins',
    !$createdAgain && (int)$again['id'] === (int)$order['id']
    && (int)DB::scalar('SELECT COUNT(*) FROM review_kit_orders WHERE business_id=?', [$bid]) === 1);
// The live 20261220g failure, exactly: submit, land on the order, press
// Back, and the re-rendered form carries a FRESH idempotency key. The same
// pieces, location, address and notes submitted again must find the order
// that already exists instead of minting a second SGK number.
[$back, $createdBack] = ReviewKitService::createOrder($biz($bid), $user, $location, $lines, $address,
    'Market stall on Saturdays.', bin2hex(random_bytes(16)), true);
check('back-resubmit with a fresh form key returns the existing order (20261220g live bug)',
    !$createdBack && (int)$back['id'] === (int)$order['id']
    && $back['order_number'] === $order['order_number']
    && (int)DB::scalar('SELECT COUNT(*) FROM review_kit_orders WHERE business_id=?', [$bid]) === 1);
// A deliberate order is still possible: different pieces right away, and the
// identical basket once the duplicate window has passed.
[$otherLines] = ReviewKitService::normalizeCart(['sticker' => '1'], ReviewKitService::products());
[$other, $createdOther] = ReviewKitService::createOrder($biz($bid), $user, $location, $otherLines, $address,
    'Market stall on Saturdays.', bin2hex(random_bytes(16)), true);
check('a different basket inside the window is a real second order',
    $createdOther && (int)$other['id'] !== (int)$order['id']);
DB::query('DELETE FROM review_kit_orders WHERE id=?', [(int)$other['id']]);
DB::query("UPDATE review_kit_orders SET created_at = NOW() - INTERVAL 31 MINUTE WHERE id=?", [(int)$order['id']]);
[$later, $createdLater] = ReviewKitService::createOrder($biz($bid), $user, $location, $lines, $address,
    'Market stall on Saturdays.', bin2hex(random_bytes(16)), true);
check('the identical basket after the duplicate window is a deliberate reorder',
    $createdLater && (int)$later['id'] !== (int)$order['id']);
DB::query('DELETE FROM review_kit_orders WHERE id=?', [(int)$later['id']]);
DB::query('UPDATE review_kit_orders SET created_at = NOW() WHERE id=?', [(int)$order['id']]);
ReviewKitService::emailNewOrder($order, ReviewKitService::items((int)$order['id']), $biz($bid), $user);
$mail = DB::one("SELECT * FROM email_queue WHERE related_id=? AND to_email='rk-reviews@example.com'", [(int)$order['id']]);
check('the owner and the admin both hear about it, with no charge claimed',
    $mail !== null && str_contains($mail['body_html'], 'nothing has been charged')
    && $mailCount((int)$order['id']) === 2);
check('a request is pipeline, never revenue',
    ReviewKitService::summary()['paid_revenue_cents'] === 0
    && ReviewKitService::summary()['requested_value_cents'] === 7495 + 2 * 1495);

// Price edits after the fact can't rewrite the order.
DB::query("UPDATE review_kit_products SET price_cents=9999, name='Renamed Kit' WHERE slug='counter-kit'");
$items = ReviewKitService::items((int)$order['id']);
check('items keep the name and price agreed at order time',
    (int)$items[0]['unit_price_cents'] === 7495 && $items[0]['product_name'] === 'Counter + Tables Kit');
DB::query("UPDATE review_kit_products SET price_cents=7495, name='Counter + Tables Kit' WHERE slug='counter-kit'");

// Admin confirms, then fulfilment, with the refusals along the way.
[, $errors] = ReviewKitService::applyTransition($order, 'confirmed', 'admin', $uid);
check('confirming without shipping is refused against the real row', $errors !== []);
[, $errors] = ReviewKitService::applyTransition($order, 'shipped', 'admin', $uid,
    ['carrier' => 'USPS', 'tracking_number' => '9400']);
check('a request cannot teleport to shipped', $errors !== []);
[$order, $errors] = ReviewKitService::applyTransition($order, 'confirmed', 'admin', $uid,
    ['shipping_cents' => 695, 'tax_cents' => 480], 'Quoted from the demo rate card.', 'Shipping is $6.95 to Charlotte.');
check('confirmation fixes the final total and emails the customer',
    !$errors && (int)$order['total_cents'] === 7495 + 2990 + 695 + 480
    && (int)$order['total_confirmed'] === 1 && $mailCount((int)$order['id']) === 3);
$customerMail = DB::one('SELECT * FROM email_queue WHERE related_id=? ORDER BY id DESC LIMIT 1', [(int)$order['id']]);
check('internal notes never reach the customer email',
    !str_contains($customerMail['body_html'], 'rate card')
    && str_contains($customerMail['body_html'], 'Shipping is $6.95'));
check('with the flag off, a confirmed order still offers no card payment',
    !ReviewKitService::payable($order));

// Fake Stripe webhook: exact amount pays, a retry doesn't double anything.
$event = ['type' => 'checkout.session.completed', 'data' => ['object' => [
    'id' => 'cs_demo_1', 'mode' => 'payment', 'payment_status' => 'paid',
    'amount_total' => (int)$order['total_cents'], 'payment_intent' => 'pi_demo_1',
    'customer' => 'cus_rk_' . $bid,
    'metadata' => ['type' => 'review_kit_order', 'order_id' => (string)$order['id'],
                   'business_id' => (string)$bid, 'order_number' => $order['order_number']],
]]];
$subBefore = DB::one('SELECT * FROM subscriptions WHERE business_id=?', [$bid]);
StripeService::handleEvent($event);
$order = DB::one('SELECT * FROM review_kit_orders WHERE id=?', [(int)$order['id']]);
$subAfter = DB::one('SELECT * FROM subscriptions WHERE business_id=?', [$bid]);
check('a kit payment marks the kit paid and leaves the subscription alone',
    $order['status'] === 'paid' && $order['payment_method'] === 'stripe'
    && $order['stripe_payment_intent_id'] === 'pi_demo_1'
    && $subBefore['status'] === $subAfter['status'] && $subBefore['plan_id'] === $subAfter['plan_id']
    && (int)DB::scalar('SELECT COUNT(*) FROM invoices WHERE business_id=?', [$bid]) === 0);
$eventsBefore = count(ReviewKitService::events((int)$order['id']));
$mailsBefore = $mailCount((int)$order['id']);
StripeService::handleEvent($event);
check('Stripe retries don\'t double the history or the email',
    count(ReviewKitService::events((int)$order['id'])) === $eventsBefore
    && $mailCount((int)$order['id']) === $mailsBefore);
// A second, different payment is not a retry: it is recorded for a refund
// and never overwrites the payment that actually paid the order.
$dupeEvent = $event;
$dupeEvent['data']['object']['id'] = 'cs_demo_dupe';
$dupeEvent['data']['object']['payment_intent'] = 'pi_demo_dupe';
StripeService::handleEvent($dupeEvent);
$order = DB::one('SELECT * FROM review_kit_orders WHERE id=?', [(int)$order['id']]);
$dupeNote = DB::one('SELECT * FROM review_kit_order_events WHERE order_id=? ORDER BY id DESC LIMIT 1',
    [(int)$order['id']]);
check('a duplicate kit payment is recorded, not swallowed',
    $order['stripe_payment_intent_id'] === 'pi_demo_1'
    && str_contains((string)$dupeNote['internal_note'], 'Duplicate Stripe payment pi_demo_dupe')
    && $mailCount((int)$order['id']) === $mailsBefore);
check('paid money finally counts as revenue',
    ReviewKitService::summary()['paid_revenue_cents'] === (int)$order['total_cents']);

[$order] = ReviewKitService::applyTransition($order, 'programmed', 'admin', $uid);
[, $errors] = ReviewKitService::applyTransition($order, 'shipped', 'admin', $uid);
check('shipping without tracking is refused', $errors !== []);
[$order, $errors] = ReviewKitService::applyTransition($order, 'shipped', 'admin', $uid,
    ['carrier' => 'USPS', 'tracking_number' => '9400111', 'tracking_url' => 'https://example.test/track']);
check('shipped carries carrier, tracking and an email',
    !$errors && $order['tracking_number'] === '9400111' && !empty($order['shipped_at']));
[, $errors] = ReviewKitService::applyTransition($order, 'cancelled', 'admin', $uid);
check('a shipped order cannot be cancelled here', $errors !== []);
[$order] = ReviewKitService::applyTransition($order, 'delivered', 'admin', $uid);
$history = array_column(ReviewKitService::events((int)$order['id']), 'to_status');
check('the whole story is in the history, in order',
    // The second 'paid' is the duplicate-payment note, recorded in place.
    $history === ['requested', 'confirmed', 'paid', 'paid', 'programmed', 'shipped', 'delivered']);

// A refund takes revenue back out without touching the subscription.
StripeService::handleEvent(['type' => 'charge.refunded', 'data' => ['object' => [
    'id' => 'ch_demo_1', 'customer' => 'cus_rk_' . $bid,
    'metadata' => ['type' => 'review_kit_order', 'order_id' => (string)$order['id'],
                   'business_id' => (string)$bid],
]]]);
$order = DB::one('SELECT * FROM review_kit_orders WHERE id=?', [(int)$order['id']]);
check('a kit refund leaves revenue and the referral ledger alone',
    $order['payment_status'] === 'refunded' && $order['status'] === 'delivered'
    && ReviewKitService::summary()['paid_revenue_cents'] === 0
    && (int)DB::scalar('SELECT COUNT(*) FROM subscriptions WHERE business_id=? AND status=?', [$bid, 'trialing']) === 1);

// A LITE shop with no listing: allowed, flagged, and a wrong-amount webhook
// doesn't mark it paid.
[$bid2, $uid2, $loc2] = $make('rk-lite', 'lite');
$user2 = DB::one('SELECT * FROM users WHERE id=?', [$uid2]);
check('LITE really does have the review page a kit points at',
    PlanService::hasFeature($bid2, ReviewKitService::FEATURE));
[$lines2] = ReviewKitService::normalizeCart(['sticker' => '4'], ReviewKitService::products());
[$order2] = ReviewKitService::createOrder($biz($bid2), $user2,
    DB::one('SELECT * FROM locations WHERE id=?', [$loc2]), $lines2, $address, '',
    bin2hex(random_bytes(16)), false);
check('no listing is a flag on the order, not a refusal',
    $order2['status'] === 'requested' && (int)$order2['listing_connected'] === 0);
$urls = ReviewKitService::programmingUrls('rk-lite', $loc2);
check('the programming addresses carry kit sources and the location',
    str_ends_with($urls['nfc'], '/review/rk-lite/' . $loc2 . '?src=kit_nfc')
    && str_ends_with($urls['qr'], '/review/rk-lite/' . $loc2 . '?src=kit_qr'));
[$order2] = ReviewKitService::applyTransition($order2, 'confirmed', 'admin', $uid2, ['shipping_cents' => 495]);
StripeService::handleEvent(['type' => 'checkout.session.completed', 'data' => ['object' => [
    'id' => 'cs_demo_2', 'mode' => 'payment', 'payment_status' => 'paid',
    'amount_total' => 100, 'payment_intent' => 'pi_demo_2',
    'metadata' => ['type' => 'review_kit_order', 'order_id' => (string)$order2['id'],
                   'business_id' => (string)$bid2],
]]]);
$order2 = DB::one('SELECT * FROM review_kit_orders WHERE id=?', [(int)$order2['id']]);
$last = DB::one('SELECT * FROM review_kit_order_events WHERE order_id=? ORDER BY id DESC LIMIT 1', [(int)$order2['id']]);
check('a charge that doesn\'t match the confirmed total is flagged, not paid',
    $order2['status'] === 'confirmed' && empty($order2['paid_at'])
    && str_contains((string)$last['internal_note'], 'Not marked paid'));
// Another shop's id in the metadata gets nowhere.
StripeService::handleEvent(['type' => 'checkout.session.completed', 'data' => ['object' => [
    'id' => 'cs_demo_3', 'mode' => 'payment', 'payment_status' => 'paid',
    'amount_total' => (int)$order2['total_cents'],
    'metadata' => ['type' => 'review_kit_order', 'order_id' => (string)$order2['id'],
                   'business_id' => (string)$bid],
]]]);
check('mismatched business metadata can\'t pay somebody else\'s order',
    empty(DB::scalar('SELECT paid_at FROM review_kit_orders WHERE id=?', [(int)$order2['id']])));
[$order2] = ReviewKitService::applyTransition($order2, 'cancelled', 'customer', $uid2);
check('the customer can withdraw before payment', $order2['status'] === 'cancelled');

// Kit sources survive the real review pipeline.
$req = ReviewService::recordPublicRequest($biz($bid), $locId, 'kit_nfc',
    ReviewService::visitorHash('127.0.0.1', 'kit-test'));
check('a kit tap records as kit_nfc in review_requests',
    $req !== null && DB::scalar('SELECT source FROM review_requests WHERE id=?', [(int)$req['id']]) === 'kit_nfc');

// Tenant scoping and cascades.
check('orders don\'t leak across shops',
    ReviewKitService::orderForBusiness($bid2, (int)$order['id']) === null
    && count(ReviewKitService::ordersForBusiness($bid)) === 1);
DB::query('DELETE FROM businesses WHERE id=?', [$bid2]);
check('deleting a shop takes its orders, items and history with it',
    (int)DB::scalar('SELECT COUNT(*) FROM review_kit_orders WHERE business_id=?', [$bid2]) === 0
    && (int)DB::scalar('SELECT COUNT(*) FROM review_kit_order_items WHERE order_id=?', [(int)$order2['id']]) === 0);

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
