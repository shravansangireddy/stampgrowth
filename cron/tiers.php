<?php
// Individual cron entry point: php cron/tiers.php  (delegates to the master cron)
$argv = [__FILE__, 'tiers'];
$argc = 2;
require __DIR__ . '/cron.php';
