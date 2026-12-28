<?php
namespace App\Core;

class View
{
    public static string $base = '';

    public static function render(string $template, array $data = [], string $layout = 'layouts/main'): void
    {
        extract($data, EXTR_SKIP);
        // A view loop variable named $title (or $metaDescription) must not
        // overwrite the page title the layout prints afterwards — that leak
        // put section headings in the <title> of /google-reviews and
        // /review-kits (20261224f). Preserve and restore around the view.
        $pageTitle = $title ?? null;
        $pageMetaDescription = $metaDescription ?? null;
        ob_start();
        require self::$base . '/' . $template . '.php';
        $content = ob_get_clean();
        $title = $pageTitle;
        $metaDescription = $pageMetaDescription;
        if ($layout === '') { echo $content; return; }
        require self::$base . '/' . $layout . '.php';
    }

    public static function partial(string $template, array $data = []): void
    {
        extract($data, EXTR_SKIP);
        require self::$base . '/' . $template . '.php';
    }
}
