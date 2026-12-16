<?php
// Individual cron entry point: php cron/sms_queue.php  (delegates to the master cron)
$argv = [__FILE__, 'sms_queue'];
$argc = 2;
require __DIR__ . '/cron.php';
