<section class="container py-5" style="max-width:900px">
  <h1 class="fw-bold">REST API v1</h1>
  <p class="lead text-muted">Available on the PREMIUM plan. Authenticate with a Bearer API key created in
  Dashboard → API &amp; webhooks. Keys are stored hashed; rate limit is 120 requests/minute/key.
  Keys begin with <code>ls_live_</code> and webhook headers are named <code>X-LoyaltyStamp-*</code> — LoyaltyStamp was our original name, and we keep those identifiers stable so existing integrations never break.</p>

  <h2 class="h4 mt-4">Authentication</h2>
  <pre class="bg-dark text-light p-3 rounded">curl <?= e(app_url('api/v1/customers')) ?> \
  -H "Authorization: Bearer ls_live_YOUR_KEY"</pre>

  <h2 class="h4 mt-4">Endpoints</h2>
  <div class="table-responsive"><table class="table">
    <thead><tr><th>Method</th><th>Path</th><th>Description</th></tr></thead>
    <tbody>
      <tr><td>GET</td><td><code>/api/v1/customers</code></td><td>List customers (paginated: <code>?page=&amp;per_page=</code>)</td></tr>
      <tr><td>POST</td><td><code>/api/v1/customers</code></td><td>Create / enroll a customer <code>{name, email, phone, birthday, consent}</code></td></tr>
      <tr><td>GET</td><td><code>/api/v1/customers/{id}</code></td><td>Get a customer with cards and available rewards</td></tr>
      <tr><td>POST</td><td><code>/api/v1/stamps</code></td><td>Add stamp(s)/points <code>{customer_id|email, quantity, amount, program_id, location_id}</code></td></tr>
      <tr><td>GET</td><td><code>/api/v1/rewards</code></td><td>List rewards (<code>?status=available|redeemed|expired</code>)</td></tr>
      <tr><td>POST</td><td><code>/api/v1/rewards/{id}/redeem</code></td><td>Redeem a reward</td></tr>
      <tr><td>GET</td><td><code>/api/v1/programs</code></td><td>List loyalty programs</td></tr>
      <tr><td>POST</td><td><code>/api/v1/review-requests</code></td><td>Ask one known customer for a review, if they're due one <code>{customer_id|email|phone, location_id, idempotency_key}</code></td></tr>
      <tr><td>GET</td><td><code>/api/v1/review-stats</code></td><td>Review aggregates (<code>?days=30</code>, 1–365) — asks, Google link clicks, breakdowns, private feedback totals, listing snapshots</td></tr>
      <tr><td>GET / POST</td><td><code>/api/v1/webhooks</code></td><td>List / create webhooks</td></tr>
      <tr><td>POST</td><td><code>/api/v1/webhooks/{id}/delete</code></td><td>Delete a webhook</td></tr>
    </tbody>
  </table></div>

  <h2 class="h4 mt-4">Example: add a stamp</h2>
  <pre class="bg-dark text-light p-3 rounded">curl -X POST <?= e(app_url('api/v1/stamps')) ?> \
  -H "Authorization: Bearer ls_live_YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"email":"customer@example.com","quantity":1}'</pre>

  <h2 class="h4 mt-4">Review requests</h2>
  <p>Your point of sale knows a visit just ended; StampGrowth knows whether that customer is due
  an ask. <code>POST /api/v1/review-requests</code> (scope <code>staff</code>) joins the two without
  giving an integration a way to nag anyone. The owner's on/off switch, the connected Google
  listing and the per-customer cooldown — shared with redemption, milestone and manual asks —
  all still decide, and everyone gets the same neutral choice of a Google review or private
  feedback. No rating is ever read first, and nothing is offered in return for a review.</p>
  <pre class="bg-dark text-light p-3 rounded">curl -X POST <?= e(app_url('api/v1/review-requests')) ?> \
  -H "Authorization: Bearer ls_live_YOUR_KEY" \
  -H "Content-Type: application/json" \
  -H "Idempotency-Key: order-8412" \
  -d '{"email":"customer@example.com","location_id":3}'</pre>
  <ul>
    <li><strong>Exactly one identifier:</strong> <code>customer_id</code>, <code>email</code> or
      <code>phone</code>. Phones are matched on the normalized number, so <code>(555) 000-1234</code>
      and <code>+15550001234</code> are the same person. The lookup only ever sees your own
      customers: someone who shops elsewhere reads as <code>404 customer_not_found</code>, exactly
      like someone who doesn't exist. A phone shared by two of your customers returns
      <code>422 customer_ambiguous</code> with their ids, so you can retry with
      <code>customer_id</code> instead of us guessing.</li>
    <li><strong>Created — 201.</strong> <code>{"data":{"status":"created","review_request":{…}}}</code>,
      including a tracked <code>review_url</code> for that customer if your own system sends the
      follow-up. The ask also lands in their wallet, with a push when they've consented to one.</li>
    <li><strong>Suppressed — 200, not an error.</strong>
      <code>{"data":{"status":"suppressed","reason":"cooldown","next_eligible_at":"…"}}</code>.
      Reasons are <code>cooldown</code>, <code>disabled</code> and <code>no_listing</code>, each with a
      plain message. Nothing is queued and nothing will be sent later, so there's nothing to retry.</li>
    <li><strong>Idempotency.</strong> Send an <code>Idempotency-Key</code> header or an
      <code>idempotency_key</code> field (your order id works well). A retry with the same key returns
      the original request with <code>"idempotent_replay": true</code> instead of asking twice.
      Reusing a key for a different customer is a <code>409</code>, and suppressed asks aren't stored,
      so the same key may legitimately create an ask once the cooldown has passed.</li>
  </ul>
  <p><code>GET /api/v1/review-stats?days=30</code> (scope <code>marketing</code>, <code>staff</code> or
  <code>analytics</code>) returns aggregates with nobody attached: asks, Google link clicks and the
  click rate, breakdowns by trigger, source, channel and location, private feedback totals, customers
  who joined after the review page, and the newest public listing snapshot per location. It's the same
  payload the MCP tool returns, so an integration and an AI assistant can't quote two different sets of
  numbers.</p>
  <p><strong>Clicks are not reviews.</strong> A click means someone opened the Google review page.
  Google doesn't report who finished writing a review — not to us, not to anyone — so no field in this
  API counts reviews or reviewers, and reports built on it shouldn't either.</p>

  <h2 class="h4 mt-4">Webhooks</h2>
  <p>Events are POSTed as JSON — <code>{"event":"…","data":{…},"created_at":"…"}</code> — with
  <code>X-LoyaltyStamp-Event</code> and <code>X-LoyaltyStamp-Signature: sha256=…</code> HMAC headers
  (legacy LoyaltyStamp naming, kept stable for existing integrations).
  Failed deliveries retry with exponential backoff (1m, 4m, 16m, 64m, 256m). Choose events when you
  create the webhook; unknown names are dropped, and choosing none keeps the historical
  <code>stamp.created, reward.redeemed</code> pair.</p>
  <div class="table-responsive"><table class="table">
    <thead><tr><th>Event</th><th>When</th><th><code>data</code></th></tr></thead>
    <tbody>
      <tr><td><code>stamp.created</code></td><td>A stamp or points were added</td>
        <td><code>stamp_id, customer_id, quantity, points, program_id</code></td></tr>
      <tr><td><code>reward.redeemed</code></td><td>A reward was redeemed</td>
        <td><code>reward_id, customer_id, code</code></td></tr>
      <tr><td><code>review.requested</code></td><td>A known customer was asked (redemption, milestone, manual or API). Anonymous QR and NFC scans don't fire it — a busy counter would hammer your endpoint with events nobody can act on.</td>
        <td><code>review_request_id, business_id, customer_id, location_id, trigger, source, channel, created_at, shown_at, clicked_at</code></td></tr>
      <tr><td><code>review.clicked</code></td><td>The first time someone opens the Google review page from an ask, public scans included. A click is not a review.</td>
        <td>The same fields as <code>review.requested</code>, with <code>clicked_at</code> set. <code>customer_id</code> is null for a public scan, and <code>source</code> says where it came from (<code>qr</code>, <code>nfc</code>, <code>receipt</code>, <code>wallet</code>, <code>link</code>, or <code>api</code>).</td></tr>
      <tr><td><code>feedback.submitted</code></td><td>Private feedback was submitted for the first time</td>
        <td><code>feedback_id, business_id, location_id, rating, has_comment, status, created_at, submitted_at, note</code></td></tr>
    </tbody>
  </table></div>
  <p>Review payloads are deliberately thin. There's no customer name, email or phone, no tracked
  review link, and never the words someone left the owner privately — a webhook URL is somewhere
  pasted once and payloads sit in logs on both ends. <code>feedback.submitted</code> doesn't even
  carry a customer id. An integration that needs the person behind a <code>customer_id</code> can fetch
  them through this API, where the key's scope is checked.</p>

  <h2 class="h4 mt-4">Errors</h2>
  <p>Errors return JSON: <code>{"error":{"code":"rate_limited","message":"…"}}</code> with
  HTTP 401 (bad key), 403 (plan or scope required), 404, 409 (stamp cooldown/daily cap, or an idempotency key reused for a different ask), 422 (validation) or 429 (rate limit). A suppressed review ask is a 200, not an error.</p>
</section>
