<h1 class="h3 fw-bold"><span aria-hidden="true">↩️</span> Win-back sequence <span class="badge text-bg-primary">GROWTH+</span></h1>
<p class="text-muted">A 30-day SMS + email sequence that starts when a customer hasn't visited for
<?= (int)$settings['trigger_days'] ?> days and stops the moment they return — with a welcome-back
double-stamp window. Day 5 and Day 21 run A/B tests; after Day 30 the customer is marked lapsed.
<?php if ($smsDemo): ?><span class="badge text-bg-warning">SMS demo mode — add Twilio keys in .env to send real texts</span><?php endif; ?></p>

<div class="row g-3 mb-3">
  <?php foreach (['enrolled' => 'Enrolled', 'active' => 'Active', 'returned' => 'Returned', 'lapsed' => 'Lapsed', 'opted_out' => 'Opted out'] as $key => $label): ?>
  <div class="col-6 col-md"><div class="card border-0 shadow-sm text-center"><div class="card-body py-3">
    <div class="fs-3 fw-bold"><?= (int)$stats['counts'][$key] ?></div>
    <div class="text-muted small"><?= e($label) ?></div>
  </div></div></div>
  <?php endforeach; ?>
</div>

<div class="row g-3">
<div class="col-lg-5">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Settings</h2>
  <form method="post" action="/dashboard/automations/winback/settings">
    <?= csrf_field() ?>
    <div class="form-check form-switch fs-5 mb-2">
      <input class="form-check-input" type="checkbox" name="is_enabled" value="1" id="wb-enabled" <?= $settings['is_enabled'] ? 'checked' : '' ?>>
      <label class="form-check-label small" for="wb-enabled">Sequence <?= $settings['is_enabled'] ? 'on' : 'off' ?></label>
    </div>
    <div class="row g-2">
      <div class="col-6"><label class="form-label small">Start after no visit for</label>
        <select name="trigger_days" class="form-select" aria-label="Start after no visit for">
          <?php foreach ([21, 30, 45] as $days): ?>
          <option value="<?= $days ?>" <?= (int)$settings['trigger_days'] === $days ? 'selected' : '' ?>><?= $days ?> days</option>
          <?php endforeach; ?>
        </select></div>
      <div class="col-6"><label class="form-label small">Day 21/25 discount %</label>
        <input name="discount_percent" type="number" min="1" max="90" class="form-control" value="<?= (int)$settings['discount_percent'] ?>" aria-label="Day 21/25 discount %"></div>
      <div class="col-6"><label class="form-label small">New menu item 1 (Day 2)</label>
        <input name="menu_item_1" class="form-control" value="<?= e($settings['menu_item_1']) ?>" aria-label="New menu item 1 (Day 2)"></div>
      <div class="col-6"><label class="form-label small">New menu item 2 (Day 2)</label>
        <input name="menu_item_2" class="form-control" value="<?= e($settings['menu_item_2']) ?>" aria-label="New menu item 2 (Day 2)"></div>
      <div class="col-6"><label class="form-label small">Free add-on (Day 30)</label>
        <input name="addon_text" class="form-control" value="<?= e($settings['addon_text']) ?>" aria-label="Free add-on (Day 30)"></div>
      <div class="col-3"><label class="form-label small">SMS from (hour)</label>
        <input name="quiet_start_hour" type="number" min="0" max="23" class="form-control" value="<?= (int)$settings['quiet_start_hour'] ?>" aria-label="SMS from (hour)"></div>
      <div class="col-3"><label class="form-label small">SMS until (hour)</label>
        <input name="quiet_end_hour" type="number" min="0" max="23" class="form-control" value="<?= (int)$settings['quiet_end_hour'] ?>" aria-label="SMS until (hour)"></div>
    </div>
    <div class="form-text">SMS only sends between these hours in the customer's local time
      (default 11:00–19:00), at most 1 marketing message per customer per 48 hours across
      campaigns, automations and this sequence. Steps outside the window are deferred, never skipped.</div>
    <div class="form-check form-switch mt-2">
      <input class="form-check-input" type="checkbox" name="ab_enabled" value="1" id="wb-ab" <?= $settings['ab_enabled'] ? 'checked' : '' ?>>
      <label class="form-check-label small" for="wb-ab">A/B tests (Day 5 double stamps vs free stamp, Day 21 subject)</label>
    </div>
    <button class="btn btn-primary btn-sm mt-3">Save settings</button>
  </form>
