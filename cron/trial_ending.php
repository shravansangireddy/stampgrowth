<?php
// Individual cron entry point: php cron/trial_ending.php  (delegates to the master cron)
$argv = [__FILE__, 'trial_ending'];
$argc = 2;
require __DIR__ . '/cron.php';
