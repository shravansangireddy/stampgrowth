<?php /** Admin reseller applications list (20261229a). Expects $rows, $status. */ ?>
<h1 class="h3 fw-bold">Reseller applications</h1>
<p class="text-muted">Track and manage partner applications from <a href="/reseller-program">/reseller-program</a>.
When accepted, assign them a referral code so their conversions credit them automatically.</p>

<div class="d-flex gap-2 mb-3 flex-wrap">
  <a class="btn btn-sm <?= $status === '' ? 'btn-dark' : 'btn-outline-dark' ?>" href="/admin/resellers">All</a>
  <?php foreach (['new','reviewing','accepted','rejected','inactive'] as $s): ?>
  <a class="btn btn-sm <?= $status === $s ? 'btn-dark' : 'btn-outline-dark' ?>" href="/admin/resellers?status=<?= e($s) ?>"><?= e(ucfirst($s)) ?></a>
  <?php endforeach; ?>
</div>

<div class="card border-0 shadow-sm">
  <div class="card-body p-0">
    <div class="table-responsive">
      <table class="table table-hover align-middle mb-0">
        <thead class="table-light">
          <tr>
            <th>#</th>
            <th>Name / Company</th>
            <th>Territory</th>
            <th>Book</th>
            <th>Status</th>
            <th>Referral code</th>
            <th>Applied</th>
            <th></th>
          </tr>
        </thead>
        <tbody>
          <?php if (!$rows): ?>
          <tr><td colspan="8" class="text-center text-muted py-4">No applications<?= $status ? ' with status "' . e($status) . '"' : '' ?> yet.</td></tr>
          <?php endif; ?>
          <?php foreach ($rows as $r):
            $badge = match ($r['status']) {
                'new' => 'text-bg-primary', 'reviewing' => 'text-bg-info',
                'accepted' => 'text-bg-success', 'rejected' => 'text-bg-danger',
                default => 'text-bg-secondary',
            }; ?>
          <tr>
            <td class="text-muted"><?= (int)$r['id'] ?></td>
            <td>
              <strong><?= e($r['contact_name']) ?></strong><br>
              <span class="text-muted small"><?= e($r['company_name'] ?? $r['contact_email']) ?></span>
            </td>
            <td class="small"><?= e($r['territory']) ?></td>
            <td class="text-muted small"><?= (int)$r['current_book'] > 0 ? (int)$r['current_book'] : '—' ?></td>
            <td><span class="badge <?= $badge ?>"><?= e($r['status']) ?></span></td>
            <td><?= $r['referral_code'] ? '<code>' . e($r['referral_code']) . '</code>' : '<span class="text-muted">—</span>' ?></td>
            <td class="text-muted small"><?= date('M j, Y', strtotime($r['created_at'])) ?></td>
            <td><a href="/admin/resellers/<?= (int)$r['id'] ?>" class="btn btn-sm btn-outline-primary">Review</a></td>
          </tr>
          <?php endforeach; ?>
        </tbody>
      </table>
    </div>
  </div>
</div>
