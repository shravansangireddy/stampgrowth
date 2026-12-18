<?php
/**
 * LoyaltyStamp front controller.
 * Works before `composer install` thanks to the fallback PSR-4 autoloader.
 */
declare(strict_types=1);

// Canonical domain redirect (Hostinger parked domains ignore .htaccess host rules).
$__host = strtolower($_SERVER['HTTP_HOST'] ?? '');
// One URL per page: /pricing/ used to return 200 alongside /pricing,
// splitting ranking signals. Send trailing slashes to the canonical path.
$__path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
if (strlen($__path) > 1 && str_ends_with($__path, '/') && !str_contains($__path, '.')) {
    $q = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY);
    header('Location: ' . rtrim($__path, '/') . ($q ? '?' . $q : ''), true, 301);
    exit;
}
if (in_array($__host, ['rasasnap.com','www.rasasnap.com','getloyaltystamp.com','www.getloyaltystamp.com','www.stampgrowth.com'], true)) {
    header('Location: https://stampgrowth.com' . ($__path === '/' ? '/' : rtrim($__path,'/')) . (($q=parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_QUERY)) ? '?'.$q : ''), true, 301);
    exit;
}

$root = dirname(__DIR__);

// Composer autoloader if available.
if (is_file($root . '/vendor/autoload.php')) {
    require $root . '/vendor/autoload.php';
}
// Fallback autoloader for App\ classes (also covers the no-vendor demo).
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) {
        $path = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($path)) require $path;
    }
});

use App\Core\Env;
use App\Core\View;

Env::load($root . '/.env');
require $root . '/app/Core/helpers.php';

date_default_timezone_set(Env::get('APP_TIMEZONE', 'America/New_York'));
error_reporting(E_ALL);
ini_set('display_errors', Env::bool('APP_DEBUG') ? '1' : '0');
ini_set('log_errors', '1');
if (is_dir($root . '/storage/logs')) {
    ini_set('error_log', $root . '/storage/logs/php-error.log');
}

// Serve uploaded logos from storage/uploads via /uploads/{file}.
$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?? '/';
if (preg_match('#^/uploads/([A-Za-z0-9._-]+)$#', $uri, $m)) {
    $file = $root . '/storage/uploads/' . basename($m[1]);
    if (is_file($file)) {
        $mime = mime_content_type($file) ?: 'application/octet-stream';
        header('Content-Type: ' . $mime);
        header('Cache-Control: public, max-age=86400');
        readfile($file);
        exit;
    }
    http_response_code(404);
    exit('Not found');
}

// Strict session cookies.
$isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
    || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $isHttps,
    'httponly' => true,
    'samesite' => 'Lax',
]);
session_start();

// Security headers.
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Permissions-Policy: camera=(self), geolocation=(self)');
if ($isHttps) header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header("Content-Security-Policy: default-src 'self'; "
    . "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://unpkg.com https://www.googletagmanager.com; "
    . "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net; "
    . "img-src 'self' data: https:; font-src 'self' https://cdn.jsdelivr.net; "
    . "connect-src 'self' https://www.google-analytics.com https://*.google-analytics.com https://www.googletagmanager.com; frame-src https://www.google.com https://maps.google.com; "
    . "worker-src 'self'; manifest-src 'self'");

View::$base = $root . '/app/Views';

try {
    /** @var \App\Core\Router $router */
    $router = require $root . '/config/routes.php';
    $router->dispatch($_SERVER['REQUEST_METHOD'] ?? 'GET', $_SERVER['REQUEST_URI'] ?? '/');
} catch (\PDOException $e) {
    error_log('Database error: ' . $e->getMessage());
    http_response_code(500);
    if (Env::bool('APP_DEBUG')) {
        echo '<h1>Database error</h1><p>' . htmlspecialchars($e->getMessage()) . '</p>'
            . '<p>Check your .env database settings and that schema.sql + seed.sql are imported.</p>';
    } else {
        echo 'Something went wrong. Please try again shortly.';
    }
} catch (\Throwable $e) {
    error_log('App error: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    http_response_code(500);
    echo Env::bool('APP_DEBUG')
        ? '<h1>Error</h1><pre>' . htmlspecialchars($e->getMessage() . "\n" . $e->getTraceAsString()) . '</pre>'
        : 'Something went wrong. Please try again shortly.';
}
