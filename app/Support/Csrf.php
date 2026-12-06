<?php
declare(strict_types=1);

namespace App\Support;

/** Synchronizer-token CSRF protection (one secret per session, rotated on login/logout). */
final class Csrf
{
    public const FIELD = '_token';

    public static function token(): string
    {
        if (empty($_SESSION['_csrf']) || !is_string($_SESSION['_csrf'])) {
            $_SESSION['_csrf'] = bin2hex(random_bytes(32));
        }
        return $_SESSION['_csrf'];
    }

    public static function rotate(): void
    {
        $_SESSION['_csrf'] = bin2hex(random_bytes(32));
    }

    public static function verify(?string $submitted): bool
    {
        $expected = $_SESSION['_csrf'] ?? null;
        return is_string($expected) && $expected !== ''
            && is_string($submitted) && $submitted !== ''
            && hash_equals($expected, $submitted);
    }

    /** Throws 419 unless the current request carries a valid token. */
    public static function enforce(): void
    {
        $submitted = $_POST[self::FIELD] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        if (!self::verify(is_string($submitted) ? $submitted : null)) {
            throw new HttpException(419, 'Your form has expired or is invalid. Please reload the page and try again.');
        }
    }
}
