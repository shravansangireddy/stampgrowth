<?php
// Individual cron entry point: php cron/winback.php  (delegates to the master cron)
$argv = [__FILE__, 'winback'];
$argc = 2;
require __DIR__ . '/cron.php';
