<?php
namespace App\Controllers;

use App\Core\Auth;
use App\Core\Csrf;
use App\Core\DB;
use App\Core\View;
use App\Middleware\Middleware;
use App\Services\AuditService;
use App\Services\LoyaltyService;
use App\Services\PlanService;
use App\Services\QrService;
use App\Services\TierService;

/** Seller/Staff app: big-button mobile UI, locked to assigned locations. */
class StaffController
{
    private function context(): array
    {
        Middleware::requireRole(['staff', 'owner']);
        $biz = Auth::business();
        if (!$biz) { flash('warning', 'No business assigned to your account.'); redirect('/login'); }
        if ($biz['status'] === 'suspended') { Middleware::forbidden('This business account is suspended', 'Please contact support and we will help you sort it out.', [['/contact', 'Contact support'], ['/', 'Go home']]); }
        $user = Auth::user();
        // Owners/managers see all locations; staff only their assigned ones.
        if (in_array($biz['membership_role'], ['owner', 'manager'], true)) {
            $locations = DB::all('SELECT * FROM locations WHERE business_id=? AND is_active=1 ORDER BY id', [(int)$biz['id']]);
        } else {
            $locations = DB::all(
                'SELECT l.* FROM locations l JOIN staff_locations sl ON sl.location_id=l.id
                 WHERE l.business_id=? AND sl.user_id=? AND l.is_active=1 ORDER BY l.id',
                [(int)$biz['id'], (int)$user['id']]
            );
        }
        return [$biz, $user, $locations];
    }

    private function assertLocation(array $locations, int $locationId): void
    {
        foreach ($locations as $loc) if ((int)$loc['id'] === $locationId) return;
        throw new \RuntimeException('You are not assigned to that location.');
    }

    public function index(): void
    {
        [$biz, $user, $locations] = $this->context();
        $today = DB::all(
            'SELECT s.*, c.name AS customer_name FROM stamps s JOIN customers c ON c.id=s.customer_id
             WHERE s.business_id=? AND s.staff_id=? AND DATE(s.created_at)=CURDATE() ORDER BY s.id DESC LIMIT 50',
            [(int)$biz['id'], (int)$user['id']]
        );
        $redeemedToday = (int)DB::scalar(
            'SELECT COUNT(*) FROM redemptions WHERE business_id=? AND staff_id=? AND DATE(created_at)=CURDATE()',
            [(int)$biz['id'], (int)$user['id']]
        );
        View::render('staff/index', [
            'title' => 'Staff — ' . $biz['name'],
            'business' => $biz, 'user' => $user, 'locations' => $locations,
            'programs' => DB::all('SELECT * FROM loyalty_programs WHERE business_id=? AND is_active=1', [(int)$biz['id']]),
            'today' => $today, 'redeemedToday' => $redeemedToday,
            'readOnly' => PlanService::isReadOnly((int)$biz['id']),
            'result' => $_SESSION['staff_result'] ?? null,
        ], 'layouts/staff');
        unset($_SESSION['staff_result']);
    }

    /** Rotating location QR (60s signed token) for customers to scan. */
    public function locationQr(): void
    {
        [$biz, $user, $locations] = $this->context();
        $locationId = int_input('location_id') ?: (int)($locations[0]['id'] ?? 0);
        try { $this->assertLocation($locations, $locationId); }
        catch (\Throwable $e) { flash('danger', $e->getMessage()); redirect('/staff'); }
        $token = QrService::signedToken(['type' => 'location', 'business_id' => (int)$biz['id'], 'location_id' => $locationId], 60);
        View::render('staff/location_qr', [
            'title' => 'Location QR', 'business' => $biz, 'locations' => $locations,
            'locationId' => $locationId,
            'qrData' => app_url('collect?token=' . $token),
            'token' => $token,
        ], 'layouts/staff');
    }