</div></div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Redeem a promo code</h2>
  <p class="text-muted small">Day 21 codes (WB-XXXXXX) are one-time: the customer chooses their
  reward 2 stamps early or <?= (int)$settings['discount_percent'] ?>% off. Staff can also redeem at
  <a href="/staff/promo">/staff/promo</a>.</p>
  <form method="get" action="/dashboard/automations/winback" class="d-flex gap-2">
    <input name="code" class="form-control text-uppercase" placeholder="WB-ABC234" value="<?= e($promoCode) ?>" aria-label="WB-ABC234">
    <button class="btn btn-outline-primary">Look up</button>
  </form>
  <?php if ($promoCode !== '' && !$promo): ?>
    <div class="alert alert-danger mt-2 mb-0">Code not found for this business.</div>
  <?php elseif ($promo): ?>
    <div class="mt-2 small">
      <strong><?= e($promo['code']) ?></strong> · <?= e($promo['customer_name'] ?? '—') ?> ·
      <?= (int)$promo['discount_percent'] ?>% off or early reward ·
      expires <?= e($promo['expires_at'] ? date('M j, Y', strtotime($promo['expires_at'])) : '—') ?> ·
      <span class="badge text-bg-<?= $promo['effective_status'] === 'active' ? 'success' : 'secondary' ?>"><?= e($promo['effective_status']) ?></span>
      <?php if ($promo['stamps_count'] !== null): ?>
      <div class="text-muted">Card: <?= (int)$promo['stamps_count'] ?> of <?= (int)$promo['stamps_required'] ?> stamps
        <?= $promo['early_reward_eligible'] ? '— early reward available' : '— too far from the reward for early redemption' ?></div>
      <?php endif; ?>
    </div>
    <?php if ($promo['effective_status'] === 'active'): ?>
    <form method="post" action="/dashboard/automations/winback/promo/redeem" class="mt-2">
      <?= csrf_field() ?>
      <input type="hidden" name="code" value="<?= e($promo['code']) ?>">
      <div class="d-flex gap-2 flex-wrap">
        <button name="redeem_as" value="discount" class="btn btn-primary btn-sm">Redeem <?= (int)$promo['discount_percent'] ?>% off</button>
        <button name="redeem_as" value="early_reward" class="btn btn-outline-primary btn-sm" <?= $promo['early_reward_eligible'] ? '' : 'disabled' ?>>Redeem reward early</button>
      </div>
    </form>
    <?php endif; ?>
  <?php endif; ?>
</div></div>
</div>

<div class="col-lg-7">
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Per-step results <span class="text-muted small">(returned within 7 days of the step)</span></h2>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Step</th><th>Channel</th><th>Sent</th><th>Returned ≤7d</th><th>Return rate</th></tr></thead>
    <tbody>
    <?php foreach ($stats['steps'] as $step): ?>
      <tr><td>Day <?= (int)$step['day'] ?></td><td><?= e(strtoupper($step['channel'])) ?></td>
      <td><?= (int)$step['sent'] ?></td><td><?= (int)$step['returned'] ?></td>
      <td><?= $step['rate'] === null ? '—' : e($step['rate']) . '%' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <h3 class="h6 mt-3">A/B results</h3>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Test</th><th>Variant</th><th>Sent</th><th>Returned ≤7d</th><th>Return rate</th></tr></thead>
    <tbody>
    <?php foreach ($stats['ab'] as $row): ?>
      <tr><td>Day <?= (int)$row['day'] ?> <?= $row['day'] === 5 ? ($row['variant'] === 'A' ? '(double stamps)' : '(1 free stamp)') : '(subject)' ?></td>
      <td><?= e($row['variant']) ?></td><td><?= (int)$row['sent'] ?></td><td><?= (int)$row['returned'] ?></td>
      <td><?= $row['rate'] === null ? '—' : e($row['rate']) . '%' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
</div></div>

<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Recent enrollments</h2>
  <?php if ($stats['recent']): ?>
  <div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>Customer</th><th>Enrolled</th><th>Step</th><th>Status</th><th>A/B</th><th>Next</th></tr></thead>
    <tbody>
    <?php foreach ($stats['recent'] as $row): ?>
      <tr><td><?= e($row['customer_name']) ?></td>
      <td><?= e(time_ago($row['enrolled_at'])) ?></td>
      <td><?= (int)$row['current_step'] < 0 ? '—' : 'Day ' . (int)$row['current_step'] ?></td>
      <td><span class="badge text-bg-<?= $row['status'] === 'returned' ? 'success' : ($row['status'] === 'active' ? 'primary' : 'secondary') ?>"><?= e(str_replace('_', ' ', $row['status'])) ?></span></td>
      <td class="small">D5:<?= e($row['variant_day5']) ?> D21:<?= e($row['variant_day21']) ?></td>
      <td class="small"><?= $row['next_step_at'] ? e(date('M j, g:ia', strtotime($row['next_step_at']))) : '—' ?></td></tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?>
  <p class="text-muted mb-0">No enrollments yet — cron enrolls customers automatically once they
  pass the no-visit trigger.</p>
  <?php endif; ?>
</div></div>
</div>
</div>

<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Message previews <span class="text-muted small">(sample customer Alex, 6 stamps)</span></h2>
  <div class="row g-3">
  <?php foreach ($previews as $preview): ?>
    <div class="col-md-6"><div class="border rounded p-3 h-100">
      <div class="small text-muted mb-1">
        <?= $preview['day'] < 0 ? 'Welcome back' : 'Day ' . (int)$preview['day'] ?>
        · <?= e(strtoupper($preview['channel'])) ?>
        <?php if (($preview['day'] === 5 || $preview['day'] === 21)): ?>· variant <?= e($preview['variant']) ?><?php endif; ?>
      </div>
      <?php if ($preview['subject']): ?><div><strong><?= e($preview['subject']) ?></strong></div><?php endif; ?>
      <?php if ($preview['preview']): ?><div class="text-muted small"><?= e($preview['preview']) ?></div><?php endif; ?>
      <div class="small mt-1"><?= nl2br(e($preview['body'])) ?></div>
    </div></div>
  <?php endforeach; ?>
  </div>
</div></div>
