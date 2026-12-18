<?php
/** IndexNow ping (Bing, Yandex, Seznam...). CLI only.
 *  Usage: php cron/indexnow.php [url ...]   (no args = every sitemap URL)
 *  The key file must stay reachable at https://stampgrowth.com/27923a7b6173157d1a304af1a19a003f.txt */
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$key = '27923a7b6173157d1a304af1a19a003f';
$urls = array_slice($argv, 1);
if (!$urls) {
    $xml = @file_get_contents('https://stampgrowth.com/sitemap.xml');
    if ($xml && preg_match_all('#<loc>([^<]+)</loc>#', $xml, $m)) $urls = $m[1];
}
if (!$urls) { fwrite(STDERR, "No URLs to submit.\n"); exit(1); }
$payload = json_encode(['host'=>'stampgrowth.com','key'=>$key,
    'keyLocation'=>"https://stampgrowth.com/$key.txt",'urlList'=>array_values($urls)]);
$ctx = stream_context_create(['http'=>['method'=>'POST','timeout'=>20,
    'header'=>"Content-Type: application/json; charset=utf-8\r\n",'content'=>$payload,'ignore_errors'=>true]]);
$body = @file_get_contents('https://api.indexnow.org/indexnow', false, $ctx);
$status = $http_response_header[0] ?? 'no response';
echo count($urls) . " URLs submitted — $status\n" . ($body ?: '') . "\n";
