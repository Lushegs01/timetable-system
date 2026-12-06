<?php
declare(strict_types=1);

namespace App\Support;

final class View
{
    /** Render a template from templates/ inside the standard layout. */
    public static function page(string $template, array $data = [], ?string $title = null): void
    {
        $data['__title'] = $title;
        $data['__template'] = $template;
        self::partial('layout', $data);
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
        extract($data, EXTR_SKIP);
        require $file;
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
