<?php
/** Site Audit dashboard (20261227a): member tool, locked page, admin read-only. */
$weights = \App\Services\SiteAuditService::WEIGHTS;
$severityBadge = ['critical' => 'text-bg-danger', 'warning' => 'text-bg-warning', 'notice' => 'text-bg-secondary'];
$grouped = [];
foreach (($issues ?? []) as $issue) $grouped[$issue['severity']][$issue['issue_key']][] = $issue;
?>
<h1 class="h3 fw-bold">Website Site Audit</h1>
<p class="text-muted">Crawl up to <?= (int)\App\Services\SiteAuditService::MAX_PAGES ?> pages of your website and get a 0–100 health score with the issues behind it: broken internal links, missing or duplicate titles and meta descriptions, missing H1 headings, HTTPS, sitemap.xml and robots.txt. Available to subscribed members on every plan, enabled by our team on request.</p>

<?php if (!empty($locked) && ($lockReason ?? '') === 'not_enabled'): ?>
<div class="card border-0 shadow-sm"><div class="card-body p-4">
  <h2 class="h5 fw-bold"><span aria-hidden="true">🔒</span> Site Audit isn't enabled for your business yet</h2>
  <p>Your subscription covers Site Audit, but it is switched on per business by our team, and yours is not on yet. Contact support and ask us to switch it on — there is nothing to upgrade and nothing extra to pay.</p>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary" style="min-height:44px" href="/contact">Contact support to enable Site Audit</a>
    <a class="btn btn-outline-secondary" style="min-height:44px" href="/site-audit">What Site Audit checks</a>
  </div>
</div></div>

<?php elseif (!empty($locked)): ?>
<div class="card border-0 shadow-sm"><div class="card-body p-4">
  <h2 class="h5 fw-bold"><span aria-hidden="true">🔒</span> Site Audit is for subscribed members</h2>
  <?php $status = strtolower((string)($subscription['status'] ?? '')); ?>
  <p><?php if (!$subscription): ?>Your account does not have a subscription yet.
     <?php elseif ($status === 'past_due'): ?>Your subscription payment is past due, so member tools are paused until billing is sorted.
     <?php elseif ($status === 'canceled'): ?>Your subscription has been canceled, so member tools are locked.
     <?php else: ?>Your subscription is not currently active, so member tools are locked.<?php endif; ?>
     Site Audit is available to subscribed members on every plan — REVIEWS $24.99/month, LITE $9.99/month, GROWTH $29.99/month and PREMIUM $79.99/month, including during the 14-day free trial — and our team enables it for your business on request.</p>
  <div class="d-flex gap-2 flex-wrap">
    <a class="btn btn-primary" style="min-height:44px" href="/dashboard/billing">Go to billing</a>
    <a class="btn btn-outline-primary" style="min-height:44px" href="/pricing">See plans</a>
    <a class="btn btn-outline-secondary" style="min-height:44px" href="/site-audit">What Site Audit checks</a>
  </div>
</div></div>

<?php elseif (!empty($adminView)): ?>
<div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">All member websites (admin, read-only)</h2>
  <?php if (!$sites): ?><p class="text-muted mb-0">No member has added a website yet.</p><?php endif; ?>
  <?php foreach ($sites as $s): ?>
  <div class="border-bottom py-2 d-flex justify-content-between flex-wrap gap-2">
    <div><strong><?= e($s['url']) ?></strong>
      <div class="small text-muted"><?= e($s['business_name']) ?> · last run <?= $s['last_run_at'] ? e(date('M j, Y g:i A', strtotime($s['last_run_at']))) : 'never' ?> · <?= e($s['last_status'] ?? 'not run yet') ?></div></div>
    <?php if ($s['last_score'] !== null): ?><span class="badge text-bg-primary align-self-start">Score <?= (int)$s['last_score'] ?>/100</span><?php endif; ?>
  </div>
  <?php endforeach; ?>
</div></div>

