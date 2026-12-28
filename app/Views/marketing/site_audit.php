<?php
/** Public Site Audit landing page (20261227a). Member tool, marketed honestly. */
$weights = \App\Services\SiteAuditService::WEIGHTS;
$faqs = [
    ['Who can use Site Audit?', 'Subscribed StampGrowth members on every plan — REVIEWS, LITE, GROWTH and PREMIUM, including during the 14-day free trial — once our team enables it for your business. It is off by default and switched on per business on request: contact support and ask us to enable Site Audit. It is not a free public tool; if a subscription is past due or canceled, the tool locks until billing is sorted.'],
    ['What does the audit check?', 'Up to 25 pages on your own domain: broken internal links (4xx/5xx), missing or duplicate page titles, missing or duplicate meta descriptions, missing H1 headings, whether the site is served over HTTPS, and whether sitemap.xml and robots.txt exist. It respects your robots.txt and pauses between pages.'],
    ['How is the 0–100 score worked out?', 'It starts at 100 and deducts a published weight per issue, with a cap per issue type so one repeated mistake cannot zero a site. The full weights are listed on this page and in the dashboard. It is a checklist summary, not a ranking guarantee.'],
    ['Does it track keywords, backlinks or Search Console?', 'Not yet. Keyword tracking, backlink data and a Google Search Console connection are later work, and we will say so plainly until they exist. Today Site Audit is the crawl, the score and the issue list.'],
    ['How often can I run it?', 'Up to 5 audits a day per account, with a minute between runs, across up to 5 websites.'],
];
?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faqs)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

<section class="hero"><div class="container py-5">
  <span class="badge text-bg-warning mb-3">For subscribed members, enabled on request</span>
  <h1 class="display-5 fw-bold">Website Site Audit for subscribed StampGrowth members</h1>
  <p class="lead text-muted">Add your website, run a crawl of up to 25 pages, and see a 0–100 health score with every issue grouped by severity — broken links, missing titles, duplicate meta descriptions and more, each with the affected pages listed.</p>
  <div class="d-flex gap-2 flex-wrap">
    <a href="/signup" class="btn btn-primary btn-lg" data-ga-event="signup_start" data-ga-location="site_audit_hero">Start 14-day free trial</a>
    <a href="/pricing" class="btn btn-outline-secondary btn-lg">See pricing</a>
  </div>
  <p class="text-muted small mt-3">$0 today · Card charged only after the 14-day trial · Ask us to enable Site Audit for your business</p>
</div></section>

<section class="container py-5" aria-labelledby="audit-checks-heading">
  <h2 class="text-center fw-bold mb-4" id="audit-checks-heading">What it checks</h2>
  <div class="row g-4">
    <?php
    $checks = [
        ['Broken internal links', 'Pages your own site links to that answer 404 or another error, so visitors and search engines stop hitting dead ends.'],
        ['Titles and meta descriptions', 'Missing or duplicated titles and descriptions — the text search results show under your link.'],
        ['H1 headings', 'Pages with no main heading, or several competing ones.'],
        ['HTTPS', 'Whether your site is served securely, so browsers do not warn your visitors.'],
        ['sitemap.xml and robots.txt', 'The two files crawlers look for first when they arrive.'],
        ['A score you can follow', 'One 0–100 number with published weights, so fixing an issue visibly moves it.'],
    ];
    foreach ($checks as [$head, $text]): ?>
    <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body p-4">
      <h3 class="h5"><?= e($head) ?></h3><p class="text-muted mb-0"><?= e($text) ?></p>
    </div></div></div>
    <?php endforeach; ?>
  </div>
  <p class="text-center text-muted mt-4">The crawl stays on your domain, respects robots.txt, and pauses between pages. Keyword tracking, backlinks and Search Console are later work — not part of Site Audit today.</p>
</section>

<section class="bg-light py-5"><div class="container">
  <h2 class="text-center fw-bold mb-4">Available on every plan, enabled on request</h2>
  <div class="row g-4 justify-content-center text-center">
    <?php foreach ([['REVIEWS', '24.99', 'Google reviews only, plus Site Audit on request.'], ['LITE', '9.99', 'Stamp card for one location, plus Site Audit on request.'], ['GROWTH', '29.99', 'Stamp card, campaigns and reviews, plus Site Audit on request.'], ['PREMIUM', '79.99', 'Unlimited locations, API and webhooks, plus Site Audit on request.']] as [$name, $price, $blurb]): ?>
    <div class="col-6 col-lg-3"><div class="card h-100 shadow-sm"><div class="card-body p-4 d-flex flex-column">
      <h3 class="h5 fw-bold"><?= e($name) ?></h3>
      <p class="display-6 fw-bold mb-1">$<?= e($price) ?><span class="fs-6 text-muted">/month</span></p>
      <p class="text-muted small flex-grow-1"><?= e($blurb) ?></p>
      <a class="btn btn-outline-primary w-100" href="/signup?plan=<?= e(strtolower($name)) ?>&amp;interval=monthly">Start free trial</a>
    </div></div></div>
    <?php endforeach; ?>
  </div>
  <p class="text-center text-muted small mt-3">Site Audit is a member tool, not a free public checker. It is off by default: subscribed members (trial included) contact support and our team enables it for their business, at no extra charge.</p>
</div></section>

<section class="container py-5" aria-labelledby="audit-score-heading">
  <h2 class="fw-bold mb-3" id="audit-score-heading">How the score works</h2>
  <p class="text-muted">Every audit starts at 100. Each issue deducts its weight per affected page, up to a cap per issue type:</p>
  <div class="table-responsive"><table class="table align-middle bg-white shadow-sm">
    <caption class="visually-hidden">Site Audit score weights by issue type</caption>
    <thead><tr><th scope="col">Issue</th><th scope="col">Severity</th><th scope="col">Deduction</th></tr></thead>
    <tbody>
    <?php foreach ($weights as [$sev, $label, $each, $cap]): ?>
      <tr><td><?= e($label) ?></td><td><?= e(ucfirst($sev)) ?></td><td>−<?= (int)$each ?> per affected page, up to −<?= (int)$cap ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</section>

<section class="container pb-5" aria-labelledby="audit-faq-heading">
  <h2 class="fw-bold mb-3" id="audit-faq-heading">Site Audit questions</h2>
  <div class="accordion" id="siteAuditFaq">
    <?php foreach ($faqs as $i => [$q, $a]): ?>
    <div class="accordion-item">
      <h3 class="accordion-header">
        <button class="accordion-button <?= $i > 0 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse"
                data-bs-target="#safaq<?= $i ?>" aria-expanded="<?= $i === 0 ? 'true' : 'false' ?>" aria-controls="safaq<?= $i ?>"><?= e($q) ?></button>
      </h3>
      <div id="safaq<?= $i ?>" class="accordion-collapse collapse <?= $i === 0 ? 'show' : '' ?>" data-bs-parent="#siteAuditFaq">
        <div class="accordion-body"><?= e($a) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <div class="cta-band text-center text-white p-5 rounded-4 mt-5">
    <h2 class="fw-bold">Audit your website this week</h2>
    <p class="lead">Start the 14-day free trial, ask us to enable Site Audit for your business, then add your website and run your first audit.</p>
    <a href="/signup" class="btn btn-warning btn-lg fw-bold" data-ga-event="signup_start" data-ga-location="site_audit_cta">Start free trial</a>
  </div>
</section>
