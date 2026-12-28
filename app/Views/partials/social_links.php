<?php
/**
 * StampGrowth social profiles (build 20261224a).
 *
 * Only accounts that actually exist are listed: Instagram and Threads
 * @stampgrowth (created 2026-12-24) and the LinkedIn "stamp growth"
 * profile. There is no Facebook, X, TikTok or YouTube account yet, and
 * no LinkedIn company page (blocked on workplace verification), so no
 * placeholder or dead URLs are linked. Add a row here when an account
 * is created; footer, contact page and Organization sameAs all read
 * this one list.
 */
$socialLinks = [
    ['name' => 'Instagram', 'handle' => '@stampgrowth',
     'url' => 'https://www.instagram.com/stampgrowth/'],
    ['name' => 'Threads', 'handle' => '@stampgrowth',
     'url' => 'https://www.threads.com/@stampgrowth'],
    ['name' => 'LinkedIn', 'handle' => 'StampGrowth',
     'url' => 'https://www.linkedin.com/in/stamp-growth-86b011458/'],
];
if (!empty($socialUrlsOnly)) return;

$socialIcons = [
    'Instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.2" cy="6.8" r="1.1" fill="currentColor" stroke="none"/>',
    'Threads' => '<path d="M12 3.5a8.5 8.5 0 1 0 8.5 8.5"/><path d="M15.8 8.2c-.7-1-1.9-1.5-3.3-1.4-2.4.2-4 2.1-3.9 4.6.1 2.3 1.7 3.9 3.9 3.9 2.5 0 4.3-1.9 4.3-4.5 0-2.2-1.5-3.7-3.6-3.7-1.8 0-3 1.2-3 2.9 0 1.5 1 2.6 2.4 2.6 1.2 0 2.1-.8 2.4-2l.4 2.2c.1.8.7 1.3 1.5 1.3"/>',
    'LinkedIn' => '<rect x="3" y="3" width="18" height="18" rx="3"/><path d="M8 10.5V17"/><circle cx="8" cy="7.2" r="1.1" fill="currentColor" stroke="none"/><path d="M11.5 17v-3.6c0-1.2.9-2.1 2-2.1s2 .9 2 2.1V17"/>',
];
$socialVariant = $socialVariant ?? 'footer';
?>
<ul class="ls-social ls-social-<?= e($socialVariant) ?>" aria-label="StampGrowth on social media">
  <?php foreach ($socialLinks as $social): ?>
  <li><a href="<?= e($social['url']) ?>" target="_blank" rel="noopener noreferrer" aria-label="StampGrowth on <?= e($social['name']) ?> (<?= e($social['handle']) ?>, opens in a new tab)"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false"><?= $socialIcons[$social['name']] ?></svg><span><?= e($social['name']) ?></span></a></li>
  <?php endforeach; ?>
</ul>
