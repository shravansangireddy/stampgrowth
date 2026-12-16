<?php
// Web-cron endpoint for shared hosting without CLI cron:
//   https://your-domain/cron.php?key=YOUR_CRON_SECRET
// The secret guard is enforced inside cron/cron.php.
require dirname(__DIR__) . '/cron/cron.php';
