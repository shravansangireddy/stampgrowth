<h1 class="h3 fw-bold">Support <?= $prioritySupport ? '<span class="badge text-bg-warning text-dark">PREMIUM priority</span>' : '' ?></h1>
<div class="row g-3">
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Open a ticket</h2>
  <form method="post" action="/dashboard/support">
    <?= csrf_field() ?>
    <div class="mb-2"><label class="form-label small" for="ticket-category">Category</label>
      <select name="category" id="ticket-category" class="form-select">
        <?php foreach ($categories as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach; ?>
      </select></div>
    <div class="mb-2"><label class="form-label small" for="ticket-subject">Subject</label><input name="subject" id="ticket-subject" class="form-control" required></div>
    <div class="mb-3"><label class="form-label small" for="ticket-body">How can we help?</label><textarea name="body" id="ticket-body" rows="5" class="form-control" required></textarea></div>
    <button class="btn btn-primary w-100">Send to support</button>
  </form>
</div></div></div>
<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <div class="d-flex justify-content-between flex-wrap gap-2 align-items-center">
    <h2 class="h5 mb-0">Your tickets</h2>
    <form method="get" action="/dashboard/support" class="d-flex gap-2">
      <label class="visually-hidden" for="ticket-status-filter">Status</label>
      <select name="status" id="ticket-status-filter" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">All statuses</option>
        <?php foreach (['open','pending','closed'] as $st): ?><option value="<?= $st ?>" <?= $status === $st ? 'selected' : '' ?>><?= ucfirst($st) ?></option><?php endforeach; ?>
      </select>
      <label class="visually-hidden" for="ticket-category-filter">Category</label>
      <select name="category" id="ticket-category-filter" class="form-select form-select-sm" onchange="this.form.submit()">
        <option value="">All categories</option>
        <?php foreach ($categories as $key => $label): ?><option value="<?= e($key) ?>" <?= $category === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
      <noscript><button class="btn btn-outline-primary btn-sm">Filter</button></noscript>
    </form>
  </div>
  <?php foreach ($tickets as $t): ?>
  <div class="border-bottom py-2 d-flex justify-content-between">
    <div><a href="/dashboard/support/<?= (int)$t['id'] ?>"><strong><?= e($t['subject']) ?></strong></a>
      <div class="small text-muted"><?= e(\App\Services\SupportTicketService::number($t)) ?> · <?= e(\App\Services\SupportTicketService::categoryLabel($t['category'] ?? 'general')) ?> · <?= e(date('M j, Y', strtotime($t['created_at']))) ?> · priority <?= e($t['priority']) ?></div></div>
    <span class="badge text-bg-<?= $t['status'] === 'closed' ? 'secondary' : 'success' ?> align-self-start"><?= e($t['status']) ?></span>
  </div>
  <?php endforeach; ?>
  <?php if (!$tickets): ?><p class="text-muted">No tickets match.</p><?php endif; ?>
</div></div></div>
</div>
