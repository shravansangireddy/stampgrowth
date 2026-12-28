<?php /** Bare printable layout (20261220g): no nav, no analytics, nothing to waste ink on. */ ?>
<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex, nofollow">
<title><?= e($title ?? 'StampGrowth') ?></title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>@media print { body { font-size: 12px; } .alert { border: 1px solid #999 !important; } }</style>
</head>
<body>
<main class="container py-4"><?= $content ?></main>
</body>
</html>
