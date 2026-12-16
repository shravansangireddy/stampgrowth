<?php
// Individual cron entry point: php cron/pass_updates.php  (delegates to the master cron)
$argv = [__FILE__, 'pass_updates'];
$argc = 2;
require __DIR__ . '/cron.php';
