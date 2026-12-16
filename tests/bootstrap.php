<?php
// Test bootstrap: autoload App classes without needing vendor/.
$root = dirname(__DIR__);
if (is_file($root . '/vendor/autoload.php')) require $root . '/vendor/autoload.php';
spl_autoload_register(function (string $class) use ($root) {
    if (str_starts_with($class, 'App\\')) {
        $path = $root . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
        if (is_file($path)) require $path;
    }
});
require $root . '/app/Core/helpers.php';
putenv('APP_KEY=test-signing-key');
$_ENV['APP_KEY'] = 'test-signing-key';