<?php else: ?>
<div class="row g-3">
<div class="col-lg-5"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Add your website</h2>
  <form method="post" action="/dashboard/site-audit/sites">
    <?= csrf_field() ?>
    <div class="mb-2">
      <label class="form-label" for="site-audit-url">Website address</label>
      <input name="url" id="site-audit-url" type="url" inputmode="url" autocomplete="url"
             class="form-control" placeholder="https://yourshop.com" required
             aria-describedby="site-audit-url-help">
      <div class="form-text" id="site-audit-url-help">Your public website. We crawl up to <?= (int)\App\Services\SiteAuditService::MAX_PAGES ?> pages on the same domain, respect robots.txt, and pause between pages. Up to <?= (int)\App\Services\SiteAuditService::MAX_SITES_PER_BUSINESS ?> websites per account, <?= (int)\App\Services\SiteAuditService::MAX_RUNS_PER_DAY ?> audits a day.</div>
    </div>
    <button class="btn btn-primary w-100" style="min-height:44px">Add website</button>
  </form>
  <?php if (isset($rate)): ?>
  <p class="small text-muted mt-3 mb-0">Audits today: <?= (int)$rate['today'] ?> of <?= (int)\App\Services\SiteAuditService::MAX_RUNS_PER_DAY ?>.</p>
  <?php endif; ?>
</div></div></div>

<div class="col-lg-7"><div class="card border-0 shadow-sm"><div class="card-body">
  <h2 class="h5">Your websites</h2>
  <?php if (!$sites): ?><p class="text-muted mb-0">No website yet. Add yours to run your first audit.</p><?php endif; ?>
  <?php foreach ($sites as $s): ?>
  <div class="border-bottom py-3">
    <div class="d-flex justify-content-between flex-wrap gap-2 align-items-start">
      <div><strong><?= e($s['url']) ?></strong>
        <div class="small text-muted">
          <?php if ($s['last_run_at']): ?>Last audit <?= e(date('M j, Y g:i A', strtotime($s['last_run_at']))) ?> · <?= e($s['last_status']) ?><?php else: ?>Not audited yet<?php endif; ?>
        </div></div>
      <?php if ($s['last_score'] !== null): ?><span class="badge text-bg-primary">Score <?= (int)$s['last_score'] ?>/100</span><?php endif; ?>
    </div>
    <div class="d-flex gap-2 flex-wrap mt-2">
      <form method="post" action="/dashboard/site-audit/sites/<?= (int)$s['id'] ?>/run" data-audit-run>
        <?= csrf_field() ?>
        <button class="btn btn-primary" style="min-height:44px">Run audit</button>
      </form>
      <form method="post" action="/dashboard/site-audit/sites/<?= (int)$s['id'] ?>/delete"
            onsubmit="return confirm('Remove this website and its audit history?')">
        <?= csrf_field() ?>
        <button class="btn btn-outline-danger" style="min-height:44px">Remove</button>
      </form>
    </div>
  </div>
  <?php endforeach; ?>
  <p class="small text-muted mt-3 mb-0" role="status" aria-live="polite" data-audit-status></p>
</div></div></div>
</div>

