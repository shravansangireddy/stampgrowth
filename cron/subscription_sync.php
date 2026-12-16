<?php
// Individual cron entry point: php cron/subscription_sync.php  (delegates to the master cron)
$argv = [__FILE__, 'subscription_sync'];
$argc = 2;
require __DIR__ . '/cron.php';
