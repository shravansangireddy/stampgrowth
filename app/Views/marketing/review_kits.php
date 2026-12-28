<?php
/**
 * /review-kits — physical NFC/QR kits (20261220g).
 *
 * The page has one hard job: sell the idea without pretending a warehouse
 * exists. Kits are order requests, the final total is confirmed by a person
 * before payment, mockups are labelled mockups, and there's no delivery
 * time, shipping deal, refund promise or stock badge anywhere
 * on it, because none of those have been decided yet. Prices come from the
 * database — this view doesn't know a single number — and the schema says
 * PreOrder for the same reason. No aggregate rating, as everywhere else.
 */
use App\Services\ReviewKitMockup;
use App\Services\ReviewKitService;

$products = $products ?? [];
$faqs = [
    ['Am I buying this today, or asking for it?',
     'You\'re asking, and we\'d rather say so plainly than take a card and improvise. You pick the pieces and the location, the request lands with a person, and we confirm the final total — shipping and any tax included — before any payment happens. If the total doesn\'t suit you, you walk away having paid nothing. We\'ll switch on card checkout when supply is properly set up, not before.'],
    ['How long will delivery take?',
     'We don\'t know yet, so we won\'t quote a number. When we confirm your total we\'ll tell you what we actually know about timing for your order, and the dashboard shows each step — confirmed, paid, programmed, shipped with tracking — as it really happens.'],
    ['Do my customers need an app to tap or scan?',
     'No. A tap opens your review page in the phone\'s browser, and so does the QR for older phones or NFC switched off. The page offers the Google review link and a private note to you, side by side, the same for everyone.'],
    ['What exactly is the kit programmed to?',
     'Your own StampGrowth review page for the location you chose — not straight to Google, and not to a redirect we could hold hostage. That page is what gives you private feedback, alerts and placement analytics, and its address never changes, so the hardware keeps working through plan changes. Kit taps and scans are tracked separately from your free printed QR, which means you can see whether the kit is earning its keep.'],
    ['Do I need a kit to collect reviews?',
     'No, and most shops should print first. Every plan includes the counter QR, posters, receipt copy and instructions for writing your link to a blank NTAG215 or NTAG216 tag, and REVIEWS comes with a free digital starter kit that sets the whole thing up in about fifteen minutes. A kit is for when you\'d rather not print, laminate and program things yourself.'],
    ['Will a kit get me better ratings?',
     'It will get you asked more often, in the places people already wait. What they write is up to the visit. We don\'t screen anyone, we don\'t ask for a particular rating, and nothing is offered in exchange for a review — Google bans all three, and a kit that broke those rules would be a liability wearing a nice stand. Clicks aren\'t reviews either, and our reports never call them that.'],
    ['Which plans can order one?',
     'All of them, including LITE, because every plan already has the review page the hardware points at. You\'ll need to be signed in as the owner, since each piece is programmed to a specific shop and location.'],
];
if ($products) {
    echo '<script type="application/ld+json">' . json_encode([
        '@context' => 'https://schema.org', '@type' => 'ItemList',
        'name' => 'StampGrowth NFC and QR review kits',
        'itemListElement' => array_values(array_map(fn($i, $p) => [
            '@type' => 'ListItem', 'position' => $i + 1,
            'item' => [
                '@type' => 'Product', 'name' => 'StampGrowth ' . $p['name'],
                'description' => $p['tagline'],
                'brand' => ['@type' => 'Brand', 'name' => 'StampGrowth'],
                'category' => 'NFC and QR review hardware',
                'offers' => [
                    '@type' => 'Offer',
                    'price' => number_format((int)$p['price_cents'] / 100, 2, '.', ''),
                    'priceCurrency' => 'USD',
                    // Order requests, confirmed by a person before payment.
                    // InStock would be a claim about a warehouse we don't have.
                    'availability' => 'https://schema.org/PreOrder',
                    'url' => app_url('review-kits'),
                ],
            ],
        ], array_keys($products), $products)),
    ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) . '</script>' . "\n";
}
?>
<script type="application/ld+json"><?= json_encode(['@context' => 'https://schema.org', '@type' => 'FAQPage', 'mainEntity' => array_map(fn($f) => ['@type' => 'Question', 'name' => $f[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $f[1]]], $faqs)], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG) ?></script>

<section class="container py-5">
  <div class="row justify-content-center text-center">
    <div class="col-lg-9">
      <span class="badge text-bg-primary mb-2">New · order requests open</span>
      <h1 class="fw-bold display-5">Review kits your customers can tap</h1>
      <p class="lead text-muted">Cards, stands, stickers and plates, each programmed to your own review page
      before it reaches you. Customers tap or scan — no app, no account, and the same Google link for everyone,
      with a private note to you sitting right beside it.</p>
      <p>
        <?php if (!empty($isOwner)): ?>
        <a class="btn btn-primary btn-lg" href="/dashboard/review-kits">Request a kit for my shop</a>
        <?php else: ?>
        <a class="btn btn-primary btn-lg" href="/signup?plan=reviews&amp;interval=monthly">Start the free trial first</a>
        <a class="btn btn-outline-primary btn-lg" href="/login">I already have a shop</a>
        <?php endif; ?>
      </p>
      <p class="text-muted small">You don't need any of this to collect reviews. The printable QR is free,
      and it works today.</p>
    </div>
  </div>

  <div class="alert alert-light border mt-4">
    <strong>How ordering works right now, honestly.</strong> We're taking order requests while supply is being
    set up, so this page doesn't take your card. You choose the pieces and the location, we confirm the final
    total — shipping and any tax included — and only then does payment come up. That also means no shipping
    dates quoted here, because we'd be inventing them. When we know yours, you'll see it in your dashboard with
    tracking, step by step.
  </div>

  <div class="row justify-content-center mt-4"><div class="col-lg-9">
    <h2 class="h3 fw-bold text-center">Thirty seconds, in plain words</h2>
    <p class="text-muted text-center">Why a tap-or-scan piece at the counter beats hoping people remember
    you on the drive home.</p>
    <div class="ratio ratio-16x9 rounded overflow-hidden shadow-sm bg-dark">
      <video controls preload="none" playsinline width="1280" height="720"
             poster="/assets/video/review-kits-poster.jpg"
             aria-label="StampGrowth review kits explained in 30 seconds">
        <source src="/assets/video/review-kits-30s.mp4" type="video/mp4">
        Your browser does not support video.
        <a href="/assets/video/review-kits-30s.mp4">Watch the review kits video</a>.
      </video>
    </div>
    <details class="small text-muted mt-2">
      <summary>Video transcript</summary>
      <p class="mt-2 mb-0">Most happy customers mean to leave a review. They just forget by the time they
      get home. StampGrowth makes it easy while they're still with you. We program a card, stand, sticker,
      or plate to your own review page, so a customer can tap or scan — no app, no searching for your shop.
      Everyone gets the same easy path to Google, and anyone who'd rather tell you privately can do that too.
      You see it all in one simple dashboard.</p>
    </details>
  </div></div>

  <?php if (!$products): ?>
  <div class="card border-0 shadow-sm mt-4"><div class="card-body p-4 text-center">
    <h2 class="h4 fw-bold">The catalogue isn't listed yet</h2>
    <p class="text-muted">Kit pieces and prices will appear here once they're set up. Meanwhile the free
    <a href="/google-reviews">REVIEWS plan</a> starter kit prints a counter card in about fifteen minutes,
    and the dashboard walks you through writing your link to a blank NFC tag.</p>
  </div></div>
  <?php else: ?>
  <div class="row g-4 mt-2">
    <?php foreach ($products as $p):
      $separate = ReviewKitService::bundleSeparateCents($p, $products);
      $contents = ReviewKitService::decodeContents($p['contents_json'] ?? null);
      $names = array_column($products, 'name', 'slug');
    ?>
    <div class="col-md-6 col-lg-4">
      <div class="card h-100 border-0 shadow-sm">
        <?= ReviewKitMockup::svg((string)$p['mockup'], (string)$p['name']) ?>
        <div class="card-body d-flex flex-column">
          <h2 class="h5 fw-bold mb-1"><?= e($p['name']) ?></h2>
          <p class="text-muted small mb-2"><?= e($p['tagline']) ?></p>
          <p class="fs-4 fw-bold mb-1"><?= e(ReviewKitService::cents((int)$p['price_cents'])) ?>
            <span class="fs-6 text-muted fw-normal">+ shipping, confirmed before you pay</span></p>
          <?php if ($contents): ?>
          <p class="small mb-2">
            <?= e(implode(' · ', array_map(fn($slug, $qty) => $qty . ' × ' . ($names[$slug] ?? $slug),
                array_keys($contents), $contents))) ?>
            <?php if ($separate !== null && $separate > (int)$p['price_cents']): ?>
            <span class="text-muted">(<?= e(ReviewKitService::cents($separate)) ?> separately)</span>
            <?php endif; ?>
          </p>
          <?php endif; ?>
          <p class="text-muted small flex-grow-1"><?= e($p['description']) ?></p>
          <a class="btn btn-primary" href="<?= !empty($isOwner)
              ? '/dashboard/review-kits?product=' . e($p['slug']) : '/login' ?>">
            <?= !empty($isOwner) ? 'Request this' : 'Sign in to request' ?></a>
        </div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="text-muted small mt-3">Pictures are our own design mockups, not photographs of stock — there isn't
  stock to photograph yet, and we'd rather you knew that here than wondered later. Prices are per piece in US
  dollars, before shipping and any tax. The final total is confirmed with you before any payment, and a request
  doesn't commit you until you've seen it.</p>
  <?php endif; ?>

  <h2 class="h3 fw-bold text-center mt-5">Where each piece earns its place</h2>
  <div class="row g-3 mt-2">
    <?php foreach ([
      ['🧾', 'At the counter', 'The stand asks while people wait to pay, when the visit is still fresh and nobody has to be chased down the street. Keep the free printed card beside it if you like — the analytics will tell you which one people actually use.'],
      ['🍽️', 'On the table', 'A sticker per table means the ask happens where the meal happened, not only at the till. Groups decide together, and one person tapping usually settles it for the table.'],
      ['🪟', 'Window and door', 'Stickers and the wall plate catch the moment people stand still: waiting for a collection, reading the hours, on their way out. Beside the till still beats the door, so treat these as the second placement, not the only one.'],
      ['🚐', 'Away from the shop', 'Cards are the answer when there is no counter at all — drivers, fitters, cleaners, mobile services, market stalls. Hand one over with the bill and the review page does the rest.'],
    ] as [$icon, $cardTitle, $body]): ?>
    <div class="col-md-6"><div class="card h-100 border-0 shadow-sm"><div class="card-body p-4">
      <h3 class="h5 fw-bold"><?= $icon ?> <?= e($cardTitle) ?></h3>
      <p class="text-muted mb-0"><?= e($body) ?></p>
    </div></div></div>
    <?php endforeach; ?>
  </div>

  <div class="row justify-content-center mt-5"><div class="col-lg-9">
    <h2 class="h3 fw-bold">How it works</h2>
    <ol class="text-muted">
      <li class="mb-2"><strong class="text-dark">Your review page comes first.</strong> Connect your Google
      listing in the dashboard — the <a href="/google-reviews">REVIEWS</a> starter kit does the whole setup in
      about fifteen minutes, printable QR included, and every stamp-card plan already has the page.</li>
      <li class="mb-2"><strong class="text-dark">You request the pieces for one location.</strong> Each kit is
      programmed to a specific shop's listing, so a stand never has to ask which shop somebody is standing in.</li>
      <li class="mb-2"><strong class="text-dark">We confirm the final total, then payment.</strong> Shipping and
      any tax included, in writing, before you commit to anything.</li>
      <li class="mb-2"><strong class="text-dark">We program the tap and print the QR.</strong> Both open your
      review page, and they carry different sources, so your dashboard separates kit taps, kit scans and your
      free printed materials.</li>
      <li><strong class="text-dark">You put them where people wait.</strong> Then check the numbers rather than
      your hopes: asks, Google-link clicks by placement, and the private notes that reached you first.</li>
    </ol>
    <p class="text-muted">Prefer to do it yourself? That's still a perfectly good answer. The dashboard walks you
    through writing your link to a blank NTAG215 or NTAG216 tag with a free phone app, and we don't lock the
    address to hardware we supplied. A kit is convenience, not a toll gate.</p>
  </div></div>

  <div class="row justify-content-center mt-5"><div class="col-lg-9">
    <h2 class="h3 fw-bold">The rules don't change because it's hardware</h2>
    <p class="text-muted">Everyone who taps gets the same page, with the Google review link shown before any
    rating is asked for and an identical thank-you whatever they leave. There's no screening, no request for a
    particular rating, and nothing offered in exchange for a review, because Google bans all three. We count
    taps, scans and Google-link clicks; clicks aren't reviews, Google doesn't tell anyone who finished one,
    and our reports never blur that line. Listing monitoring and dashboard replies are still waiting on Google
    approving our Business Profile access, and a kit doesn't change that date — when Google gives us one,
    existing shops get it without a plan change.</p>
  </div></div>

  <div class="row justify-content-center mt-5"><div class="col-lg-9">
    <h2 class="h3 fw-bold mb-3">Straight answers</h2>
    <div class="accordion" id="kitFaq">
      <?php foreach ($faqs as $i => [$q, $a]): ?>
      <div class="accordion-item">
        <h3 class="accordion-header">
          <button class="accordion-button <?= $i > 0 ? 'collapsed' : '' ?>" type="button" data-bs-toggle="collapse" data-bs-target="#kfaq<?= $i ?>">
            <?= e($q) ?>
          </button>
        </h3>
        <div id="kfaq<?= $i ?>" class="accordion-collapse collapse <?= $i === 0 ? 'show' : '' ?>" data-bs-parent="#kitFaq">
          <div class="accordion-body text-muted"><?= e($a) ?></div>
        </div>
      </div>
      <?php endforeach; ?>
    </div>
  </div></div>

  <div class="text-center mt-5">
    <h2 class="h4 fw-bold">Print first, if you're not sure</h2>
    <p class="text-muted">Fourteen days of the free trial and one printed counter card will tell you whether
    people tap in your shop at all. Order the hardware once the numbers say it's worth it.</p>
    <p>
      <?php if (!empty($isOwner)): ?><a class="btn btn-primary btn-lg" href="/dashboard/review-kits">Request a kit</a>
      <?php else: ?><a class="btn btn-primary btn-lg" href="/signup?plan=reviews&amp;interval=monthly">Start the REVIEWS trial</a><?php endif; ?>
    </p>
    <p class="text-muted small"><a href="/google-reviews">The REVIEWS plan</a> · <a href="/compare/tapfive">StampGrowth vs TapFive</a> ·
    <a href="/pricing">all plans</a> · <a href="/faq">FAQ</a></p>
  </div>
</section>
