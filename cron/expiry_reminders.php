<?php
// Individual cron entry point: php cron/expiry_reminders.php  (delegates to the master cron)
$argv = [__FILE__, 'expiry_reminders'];
$argc = 2;
require __DIR__ . '/cron.php';
