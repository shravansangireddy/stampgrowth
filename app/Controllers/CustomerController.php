<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\Env;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\LoyaltyService;
use App\Services\PlanService;
use App\Services\PushService;
use App\Services\QrService;
use App\Services\WalletPassService;
use App\Services\GeofenceService;
use App\Services\ReferralService;
use App\Services\TierService;
use App\Services\ReviewService;
use App\Services\PlanAccessService;

/** Customer experience: public business page + mobile-first PWA wallet. */
class CustomerController
{
    /** Public business page /b/{slug}: join button, card preview, map. */
    public function businessPage(array $params): void
    {
        $biz = DB::one("SELECT * FROM businesses WHERE slug=? AND status='active'", [$params['slug']]);
        if (!$biz) { http_response_code(404); View::render('errors/404', ['title' => 'Business not found']); return; }
        // A reviews-only shop's public page is its review page. Sending
        // people there beats showing them a card they cannot join.
        if (!PlanService::hasLoyalty((int)$biz['id'])) redirect('/review/' . $biz['slug']);
        if (!empty($_GET['ref'])) $_SESSION['customer_ref_code'] = strtoupper((string)$_GET['ref']);
        $program = LoyaltyService::program((int)$biz['id']);
        $locations = DB::all('SELECT * FROM locations WHERE business_id=? AND is_active=1', [(int)$biz['id']]);
        $customer = Auth::customer();
        $joined = false; $card = null;
        if ($customer) {
            $joined = (bool)DB::one('SELECT id FROM business_customers WHERE business_id=? AND customer_id=?', [(int)$biz['id'], (int)$customer['id']]);
            if ($joined && $program) {
                $card = DB::one("SELECT * FROM cards WHERE business_id=? AND customer_id=? AND program_id=? AND status='active' ORDER BY id DESC LIMIT 1",
                    [(int)$biz['id'], (int)$customer['id'], (int)$program['id']]);
            }
        }
        View::render('customer/business', [
            'title' => $biz['name'] . ' — Loyalty card',
            'metaDescription' => 'Join the ' . $biz['name'] . ' loyalty program. Collect stamps on your phone, no app download.',
            'business' => $biz, 'program' => $program, 'locations' => $locations,
            'joined' => $joined, 'card' => $card, 'customer' => $customer,
            'design' => \App\Services\CardDesignService::design($biz),
            'mapsFeature' => PlanService::hasFeature((int)$biz['id'], 'google_maps'),
            'viewerRunsShop' => PlanAccessService::viewerRunsShop($biz),
        ]);
    }