    /** Search customers by phone / email / name (tenant-scoped). */
    public function search(): void
    {
        [$biz] = $this->context();
        $q = trim((string)input('q'));
        $results = [];
        if ($q !== '') {
            $like = '%' . $q . '%';
            $results = DB::all(
                'SELECT c.*, bc.total_visits, bc.last_visit_at FROM business_customers bc
                 JOIN customers c ON c.id=bc.customer_id
                 WHERE bc.business_id=? AND (c.phone LIKE ? OR c.email LIKE ? OR c.name LIKE ?)
                 ORDER BY bc.last_visit_at DESC LIMIT 20',
                [(int)$biz['id'], $like, $like, $like]
            );
            foreach ($results as &$r) {
                $r['cards'] = DB::all(
                    "SELECT ca.*, p.name AS program_name, p.stamps_required, p.type, p.reward_description
                     FROM cards ca JOIN loyalty_programs p ON p.id=ca.program_id
                     WHERE ca.business_id=? AND ca.customer_id=? AND ca.status='active'",
                    [(int)$biz['id'], (int)$r['id']]
                );
                $r['tier_progress'] = TierService::refresh((int)$biz['id'], (int)$r['id']);
                $r['rewards'] = DB::all(
                    "SELECT * FROM rewards WHERE business_id=? AND customer_id=? AND status='available' ORDER BY id",
                    [(int)$biz['id'], (int)$r['id']]
                );
            }
        }
        View::render('staff/search', [
            'title' => 'Find customer', 'business' => $biz, 'q' => $q, 'results' => $results,
            'locations' => $this->context()[2],
            'programs' => DB::all('SELECT * FROM loyalty_programs WHERE business_id=? AND is_active=1', [(int)$biz['id']]),
        ], 'layouts/staff');
    }

    /**
     * Scan cards: recent active cards + search in one counter-friendly
     * list, big Scan action, copyable phone link (20261224i). Contact
     * details are masked in the list; Load opens the full card in search.
     */
    public function scanCards(): void
    {
        [$biz, $user, $locations] = $this->context();
        $q = trim((string)input('q'));
        $where = "ca.business_id=? AND ca.status='active'";
        $params = [(int)$biz['id']];
        if ($q !== '') {
            $where .= ' AND (c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?)';
            $like = '%' . $q . '%';
            array_push($params, $like, $like, $like);
        }
        $cards = DB::all(
            "SELECT ca.*, c.name AS customer_name, c.phone, c.email,
                    p.name AS program_name, p.stamps_required, p.reward_description,
                    bc.last_visit_at
               FROM cards ca
               JOIN customers c ON c.id=ca.customer_id
               JOIN loyalty_programs p ON p.id=ca.program_id
               LEFT JOIN business_customers bc ON bc.business_id=ca.business_id AND bc.customer_id=ca.customer_id
              WHERE $where
              ORDER BY COALESCE(bc.last_visit_at, ca.updated_at) DESC LIMIT 50",
            $params
        );
        foreach ($cards as &$card) {
            $card['masked_phone'] = LoyaltyService::maskPhone($card['phone'] ?? null);
            $card['masked_email'] = LoyaltyService::maskEmail($card['email'] ?? null);
            unset($card['phone'], $card['email']);
        }
        View::render('staff/scan_cards', [
            'title' => 'Scan cards — ' . $biz['name'],
            'business' => $biz, 'user' => $user, 'locations' => $locations,
            'cards' => $cards, 'q' => $q,
            'phoneLink' => app_url('staff/cards'),
            'readOnly' => PlanService::isReadOnly((int)$biz['id']),
        ], 'layouts/staff');
    }

    /** Add stamp(s): by customer id (search), signed customer QR token, or points amount. */
    public function addStamp(): void
    {
        Csrf::guard();
        [$biz, $user, $locations] = $this->context();
        Middleware::guardWritable((int)$biz['id']);
        try {
            $locationId = int_input('location_id') ?: (int)($locations[0]['id'] ?? 0);
            if ($locationId) $this->assertLocation($locations, $locationId);
            $customerId = int_input('customer_id');
            $source = 'search';
            $token = trim((string)input('token'));
            if ($token !== '') {
                $payload = QrService::verifyToken($token);
                if (!$payload || ($payload['type'] ?? '') !== 'customer') {
                    throw new \RuntimeException('That QR code is invalid or expired. Ask the customer to refresh their card.');
                }
                $customerId = (int)$payload['customer_id'];
                $source = 'scan';
            }
            if (!$customerId) throw new \RuntimeException('No customer selected.');
            $programId = int_input('program_id') ?: (int)(LoyaltyService::program((int)$biz['id'])['id'] ?? 0);
            $quantity = max(1, min(20, int_input('quantity', 1)));
            $amount = (float)(input('amount') ?: 0);
            $result = LoyaltyService::addStamps(
                (int)$biz['id'], $customerId, $programId, $quantity,
                (int)$user['id'], $locationId ?: null, $source, '', false, $amount
            );
            $customer = DB::one('SELECT name FROM customers WHERE id=?', [$customerId]);
            $count = (int)$result['card']['stamps_count'];
            $msg = 'Stamp added for ' . $customer['name'] . '. Card: ' . $count . ' ' . ($count === 1 ? 'stamp' : 'stamps') . '.';
            if ($result['rewards']) {
                $msg .= ' 🎉 Reward unlocked: ' . $result['rewards'][0]['description'] . ' (code ' . $result['rewards'][0]['code'] . ')';
            }
            $_SESSION['staff_result'] = ['type' => 'success', 'message' => $msg];
        } catch (\Throwable $e) {
            $_SESSION['staff_result'] = ['type' => 'danger', 'message' => $e->getMessage()];
        }
        redirect('/staff');
    }

