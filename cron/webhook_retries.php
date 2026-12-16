<?php
// Individual cron entry point: php cron/webhook_retries.php  (delegates to the master cron)
$argv = [__FILE__, 'webhook_retries'];
$argc = 2;
require __DIR__ . '/cron.php';
