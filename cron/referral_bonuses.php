<?php
// Individual cron entry point: php cron/referral_bonuses.php  (delegates to the master cron)
$argv = [__FILE__, 'referral_bonuses'];
$argc = 2;
require __DIR__ . '/cron.php';
