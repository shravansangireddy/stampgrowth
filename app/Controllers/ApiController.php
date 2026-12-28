<?php
namespace App\Controllers;

use App\Core\DB;
use App\Services\AuditService;
use App\Services\LoyaltyService;
use App\Services\ApiKeyService;
use App\Services\ReviewAnalyticsService;
use App\Services\ReviewService;
use App\Services\ReviewSnapshotService;
use App\Services\SmsService;
use App\Services\WebhookService;

/**
 * REST API v1 (PREMIUM). Bearer API keys (SHA-256 hashed at rest),
 * rate limited to 120 requests/minute/key, JSON in/out, tenant-scoped.
 *
 * PREMIUM itself is enforced once, in ApiKeyService::authenticate() (the
 * api_access plan feature), so every endpoint here inherits it; what each
 * endpoint chooses is its scope. Writes that reach a customer need 'staff',
 * reads accept 'marketing'/'staff', and aggregates with nobody attached
 * also accept 'analytics'.
 */
class ApiController
{
    private ?array $apiKey = null;
    private int $businessId = 0;

    private array $scopes = [];

    /**
     * Bearer auth via ApiKeyService, then scope check (20261217e).
     * Legacy keys are 'full'; an analytics-only MCP key gets nothing here,
     * which is the point of scopes.
     */
    private function authenticate(array $needed = ['full']): void
    {
        $auth = ApiKeyService::authenticate(
            $_SERVER['REQUEST_METHOD'] . ' ' . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
        if (isset($auth['error'])) {
            if ($auth['status'] === 401) header('WWW-Authenticate: Bearer realm="stampgrowth-api"');
            json_response(['error' => $auth['error']], $auth['status']);
        }
        $this->apiKey = $auth['key'];
        $this->businessId = (int)$auth['business_id'];
        $this->scopes = $auth['scopes'];
        if (!ApiKeyService::hasAnyScope($this->scopes, $needed)) {
            json_response(['error' => ['code' => 'scope_required',
                'message' => 'This API key needs one of these scopes: ' . implode(', ', $needed)]], 403);
        }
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
        $this->authenticate(['marketing','staff']);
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
        $this->authenticate(['staff']);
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
        // The unsubscribe token is a credential: anyone holding it can
        // opt this customer out. It never belonged in an API response.
        unset($customer['unsubscribe_token']);
        json_response(['data' => $customer], 201);
    }

    public function getCustomer(array $params): void
    {
        $this->authenticate(['marketing','staff']);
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
        $this->authenticate(['staff']);
        $data = $this->body();
        $customerId = (int)($data['customer_id'] ?? 0);
        if (!$customerId && !empty($data['email'])) {
            $customer = DB::one('SELECT id FROM customers WHERE email=?', [strtolower(trim($data['email']))]);
            $customerId = $customer ? (int)$customer['id'] : 0;
        }
        if (!$customerId) json_response(['error' => ['code' => 'validation', 'message' => 'customer_id or email is required']], 422);
        // Tenant isolation: the email lookup above is global and
        // addStamps() auto-enrols, so without this check one shop's key
        // could stamp (and enrol) another shop's customer by email.
        $member = DB::one('SELECT id FROM business_customers WHERE business_id=? AND customer_id=?',
            [$this->businessId, $customerId]);
        if (!$member) {
            AuditService::log('api.stamp_denied_not_member', $this->businessId, 'customer', $customerId);
            json_response(['error' => ['code' => 'not_found',
                'message' => 'That customer is not a member of this business. Enrol them first with POST /api/v1/customers.']], 404);
        }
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
        $this->authenticate(['marketing','staff']);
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
        $this->authenticate(['staff']);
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
        $this->authenticate(['marketing','staff','analytics']);
        json_response(['data' => DB::all('SELECT * FROM loyalty_programs WHERE business_id=? AND is_active=1', [$this->businessId])]);
    }

    // ---------- Review requests + stats (build 20261220b, Phase 4) ----------
    //
    // A point of sale knows a visit just ended; StampGrowth knows whether
    // this customer is due an ask. POST /review-requests joins those two
    // facts without giving the integration a way to spam anyone: the ask
    // goes through ReviewService::createIfEligible(), so the owner's
    // switch, the connected Google listing and the per-customer cooldown
    // (shared with redemptions, milestones and manual asks) all still
    // decide. A suppressed ask is a normal 200 with the reason, not an
    // error the POS has to retry.
    //
    // The pure decisions — which identifier was sent, what a set of
    // tenant-scoped matches means, why an ask is suppressed, whether an
    // idempotency key is usable — are static and unit-tested, because this
    // harness has no database and these are exactly the parts that must not
    // leak another tenant or double-ask a customer.

    /** A positive integer from JSON or a form field, or null. */
    private static function positiveInt($value): ?int
    {
        if (is_int($value)) return $value > 0 ? $value : null;
        if (is_string($value) && preg_match('/\A\d+\z/', trim($value))) {
            $int = (int)trim($value);
            return $int > 0 ? $int : null;
        }
        return null;
    }

    /**
     * Exactly one customer identifier (pure).
     *
     * "customer_id OR email OR phone" is enforced as exactly one, rather
     * than a precedence order: a payload whose customer_id and email name
     * different people is a bug in the integration, and silently picking
     * one would ask the wrong customer for a review.
     */
    public static function reviewCustomerQuery(array $data): array
    {
        $present = [];
        foreach (['customer_id', 'email', 'phone'] as $field) {
            if (isset($data[$field]) && $data[$field] !== '' && $data[$field] !== null) $present[] = $field;
        }
        if (!$present) {
            return ['ok' => false, 'error' => 'Send one of customer_id, email or phone.'];
        }
        if (count($present) > 1) {
            return ['ok' => false,
                    'error' => 'Send exactly one of customer_id, email or phone — got ' . implode(' and ', $present) . '.'];
        }
        $field = $present[0];
        if ($field === 'customer_id') {
            $id = self::positiveInt($data['customer_id']);
            return $id
                ? ['ok' => true, 'field' => $field, 'value' => $id]
                : ['ok' => false, 'error' => 'customer_id must be a positive integer.'];
        }
        if ($field === 'email') {
            $email = strtolower(trim((string)$data['email']));
            return filter_var($email, FILTER_VALIDATE_EMAIL)
                ? ['ok' => true, 'field' => $field, 'value' => $email]
                : ['ok' => false, 'error' => 'That email doesn\'t look like an email address.'];
        }
        $phone = SmsService::normalizePhone((string)$data['phone']);
        return SmsService::isValidPhone($phone)
            ? ['ok' => true, 'field' => $field, 'value' => $phone]
            : ['ok' => false, 'error' => 'That phone number doesn\'t look complete — include the area code.'];
    }

    /**
     * What the tenant-scoped matches mean (pure).
     *
     * The query behind this only ever sees this business's members, so
     * "not found" covers "no such person" and "that person shops somewhere
     * else" in the same words — an API key can't probe who another shop's
     * customers are. Ambiguity is real for phones (a family sharing one
     * number), and the ids it returns are the caller's own customers, which
     * is what they need to retry with customer_id.
     */
    public static function reviewCustomerDecision(array $matches): array
    {
        $ids = array_values(array_unique(array_map(fn($r) => (int)$r['id'], $matches)));
        if (!$ids) return ['outcome' => 'not_found'];
        if (count($ids) > 1) return ['outcome' => 'ambiguous', 'customer_ids' => $ids];
        return ['outcome' => 'ok', 'customer_id' => $ids[0]];
    }

    /**
     * Why this customer isn't due an ask, or null when they are (pure).
     *
     * ReviewService::createIfEligible() answers null for every reason at
     * once, which is right for stamps and redemptions but useless to an
     * integration deciding whether to fix a setting or just wait. The
     * checks and their order mirror createIfEligible() — switch, listing,
     * cooldown — so the reason named here is the one that would have
     * stopped the ask there.
     */
    public static function reviewSuppression(
        bool $enabled, bool $hasListing, ?int $lastRequestAt, int $cooldownDays, int $now
    ): ?array {
        if (!$enabled) {
            return ['reason' => 'disabled',
                    'message' => 'Review asks are switched off for this business. The owner can turn them on under Dashboard → Reviews & feedback.'];
        }
        if (!$hasListing) {
            return ['reason' => 'no_listing',
                    'message' => 'No Google listing is connected for this location (or the business), so there\'s nowhere to send a review. Connect a Place ID or review link first.'];
        }
        if (!ReviewService::cooldownEligible($lastRequestAt, $cooldownDays, $now)) {
            return [
                'reason' => 'cooldown',
                'message' => 'This customer was already asked within the last ' . $cooldownDays
                    . ' days. The cooldown is shared across redemptions, milestones, manual and API asks, so nobody gets nagged twice.',
                'next_eligible_at' => date('c', (int)$lastRequestAt + $cooldownDays * 86400),
            ];
        }
        return null;
    }

    /**
     * The idempotency key from the header, the body, or both (pure).
     *
     * Both present and different is refused rather than resolved by
     * precedence — the integration has two ideas about which request this
     * is, and guessing is how a customer gets asked twice. Visible ASCII
     * up to the column's 128 characters covers UUIDs and order ids without
     * letting control characters into an index.
     */
    public static function reviewIdempotencyKey(?string $header, $body): array
    {
        $values = [];
        foreach (['Idempotency-Key header' => $header, 'idempotency_key' => $body] as $where => $value) {
            if ($value === null || $value === '') continue;
            if (!is_string($value) && !is_int($value)) {
                return ['ok' => false, 'error' => 'The ' . $where . ' must be a string.'];
            }
            $value = trim((string)$value);
            if ($value === '') continue;
            if (!preg_match('/\A[!-~]{1,128}\z/', $value)) {
                return ['ok' => false,
                        'error' => 'The ' . $where . ' must be 1–128 visible ASCII characters with no spaces (a UUID or your order id works well).'];
            }
            $values[] = $value;
        }
        if (count(array_unique($values)) > 1) {
            return ['ok' => false,
                    'error' => 'The Idempotency-Key header and idempotency_key disagree. Send one key, the same way, on every retry.'];
        }
        return ['ok' => true, 'key' => $values[0] ?? null];
    }

    /** ?days= for review stats (pure): 30 by default, clamped to a year, null when it isn't a number. */
    public static function reviewStatsDays($raw): ?int
    {
        if ($raw === null || $raw === '') return 30;
        if (is_int($raw)) return max(1, min(365, $raw));
        if (is_string($raw) && preg_match('/\A-?\d+\z/', trim($raw))) {
            return max(1, min(365, (int)trim($raw)));
        }
        return null;
    }

    /**
     * One review request as the API shows it (pure).
     *
     * review_url is the tracked /r/{token} link for this customer, never
     * the raw Google URL: a POS that texts its own follow-up still gets the
     * click counted, and the listing can be reconnected later without the
     * link going stale. No name, email or phone — the caller already knows
     * who they asked about.
     */
    public static function presentReviewRequest(array $row): array
    {
        return [
            'id' => (int)($row['id'] ?? 0),
            'customer_id' => !empty($row['customer_id']) ? (int)$row['customer_id'] : null,
            'location_id' => !empty($row['location_id']) ? (int)$row['location_id'] : null,
            'trigger' => (string)($row['trigger_type'] ?? ''),
            'source' => $row['source'] ?? null,
            'channel' => (string)($row['channel'] ?? ''),
            'review_url' => !empty($row['token']) ? app_url('r/' . $row['token']) : null,
            'idempotency_key' => $row['idempotency_key'] ?? null,
            'shown_at' => $row['shown_at'] ?? null,
            'clicked_at' => $row['clicked_at'] ?? null,
            'dismissed_at' => $row['dismissed_at'] ?? null,
            'created_at' => $row['created_at'] ?? null,
        ];
    }

    /**
     * This business's members matching one identifier — nobody else's.
     *
     * Phones are stored as the customer typed them, so an exact SQL match
     * would miss "(555) 000-1234" for "+15550001234". The last four digits
     * narrow the query inside the tenant and the real comparison happens on
     * normalised numbers here.
     */
    private function reviewCustomerMatches(array $query): array
    {
        $base = 'SELECT c.id, c.phone FROM business_customers bc JOIN customers c ON c.id=bc.customer_id
                  WHERE bc.business_id=?';
        if ($query['field'] === 'customer_id') {
            return DB::all($base . ' AND c.id=?', [$this->businessId, $query['value']]);
        }
        if ($query['field'] === 'email') {
            return DB::all($base . ' AND c.email=?', [$this->businessId, $query['value']]);
        }
        $digits = preg_replace('/\D/', '', $query['value']);
        $rows = DB::all($base . ' AND c.phone LIKE ?', [$this->businessId, '%' . substr($digits, -4) . '%']);
        return array_values(array_filter($rows,
            fn($r) => SmsService::normalizePhone((string)($r['phone'] ?? '')) === $query['value']));
    }

    /** The suppression check against live settings, listing and history. */
    private function reviewSuppressionNow(array $business, int $customerId, ?int $locationId): ?array
    {
        $last = DB::scalar(
            'SELECT UNIX_TIMESTAMP(MAX(created_at)) FROM review_requests WHERE business_id=? AND customer_id=?',
            [$this->businessId, $customerId]
        );
        return self::reviewSuppression(
            !isset($business['review_enabled']) || !empty($business['review_enabled']),
            ReviewService::reviewUrl($business, $locationId) !== null,
            $last ? (int)$last : null,
            isset($business['review_cooldown_days'])
                ? (int)$business['review_cooldown_days'] : ReviewService::DEFAULT_COOLDOWN_DAYS,
            time()
        );
    }

    private function suppressedResponse(array $suppression, int $customerId, ?int $locationId): void
    {
        // 200, not an error and not 202: nothing is queued and nothing will
        // be sent later. The integration's job is done either way.
        json_response(['data' => [
            'status' => 'suppressed',
            'reason' => $suppression['reason'],
            'message' => $suppression['message'],
            'customer_id' => $customerId,
            'location_id' => $locationId,
            'next_eligible_at' => $suppression['next_eligible_at'] ?? null,
            'review_request' => null,
        ]]);
    }

    /**
     * POST /api/v1/review-requests — ask one known customer, if they're due.
     *
     * 'staff' scope, because this reaches a customer's phone the same way a
     * stamp does; an analytics or marketing read key can't trigger it.
     * 201 when the ask was created (wallet card, plus the neutral push when
     * the customer consented), 200 with status "suppressed" and a reason
     * when it wasn't, and 200 with the original request when an idempotency
     * key is replayed. Suppressed asks aren't stored, so the same key may
     * legitimately create an ask later, once the cooldown has passed.
     */
    public function createReviewRequest(): void
    {
        $this->authenticate(['staff']);
        $data = $this->body();

        $idem = self::reviewIdempotencyKey($_SERVER['HTTP_IDEMPOTENCY_KEY'] ?? null, $data['idempotency_key'] ?? null);
        if (!$idem['ok']) json_response(['error' => ['code' => 'validation', 'message' => $idem['error']]], 422);
        $query = self::reviewCustomerQuery($data);
        if (!$query['ok']) json_response(['error' => ['code' => 'validation', 'message' => $query['error']]], 422);

        $locationId = null;
        $locationGiven = isset($data['location_id']) && $data['location_id'] !== '' && $data['location_id'] !== null;
        if ($locationGiven) {
            $locationId = self::positiveInt($data['location_id']);
            if (!$locationId) {
                json_response(['error' => ['code' => 'validation', 'message' => 'location_id must be a positive integer.']], 422);
            }
        }

        try {
            $decision = self::reviewCustomerDecision($this->reviewCustomerMatches($query));
            if ($decision['outcome'] === 'not_found') {
                json_response(['error' => ['code' => 'customer_not_found',
                    'message' => 'No customer of this business matches that ' . $query['field']
                        . '. Enrol them first with POST /api/v1/customers, then ask.']], 404);
            }
            if ($decision['outcome'] === 'ambiguous') {
                json_response(['error' => ['code' => 'customer_ambiguous',
                    'message' => 'That ' . $query['field'] . ' belongs to more than one of your customers, so we won\'t guess. Retry with customer_id.',
                    'customer_ids' => $decision['customer_ids']]], 422);
            }
            $customerId = $decision['customer_id'];

            if ($locationId && !DB::one('SELECT id FROM locations WHERE id=? AND business_id=?',
                    [$locationId, $this->businessId])) {
                json_response(['error' => ['code' => 'location_not_found',
                    'message' => 'No location of this business has that location_id.']], 404);
            }
            $business = DB::one('SELECT * FROM businesses WHERE id=?', [$this->businessId]);
            if (!$business) json_response(['error' => ['code' => 'not_found', 'message' => 'Business not found']], 404);

            // Replay before eligibility: the original ask is the answer even
            // though the customer is inside the cooldown now — that cooldown
            // is the original ask doing its job.
            $key = $idem['key'];
            if ($key !== null) {
                $existing = DB::one(
                    'SELECT * FROM review_requests WHERE business_id=? AND idempotency_key=?',
                    [$this->businessId, $key]);
                if ($existing) {
                    $this->guardIdempotencyConflict($existing, $customerId, $locationGiven ? $locationId : null, $locationGiven);
                    json_response(['data' => ['status' => 'created', 'idempotent_replay' => true,
                        'review_request' => self::presentReviewRequest($existing)]]);
                }
            }

            $suppression = $this->reviewSuppressionNow($business, $customerId, $locationId);
            if ($suppression) $this->suppressedResponse($suppression, $customerId, $locationId);

            $row = ReviewService::createIfEligible(
                $this->businessId, $customerId, $locationId, 'api', null, 'api', null, true);
            if (!$row) {
                // Something changed between the check and the insert (a stamp
                // at the counter may have just asked this same customer).
                // Name the reason if there is one now; otherwise say plainly
                // that it couldn't be recorded instead of inventing a
                // suppression the settings don't support.
                $suppression = $this->reviewSuppressionNow($business, $customerId, $locationId);
                if ($suppression) $this->suppressedResponse($suppression, $customerId, $locationId);
                json_response(['error' => ['code' => 'review_request_unavailable',
                    'message' => 'The ask couldn\'t be recorded just now and no customer was contacted. Retry with the same idempotency key.']], 503);
            }

            // createIfEligible() deliberately writes no Phase 4 columns, so
            // customer asks keep working before migration 012. Stamp ours on
            // now. The unique (business_id, idempotency_key) index is the
            // real guard: two identical requests racing each other both pass
            // the lookup above, and the loser's update is where it finds out.
            try {
                DB::query('UPDATE review_requests SET source=?, idempotency_key=? WHERE id=? AND business_id=?',
                    ['api', $key, (int)$row['id'], $this->businessId]);
            } catch (\PDOException $e) {
                if ($key === null || (string)$e->getCode() !== '23000') {
                    // Pre-012 columns, most likely. The ask exists and the push
                    // may already be on a phone, so reporting failure would
                    // invite a retry that asks twice. Report the ask as stored.
                    error_log('review request source stamp failed for business ' . $this->businessId);
                } else {
                    $original = DB::one(
                        'SELECT * FROM review_requests WHERE business_id=? AND idempotency_key=?',
                        [$this->businessId, $key]);
                    if ($original && (int)$original['id'] !== (int)$row['id']) {
                        // We lost the race. Remove our duplicate so the wallet
                        // and the counts hold one ask; a duplicate push may
                        // already have landed, which no cleanup can recall.
                        DB::query('DELETE FROM review_requests WHERE id=? AND business_id=?',
                            [(int)$row['id'], $this->businessId]);
                        $this->guardIdempotencyConflict($original, $customerId,
                            $locationGiven ? $locationId : null, $locationGiven);
                        json_response(['data' => ['status' => 'created', 'idempotent_replay' => true,
                            'review_request' => self::presentReviewRequest($original)]]);
                    }
                }
            }
            $row = DB::one('SELECT * FROM review_requests WHERE id=? AND business_id=?',
                [(int)$row['id'], $this->businessId]) ?: $row;
            AuditService::log('api.review_request_created', $this->businessId, 'review_request',
                (int)$row['id'], ['customer_id' => $customerId, 'location_id' => $locationId]);
            json_response(['data' => ['status' => 'created', 'idempotent_replay' => false,
                'review_request' => self::presentReviewRequest($row)]], 201);
        } catch (\Throwable $e) {
            // Missing review tables (migration 011/012 not run) or a database
            // problem. The SQL stays out of the response.
            error_log('api review request failed for business ' . $this->businessId . ': ' . $e->getMessage());
            json_response(['error' => ['code' => 'review_unavailable',
                'message' => 'Review requests aren\'t available just now. No customer was contacted; retry with the same idempotency key.']], 503);
        }
    }

    /** A key reused for a different ask is a bug to surface, not a replay to honour. */
    private function guardIdempotencyConflict(array $existing, int $customerId, ?int $locationId, bool $locationGiven): void
    {
        $sameCustomer = (int)($existing['customer_id'] ?? 0) === $customerId;
        $sameLocation = !$locationGiven
            || (int)($existing['location_id'] ?? 0) === (int)$locationId;
        if ($sameCustomer && $sameLocation) return;
        json_response(['error' => ['code' => 'idempotency_conflict',
            'message' => 'That idempotency key was already used for a different review request. Use a new key for a new ask.']], 409);
    }

    /**
     * GET /api/v1/review-stats?days=30 — aggregates, nobody attached.
     *
     * The same payload the MCP tool returns, plus the newest public listing
     * snapshot per location, so an integration and an AI assistant can't
     * quote the owner two different sets of numbers. Clicks mean someone
     * opened the Google review page; the payload says so in its definitions
     * because whoever builds a report on this shouldn't have to guess.
     */
    public function reviewStats(): void
    {
        $this->authenticate(['marketing', 'staff', 'analytics']);
        $days = self::reviewStatsDays($_GET['days'] ?? null);
        if ($days === null) {
            json_response(['error' => ['code' => 'validation',
                'message' => 'days must be a whole number (1–365, default 30).']], 422);
        }
        $stats = ReviewAnalyticsService::mcpStats($this->businessId, $days);
        $stats['listing_snapshots'] = [
            'latest' => ReviewSnapshotService::latestByListing(
                ReviewSnapshotService::history($this->businessId)),
            'note' => 'The public rating and review count on each Google listing, as last recorded '
                . 'manually or fetched from the official Places API. These are listing totals, not '
                . 'reviews StampGrowth can attribute to any ask.',
        ];
        json_response(['data' => $stats]);
    }

    public function webhooks(): void
    {
        $this->authenticate(['full']);
        json_response(['data' => DB::all('SELECT id, url, events, is_active, created_at FROM webhooks WHERE business_id=?', [$this->businessId])]);
    }

    public function createWebhook(): void
    {
        $this->authenticate(['full']);
        $data = $this->body();
        $url = trim((string)($data['url'] ?? ''));
        if (!filter_var($url, FILTER_VALIDATE_URL)) {
            json_response(['error' => ['code' => 'validation', 'message' => 'A valid url is required']], 422);
        }
        // One shared allowlist, and strings go through it too: the old code
        // only filtered arrays, so {"events":"*"} landed in the column raw
        // and subscribed the endpoint to everything dispatch() might send.
        $events = implode(',', WebhookService::normalizeEvents($data['events'] ?? null));
        $secret = 'whsec_' . bin2hex(random_bytes(16));
        $id = DB::insert('webhooks', [
            'business_id' => $this->businessId, 'url' => $url, 'secret' => $secret,
            'events' => $events,
        ]);
        json_response(['data' => ['id' => $id, 'url' => $url, 'events' => $events, 'secret' => $secret]], 201);
    }

    public function deleteWebhook(array $params): void
    {
        $this->authenticate(['full']);
        $deleted = DB::query('DELETE FROM webhooks WHERE id=? AND business_id=?', [(int)$params['id'], $this->businessId])->rowCount();
        if (!$deleted) json_response(['error' => ['code' => 'not_found', 'message' => 'Webhook not found']], 404);
        json_response(['data' => ['deleted' => true]]);
    }
}