    /** Confirm a customer-initiated location-QR collection with staff PIN. */
    public function confirmCollect(): void
    {
        Csrf::guard();
        $token = trim((string)input('token'));
        $pin = trim((string)input('pin'));
        $payload = QrService::verifyToken($token);
        if (!$payload || ($payload['type'] ?? '') !== 'location') {
            flash('danger', 'That location QR code has expired. Please scan the fresh code at the counter.');
            redirect('/wallet');
        }
        $businessId = (int)$payload['business_id'];
        $locationId = (int)$payload['location_id'];
        $tokenBiz = DB::one('SELECT * FROM businesses WHERE id=?', [$businessId]);
        if ($tokenBiz) \App\Services\PlanAccessService::guardPublicLoyalty($tokenBiz, 403);
        // Find a staff member of this business/location whose PIN matches.
        $staff = DB::all(
            "SELECT u.* FROM users u JOIN business_users bu ON bu.user_id=u.id AND bu.business_id=? AND bu.is_active=1
             LEFT JOIN staff_locations sl ON sl.user_id=u.id AND sl.location_id=?
             WHERE u.pin_hash IS NOT NULL AND (bu.role='owner' OR sl.id IS NOT NULL)",
            [$businessId, $locationId]
        );
        $matched = null;
        foreach ($staff as $candidate) {
            if (password_verify($pin, $candidate['pin_hash'])) { $matched = $candidate; break; }
        }
        if (!$matched) {
            AuditService::log('stamp.pin_failed', $businessId, 'location', $locationId);
            flash('danger', 'Incorrect staff PIN.');
            redirect('/collect?token=' . urlencode($token));
        }
        $customer = Auth::customer();
        if (!$customer) { flash('warning', 'Log in to collect your stamp.'); redirect('/customer/login'); }
        try {
            $program = LoyaltyService::program($businessId);
            $result = LoyaltyService::addStamps($businessId, (int)$customer['id'], (int)$program['id'], 1, (int)$matched['id'], $locationId, 'location_qr');
            flash('success', 'Stamp collected!' . ($result['rewards'] ? ' 🎉 Reward unlocked: ' . $result['rewards'][0]['description'] : ''));
        } catch (\Throwable $e) {
            flash('danger', $e->getMessage());
        }
        redirect('/wallet');
    }

    public function redeem(): void
    {
        Csrf::guard();
        [$biz, $user, $locations] = $this->context();
        Middleware::guardWritable((int)$biz['id']);
        try {
            $locationId = int_input('location_id') ?: (int)($locations[0]['id'] ?? 0);
            if ($locationId) $this->assertLocation($locations, $locationId);
            $rewardId = int_input('reward_id') ?: null;
            $code = trim((string)input('code')) ?: null;
            $reward = LoyaltyService::redeemReward((int)$biz['id'], $rewardId, $code, (int)$user['id'], $locationId ?: null);
            $_SESSION['staff_result'] = ['type' => 'success', 'message' => 'Reward redeemed: ' . $reward['description']
                . (!empty($reward['feedback_url']) ? ' Ask the customer to rate their visit: ' . $reward['feedback_url'] : '')];
        } catch (\Throwable $e) {
            $_SESSION['staff_result'] = ['type' => 'danger', 'message' => $e->getMessage()];
        }
        redirect('/staff');
    }
}
