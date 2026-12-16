<div class="row g-2">
  <div class="col-md-4"><label class="form-label small">Name</label><input name="name" class="form-control" value="<?= e($p['name'] ?? 'Loyalty card') ?>" required></div>
  <div class="col-md-3"><label class="form-label small">Type</label>
    <select name="type" class="form-select">
      <option value="stamp" <?= ($p['type'] ?? 'stamp') === 'stamp' ? 'selected' : '' ?>>Stamp card</option>
      <option value="points" <?= ($p['type'] ?? '') === 'points' ? 'selected' : '' ?>>Points per $</option>
      <option value="tiers" <?= ($p['type'] ?? '') === 'tiers' ? 'selected' : '' ?>>Visit tiers</option>
    </select></div>
  <div class="col-md-5"><label class="form-label small">Reward description</label><input name="reward_description" class="form-control" value="<?= e($p['reward_description'] ?? 'Free item') ?>" required></div>
  <div class="col-md-4"><label class="form-label small">Stamps required (any number, 2–50)</label>
    <div class="d-flex gap-1 align-items-center flex-wrap">
      <?php foreach ([5, 8, 10, 12] as $preset): ?>
      <button type="button" class="btn btn-outline-primary btn-sm" onclick="this.closest('form').querySelector('[name=stamps_required]').value=<?= $preset ?>"><?= $preset ?></button>
      <?php endforeach; ?>
      <input name="stamps_required" type="number" min="2" max="50" step="1" required class="form-control" style="max-width:90px" value="<?= (int)($p['stamps_required'] ?? 10) ?>">
    </div>
    <div class="form-text">Existing customers keep their progress; reward triggers when the new count is reached.</div>
  </div>
  <div class="col-md-2"><label class="form-label small">Points per $</label><input name="points_per_dollar" type="number" step="0.5" min="0" class="form-control" value="<?= e($p['points_per_dollar'] ?? 1) ?>"></div>
  <div class="col-md-2"><label class="form-label small">Points for reward</label><input name="points_required" type="number" min="10" class="form-control" value="<?= (int)($p['points_required'] ?? 100) ?>"></div>
  <div class="col-md-2"><label class="form-label small">Welcome bonus</label><input name="welcome_bonus" type="number" min="0" class="form-control" value="<?= (int)($p['welcome_bonus'] ?? 1) ?>"></div>
  <div class="col-md-2"><label class="form-label small">Expiry days (0=never)</label><input name="expiry_days" type="number" min="0" class="form-control" value="<?= (int)($p['expiry_days'] ?? 0) ?>"></div>
  <div class="col-md-2"><label class="form-label small">Location (optional)</label>
    <select name="location_id" class="form-select"><option value="">All locations</option>
    <?php foreach ($locations as $loc): ?><option value="<?= (int)$loc['id'] ?>" <?= (int)($p['location_id'] ?? 0) === (int)$loc['id'] ? 'selected' : '' ?>><?= e($loc['name']) ?></option><?php endforeach; ?>
    </select></div>
  <div class="col-md-2"><label class="form-label small">Max stamps/day</label><input name="max_stamps_per_day" type="number" min="0" class="form-control" value="<?= (int)($p['max_stamps_per_day'] ?? 3) ?>"></div>
  <div class="col-md-2"><label class="form-label small">Cooldown minutes</label><input name="cooldown_minutes" type="number" min="0" class="form-control" value="<?= (int)($p['cooldown_minutes'] ?? 60) ?>"></div>
  <div class="col-md-5"><label class="form-label small">Birthday reward</label><input name="birthday_reward" class="form-control" value="<?= e($p['birthday_reward'] ?? '') ?>" placeholder="e.g. Free dessert"></div>
  <div class="col-md-6 form-check form-switch align-self-end pb-2">
    <input type="checkbox" name="milestone_push_enabled" value="1" class="form-check-input" id="prog-milestone-<?= (int)($p['id'] ?? 0) ?>" <?= !isset($p['milestone_push_enabled']) || $p['milestone_push_enabled'] ? 'checked' : '' ?>>
    <label class="form-check-label" for="prog-milestone-<?= (int)($p['id'] ?? 0) ?>">Milestone push notifications (1 stamp to reward + reward ready; points at 90%/100%)</label>
  </div>
  <div class="col-md-3 form-check align-self-end pb-2">
    <input type="checkbox" name="is_active" value="1" class="form-check-input" id="prog-active-<?= (int)($p['id'] ?? 0) ?>" <?= !isset($p['is_active']) || $p['is_active'] ? 'checked' : '' ?>>
    <label class="form-check-label" for="prog-active-<?= (int)($p['id'] ?? 0) ?>">Active</label>
  </div>
</div>
