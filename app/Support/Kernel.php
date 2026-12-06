<?php
declare(strict_types=1);

namespace App\Support;

use App\Auth\Auth;

/**
 * Request guard used by every public entry point. Applies, in order:
 * HTTPS enforcement, hardened session, security headers, request-size limit,
 * CSRF verification for every POST, and the page's required permission.
 */
final class Kernel
{
    public static function page(?string $permission): void
    {
        Http::enforceHttps();
        Session::start();
        Http::sendSecurityHeaders();
        header('Cache-Control: no-store, private');

        if (Http::isPost()) {
            $len = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
            if ($len > (int) Config::get('limits.max_post_bytes', 262144)) {
                throw new HttpException(413, 'The submitted data is too large.');
            }
            Csrf::enforce();
        } elseif (!in_array(Http::method(), ['GET', 'HEAD'], true)) {
            throw new HttpException(405, 'Method not allowed.');
        }
        if ($permission === null) {
            return;
        }
        try {
            Auth::authorize($permission);
        } catch (HttpException $e) {
            if ($e->status === 401 && !Http::isPost()) {
                $next = (string) ($_SERVER['REQUEST_URI'] ?? '');
                Http::redirect('login.php?' . http_build_query(['next' => self::safeNext($next)]));
            }
            throw $e;
        }
    }

    /** Only allow redirects back to a path inside this application (no open redirect). */
    public static function safeNext(?string $next): string
    {
        $next = (string) $next;
        $base = (string) Config::get('app.base_path', '');
        if ($base !== '' && str_starts_with($next, $base . '/')) {
            $next = substr($next, strlen($base));
        }
        $next = ltrim($next, '/');
        if ($next === '' || !preg_match('#^[a-z_]+\.php(\?[A-Za-z0-9_\-=&%.\[\]]*)?$#', $next) || str_starts_with($next, 'login.php') || str_starts_with($next, 'logout.php')) {
            return 'index.php';
        }
        return $next;
    }
}
