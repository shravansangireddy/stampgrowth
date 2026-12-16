<?php
// Individual cron entry point: php cron/campaigns.php  (delegates to the master cron)
$argv = [__FILE__, 'campaigns'];
$argc = 2;
require __DIR__ . '/cron.php';
