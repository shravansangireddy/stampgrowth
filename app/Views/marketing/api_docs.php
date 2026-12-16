<section class="container py-5" style="max-width:900px">
  <h1 class="fw-bold">REST API v1</h1>
  <p class="lead text-muted">Available on the PREMIUM plan. Authenticate with a Bearer API key created in
  Dashboard → API &amp; webhooks. Keys are stored hashed; rate limit is 120 requests/minute/key.
  Full spec: <code>docs/openapi.yaml</code> in the source package.</p>

  <h2 class="h4 mt-4">Authentication</h2>
  <pre class="bg-dark text-light p-3 rounded">curl <?= e(app_url('api/v1/customers')) ?> \
  -H "Authorization: Bearer ls_live_YOUR_KEY"</pre>

  <h2 class="h4 mt-4">Endpoints</h2>
  <div class="table-responsive"><table class="table">
    <thead><tr><th>Method</th><th>Path</th><th>Description</th></tr></thead>
    <tbody>
      <tr><td>GET</td><td><code>/api/v1/customers</code></td><td>List customers (paginated: <code>?page=&amp;per_page=</code>)</td></tr>
      <tr><td>POST</td><td><code>/api/v1/customers</code></td><td>Create / enrol a customer <code>{name, email, phone, birthday, consent}</code></td></tr>
      <tr><td>GET</td><td><code>/api/v1/customers/{id}</code></td><td>Get a customer with cards and available rewards</td></tr>
      <tr><td>POST</td><td><code>/api/v1/stamps</code></td><td>Add stamp(s)/points <code>{customer_id|email, quantity, amount, program_id, location_id}</code></td></tr>
      <tr><td>GET</td><td><code>/api/v1/rewards</code></td><td>List rewards (<code>?status=available|redeemed|expired</code>)</td></tr>
      <tr><td>POST</td><td><code>/api/v1/rewards/{id}/redeem</code></td><td>Redeem a reward</td></tr>
      <tr><td>GET</td><td><code>/api/v1/programs</code></td><td>List loyalty programs</td></tr>
      <tr><td>GET / POST</td><td><code>/api/v1/webhooks</code></td><td>List / create webhooks</td></tr>
      <tr><td>POST</td><td><code>/api/v1/webhooks/{id}/delete</code></td><td>Delete a webhook</td></tr>
    </tbody>
  </table></div>

  <h2 class="h4 mt-4">Example: add a stamp</h2>
  <pre class="bg-dark text-light p-3 rounded">curl -X POST <?= e(app_url('api/v1/stamps')) ?> \
  -H "Authorization: Bearer ls_live_YOUR_KEY" \
  -H "Content-Type: application/json" \
  -d '{"email":"customer@example.com","quantity":1}'</pre>

  <h2 class="h4 mt-4">Webhooks</h2>
  <p>Events <code>stamp.created</code> and <code>reward.redeemed</code> are POSTed as JSON with an
  <code>X-LoyaltyStamp-Signature: sha256=…</code> HMAC header. Failed deliveries retry with
  exponential backoff (1m, 4m, 16m, 64m, 256m).</p>

  <h2 class="h4 mt-4">Errors</h2>
  <p>Errors return JSON: <code>{"error":{"code":"rate_limited","message":"…"}}</code> with
  HTTP 401 (bad key), 403 (plan required), 404, 409 (cooldown/daily cap), 422 (validation) or 429 (rate limit).</p>
</section>
