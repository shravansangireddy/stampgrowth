<div class="d-flex justify-content-between flex-wrap gap-2">
  <h1 class="h3 fw-bold">Staff &amp; sellers</h1>
  <span class="text-muted">Using <?= $usage['sellers_used'] ?> of <?= (int)$usage['plan']['max_sellers'] < 0 ? 'unlimited' : (int)$usage['plan']['max_sellers'] ?> staff profiles on <?= e($usage['plan']['name']) ?> — you, the owner, don't count toward the limit</span>
</div>
<p class="text-muted">Staff log in with email + password, or business code <strong><?= e($business['business_code']) ?></strong> + their 4-digit PIN. They only see their assigned locations.</p>
<div class="card border-0 shadow-sm mb-3"><div class="card-body table-responsive">
<table class="table align-middle mb-0">
<thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Locations</th><th>Active</th><th></th></tr></thead><tbody>
<?php foreach ($staff as $member): ?>
<tr>
  <td><strong><?= e($member['name']) ?></strong></td>
  <td><?= e($member['email']) ?></td>
  <td><span class="badge text-bg-<?= $member['role'] === 'owner' ? 'primary' : 'light' ?>"><?= e($member['role']) ?></span><?php if ($member['role'] === 'owner'): ?> <span class="text-muted small">not counted</span><?php endif; ?></td>
  <td><?= e($member['location_names'] ?: ($member['role'] === 'owner' ? 'All locations' : '—')) ?></td>
  <td><?= $member['is_active'] ? '✓' : '✗' ?></td>
  <td class="text-end">
    <button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#edit-staff-<?= (int)$member['id'] ?>">Edit</button>
    <?php if ($member['role'] !== 'owner'): ?>
    <form method="post" action="/dashboard/staff/<?= (int)$member['id'] ?>/delete" class="d-inline" onsubmit="return confirm('Remove this staff member?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Remove</button></form>
    <?php endif; ?>
  </td>
</tr>
<tr class="collapse" id="edit-staff-<?= (int)$member['id'] ?>"><td colspan="6">
  <form method="post" action="/dashboard/staff" class="row g-2">
    <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$member['id'] ?>">
    <div class="col-md-3"><label class="form-label small">Name</label><input name="name" class="form-control" value="<?= e($member['name']) ?>" required aria-label="Name"></div>
    <div class="col-md-3"><label class="form-label small">Email</label><input name="email" type="email" class="form-control" value="<?= e($member['email']) ?>" required aria-label="Email"></div>
    <div class="col-md-2"><label class="form-label small">New PIN (4 digits)</label><input name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="form-control" placeholder="Leave blank to keep" aria-label="New PIN (4 digits)"></div>
    <div class="col-md-2"><label class="form-label small">New password</label><input name="password" type="password" class="form-control" placeholder="Leave blank to keep" aria-label="New password"></div>
    <div class="col-md-2"><label class="form-label small">Role <?= !$roleControl ? '<span class="badge text-bg-secondary">GROWTH+</span>' : '' ?></label>
      <select name="role" class="form-select" <?= !$roleControl ? 'disabled' : '' ?> aria-label="Role">
        <option value="staff" <?= $member['role'] === 'staff' ? 'selected' : '' ?>>Staff</option>
        <option value="manager" <?= $member['role'] === 'manager' ? 'selected' : '' ?>>Manager</option>
      </select></div>
    <div class="col-md-8"><label class="form-label small">Assigned locations</label><div class="d-flex gap-3 flex-wrap">
      <?php $assigned = array_filter(explode(',', (string)$member['location_ids'])); foreach ($locations as $loc): ?>
      <label class="form-check"><input type="checkbox" name="location_ids[]" value="<?= (int)$loc['id'] ?>" class="form-check-input" <?= in_array((string)$loc['id'], $assigned) ? 'checked' : '' ?>> <?= e($loc['name']) ?></label>
      <?php endforeach; ?></div></div>
    <div class="col-md-2 form-check align-self-end"><input type="checkbox" name="is_active" value="1" class="form-check-input" <?= $member['is_active'] ? 'checked' : '' ?> id="staff-active-<?= (int)$member['id'] ?>"><label class="form-check-label" for="staff-active-<?= (int)$member['id'] ?>">Active</label></div>
    <div class="col-md-2 align-self-end"><button class="btn btn-primary w-100">Save</button></div>
  </form>
</td></tr>
<?php endforeach; ?>
</tbody></table>
</div></div>


