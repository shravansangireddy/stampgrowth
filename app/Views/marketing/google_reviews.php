<?php
/**
 * /google-reviews — the REVIEWS plan landing page (20261220e).
 *
 * /google-maps stays the "how review asking works" page for the stamp-card
 * product. This page sells one plan to shops that don't want a card, which
 * keeps the two from competing for the same job.
 *
 * Product/Offer and FAQ schema render here, as the FAQ page already does.
 * There's no aggregate rating: StampGrowth has no public reviews of its own
 * to mark up, and inventing them on a page about honest reviews would be
 * exactly as bad as it sounds.
 */
$faqs = \App\Services\ReviewsPlanContent::faqs();
$rp = $reviewsPlan ?? null;
$monthly = $rp ? (float)$rp['price_monthly'] : \App\Services\PlanService::REVIEWS_PRICES['monthly'];
$yearly = $rp ? (float)$rp['price_yearly'] : \App\Services\PlanService::REVIEWS_PRICES['yearly'];
$quarterly = $rp ? \App\Services\CardDesignService::intervalPrice($rp, 'quarterly')
    : \App\Services\PlanService::REVIEWS_PRICES['quarterly'];
$offer = fn(float $price, string $name) => [
    '@type' => 'Offer', 'name' => $name, 'price' => number_format($price, 2, '.', ''),
    'priceCurrency' => 'USD', 'availability' => 'https://schema.org/InStock',
    'url' => app_url('signup?plan=reviews'),
];
?>
<script type="application/ld+json"><?= json_encode([
    '@context' => 'https://schema.org', '@type' => 'Product',
    'name' => 'StampGrowth REVIEWS',
    'description' => 'A reviews-only plan for one location: Google review QR, counter posters and receipt copy, NFC tag instructions, private feedback, listing snapshots and review analytics. Google monitoring, replies and 50 AI reply drafts a month are included and switch on when Google approves access.',
    'brand' => ['@type' => 'Brand', 'name' => 'StampGrowth'],
    'category' => 'Review management software',
    'url' => app_url('google-reviews'),
    'offers' => [
        $offer($monthly, 'REVIEWS monthly'),
        $offer($quarterly, 'REVIEWS quarterly'),
        $offer($yearly, 'REVIEWS yearly'),
    ],
], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faqs)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

