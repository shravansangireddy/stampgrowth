<?php
/**
 * Social profile links (build 20261224a): only accounts that exist are
 * linked — Instagram/Threads @stampgrowth and the LinkedIn profile.
 * No Facebook/X/TikTok/YouTube placeholders, no LinkedIn company page
 * (it does not exist yet).
 */
echo "Social links\n";
$socialUrls = [
    'https://www.instagram.com/stampgrowth/',
    'https://www.threads.com/@stampgrowth',
    'https://www.linkedin.com/in/stamp-growth-86b011458/',
];

ob_start();
\App\Core\View::partial('partials/social_links', ['socialVariant' => 'footer']);
$socialHtml = ob_get_clean();
foreach ($socialUrls as $url) {
    check("social partial links $url", str_contains($socialHtml, 'href="' . $url . '"'));
}
check('social links open in a new tab with noopener and accessible labels',
    substr_count($socialHtml, 'target="_blank" rel="noopener noreferrer"') === 3
    && substr_count($socialHtml, 'aria-label="StampGrowth on Instagram') === 1
    && substr_count($socialHtml, 'aria-label="StampGrowth on Threads') === 1
    && substr_count($socialHtml, 'aria-label="StampGrowth on LinkedIn') === 1
    && substr_count($socialHtml, '<svg ') === 3);

$mainLayout = file_get_contents(__DIR__ . '/../app/Views/layouts/main.php');
check('shared footer renders the social partial',
    str_contains($mainLayout, "View::partial('partials/social_links', ['socialVariant' => 'footer'])"));
$contactView = file_get_contents(__DIR__ . '/../app/Views/marketing/contact.php');
check('contact page renders the social partial',
    str_contains($contactView, "View::partial('partials/social_links', ['socialVariant' => 'contact'])"));

// Render the SEO head block and read the Organization schema back.
$_SERVER['REQUEST_URI'] = '/';
ob_start();
\App\Core\View::partial('partials/seo', ['title' => 'StampGrowth', 'metaDescription' => 'x', 'appName' => 'StampGrowth', 'noindex' => false]);
$seoHtml = ob_get_clean();
preg_match('#<script type="application/ld\+json">(.*?)</script>#s', $seoHtml, $m);
$graph = json_decode($m[1] ?? '', true)['@graph'] ?? [];
$org = null;
foreach ($graph as $node) if (($node['@type'] ?? '') === 'Organization') $org = $node;
check('Organization schema sameAs carries exactly the three live profiles',
    ($org['sameAs'] ?? null) === $socialUrls);
check('Organization schema invents no ratings or reviews',
    $org !== null && !isset($org['aggregateRating']) && !isset($org['review']));

// No dead social URLs anywhere in the public views.
$deadSocial = ['facebook.com/stampgrowth', 'x.com/stampgrowth', 'twitter.com/stampgrowth',
    'tiktok.com/@stampgrowth', 'youtube.com/@stampgrowth', 'linkedin.com/company/stampgrowth'];
$viewFiles = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(__DIR__ . '/../app/Views'));
$deadFound = [];
foreach ($viewFiles as $file) {
    if (!$file->isFile() || $file->getExtension() !== 'php') continue;
    $body = file_get_contents($file->getPathname());
    foreach ($deadSocial as $dead) if (str_contains($body, $dead)) $deadFound[] = $file->getFilename() . ": $dead";
}
check('no placeholder/dead social URLs in any view (' . implode(',', $deadFound) . ')', $deadFound === []);
