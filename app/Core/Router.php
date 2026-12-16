<?php
namespace App\Core;

class Router
{
    private array $routes = [];

    public function get(string $pattern, $handler): void { $this->add('GET', $pattern, $handler); }
    public function post(string $pattern, $handler): void { $this->add('POST', $pattern, $handler); }
    public function add(string $method, string $pattern, $handler): void
    {
        $regex = '#^' . preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $pattern) . '$#';
        $this->routes[] = [$method, $pattern, $regex, $handler];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = '/' . trim(parse_url($uri, PHP_URL_PATH) ?? '/', '/');
        if ($path !== '/') $path = rtrim($path, '/');
        foreach ($this->routes as [$m, $pattern, $regex, $handler]) {
            if ($m !== $method) continue;
            if (preg_match($regex, $path, $matches)) {
                $params = array_filter($matches, 'is_string', ARRAY_FILTER_USE_KEY);
                $params = array_map('urldecode', $params);
                if (is_array($handler)) {
                    [$class, $action] = $handler;
                    (new $class())->$action($params);
                } else {
                    $handler($params);
                }
                return;
            }
        }
        http_response_code(404);
        View::render('errors/404', ['title' => 'Page not found']);
    }

    public function count(): int { return count($this->routes); }
}
