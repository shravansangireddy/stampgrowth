<div class="d-flex justify-content-between flex-wrap gap-2">
  <h1 class="h3 fw-bold">Customers</h1>
  <a class="btn btn-outline-primary" href="/dashboard/customers/export.csv">Download customer list (CSV)</a>
  <form method="get" class="d-flex gap-2">
    <input name="q" value="<?= e($q) ?>" class="form-control" placeholder="Search name, email, phone, tag…" aria-label="Search name, email, phone, tag">
    <button class="btn btn-outline-primary">Search</button>
  </form>
</div>
<div class="card border-0 shadow-sm"><div class="card-body table-responsive">
<table class="table align-middle mb-0">
<thead><tr><th>Customer</th><th>Contact</th><th>Tags</th><th>Visits</th><th>Stamps</th><th>Rewards</th><th>Last visit</th><th></th></tr></thead><tbody>
<?php foreach ($customers as $c): ?>
<tr>
  <td><strong><?= e($c['name']) ?></strong><?php if ($c['birthday']): ?><div class="small text-muted">🎂 <?= e(date('M j', strtotime($c['birthday']))) ?></div><?php endif; ?>
    <?php $rev = $reviewLatest[(int)$c['id']] ?? null; if ($rev): ?>
    <div class="mt-1"><?php if (!empty($rev['clicked_at'])): ?>
      <span class="badge text-bg-success" title="They opened your Google review link. Google does not report whether they finished a review.">⭐ Review link clicked <?= e(date('M j, Y', strtotime($rev['clicked_at']))) ?></span>
    <?php elseif (!empty($rev['created_at'])): ?>
      <span class="badge text-bg-light">⭐ Review asked <?= e(date('M j, Y', strtotime($rev['created_at']))) ?><?= !empty($rev['dismissed_at']) ? ' · dismissed' : '' ?></span>
    <?php endif; ?></div>
    <?php endif; ?></td>
  <td class="small"><?= e($c['email']) ?><br><?= e($c['phone']) ?>
    <div class="mt-1"><?php if (empty($c['consent'])): ?><span class="badge text-bg-secondary">🔕 Unsubscribed</span>
    <?php elseif ((int)($c['push_devices'] ?? 0) > 0): ?><span class="badge text-bg-success">🔔 Wallet notifications on · <?= (int)$c['push_devices'] ?> device<?= (int)$c['push_devices'] === 1 ? '' : 's' ?></span>
    <?php else: ?><span class="badge text-bg-light">🔕 Wallet notifications off</span><?php endif; ?></div></td>
  <td><?php foreach (array_filter(array_map('trim', explode(',', (string)$c['tags']))) as $tag): ?><span class="badge text-bg-light"><?= e($tag) ?></span> <?php endforeach; ?></td>
  <td><?= (int)$c['total_visits'] ?></td>
  <td><?= (int)$c['total_stamps'] ?></td>
  <td><?= (int)$c['available_rewards'] ?></td>
  <td><?= e($c['last_visit_at'] ? time_ago($c['last_visit_at']) : '—') ?></td>
  <td class="text-end"><button class="btn btn-sm btn-outline-primary" data-bs-toggle="collapse" data-bs-target="#cust-<?= (int)$c['id'] ?>">Manage</button></td>
</tr>
<tr class="collapse" id="cust-<?= (int)$c['id'] ?>"><td colspan="8">
  <div class="row g-3">
    <div class="col-md-6">
      <form method="post" action="/dashboard/customers/<?= (int)$c['id'] ?>">
        <?= csrf_field() ?>
        <div class="mb-2"><label class="form-label small">Tags (comma separated)</label><input name="tags" class="form-control" value="<?= e($c['tags']) ?>" placeholder="vip, weekend" aria-label="Tags (comma separated)"></div>
        <div class="mb-2"><label class="form-label small">Notes</label><textarea name="notes" class="form-control" rows="2" aria-label="Notes"><?= e($c['notes']) ?></textarea></div>
        <button class="btn btn-primary btn-sm">Save tags &amp; notes</button>
      </form>
    </div>
    <div class="col-md-6">
      <form method="post" action="/dashboard/customers/<?= (int)$c['id'] ?>/adjust">
        <?= csrf_field() ?>
        <div class="row g-2">
          <div class="col-5"><label class="form-label small">Program</label>
            <select name="program_id" class="form-select" aria-label="Program"><?php foreach ($programs as $p): ?><option value="<?= (int)$p['id'] ?>"><?= e($p['name']) ?></option><?php endforeach; ?></select></div>
          <div class="col-3"><label class="form-label small">Stamps</label><input name="quantity" type="number" min="1" value="1" class="form-control" aria-label="Stamps"></div>
          <div class="col-4"><label class="form-label small">Reason *</label><input name="reason" class="form-control" required placeholder="e.g. Missed stamp yesterday" aria-label="Reason"></div>
        </div>
        <button class="btn btn-warning btn-sm mt-2">Manual stamp adjust</button>
        <div class="form-text">Adjustments are audit-logged with your reason.</div>
      </form>
    </div>
    <div class="col-12">
      <hr class="my-1">
      <h3 class="h6 fw-bold mt-2">🔔 Send a wallet notification to <?= e($c['name']) ?></h3>
      <?php if (empty($c['consent'])): ?>
        <p class="small text-muted mb-0">They unsubscribed from notifications, so StampGrowth will not send them one. Only they can turn notifications back on, in their wallet.</p>
      <?php elseif ((int)($c['push_devices'] ?? 0) === 0): ?>
        <p class="small text-muted mb-0">They have not enabled notifications on any device yet, so there is nowhere to deliver one. Next time they visit, ask them to open their StampGrowth wallet and tap “Enable lock-screen notifications” — on iPhone they need to add it to the home screen first.</p>
      <?php else: ?>
      <form method="post" action="/dashboard/customers/<?= (int)$c['id'] ?>/notify"
            onsubmit="return confirm('Send this wallet notification now? It will appear on their lock screen.')">
        <?= csrf_field() ?>
        <div class="row g-2">
          <div class="col-md-4"><label class="form-label small" for="notify-title-<?= (int)$c['id'] ?>">Title (60 characters max)</label>
            <input id="notify-title-<?= (int)$c['id'] ?>" name="title" class="form-control" maxlength="60" required
                   value="<?= e(mb_substr($business['name'], 0, 60)) ?>"></div>
          <div class="col-md-8"><label class="form-label small" for="notify-msg-<?= (int)$c['id'] ?>">Message (180 characters max)</label>
            <input id="notify-msg-<?= (int)$c['id'] ?>" name="message" class="form-control" maxlength="180" required
                   placeholder="e.g. Your free coffee is waiting — it expires Friday ☕"></div>
        </div>
        <button class="btn btn-primary btn-sm mt-2">Send notification</button>
        <div class="form-text">Goes to the StampGrowth wallet app on <?= (int)$c['push_devices'] ?> device<?= (int)$c['push_devices'] === 1 ? '' : 's' ?> and opens their wallet when tapped. Apple/Google Wallet passes can't carry messages yet. Limit: 3 direct notifications per customer per day, and every send is audit-logged.</div>
      </form>
      <?php endif; ?>
    </div>
  </div>
</td></tr>
<?php endforeach; ?>
<?php if (!$customers): ?><tr><td colspan="8" class="text-muted">No customers match. Share your join link: <a href="/b/<?= e($business['slug']) ?>">/b/<?= e($business['slug']) ?></a></td></tr><?php endif; ?>
</tbody></table>
</div></div>
