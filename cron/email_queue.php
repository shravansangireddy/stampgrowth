<?php
// Individual cron entry point: php cron/email_queue.php  (delegates to the master cron)
$argv = [__FILE__, 'email_queue'];
$argc = 2;
require __DIR__ . '/cron.php';
