<?php
namespace App\Controllers;

use App\Core\DB;
use App\Services\AuditService;
use App\Services\LoyaltyService;
use App\Services\PlanService;

/**
 * REST API v1 (PREMIUM). Bearer API keys (SHA-256 hashed at rest),
 * rate limited to 120 requests/minute/key, JSON in/out, tenant-scoped.
 */
class ApiController
{
    private ?array $apiKey = null;
    private int $businessId = 0;

    private function authenticate(): void
    {
        $header = $_SERVER['HTTP_AUTHORIZATION'] ?? '';
        if (!preg_match('/^Bearer\s+(.+)$/i', $header, $m)) {
            json_response(['error' => ['code' => 'unauthorized', 'message' => 'Missing Bearer API key']], 401);
        }
        $key = DB::one('SELECT * FROM api_keys WHERE key_hash=? AND is_active=1', [hash('sha256', trim($m[1]))]);
        if (!$key || ($key['expires_at'] && strtotime($key['expires_at']) < time())) {
            json_response(['error' => ['code' => 'unauthorized', 'message' => 'Invalid or expired API key']], 401);
        }
        $this->apiKey = $key;
        $this->businessId = (int)$key['business_id'];
        if (!PlanService::hasFeature($this->businessId, 'api_access')) {
            json_response(['error' => ['code' => 'plan_required', 'message' => 'API access requires the PREMIUM plan']], 403);
        }
        // Rate limit: 120 requests / minute / key.
        $recent = (int)DB::scalar(
            'SELECT COUNT(*) FROM api_requests WHERE api_key_id=? AND created_at >= DATE_SUB(NOW(), INTERVAL 60 SECOND)',
            [(int)$key['id']]
        );
        DB::insert('api_requests', [
            'api_key_id' => (int)$key['id'],
            'endpoint' => $_SERVER['REQUEST_METHOD'] . ' ' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH),
            'ip' => client_ip(),
        ]);
        header('X-RateLimit-Limit: 120');
        header('X-RateLimit-Remaining: ' . max(0, 120 - $recent - 1));
        if ($recent >= 120) {
            json_response(['error' => ['code' => 'rate_limited', 'message' => 'Rate limit exceeded (120/min)']], 429);
        }
        DB::query('UPDATE api_keys SET last_used_at=NOW() WHERE id=?', [(int)$key['id']]);
    }

    private function body(): array
    {
        $raw = file_get_contents('php://input');
        $data = json_decode($raw, true);
        return is_array($data) ? $data : $_POST;
    }

    private function paginate(): array
    {
        return [max(1, (int)($_GET['page'] ?? 1)), min(100, max(1, (int)($_GET['per_page'] ?? 25)))];
    }

    public function customers(): void
    {
        $this->authenticate();
        [$page, $perPage] = $this->paginate();
        $offset = ($page - 1) * $perPage;
        $total = (int)DB::scalar('SELECT COUNT(*) FROM business_customers WHERE business_id=?', [$this->businessId]);
        $rows = DB::all(
            "SELECT c.id, c.name, c.email, c.phone, c.birthday, bc.tags, bc.total_visits, bc.joined_at, bc.last_visit_at
             FROM business_customers bc JOIN customers c ON c.id=bc.customer_id
             WHERE bc.business_id=? ORDER BY c.id LIMIT $perPage OFFSET $offset",
            [$this->businessId]
        );
        json_response(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => $perPage, 'total' => $total]]);
    }

    public function createCustomer(): void
    {
        $this->authenticate();
        $data = $this->body();
        $email = strtolower(trim((string)($data['email'] ?? '')));
        $name = trim((string)($data['name'] ?? ''));
        if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            json_response(['error' => ['code' => 'validation', 'message' => 'name and a valid email are required']], 422);
        }
        $customer = DB::one('SELECT * FROM customers WHERE email=?', [$email]);
        if (!$customer) {
            $id = DB::insert('customers', [
                'name' => $name, 'email' => $email,
                'phone' => $data['phone'] ?? null,
                'birthday' => $data['birthday'] ?? null,
                'consent' => !empty($data['consent']) ? 1 : 0,
                'unsubscribe_token' => bin2hex(random_bytes(24)),
            ]);
            $customer = DB::one('SELECT * FROM customers WHERE id=?', [$id]);
        }
        LoyaltyService::ensureMembership($this->businessId, (int)$customer['id']);
        AuditService::log('api.customer_created', $this->businessId, 'customer', (int)$customer['id']);
        json_response(['data' => $customer], 201);
    }

    public function getCustomer(array $params): void
    {
        $this->authenticate();
        $customer = DB::one(
            'SELECT c.*, bc.tags, bc.total_visits, bc.last_visit_at FROM business_customers bc
             JOIN customers c ON c.id=bc.customer_id WHERE bc.business_id=? AND c.id=?',
            [$this->businessId, (int)$params['id']]
        );
        if (!$customer) json_response(['error' => ['code' => 'not_found', 'message' => 'Customer not found']], 404);
        $customer['cards'] = DB::all("SELECT * FROM cards WHERE business_id=? AND customer_id=? AND status='active'", [$this->businessId, (int)$customer['id']]);
        $customer['rewards'] = DB::all("SELECT * FROM rewards WHERE business_id=? AND customer_id=? AND status='available'", [$this->businessId, (int)$customer['id']]);
        unset($customer['unsubscribe_token']);
        json_response(['data' => $customer]);
    }

    public function addStamp(): void
    {
        $this->authenticate();
        $data = $this->body();
        $customerId = (int)($data['customer_id'] ?? 0);
        if (!$customerId && !empty($data['email'])) {
            $customer = DB::one('SELECT id FROM customers WHERE email=?', [strtolower(trim($data['email']))]);
            $customerId = $customer ? (int)$customer['id'] : 0;
        }
        if (!$customerId) json_response(['error' => ['code' => 'validation', 'message' => 'customer_id or email is required']], 422);
        $program = LoyaltyService::program($this->businessId, isset($data['program_id']) ? (int)$data['program_id'] : null);
        if (!$program) json_response(['error' => ['code' => 'not_found', 'message' => 'Program not found']], 404);
        try {
            $result = LoyaltyService::addStamps(
                $this->businessId, $customerId, (int)$program['id'],
                max(1, (int)($data['quantity'] ?? 1)), null,
                isset($data['location_id']) ? (int)$data['location_id'] : null,
                'api', (string)($data['note'] ?? ''), false, (float)($data['amount'] ?? 0)
            );
        } catch (\Throwable $e) {
            json_response(['error' => ['code' => 'stamp_rejected', 'message' => $e->getMessage()]], 409);
        }
        json_response(['data' => [
            'stamp_id' => $result['stamp_id'],
            'card' => $result['card'],
            'rewards_issued' => $result['rewards'],
            'points' => $result['points'],
        ]], 201);
    }

    public function rewards(): void
    {
        $this->authenticate();
        [$page, $perPage] = $this->paginate();
        $offset = ($page - 1) * $perPage;
        $status = in_array($_GET['status'] ?? '', ['available', 'redeemed', 'expired'], true) ? $_GET['status'] : null;
        $where = 'business_id=?'; $params = [$this->businessId];
        if ($status) { $where .= ' AND status=?'; $params[] = $status; }
        $rows = DB::all("SELECT * FROM rewards WHERE $where ORDER BY id DESC LIMIT $perPage OFFSET $offset", $params);
        json_response(['data' => $rows, 'meta' => ['page' => $page, 'per_page' => $perPage]]);
    }

    public function redeemReward(array $params): void
    {
        $this->authenticate();
        $data = $this->body();
        try {
            $reward = LoyaltyService::redeemReward(
                $this->businessId,
                isset($params['id']) ? (int)$params['id'] : null,
                $data['code'] ?? null,
                null,
                isset($data['location_id']) ? (int)$data['location_id'] : null
            );
        } catch (\Throwable $e) {
            json_response(['error' => ['code' => 'redeem_rejected', 'message' => $e->getMessage()]], 409);
        }
        json_response(['data' => $reward]);
    }

    public function programs(): void
    {
        $this->authenticate();
        json_response(['data' => DB::all('SELECT * FROM loyalty_programs WHERE business_id=? AND is_active=1', [$this->businessId])]);
    }

    public function webhooks(): void
    {
        $this->authenticate();
        json_response(['data' => DB::all('SELECT id, url, events, is_active, created_at FROM webhooks WHERE business_id=?', [$this->businessId])]);
    }

    public function createWebhook(): void
    {
        $this->authenticate();
        $data = $this->body();
        $url = trim((string)($data['url'] ?? ''));
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            json_response(['error' => ['code' => 'validation', 'message' => 'A valid url is required']], 422);
        }
        $events = $data['events'] ?? ['stamp.created', 'reward.redeemed'];
        if (is_array($events)) $events = implode(',', array_intersect($events, ['stamp.created', 'reward.redeemed']));
        $secret = 'whsec_' . bin2hex(random_bytes(16));
        $id = DB::insert('webhooks', [
            'business_id' => $this->businessId, 'url' => $url, 'secret' => $secret,
            'events' => $events ?: 'stamp.created,reward.redeemed',
        ]);
        json_response(['data' => ['id' => $id, 'url' => $url, 'events' => $events, 'secret' => $secret]], 201);
    }

    public function deleteWebhook(array $params): void
    {
        $this->authenticate();
        $deleted = DB::query('DELETE FROM webhooks WHERE id=? AND business_id=?', [(int)$params['id'], $this->businessId])->rowCount();
        if (!$deleted) json_response(['error' => ['code' => 'not_found', 'message' => 'Webhook not found']], 404);
        json_response(['data' => ['deleted' => true]]);
    }
}
