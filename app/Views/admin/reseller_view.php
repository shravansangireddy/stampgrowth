<?php /** Admin reseller application detail (20261229a). Expects $row. */ ?>
<h1 class="h3 fw-bold">Reseller application #<?= (int)$row['id'] ?></h1>

<div class="row g-3 mb-4">
  <div class="col-lg-8">
    <div class="card border-0 shadow-sm"><div class="card-body">
      <h2 class="h5 fw-bold mb-3">Applicant</h2>
      <table class="table table-sm align-middle mb-3">
        <tbody>
          <tr><th style="width:180px">Name</th><td><strong><?= e($row['contact_name']) ?></strong></td></tr>
          <tr><th>Email</th><td><a href="mailto:<?= e($row['contact_email']) ?>"><?= e($row['contact_email']) ?></a></td></tr>
          <tr><th>Phone</th><td><?= e($row['contact_phone'] ?? '—') ?></td></tr>
          <tr><th>Company</th><td><?= e($row['company_name'] ?? '—') ?></td></tr>
          <tr><th>Website</th><td><?= $row['website_url'] ? '<a href="' . e($row['website_url']) . '" target="_blank" rel="noopener">' . e($row['website_url']) . '</a>' : '—' ?></td></tr>
          <tr><th>Territory</th><td><?= e($row['territory']) ?></td></tr>
          <tr><th>Verticals</th><td><?= e($row['verticals'] ?? '—') ?></td></tr>
          <tr><th>Current book</th><td><?= (int)$row['current_book'] > 0 ? (int)$row['current_book'] : '—' ?></td></tr>
          <tr><th>Applied</th><td><?= date('M j, Y g:ia', strtotime($row['created_at'])) ?></td></tr>
          <?php if ($row['utm_source']): ?>
          <tr><th>Source</th><td class="small text-muted">
            <?= e($row['utm_source']) ?><?= $row['utm_medium'] ? ' / ' . e($row['utm_medium']) : '' ?>
            <?= $row['utm_campaign'] ? ' / ' . e($row['utm_campaign']) : '' ?></td></tr>
          <?php endif; ?>
        </tbody>
      </table>

      <h3 class="h6 fw-bold">Why they'd be a good partner</h3>
      <div class="p-3 bg-light rounded small"><?= nl2br(e($row['reason'])) ?></div>
    </div></div>
  </div>

  <div class="col-lg-4">
    <div class="card border-0 shadow-sm"><div class="card-body">
      <h2 class="h5 fw-bold mb-3">Review</h2>
      <form method="post" action="/admin/resellers/<?= (int)$row['id'] ?>" novalidate>
        <?= csrf_field() ?>

        <div class="mb-3">
          <label class="form-label">Status</label>
          <select name="status" class="form-select">
            <?php foreach (['new','reviewing','accepted','rejected','inactive'] as $s): ?>
            <option value="<?= e($s) ?>" <?= $row['status'] === $s ? 'selected' : '' ?>><?= e(ucfirst($s)) ?></option>
            <?php endforeach; ?>
          </select>
        </div>

        <div class="mb-3">
          <label class="form-label">Referral code <span class="text-muted small">(assign when accepted)</span></label>
          <input name="referral_code" class="form-control" value="<?= e($row['referral_code'] ?? '') ?>" placeholder="e.g., partner-jane-2026">
          <div class="form-text">The reseller's unique code. Their referral link: <code>/r/{code}</code></div>
        </div>

        <div class="mb-3">
          <label class="form-label">Admin notes</label>
          <textarea name="admin_notes" class="form-control" rows="4" placeholder="Call notes, concerns, things to check..."><?= e($row['admin_notes'] ?? '') ?></textarea>
        </div>

        <button class="btn btn-primary w-100">Save</button>
      </form>

      <?php if ($row['reviewed_at']): ?>
      <hr>
      <div class="text-muted small">
        Last reviewed <?= date('M j, Y g:ia', strtotime($row['reviewed_at'])) ?>
        <?= $row['reviewer_name'] ? ' by ' . e($row['reviewer_name']) : '' ?>
      </div>
      <?php endif; ?>
    </div></div>

    <?php if ($row['status'] === 'accepted'): ?>
    <div class="card border-success shadow-sm"><div class="card-body">
      <h3 class="h6 fw-bold text-success">✅ Accepted partner</h3>
      <p class="text-muted small mb-2">Their referral link:</p>
      <?php if ($row['referral_code']): ?>
      <p class="mb-2"><code><?= e(app_url('r/' . $row['referral_code'])) ?></code></p>
      <p class="text-muted small mb-0">Each paid conversion credits them 6 months free
      (applied automatically as $0 invoices). Track in
      <a href="/admin/referrals">Admin → Referral bonuses</a>.</p>
      <?php else: ?>
      <p class="text-warning small mb-0">Assign a referral code above so their conversions get credited.</p>
      <?php endif; ?>
    </div></div>
    <?php endif; ?>
  </div>
</div>

<a href="/admin/resellers" class="btn btn-sm btn-outline-secondary">← Back to list</a>
