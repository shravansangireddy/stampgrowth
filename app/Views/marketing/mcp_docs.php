<section class="container py-5" style="max-width:900px">
  <h1 class="fw-bold">Ask your loyalty data questions</h1>
  <p class="lead text-muted">StampGrowth includes a read-only MCP server on PREMIUM, so Claude or Muse can
  answer questions about your shop in plain language. No dashboard to learn, and nothing the assistant
  does can change your data.</p>

  <h2 class="h4 mt-4">What you can ask</h2>
  <ul>
    <li>“Who hasn't visited in 30 days, and which of them used to come every week?”</li>
    <li>“Which hours are slowest? When should I run a double-stamp offer?”</li>
    <li>“How many customers are one or two stamps from a free coffee?”</li>
    <li>“Are regulars coming back more often than last month?”</li>
    <li>“How big is my birthday-this-month segment right now?”</li>
    <li>“How are review asks doing — is the counter QR code doing better than the wallet asks?”</li>
  </ul>
  <p>On our demo coffee shop, Daily Grind, that first question returns the repeat customers who've gone
  quiet, longest-quiet first — the same list the retention dashboard shows, without opening it.</p>

  <h2 class="h4 mt-4">Connect it</h2>
  <ol>
    <li>In StampGrowth, go to Dashboard → API keys and create a key with the <code>analytics</code> scope.</li>
    <li><strong>Claude:</strong> Customize → Connectors → Add custom connector. URL
      <code><?= e(app_url('mcp')) ?></code>, and add a request header
      <code>Authorization: Bearer YOUR_KEY</code>.</li>
    <li><strong>Muse:</strong> ask Muse to connect the StampGrowth MCP server at
      <code><?= e(app_url('mcp')) ?></code>. It opens a secure page for the key.</li>
  </ol>
  <p class="text-muted">ChatGPT isn't supported yet: its custom servers require OAuth sign-in instead of an
  API key. That's planned, and we'd rather say so than pretend otherwise.</p>

  <h2 class="h4 mt-4">The eight tools</h2>
  <div class="table-responsive"><table class="table">
    <thead><tr><th>Tool</th><th>Answers</th></tr></thead>
    <tbody>
      <tr><td><code>get_kpis</code></td><td>Customers, repeat rate, stamps, rewards, near-reward count</td></tr>
      <tr><td><code>list_churn_risk_customers</code></td><td>Repeat customers going quiet, longest first</td></tr>
      <tr><td><code>get_busiest_hours</code></td><td>Visits by local hour and weekday</td></tr>
      <tr><td><code>get_program_details</code></td><td>Your cards, rewards, caps, cooldowns, active cards</td></tr>
      <tr><td><code>search_customer</code></td><td>One customer's visits and card progress</td></tr>
      <tr><td><code>get_segment_counts</code></td><td>How many customers each campaign segment can reach</td></tr>
      <tr><td><code>get_retention_summary</code></td><td>Return rate, cohorts, weekly actives, campaign ROI</td></tr>
      <tr><td><code>get_review_stats</code></td><td>Review asks and Google-link clicks by trigger, QR/NFC source, channel and location; private feedback, response time, and review-alert totals (listing count moves, not individual reviews)</td></tr>
    </tbody>
  </table></div>
  <p class="text-muted"><code>get_review_stats</code> returns aggregates only — no customer names,
  contacts or comment text, even when the key carries the <code>customers_pii</code> scope. And it
  counts clicks, not reviews: Google doesn't tell StampGrowth, or anyone else, who actually finished
  writing one, so the tool says so in every response rather than letting an assistant round a click
  up into a review.</p>

  <h2 class="h4 mt-4">What it can't do, on purpose</h2>
  <p>There are no write tools. An assistant can't add stamps, redeem rewards, send a campaign or edit a
  program, because those actions are protected by signed QR tokens, daily caps and cooldowns that an
  AI shouldn't be able to bypass. Customer emails and phones are masked unless you deliberately add the
  <code>customers_pii</code> scope to the key, every call is scoped to your shop alone, and every call
  lands in your audit log.</p>
  <p class="small text-muted">Protocol: MCP over Streamable HTTP (stateless JSON), versions 2025-06-18,
  2025-03-26 and 2024-11-05. Health check: <code>GET <?= e(app_url('mcp/health')) ?></code>.
  Rate limit 120 requests/minute/key. See also the <a href="/api-docs">REST API</a>.</p>
</section>
