<?php
// Individual cron entry point: php cron/drip_emails.php  (delegates to the master cron)
$argv = [__FILE__, 'drip_emails'];
$argc = 2;
require __DIR__ . '/cron.php';
