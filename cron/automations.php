<?php
// Individual cron entry point: php cron/automations.php  (delegates to the master cron)
$argv = [__FILE__, 'automations'];
$argc = 2;
require __DIR__ . '/cron.php';