    /** Join a business program (creates customer account if needed). */
    public function join(array $params): void
    {
        Csrf::guard();
        $biz = DB::one("SELECT * FROM businesses WHERE slug=? AND status='active'", [$params['slug']]);
        if (!$biz) { Middleware::notFound('Business not found.'); return; }
        PlanAccessService::guardPublicLoyalty($biz, 403);
        $customer = Auth::customer();
        if (!$customer) {
            $name = trim((string)input('name'));
            $email = strtolower(trim((string)input('email')));
            $phone = trim((string)input('phone'));
            if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
                flash('danger', 'Please enter your name and a valid email to join.');
                redirect('/b/' . $biz['slug']);
            }
            if (!input('consent')) {
                flash('danger', 'Please tick the consent box so we can send your stamp notifications.');
                redirect('/b/' . $biz['slug']);
            }
            $auth = new AuthController();
            $customer = $auth->loginCustomer($email, $name);
            DB::update('customers', [
                'name' => $name,
                'phone' => $phone ?: $customer['phone'],
                'birthday' => input('birthday') ?: $customer['birthday'],
                'consent' => 1,
            ], 'id=?', [(int)$customer['id']]);
            $customer = DB::one('SELECT * FROM customers WHERE id=?', [(int)$customer['id']]);
        }
        LoyaltyService::ensureMembership((int)$biz['id'], (int)$customer['id']);
        if (!empty($_SESSION['customer_ref_code'])) {
            ReferralService::attributeCustomerJoin((int)$biz['id'], (int)$customer['id'], $_SESSION['customer_ref_code']);
            unset($_SESSION['customer_ref_code']);
        }
        // "Joined after visiting the review page", when this session did.
        // The service checks the membership really began after the visit,
        // so an existing regular isn't counted as a new join.
        ReviewService::attributeJoin((int)$biz['id'], (int)$customer['id']);
        flash('success', 'You joined ' . $biz['name'] . '! Show your QR code at the counter to collect stamps.');
        redirect('/wallet');
    }

    /** Wallet: all cards, progress, rewards, history. */
    public function wallet(): void
    {
        Middleware::requireRole(['customer', 'owner', 'staff']);
        $customer = Auth::customer();
        if (!$customer) {
            flash('warning', 'Log in with your email to see your cards.');
            redirect('/customer/login');
        }
        $cards = DB::all(
            "SELECT ca.*, b.name AS business_name, b.slug AS business_slug, b.primary_color, b.secondary_color, b.logo_path,
                    b.card_template, b.card_bg_color, b.card_stamp_color, b.card_reward_color, b.card_text_color,
                    b.card_stamp_icon, b.card_reward_icon, b.card_header_image,
                    p.name AS program_name, p.type, p.stamps_required, p.points_required, p.reward_description
             FROM cards ca
             JOIN businesses b ON b.id=ca.business_id
             JOIN loyalty_programs p ON p.id=ca.program_id
             WHERE ca.customer_id=? AND ca.status='active'
             ORDER BY b.name",
            [(int)$customer['id']]
        );
        $allMemberships = DB::all(
            'SELECT b.* FROM business_customers bc JOIN businesses b ON b.id=bc.business_id WHERE bc.customer_id=? ORDER BY b.name',
            [(int)$customer['id']]
        );
        // Shops that moved to REVIEWS keep this customer's card and stamps,
        // paused (20261220e). Showing a card that cannot be stamped or
        // redeemed would be worse than saying so, so those shops leave the
        // card list and appear by name in a notice with their review page.
        // Their own data export still contains everything.
        $memberships = [];
        $pausedShops = [];
        foreach ($allMemberships as $shop) {
            if (PlanService::hasLoyalty((int)$shop['id'])) $memberships[] = $shop;
            else $pausedShops[] = $shop;
        }
        $liveIds = array_map(fn($b) => (int)$b['id'], $memberships);
        $cards = array_values(array_filter($cards, fn($card) => in_array((int)$card['business_id'], $liveIds, true)));
        // Ensure a card exists for every membership's primary program.
        $cardBusinessIds = array_map(fn($c) => (int)$c['business_id'], $cards);
        foreach ($memberships as $biz) {
            if (!in_array((int)$biz['id'], $cardBusinessIds, true)) {
                $program = LoyaltyService::program((int)$biz['id']);
                if ($program) LoyaltyService::activeCard((int)$biz['id'], (int)$customer['id'], $program);
            }
        }
        if (count($memberships) !== count($cards)) {
            $cards = DB::all(
                "SELECT ca.*, b.name AS business_name, b.slug AS business_slug, b.primary_color, b.secondary_color, b.logo_path,
                    b.card_template, b.card_bg_color, b.card_stamp_color, b.card_reward_color, b.card_text_color,
                    b.card_stamp_icon, b.card_reward_icon, b.card_header_image,
                        p.name AS program_name, p.type, p.stamps_required, p.points_required, p.reward_description
                 FROM cards ca JOIN businesses b ON b.id=ca.business_id JOIN loyalty_programs p ON p.id=ca.program_id
                 WHERE ca.customer_id=? AND ca.status='active' ORDER BY b.name",
                [(int)$customer['id']]
            );
        }
        $rewards = array_values(array_filter(DB::all(
            "SELECT r.*, b.name AS business_name FROM rewards r JOIN businesses b ON b.id=r.business_id
             WHERE r.customer_id=? AND r.status='available' ORDER BY r.expires_at",
            [(int)$customer['id']]
        ), fn($r) => in_array((int)$r['business_id'], $liveIds, true)));
        $history = array_values(array_filter(DB::all(
            'SELECT s.*, b.name AS business_name FROM stamps s JOIN businesses b ON b.id=s.business_id
             WHERE s.customer_id=? AND s.is_undone=0 ORDER BY s.id DESC LIMIT 30',
            [(int)$customer['id']]
        ), fn($s) => in_array((int)$s['business_id'], $liveIds, true)));
        $notifications = DB::all('SELECT * FROM notifications WHERE customer_id=? ORDER BY id DESC LIMIT 10', [(int)$customer['id']]);
        $customer['referral_code'] = ReferralService::ensureCustomerCode($customer);
        $membershipById = [];
        foreach ($memberships as $biz) $membershipById[(int)$biz['id']] = $biz;
        foreach ($cards as &$card) {
            // The quiet, permanent review link on each card. It's separate
            // from the dismissible ask above and only appears when the shop
            // really has a Google listing, so it never leads to a dead end.
            $card['review_url'] = null;
            try {
                $bizRow = $membershipById[(int)$card['business_id']] ?? null;
                if ($bizRow && ReviewService::hasListing($bizRow)) {
                    $card['review_url'] = '/review/' . $card['business_slug'] . '?src=wallet';
                }
            } catch (\Throwable $e) { $card['review_url'] = null; }
            $card['tier_progress'] = TierService::refresh((int)$card['business_id'], (int)$customer['id']);
            $card['share_url'] = app_url('b/' . $card['business_slug'] . '?ref=' . $customer['referral_code']);
            $card['referrals_rewarded'] = 0;
            try {
                $card['referrals_rewarded'] = (int)DB::scalar(
                    "SELECT COUNT(*) FROM customer_referrals WHERE business_id=? AND referrer_customer_id=? AND status='rewarded'",
                    [(int)$card['business_id'], (int)$customer['id']]
                );
            } catch (\Throwable $e) {}
        }
        unset($card);
        // Pending Google review asks (same ask for everyone, dismissible).
        $reviewPrompts = [];
        try {
            $reviewPrompts = ReviewService::pendingForCustomer((int)$customer['id']);
            if ($reviewPrompts) {
                ReviewService::markShown(array_map(fn($r) => (int)$r['id'], $reviewPrompts));
            }
        } catch (\Throwable $e) { $reviewPrompts = []; /* pre-migration */ }
        // Signed QR the staff can scan (60-second expiry, auto-refreshes in JS).
        $qrToken = QrService::signedToken(['type' => 'customer', 'customer_id' => (int)$customer['id']], 60);
        View::render('customer/wallet', [
            'title' => 'My loyalty cards',
            'customer' => $customer, 'cards' => $cards, 'rewards' => $rewards,
            'history' => $history, 'notifications' => $notifications,
            'qrToken' => $qrToken, 'reviewPrompts' => $reviewPrompts, 'pausedShops' => $pausedShops,
            'vapidPublicKey' => Env::get('VAPID_PUBLIC_KEY', ''),
        ], 'layouts/wallet');
    }

    /** Dismiss a wallet review ask; the cooldown keeps us from nagging. */
    public function reviewDismiss(): void
    {
        Csrf::guard();
        $customer = Auth::customer();
        if (!$customer) redirect('/customer/login');
        $dismissed = false;
        try { $dismissed = ReviewService::dismiss(trim((string)input('token')), (int)$customer['id']); }
        catch (\Throwable $e) { $dismissed = false; }
        if ($dismissed) flash('info', 'No problem — thanks for visiting. We will not ask again for a while.');
        redirect('/wallet');
    }

    /** Fresh signed QR token for the wallet (AJAX refresh every 50s). */
    public function qrToken(): void
    {
        $customer = Auth::customer();
        if (!$customer) json_response(['error' => 'Not logged in'], 401);
        json_response(['token' => QrService::signedToken(['type' => 'customer', 'customer_id' => (int)$customer['id']], 60)]);
    }

    /** Landing page after scanning a rotating location QR. */
    public function collect(): void
    {
        $token = (string)input('token');
        $payload = QrService::verifyToken($token);
        if (!$payload || ($payload['type'] ?? '') !== 'location') {
            flash('danger', 'That QR code has expired. Please scan the fresh code at the counter.');
            redirect(Auth::customer() ? '/wallet' : '/customer/login');
        }
        $biz = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$payload['business_id']]);
        if ($biz) PlanAccessService::guardPublicLoyalty($biz);
        $location = DB::one('SELECT * FROM locations WHERE id=?', [(int)$payload['location_id']]);
        if (!Auth::customer()) {
            flash('warning', 'Log in first, then scan the counter QR again to collect your stamp.');
            redirect('/customer/login');
        }
        View::render('customer/collect', [
            'title' => 'Collect your stamp', 'business' => $biz, 'location' => $location, 'token' => $token,
        ], 'layouts/wallet');
    }

    /** Web-push subscription from the PWA service worker. */
    public function pushSubscribe(): void
    {
        $customer = Auth::customer();
        if (!$customer) json_response(['error' => 'Not logged in'], 401);
        $data = json_decode(file_get_contents('php://input'), true) ?: $_POST;
        $endpoint = $data['endpoint'] ?? '';
        if (!$endpoint) json_response(['error' => 'Missing endpoint'], 422);
        $existing = DB::one('SELECT id FROM push_subscriptions WHERE endpoint=?', [$endpoint]);
        $row = [
            'customer_id' => (int)$customer['id'],
            'user_id' => (int)Auth::user()['id'],
            'endpoint' => $endpoint,
            'p256dh' => $data['keys']['p256dh'] ?? null,
            'auth' => $data['keys']['auth'] ?? null,
        ];
        if ($existing) DB::update('push_subscriptions', $row, 'id=?', [(int)$existing['id']]);
        else DB::insert('push_subscriptions', $row);
        json_response(['ok' => true]);
    }

    /**
     * "Send me a test notification" in /wallet. Sends only to the logged-in
     * customer's own StampGrowth wallet (PWA) subscriptions — the customer
     * id comes from the session, never from the request — and reports
     * exactly what happened instead of a blanket "sent".
     */
    public function pushTest(): void
    {
        Csrf::guard();
        $customer = Auth::customer();
        if (!$customer) json_response(['ok' => false, 'status' => 'not_logged_in', 'message' => 'Please log in again, then try the test.'], 401);
        $cid = (int)$customer['id'];
        $recent = PushService::recentCount('wallet_test', 1, $cid);
        if (PushService::rateLimited($recent, PushService::TEST_LIMIT_PER_HOUR)) {
            json_response(['ok' => false, 'status' => 'rate_limited', 'sent' => 0,
                'message' => 'That is ' . PushService::TEST_LIMIT_PER_HOUR . ' tests in an hour — please wait a bit before sending another.'], 429);
        }
        $result = PushService::sendDirect($cid, null, 'wallet_test',
            'StampGrowth test notification 🔔',
            'It works — this is how "1 stamp to your reward" will look. Tap to open your wallet.',
            '/wallet');
        AuditService::log('customer.push_test', null, 'customer', $cid, $result);
        $devices = $result['devices'];
        $sent = $result['sent'];
        [$code, $message] = match ($result['status']) {
            'sent' => [200, 'Sent to ' . $sent . ' device' . ($sent === 1 ? '' : 's') . ' — check your lock screen. If this phone was unlocked, it may have appeared as a banner instead.'],
            'partial' => [200, 'Sent to ' . $sent . ' of ' . $devices . ' devices. The others did not accept it, usually because that browser subscription expired.'],
            'no_subscription' => [409, 'No device is subscribed on this account yet. Tap "Enable lock-screen notifications" on this phone first — on iPhone, open StampGrowth from your home screen and enable it there.'],
            'no_consent' => [403, 'Notifications are turned off for your account because you unsubscribed, so we did not send anything. You can turn them back on in the Privacy section below.'],
            'not_configured' => [503, 'Push is not configured on the server right now, so nothing was sent. Email updates still work.'],
            'customer_not_found' => [404, 'We could not find your customer account. Please log in again.'],
            default => [502, 'Your device is subscribed, but the push service did not accept the test. The message is in your wallet notifications; try re-enabling notifications on this phone.'],
        };
        json_response(['ok' => $sent > 0, 'status' => $result['status'], 'sent' => $sent, 'devices' => $devices, 'message' => $message], $code);
    }

    /** Customer's own re-opt-in after unsubscribing (only they can do this). */
    public function notificationsConsent(): void
    {
        Csrf::guard();
        $customer = Auth::customer();
        if (!$customer) redirect('/customer/login');
        DB::update('customers', ['consent' => input('consent') ? 1 : 0], 'id=?', [(int)$customer['id']]);
        AuditService::log(input('consent') ? 'customer.resubscribed' : 'customer.unsubscribed', null, 'customer', (int)$customer['id']);
        flash('success', input('consent')
            ? 'Notifications are back on. Enable them on this device above, then send yourself a test.'
            : 'Notifications are off.');
        redirect('/wallet');
    }

    public function notificationsJson(): void
    {
        $customer = Auth::customer();
        if (!$customer) json_response(['error' => 'Not logged in'], 401);
        $rows = DB::all('SELECT * FROM notifications WHERE customer_id=? ORDER BY id DESC LIMIT 10', [(int)$customer['id']]);
        DB::query('UPDATE notifications SET is_read=1 WHERE customer_id=?', [(int)$customer['id']]);
        json_response(['notifications' => $rows]);
    }

    /** Nearby-customer notification check (PREMIUM geofence via browser geolocation). */
    public function nearby(): void
    {
        $customer = Auth::customer();
        if (!$customer) json_response(['error' => 'Not logged in'], 401);
        $lat = (float)input('lat'); $lng = (float)input('lng');
        $nearby = [];
        $memberships = DB::all('SELECT business_id FROM business_customers WHERE customer_id=?', [(int)$customer['id']]);
        foreach ($memberships as $m) {
            $bid = (int)$m['business_id'];
            if (!PlanService::hasFeature($bid, 'geofence')) continue;
            $bizRow = DB::one('SELECT * FROM businesses WHERE id=?', [$bid]);
            $settings = GeofenceService::settings($bid);
            $radiusKm = $settings ? (int)$settings['radius_m'] / 1000 : 0.5;
            $locations = DB::all('SELECT l.*, b.name AS business_name FROM locations l JOIN businesses b ON b.id=l.business_id WHERE l.business_id=? AND l.lat IS NOT NULL AND l.lng IS NOT NULL AND l.is_active=1', [$bid]);
            foreach ($locations as $loc) {
                $distance = self::haversineKm($lat, $lng, (float)$loc['lat'], (float)$loc['lng']);
                if ($distance <= $radiusKm) {
                    $result = GeofenceService::maybePush($bizRow, $customer, $loc, $distance);
                    $nearby[] = [
                        'business' => $loc['business_name'],
                        'location' => $loc['name'],
                        'distance_km' => round($distance, 2),
                        'push_sent' => $result['allowed'],
                        'push_reason' => $result['reason'],
                        'message' => 'You are near ' . $loc['business_name'] . ' — pop in and collect a stamp!',
                    ];
                }
            }
        }
        json_response(['nearby' => $nearby]);
    }

    public static function haversineKm(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $earth = 6371;
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);
        $a = sin($dLat / 2) ** 2 + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;
        return $earth * 2 * atan2(sqrt($a), sqrt(1 - $a));
    }

    public function unsubscribe(array $params): void
    {
        $customer = DB::one('SELECT * FROM customers WHERE unsubscribe_token=?', [$params['token']]);
        if ($customer) {
            DB::update('customers', ['consent' => 0], 'id=?', [(int)$customer['id']]);
            AuditService::log('customer.unsubscribed', null, 'customer', (int)$customer['id']);
        }
        View::render('customer/unsubscribed', ['title' => 'Unsubscribed']);
    }

    /** GDPR/CCPA: export my data as JSON. */
    public function exportData(): void
    {
        $customer = Auth::customer();
        if (!$customer) redirect('/customer/login');
        $cid = (int)$customer['id'];
        $data = [
            'profile' => $customer,
            'memberships' => DB::all('SELECT bc.*, b.name AS business FROM business_customers bc JOIN businesses b ON b.id=bc.business_id WHERE bc.customer_id=?', [$cid]),
            'cards' => DB::all('SELECT * FROM cards WHERE customer_id=?', [$cid]),
            'stamps' => DB::all('SELECT * FROM stamps WHERE customer_id=?', [$cid]),
            'rewards' => DB::all('SELECT * FROM rewards WHERE customer_id=?', [$cid]),
            'redemptions' => DB::all('SELECT * FROM redemptions WHERE customer_id=?', [$cid]),
            'notifications' => DB::all('SELECT * FROM notifications WHERE customer_id=?', [$cid]),
        ];
        header('Content-Type: application/json');
        header('Content-Disposition: attachment; filename="my-loyaltystamp-data.json"');
        echo json_encode($data, JSON_PRETTY_PRINT);
        exit;
    }

    /** GDPR/CCPA: delete my data. */
    public function deleteData(): void
    {
        Csrf::guard();
        $customer = Auth::customer();
        if (!$customer) redirect('/customer/login');
        $cid = (int)$customer['id'];
        $userId = $customer['user_id'] ? (int)$customer['user_id'] : null;
        DB::transaction(function () use ($cid, $userId) {
            // FK cascades remove cards/stamps/rewards/memberships/notifications.
            DB::query('DELETE FROM customers WHERE id=?', [$cid]);
            if ($userId) DB::query('DELETE FROM users WHERE id=?', [$userId]);
        });
        AuditService::log('customer.deleted_data', null, 'customer', $cid);
        Auth::logout();
        flash('success', 'Your data has been deleted.');
        redirect('/');
    }

    /** Customer opt-in/out for nearby (geofenced) notifications. */
    public function geofenceConsent(): void
    {
        Csrf::guard();
        $customer = Auth::customer();
        if (!$customer) redirect('/customer/login');
        try {
            DB::update('customers', ['geofence_consent' => input('consent') ? 1 : 0], 'id=?', [(int)$customer['id']]);
        } catch (\Throwable $e) {}
        flash('success', input('consent')
            ? 'Nearby notifications on — at most one per week, only during slow hours.'
            : 'Nearby notifications off.');
        redirect('/wallet');
    }

    /** Apple .pkpass download / Google save link; demo payload otherwise. */
    public function walletPass(array $params): void
    {
        $customer = Auth::customer();
        if (!$customer) json_response(['error' => 'Not logged in'], 401);
        $card = DB::one('SELECT * FROM cards WHERE id=? AND customer_id=?', [(int)$params['id'], (int)$customer['id']]);
        if (!$card) json_response(['error' => 'Card not found'], 404);
        $biz = DB::one('SELECT * FROM businesses WHERE id=?', [(int)$card['business_id']]);
        if ($biz && !PlanService::hasLoyalty((int)$biz['id'])) {
            json_response(['error' => 'This shop has paused its stamp card, so there is no wallet pass to download right now. Your stamps are kept.'], 403);
        }
        $program = LoyaltyService::program((int)$biz['id'], (int)$card['program_id']);
        if ($program) $card = array_merge($card, [
            'stamps_required' => $program['stamps_required'],
            'reward_description' => $program['reward_description'],
            'program_name' => $program['name'],
        ]);
        $service = new WalletPassService();
        if (($params['platform'] ?? 'apple') === 'google') {
            $url = $service->googleSaveUrl($card, $biz, $customer);
            if ($url) redirect($url);
            if (input('format') === 'json') json_response($service->googlePass($card, $biz, $customer));
            flash('warning', 'Google Wallet passes are being set up for this shop — your card here works meanwhile, and notifications can be enabled below.');
            redirect('/wallet');
        }
        $pkpass = $service->applePkpass($card, $biz, $customer);
        if ($pkpass !== null) {
            header('Content-Type: application/vnd.apple.pkpass');
            header('Content-Disposition: attachment; filename="' . $biz['slug'] . '-card.pkpass"');
            header('Content-Length: ' . strlen($pkpass));
            echo $pkpass;
            exit;
        }
        if (input('format') === 'json') json_response($service->applePass($card, $biz, $customer));
        flash('warning', 'Apple Wallet passes are being set up for this shop — your card here works meanwhile, and notifications can be enabled below.');
        redirect('/wallet');
    }

    /** Campaign open pixel + click tracking. */
    public function campaignOpen(array $params): void
    {
        DB::query(
            "UPDATE campaign_recipients SET opened_at=COALESCE(opened_at, NOW()), status=IF(status='clicked','clicked','opened') WHERE open_token=?",
            [$params['token']]
        );
        header('Content-Type: image/gif');
        echo base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7');
        exit;
    }

    public function campaignClick(array $params): void
    {
        DB::query(
            "UPDATE campaign_recipients SET clicked_at=COALESCE(clicked_at, NOW()), opened_at=COALESCE(opened_at, NOW()), status='clicked' WHERE click_token=?",
            [$params['token']]
        );
        $url = (string)input('url');
        redirect(filter_var($url, FILTER_VALIDATE_URL) ? $url : '/');
    }
}