<div class="card border-0 shadow-sm mb-3"><div class="card-body">
  <h2 class="h5">Invite staff by email</h2>
  <p class="text-muted small">They set their own password and PIN from the emailed link (works for 7 days). No starter password to share.</p>
  <form method="post" action="/dashboard/staff/invite" class="row g-2">
    <?= csrf_field() ?>
    <div class="col-md-3"><label class="form-label small" for="invite-name">Name</label><input id="invite-name" name="name" class="form-control" required></div>
    <div class="col-md-3"><label class="form-label small" for="invite-email">Email</label><input id="invite-email" name="email" type="email" class="form-control" required></div>
    <div class="col-md-2"><label class="form-label small" for="invite-role">Role</label>
      <select id="invite-role" name="role" class="form-select"><option value="staff">Staff</option><option value="manager" <?= !$roleControl ? 'disabled' : '' ?>>Manager <?= !$roleControl ? '(GROWTH+)' : '' ?></option></select></div>
    <div class="col-md-2 align-self-end"><button class="btn btn-primary w-100">Send invitation</button></div>
    <div class="col-12"><span class="form-label small d-block">Assigned locations</span><div class="d-flex gap-3 flex-wrap">
      <?php foreach ($locations as $loc): ?>
      <label class="form-check"><input type="checkbox" name="location_ids[]" value="<?= (int)$loc['id'] ?>" class="form-check-input" checked> <?= e($loc['name']) ?></label>
      <?php endforeach; ?></div></div>
  </form>
  <h3 class="h6 mt-4">Pending invitations</h3>
  <?php if (empty($invitations)): ?>
    <p class="text-muted small mb-0">No pending invitations.</p>
  <?php else: ?>
  <table class="table align-middle mb-0">
    <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Expires</th><th></th></tr></thead><tbody>
    <?php foreach ($invitations as $inv): ?>
    <tr>
      <td><strong><?= e($inv['name']) ?></strong></td>
      <td><?= e($inv['email']) ?></td>
      <td><span class="badge text-bg-light"><?= e($inv['role']) ?></span></td>
      <td><?= e(date('M j, Y', strtotime($inv['expires_at']))) ?></td>
      <td class="text-end">
        <form method="post" action="/dashboard/staff/invite/<?= (int)$inv['id'] ?>/resend" class="d-inline"><?= csrf_field() ?><button class="btn btn-sm btn-outline-primary">Resend</button></form>
        <form method="post" action="/dashboard/staff/invite/<?= (int)$inv['id'] ?>/cancel" class="d-inline" onsubmit="return confirm('Cancel this invitation?')"><?= csrf_field() ?><button class="btn btn-sm btn-outline-danger">Cancel</button></form>
      </td>
    </tr>
    <?php endforeach; ?>
    </tbody></table>
  <?php endif; ?>
</div></div>

<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Add staff member directly</h2>
  <form method="post" action="/dashboard/staff" class="row g-2">
    <?= csrf_field() ?>
    <div class="col-md-3"><label class="form-label small">Name</label><input name="name" class="form-control" required aria-label="Name"></div>
    <div class="col-md-3"><label class="form-label small">Email</label><input name="email" type="email" class="form-control" required aria-label="Email"></div>
    <div class="col-md-2"><label class="form-label small">Password</label><input name="password" type="text" class="form-control" placeholder="Set a starter password" aria-label="Password"></div>
    <div class="col-md-2"><label class="form-label small">PIN (4 digits)</label><input name="pin" inputmode="numeric" pattern="[0-9]{4}" maxlength="4" class="form-control" placeholder="1234" aria-label="PIN (4 digits)"></div>
    <div class="col-md-2"><label class="form-label small">Role</label>
      <select name="role" class="form-select" aria-label="Role"><option value="staff">Staff</option><option value="manager" <?= !$roleControl ? 'disabled' : '' ?>>Manager <?= !$roleControl ? '(GROWTH+)' : '' ?></option></select></div>
    <div class="col-md-10"><label class="form-label small">Assigned locations</label><div class="d-flex gap-3 flex-wrap">
      <?php foreach ($locations as $loc): ?>
      <label class="form-check"><input type="checkbox" name="location_ids[]" value="<?= (int)$loc['id'] ?>" class="form-check-input" checked> <?= e($loc['name']) ?></label>
      <?php endforeach; ?></div></div>
    <div class="col-md-2 align-self-end"><button class="btn btn-primary w-100">Add staff</button></div>
  </form>
</div></div>