<section class="container py-5">
  <div class="row justify-content-center text-center">
    <div class="col-lg-9">
      <span class="badge text-bg-primary mb-2">New · reviews only</span>
      <h1 class="fw-bold display-5">More Google reviews, without a loyalty program</h1>
      <p class="lead text-muted">REVIEWS is StampGrowth's review half on its own: a counter QR and review page
      that ask everyone the same way, a private channel for the unhappy ones, and honest numbers about which
      placement actually earns the tap.</p>
      <p class="fs-3 fw-bold mb-1">$<?= e(number_format($monthly, 2)) ?><span class="fs-6 text-muted">/month · one location</span></p>
      <p class="text-muted small">Or $<?= e(number_format($quarterly, 2)) ?> a quarter, or $<?= e(number_format($yearly, 2)) ?> a year.
      14-day trial with $0 today — your card is charged only if you stay past the trial.</p>
      <p>
        <a class="btn btn-primary btn-lg" href="/signup?plan=reviews&amp;interval=monthly" data-ga-event="signup_start" data-ga-location="google-reviews">Start the free trial</a>
        <a class="btn btn-outline-primary btn-lg" href="/pricing">Compare all plans</a>
      </p>
      <p class="text-muted small">No hardware required. No ranking guarantees. No "free forever" fine print.</p>
    </div>
  </div>

  <div class="row g-3 mt-4">
    <?php foreach ([
      ['', 'Ask where people already wait', 'A counter QR, printable posters and cards as PDFs, and copy for the bottom of receipts. Each placement carries its own source, so the analytics tell you whether the poster by the till or the receipt link is doing the work. Blank NFC tags work too — the dashboard walks you through writing your link to one.'],
      ['', 'Everyone gets the same Google link', 'The review page shows the Google link before it asks for a rating, and the thank-you screen is identical for one star and five. Private feedback sits beside the link, never in place of it. Google bans screening and incentives, so the plan offers neither.'],
      ['', 'Hear about the bad visit first', 'A private note at 1–3★ alerts you straight away and lands in an inbox with quiet hours, snoozing, a morning digest and a weekly report. The customer still had the Google link — you just aren\'t the last to know.'],
      ['', 'Numbers that don\'t flatter us', 'Asks, Google-link clicks, click rate, breakdowns by placement and location, private notes, and a CSV of every ask. Clicks aren\'t reviews, Google doesn\'t tell anyone who actually reviewed, and our reports never blur that line.'],
    ] as [$icon, $cardTitle, $body]): ?>
    <div class="col-md-6"><div class="card h-100 border-0 shadow-sm"><div class="card-body p-4">
      <h2 class="h5 fw-bold"><?= e($cardTitle) ?></h2>
      <p class="text-muted mb-0"><?= e($body) ?></p>
    </div></div></div>
    <?php endforeach; ?>
  </div>

  <h2 class="h3 fw-bold text-center mt-5">What's in the plan, and what isn't</h2>
  <p class="text-center text-muted">Including the part most review tools bury: Google hasn't approved our
  Business Profile access yet, so monitoring isn't live today.</p>
  <?php \App\Core\View::partial('partials/reviews_plan_card', ['reviewsPlan' => $rp, 'reviewsCta' => 'Start the 14-day trial']); ?>

  <div class="row justify-content-center mt-5"><div class="col-lg-10">
    <h2 class="h3 fw-bold">REVIEWS vs TapFive, checked <?= e(\App\Services\ReviewsPlanContent::TAPFIVE_CHECKED) ?></h2>
    <p class="text-muted">TapFive is the name shops mention most, so we looked at a real logged-in TapFive
    account on <?= e(\App\Services\ReviewsPlanContent::TAPFIVE_CHECKED) ?> rather than guessing from their
    homepage. Prices and allowances move, so confirm the current numbers with them before you decide. Two
    things are worth saying up front: their NFC and QR hardware is real and ships from stock — ours is an order request for now — and their SMS owner
    alerts and monitoring are ahead of ours today.</p>
    <div class="table-responsive">
    <table class="table align-middle">
      <caption class="visually-hidden">StampGrowth REVIEWS compared with TapFive Starter</caption>
      <thead><tr><th scope="col"></th><th scope="col">StampGrowth REVIEWS</th><th scope="col">TapFive Starter</th></tr></thead>
      <tbody>
      <?php foreach (\App\Services\ReviewsPlanContent::tapfiveSummary() as [$label, $us, $them]): ?>
        <tr><th scope="row"><?= e($label) ?></th><td><?= e($us) ?></td><td class="text-muted"><?= e($them) ?></td></tr>
      <?php endforeach; ?>
      </tbody>
    </table>
    </div>
    <p class="text-muted">The short version: TapFive costs more, includes hardware you pay for, and watches
    your listing today. REVIEWS is $<?= e(number_format($monthly, 2)) ?>, needs nothing shipped to start, offers a <a href="/review-kits">programmed kit by request</a> when you want one, and gives you
    somewhere to go — GROWTH adds the stamp card, customers and win-back without touching your reviews.
    <a href="/compare/tapfive">Read the full TapFive comparison →</a></p>
  </div></div>

  <div class="row justify-content-center mt-5"><div class="col-lg-9">
    <h2 class="h3 fw-bold">Setting it up takes one link</h2>
    <ol class="text-muted">
      <li class="mb-2"><strong class="text-dark">Paste your Google review link or Place ID.</strong> Setup skips the stamp card entirely and asks for this instead. You can skip it and add it later; your page takes private notes either way.</li>
      <li class="mb-2"><strong class="text-dark">Print the poster, or write a tag.</strong> The dashboard gives you the QR, posters and cards as PDFs, receipt copy, and step-by-step instructions for blank NTAG215 or NTAG216 tags. If you'd rather we did it, <a href="/review-kits">review kits</a> — cards, stands, stickers and plates programmed to your page — are open as order requests, with the final total confirmed before any payment.</li>
      <li class="mb-2"><strong class="text-dark">Record today's rating and count.</strong> A snapshot now is the baseline that makes next month's numbers mean something.</li>
      <li><strong class="text-dark">Check the dashboard, not your hopes.</strong> Asks and clicks by placement, private notes as they arrive, and a weekly report if you want one.</li>
    </ol>
    <p class="text-muted">If you already run a stamp card with us, you don't need this plan — review asking is
    built into the card, and <a href="/google-maps">how Google Maps positioning works</a> covers that side.</p>
  </div></div>

  <div class="row justify-content-center mt-5"><div class="col-lg-9">
    <h2 class="h3 fw-bold mb-3">Straight answers</h2>
    <div class="accordion" id="reviewsFaq">
      <?php foreach ($faqs as $i => [$q, $a]): ?>
      <div class="accordion-item">
        <h3 class="accordion-header">
          <button class="accordion-button <?= $i > 0 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#rfaq<?= $i ?>">
            <?= e($q) ?>
          </button>
        </h3>
        <div id="rfaq<?= $i ?>" class="accordion-collapse collapse <?= $i === 0 ? 'show' : '' ?>" data-bs-parent="#reviewsFaq">
          <div class="accordion-body text-muted"><?= e($a) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div></div>

  <div class="text-center mt-5">
    <h2 class="h4 fw-bold">Fourteen days is enough to see the asks</h2>
    <p class="text-muted">Print one poster, put it where people wait, and the dashboard will tell you what happened. Cancel before the trial ends and you pay nothing.</p>
    <p><a class="btn btn-primary btn-lg" href="/signup?plan=reviews&amp;interval=monthly">Start the REVIEWS trial</a></p>
    <p class="text-muted small"><a href="/review-kits">NFC &amp; QR review kits</a> · <a href="/pricing">All plans</a> · <a href="/features">features</a> · <a href="/faq">FAQ</a> · <a href="/compare">comparisons</a></p>
  </div>
</section>
