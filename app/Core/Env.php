<?php
namespace App\Core;

/** Minimal .env loader (fallback when vlucas/phpdotenv is not installed). */
class Env
{
    private static array $values = [];

    public static function load(string $path): void
    {
        if (class_exists('Dotenv\\Dotenv') && is_file($path)) {
            try {
                \Dotenv\Dotenv::createImmutable(dirname($path))->safeLoad();
            } catch (\Throwable $e) { /* fall through to manual loader */ }
        }
        if (!is_file($path)) return;
        foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#' || strpos($line, '=') === false) continue;
            [$k, $v] = explode('=', $line, 2);
            $k = trim($k); $v = trim($v);
            if (strlen($v) >= 2 && (($v[0] === '"' && substr($v, -1) === '"') || ($v[0] === "'" && substr($v, -1) === "'"))) {
                $v = substr($v, 1, -1);
            }
            self::$values[$k] = $v;
            if (getenv($k) === false) putenv("$k=$v");
            $_ENV[$k] = $_ENV[$k] ?? $v;
        }
    }

    public static function get(string $key, $default = null)
    {
        $v = getenv($key);
        if ($v !== false && $v !== '') return $v;
        return self::$values[$key] ?? ($_ENV[$key] ?? $default);
    }

    public static function bool(string $key, bool $default = false): bool
    {
        $v = self::get($key);
        if ($v === null) return $default;
        return in_array(strtolower((string)$v), ['1', 'true', 'yes', 'on'], true);
    }
}
