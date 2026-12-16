<?php
namespace App\Core;

class View
{
    public static string $base = '';

    public static function render(string $template, array $data = [], string $layout = 'layouts/main'): void
    {
        extract($data, EXTR_SKIP);
        ob_start();
        require self::$base . '/' . $template . '.php';
        $content = ob_get_clean();
        if ($layout === '') { echo $content; return; }
        require self::$base . '/' . $layout . '.php';
    }

    public static function partial(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require self::$base . '/' . $template . '.php';
    }
}
