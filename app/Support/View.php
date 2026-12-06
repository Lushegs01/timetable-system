<?php
declare(strict_types=1);

namespace App\Support;

final class View
{
    /** Render a template from templates/ inside the standard layout. */
    public static function page(string $template, array $data = [], ?string $title = null): void
    {
        // The page data is handed to the template untouched, so variables defined
        // by the layout/header can never shadow or overwrite it.
        self::partial('layout', ['__title' => $title, '__template' => $template, '__data' => $data]);
    }

    public static function partial(string $template, array $data = []): void
    {
        if (!preg_match('#^[a-z0-9_/\-]+$#', $template)) {
            throw new \InvalidArgumentException('Invalid template name');
        }
        $file = APP_ROOT . '/templates/' . $template . '.php';
        if (!is_file($file)) {
            throw new \RuntimeException("Template not found: $template");
        }
        // Isolated scope: the template sees only its own data.
        (static function (string $__file, array $__vars): void {
            extract($__vars, EXTR_SKIP);
            require $__file;
        })($file, $data);
    }

    public static function capture(string $template, array $data = []): string
    {
        ob_start();
        try {
            self::partial($template, $data);
        } catch (\Throwable $e) {
            ob_end_clean();
            throw $e;
        }
        return (string) ob_get_clean();
    }
}
