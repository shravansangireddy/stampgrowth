<?php /** Plan breakdown table, shared by /admin and /admin/reviews (20261220e). */ ?>
<div class="table-responsive">
<table class="table table-sm align-middle mb-0">
  <thead><tr><th>Plan</th><th>Shops</th><th>Trialing</th><th>Paying</th><th>Past due</th>
  <th>Canceling</th><th>Canceled</th><th>Churn</th><th>MRR</th><th>Trial MRR at risk</th></tr></thead>
  <tbody>
  <?php foreach ($breakdown as $p): ?>
  <tr<?= $p['slug'] === 'reviews' ? ' class="table-primary"' : '' ?>>
    <td><a href="/admin/reviews?plan=<?= e($p['slug']) ?>"><strong><?= e($p['name']) ?></strong></a>
      <span class="text-muted small">$<?= e(number_format((float)$p['price_monthly'], 2)) ?>/mo<?= $p['slug'] === 'reviews' ? ' · reviews only' : '' ?></span></td>
    <td><?= (int)$p['businesses'] ?></td>
    <td><?= (int)$p['trialing'] ?></td>
    <td><strong><?= (int)$p['paying'] ?></strong></td>
    <td><?= (int)$p['past_due'] ?><?= (int)$p['read_only'] ? ' <span class="text-muted small">+' . (int)$p['read_only'] . ' read-only</span>' : '' ?></td>
    <td><?= (int)$p['canceling'] ?></td>
    <td><?= (int)$p['canceled'] ?></td>
    <td><?= e($p['churn_rate']) ?>%</td>
    <td><strong><?= e(money($p['mrr'])) ?></strong></td>
    <td class="text-muted"><?= e(money($p['trial_mrr'])) ?></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$breakdown): ?><tr><td colspan="10" class="text-muted">No plans in the database yet.</td></tr><?php endif; ?>
  </tbody>
  <?php if ($breakdown): ?>
  <tfoot><tr><th>All plans</th>
    <th><?= array_sum(array_column($breakdown, 'businesses')) ?></th>
    <th><?= array_sum(array_column($breakdown, 'trialing')) ?></th>
    <th><?= array_sum(array_column($breakdown, 'paying')) ?></th>
    <th><?= array_sum(array_column($breakdown, 'past_due')) ?></th>
    <th><?= array_sum(array_column($breakdown, 'canceling')) ?></th>
    <th><?= array_sum(array_column($breakdown, 'canceled')) ?></th><th></th>
    <th><?= e(money(array_sum(array_column($breakdown, 'mrr')))) ?></th>
    <th><?= e(money(array_sum(array_column($breakdown, 'trial_mrr')))) ?></th></tr></tfoot>
  <?php endif; ?>
</table>
</div>
<p class="text-muted small mb-0 mt-2">Each shop counts once, on its latest subscription, so a shop that moved
plans isn't in two rows. MRR is active and past-due subscriptions normalised to monthly — the same maths as the
headline MRR. Trial MRR is what those trials would add if every one of them stayed, which they won't.</p>