<?php if (!empty($run)): ?>
<section class="card border-0 shadow-sm mt-3" aria-labelledby="audit-result-heading"><div class="card-body p-4">
  <h2 class="h5 fw-bold" id="audit-result-heading">Audit result — <?= e($run['site_url']) ?></h2>
  <p class="text-muted small">Status: <?= e($run['status']) ?> · <?= e(date('M j, Y g:i A', strtotime($run['created_at']))) ?><?php if ($run['pages_crawled'] !== null): ?> · <?= (int)$run['pages_crawled'] ?> page(s) crawled<?php endif; ?></p>
  <?php if ($run['status'] === 'failed'): ?>
    <div class="alert alert-danger" role="alert"><?= e($run['error_message'] ?: 'The audit could not finish. Please try again.') ?></div>
  <?php elseif ($run['score'] !== null): ?>
    <div class="d-flex align-items-center gap-3 flex-wrap mb-3">
      <div class="display-5 fw-bold" aria-label="Health score <?= (int)$run['score'] ?> out of 100"><?= (int)$run['score'] ?><span class="fs-5 text-muted">/100</span></div>
      <div class="flex-grow-1" style="min-width:200px">
        <div class="progress" role="progressbar" aria-label="Health score" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?= (int)$run['score'] ?>" style="height:14px">
          <div class="progress-bar" style="width:<?= (int)$run['score'] ?>%"></div>
        </div>
        <div class="small text-muted mt-1">Starts at 100; each issue below deducts its published weight, with a cap per issue type. It is a checklist summary, not a ranking guarantee.</div>
      </div>
    </div>
    <?php if (!$issues): ?>
      <div class="alert alert-success" role="status">No issues found in the pages we crawled. Nice work.</div>
    <?php endif; ?>
    <?php foreach (['critical' => 'Critical', 'warning' => 'Warnings', 'notice' => 'Notices'] as $sev => $label): ?>
      <?php if (empty($grouped[$sev])) continue; ?>
      <h3 class="h6 fw-bold mt-4"><span class="badge <?= $severityBadge[$sev] ?>"><?= e($label) ?></span></h3>
      <?php foreach ($grouped[$sev] as $key => $rows): ?>
      <div class="border rounded p-3 mb-2">
        <div class="fw-semibold"><?= e($rows[0]['title']) ?> <span class="text-muted small">(<?= count($rows) ?> affected · −<?= (int)min($weights[$key][3], $weights[$key][2] * count($rows)) ?> points)</span></div>
        <p class="small text-muted mb-2"><?= e($rows[0]['detail']) ?></p>
        <ul class="small mb-0">
          <?php foreach ($rows as $row): ?>
            <?php if ($row['affected_url']): ?><li><a href="<?= e($row['affected_url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($row['affected_url']) ?></a></li><?php endif; ?>
          <?php endforeach; ?>
        </ul>
      </div>
      <?php endforeach; ?>
    <?php endforeach; ?>
    <?php if ($pages): ?>
    <h3 class="h6 fw-bold mt-4">Pages crawled</h3>
    <div class="table-responsive"><table class="table table-sm align-middle">
      <caption class="visually-hidden">Pages crawled in this audit, with status, title and heading count</caption>
      <thead><tr><th scope="col">Page</th><th scope="col">Status</th><th scope="col">Title</th><th scope="col">H1s</th></tr></thead>
      <tbody>
      <?php foreach ($pages as $p): ?>
        <tr><td class="small"><a href="<?= e($p['url']) ?>" target="_blank" rel="noopener noreferrer"><?= e($p['url']) ?></a></td>
            <td><?= (int)$p['status_code'] ?></td>
            <td class="small"><?= $p['title'] ? e($p['title']) : '<span class="text-muted">Missing</span>' ?></td>
            <td><?= (int)$p['h1_count'] ?></td></tr>
      <?php endforeach; ?>
      </tbody></table></div>
    <?php endif; ?>
  <?php endif; ?>
</div></section>
<?php endif; ?>

<section class="card border-0 shadow-sm mt-3" aria-labelledby="audit-weights-heading"><div class="card-body">
  <h2 class="h6 fw-bold" id="audit-weights-heading">How the score works</h2>
  <ul class="small text-muted mb-0">
    <?php foreach ($weights as [$sev, $label, $each, $cap]): ?>
    <li><?= e($label) ?>: −<?= (int)$each ?> per affected page, up to −<?= (int)$cap ?> (<?= e($sev) ?>)</li>
    <?php endforeach; ?>
  </ul>
</div></section>
<script>
document.querySelectorAll('[data-audit-run]').forEach(function (form) {
  form.addEventListener('submit', function () {
    var btn = form.querySelector('button');
    btn.disabled = true;
    btn.textContent = 'Running audit…';
    var status = document.querySelector('[data-audit-status]');
    if (status) status.textContent = 'Audit running. Crawling up to <?= (int)\App\Services\SiteAuditService::MAX_PAGES ?> pages can take a minute — keep this page open.';
  });
});
</script>
<?php endif; ?>
