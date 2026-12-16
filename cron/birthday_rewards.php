<?php
// Individual cron entry point: php cron/birthday_rewards.php  (delegates to the master cron)
$argv = [__FILE__, 'birthday_rewards'];
$argc = 2;
require __DIR__ . '/cron.php';
