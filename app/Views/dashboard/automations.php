<h1 class="h3 fw-bold"><span aria-hidden="true">🤖</span> Automations</h1>
<p class="text-muted">Prebuilt rules that bring customers back automatically. Toggle them, tune the thresholds, pick the channel.
<?php if ($smsDemo): ?><span class="badge text-bg-warning">SMS demo mode — add Twilio keys in .env to send real texts</span><?php endif; ?></p>
<div class="card border-0 shadow-sm mb-3"><div class="card-body d-flex justify-content-between align-items-center flex-wrap gap-2">
  <div>
    <h2 class="h5 mb-1">↩️ 30-day win-back sequence</h2>
    <div class="text-muted small">SMS + email steps at Day 0/2/5/10/15/21/25/30 for customers who
    stop visiting — double stamps, bonus stamp, promo code, then lapsed. Stops the moment they return.</div>
  </div>
  <a class="btn btn-primary" href="/dashboard/automations/winback">Open win-back</a>
</div></div>
<?php foreach ($rules as $rule):
  $tc = json_decode($rule['trigger_config'] ?? '', true) ?: [];
  $ac = json_decode($rule['action_config'] ?? '', true) ?: [];
?>
<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <form method="post" action="/dashboard/automations/<?= (int)$rule['id'] ?>">
    <?= csrf_field() ?>
    <div class="d-flex justify-content-between align-items-start flex-wrap gap-2">
      <div>
        <h2 class="h5 mb-1"><?= e($rule['name']) ?></h2>
        <div class="text-muted small">When: <strong><?= e($triggers[$rule['trigger_type']] ?? $rule['trigger_type']) ?></strong>
        <?php if ($rule['last_run_at']): ?>· Last run <?= e(time_ago($rule['last_run_at'])) ?><?php endif; ?></div>
      </div>
      <div class="form-check form-switch fs-5">
        <input class="form-check-input" type="checkbox" name="is_enabled" value="1" id="rule-<?= (int)$rule['id'] ?>" <?= $rule['is_enabled'] ? 'checked' : '' ?>>
        <label class="form-check-label small" for="rule-<?= (int)$rule['id'] ?>"><?= $rule['is_enabled'] ? 'On' : 'Off' ?></label>
      </div>
    </div>
    <div class="row g-2 mt-2">
      <?php if (in_array($rule['trigger_type'], ['no_visit_days', 'reward_unused_days'], true)): ?>
      <div class="col-md-2"><label class="form-label small">After (days)</label>
        <input name="days" type="number" min="1" class="form-control" value="<?= (int)($tc['days'] ?? 30) ?>" aria-label="After (days)"></div>
      <?php endif; ?>
      <div class="col-md-3"><label class="form-label small">Action</label>
        <select name="action_type" class="form-select" aria-label="Action">
          <?php foreach ($actions as $key => $label): ?>
          <option value="<?= e($key) ?>" <?= $rule['action_type'] === $key ? 'selected' : '' ?>><?= e($label) ?></option>
          <?php endforeach; ?>
        </select></div>
      <?php if ($rule['action_type'] === 'bonus_stamps'): ?>
      <div class="col-md-2"><label class="form-label small">Bonus stamps</label>
        <input name="stamps" type="number" min="1" class="form-control" value="<?= (int)($ac['stamps'] ?? 1) ?>" aria-label="Bonus stamps"></div>
      <?php endif; ?>
      <?php if ($rule['action_type'] === 'double_stamp_window'): ?>
      <div class="col-md-2"><label class="form-label small">Window (hours)</label>
        <input name="hours" type="number" min="1" class="form-control" value="<?= (int)($ac['hours'] ?? 4) ?>" aria-label="Window (hours)"></div>
      <?php endif; ?>
      <?php if (in_array($rule['action_type'], ['email', 'sms', 'push'], true)): ?>
      <div class="col-md-4"><label class="form-label small"><?= $rule['action_type'] === 'push' ? 'Push title' : 'Subject' ?></label>
        <input name="<?= $rule['action_type'] === 'push' ? 'title' : 'subject' ?>" class="form-control"
               value="<?= e($ac['subject'] ?? $ac['title'] ?? '') ?>"></div>
      <div class="col-md-12"><label class="form-label small">Message ({{name}} and {{business}} are filled in)</label>
        <textarea name="body" class="form-control" rows="2" aria-label="Message ({{name}} and {{business}} are filled in)"><?= e($ac['body'] ?? '') ?></textarea></div>
      <?php endif; ?>
    </div>
    <button class="btn btn-primary btn-sm mt-3">Save rule</button>
  </form>
</div></div>
<?php endforeach; ?>
<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Recent automation activity</h2>
  <?php if ($runs): ?><div class="table-responsive"><table class="table table-sm align-middle mb-0">
    <thead><tr><th>When</th><th>Rule</th><th>Customer</th><th>Action</th><th>Status</th></tr></thead><tbody>
    <?php foreach ($runs as $run): ?><tr>
      <td><?= e(time_ago($run['created_at'])) ?></td><td><?= e($run['rule_name']) ?></td>
      <td><?= e($run['customer_name'] ?? '—') ?></td><td><?= e(str_replace('_', ' ', $run['action_type'])) ?></td>
      <td><span class="badge text-bg-<?= in_array($run['status'], ['sent', 'applied'], true) ? 'success' : ($run['status'] === 'failed' ? 'danger' : 'warning') ?>"><?= e($run['status']) ?></span></td>
    </tr><?php endforeach; ?>
    </tbody></table></div>
  <?php else: ?><p class="text-muted mb-0">No automation runs yet — rules are evaluated by cron every few minutes.</p><?php endif; ?>
</div></div>
