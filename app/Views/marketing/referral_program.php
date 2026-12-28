<?php /** Public referral program page (build 20261213i). Expects $growthPrice, $examples, $isOwner. */ ?>
<section class="hero">
  <div class="container py-5 text-center" style="max-width:900px">
    <span class="badge text-bg-warning mb-3">StampGrowth Referral Program</span>
    <h1 class="display-4 fw-bold">Refer a business.<br>Get 6 months free.</h1>
    <p class="lead text-muted mt-3">Know another café, salon, ice cream shop or car wash still handing out
    paper punch cards? Send them your referral link. They start with a month on us — and once they pay
    for their first package, <strong>your next 6 months are free</strong>.</p>
    <div class="d-flex gap-2 flex-wrap justify-content-center mt-4">
      <?php if (!empty($isOwner)): ?>
        <a href="/dashboard/referrals" class="btn btn-primary btn-lg">Get my referral link</a>
        <a href="/pricing" class="btn btn-outline-secondary btn-lg">See pricing</a>
      <?php else: ?>
        <a href="/signup" class="btn btn-primary btn-lg">Start free trial</a>
        <a href="/login" class="btn btn-outline-secondary btn-lg">Log in to get my referral link</a>
      <?php endif; ?>
    </div>
    <p class="text-muted small mt-3">Refer as many businesses as you like · One bonus per referred business · Credits expire 24 months after earning, so unused months don't roll forever</p>
  </div>
</section>

<section class="container pb-5">
  <div class="row g-4 justify-content-center">
    <div class="col-md-5">
      <div class="card h-100 border-0 shadow-sm text-center">
        <div class="card-body p-4">
          
          <div class="text-muted small text-uppercase fw-bold mt-2">They get</div>
          <h2 class="fw-bold">1 month free</h2>
          <p class="text-muted mb-0">Your referred business gets a <strong>44-day free trial</strong> —
          the standard 14 days plus a free month (30-day extension). $0 today, first charge only after
          the extended trial ends, cancel anytime before then.</p>
        </div>
      </div>
    </div>
    <div class="col-md-5">
      <div class="card h-100 border-0 shadow text-center" style="outline:3px solid #6d28d9">
        <div class="card-body p-4">
          
          <div class="text-muted small text-uppercase fw-bold mt-2">You get</div>
          <h2 class="fw-bold">6 months free</h2>
          <p class="text-muted mb-0">After their <strong>first package payment</strong>, 6 free months land
          in your bonus balance and apply automatically at renewal as $0 invoices — one month at a time,
          no codes to remember.</p>
        </div>
      </div>
    </div>
  </div>
</section>

<section class="bg-light py-5">
  <div class="container">
    <h2 class="text-center fw-bold mb-4">How it works</h2>
    <div class="row g-4">
      <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
        <div class="display-5 fw-bold" aria-hidden="true">1</div><h3 class="h5 mt-3">Share your link</h3>
        <p class="text-muted">Every business on a stamp-card plan (LITE, GROWTH or PREMIUM) gets a personal referral link in
        <strong>Dashboard → Referrals</strong>. Text it, email it, or hand it over with your QR poster.</p>
      </div></div></div>
      <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
        <div class="display-5 fw-bold" aria-hidden="true">2</div><h3 class="h5 mt-3">They sign up &amp; get 44 days free</h3>
        <p class="text-muted">They create their stamp card with a <strong>44-day trial</strong> (14 days + 1 month
        free). Your bonus shows as <em>pending</em> in your tracking while they try it out.</p>
      </div></div></div>
      <div class="col-md-4"><div class="card h-100 border-0 shadow-sm"><div class="card-body text-center p-4">
        <div class="display-5 fw-bold" aria-hidden="true">3</div><h3 class="h5 mt-3">First payment unlocks your 6 months</h3>
        <p class="text-muted">When their trial ends and their first package payment succeeds, your
        <strong>6 free months</strong> are earned and start applying at your renewals automatically.</p>
      </div></div></div>
    </div>
  </div>
</section>

<section class="container py-5">
  <h2 class="text-center fw-bold mb-2">What could you earn?</h2>
  <p class="text-center text-muted mb-4">Example value on the GROWTH plan ($<?= number_format((float)$growthPrice, 2) ?>/month).
  Your free months are worth your own plan's monthly price.</p>
  <div class="table-responsive" style="max-width:760px;margin:0 auto">
    <table class="table table-bordered align-middle text-center bg-white shadow-sm">
      <thead><tr>
        <th>Businesses you refer (that pay)</th>
        <th>Free months you earn</th>
        <th>Value at GROWTH $<?= number_format((float)$growthPrice, 2) ?>/mo</th>
      </tr></thead>
      <tbody>
        <?php foreach ($examples as $ex): ?>
        <tr>
          <td class="fw-bold"><?= (int)$ex['businesses'] ?></td>
          <td><?= (int)$ex['months'] ?> months free</td>
          <td class="fw-bold text-success">$<?= number_format((float)$ex['value'], 2) ?></td>
        </tr>
        <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <p class="text-center text-muted small">Refer 2 businesses a year and StampGrowth can pay for itself —
  refer 4 and you've covered two years on GROWTH.</p>
</section>

<section class="bg-light py-5">
  <div class="container" style="max-width:860px">
    <h2 class="text-center fw-bold mb-2">Track every bonus in your dashboard</h2>
    <p class="text-center text-muted mb-4">No spreadsheets, no guessing. Dashboard → Referrals shows clicks,
    signups, first payments and your free-month balance in real time.</p>
    <div class="card border-0 shadow-sm">
      <div class="card-body p-4">
        <div class="d-flex flex-wrap gap-4 justify-content-between text-center mb-4">
          <div><div class="fs-3 fw-bold">12</div><div class="text-muted small">Link clicks</div></div>
          <div><div class="fs-3 fw-bold">3</div><div class="text-muted small">Signups</div></div>
          <div><div class="fs-3 fw-bold">2</div><div class="text-muted small">Paid conversions</div></div>
          <div><div class="fs-3 fw-bold text-success">9</div><div class="text-muted small">Free months remaining</div></div>
        </div>
        <div class="table-responsive">
          <table class="table align-middle mb-0">
            <thead><tr><th>Referred business</th><th>Status</th><th class="text-end">Months left</th></tr></thead>
            <tbody>
              <tr><td>Daily Grind Coffee</td><td><span class="badge text-bg-secondary">Pending first payment</span></td><td class="text-end">6 on payment</td></tr>
              <tr><td>Glow Studio Salon</td><td><span class="badge text-bg-success">Earned</span></td><td class="text-end">6</td></tr>
              <tr><td>Suds Car Wash</td><td><span class="badge text-bg-primary">Applying</span></td><td class="text-end">3 of 6</td></tr>
              <tr><td>Bloom Bakery</td><td><span class="badge text-bg-dark">Applied</span></td><td class="text-end">0 of 6</td></tr>
            </tbody>
          </table>
        </div>
        <p class="text-muted small mt-3 mb-0">Illustrative preview. Your dashboard shows your real referrals,
        first-payment dates, months earned / remaining / applied, and each credit's expiry date.</p>
      </div>
    </div>
  </div>
</section>

<section class="container py-5" style="max-width:820px">
  <h2 class="text-center fw-bold mb-4">Referral questions</h2>
  <div class="accordion" id="referralFaq">
    <?php
    $faqs = [
      ['When exactly do I earn my 6 months?',
       'When the business you referred makes its first package payment — that is, after their 44-day trial ends and the first charge succeeds. Signing up or starting the trial alone does not earn the bonus; until then it shows as “pending first payment” in your tracking.'],
      ['What does the business I refer get?',
       '1 month free, applied as a 30-day extension on the standard 14-day trial — a 44-day free trial in total. They pay $0 today and are charged only after the extended trial ends, and can cancel anytime before then.'],
      ['Do my free months expire?',
       'Yes — credits expire 24 months after they are earned, so there is plenty of time to use them. Your dashboard shows the expiry date on every bonus.'],
      ['What if they cancel or get a refund?',
       'If the referred business cancels during trial, the pending bonus is removed. If their first payment is cancelled or refunded within 30 days, any unapplied free months from that referral are revoked. Months you already used are not clawed back.'],
      ['Can bonuses stack?',
       'Yes. Every referred business that pays earns you another 6 months, and the balance stacks — refer 2 and you have 12 free months, refer 4 and you have 24. One bonus per referred business.'],
      ['What if I change plans?',
       'Your free-month balance stays with your business. Each free month applies at renewal as a $0 invoice worth your current plan’s monthly price (on quarterly/yearly plans it extends your period by one month at the monthly value).'],
      ['How are free months applied?',
       'Automatically, one month at a time at renewal — you will see a $0 invoice and your period extended by a month, with the application recorded in your bonus tracking history.'],
    ];
    foreach ($faqs as $i => [$q, $a]): ?>
    <div class="accordion-item">
      <h3 class="accordion-header">
        <button class="accordion-button <?= $i ? 'collapsed' : '' ?>" type="button"
          data-bs-toggle="collapse" data-bs-target="#refFaq<?= $i ?>"><?= e($q) ?></button>
      </h3>
      <div id="refFaq<?= $i ?>" class="accordion-collapse collapse <?= $i ? '' : 'show' ?>" data-bs-parent="#referralFaq">
        <div class="accordion-body text-muted"><?= e($a) ?></div>
      </div>
    </div>
    <?php endforeach; ?>
  </div>
  <p class="text-muted small mt-4">Terms: one 6-month bonus per referred business, earned only after their first
  paid package (not at signup or during trial). Referred businesses receive 1 month free as a 30-day trial
  extension (44-day trial). Free months apply one at a time at renewal as $0 invoices and expire 24 months
  after earning. Cancel/refund of the first payment within 30 days revokes unapplied months. Self-referrals
  and duplicate businesses do not earn bonuses.</p>
</section>

<section class="container pb-5">
  <div class="cta-band text-center text-white p-5 rounded-4">
    <h2 class="fw-bold">Your next 6 months could be free</h2>
    <p class="lead">Start your trial, grab your referral link, and send it to one business owner you know.</p>
    <div class="d-flex gap-2 flex-wrap justify-content-center">
      <?php if (!empty($isOwner)): ?>
        <a href="/dashboard/referrals" class="btn btn-warning btn-lg fw-bold">Get my referral link</a>
      <?php else: ?>
        <a href="/signup" class="btn btn-warning btn-lg fw-bold">Start free trial</a>
        <a href="/login" class="btn btn-outline-light btn-lg">Log in to get my referral link</a>
      <?php endif; ?>
    </div>
  </div>
</section>
