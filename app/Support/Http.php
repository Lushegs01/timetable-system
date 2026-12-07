<?php
declare(strict_types=1);

namespace App\Support;

final class Http
{
    public static function isHttps(): bool
    {
        if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
            return true;
        }
        // Only honour X-Forwarded-Proto when the operator has told us a proxy is trusted.
        if (Env::bool('TRUST_PROXY_HEADERS', false)) {
            return strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https';
        }
        return false;
    }

    public static function method(): string
    {
        return strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
    }

    public static function isPost(): bool
    {
        return self::method() === 'POST';
    }

    public static function clientIp(): string
    {
        // Behind a trusted reverse proxy (Vercel, a load balancer) REMOTE_ADDR is the
        // proxy, so every visitor would share one address and one login rate limit.
        // The proxy appends the real client address as the last X-Forwarded-For entry.
        if (Env::bool('TRUST_PROXY_HEADERS', false)) {
            $parts = array_map('trim', explode(',', (string) ($_SERVER['HTTP_X_FORWARDED_FOR'] ?? '')));
            $last = end($parts);
            if (is_string($last) && filter_var($last, FILTER_VALIDATE_IP) !== false) {
                return $last;
            }
        }
        return (string) ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    }

    public static function sendSecurityHeaders(): void
    {
        if (headers_sent()) {
            return;
        }
        header('X-Content-Type-Options: nosniff');
        header('X-Frame-Options: DENY');
        header('Referrer-Policy: same-origin');
        header('Permissions-Policy: camera=(), microphone=(), geolocation=()');
        header('Cross-Origin-Opener-Policy: same-origin');
        // Scripts are first-party files only (no inline scripts or inline event handlers);
        // styles are first-party plus the Google Fonts stylesheet the design uses.
        header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self' https://fonts.googleapis.com; img-src 'self' data:; font-src 'self' https://fonts.gstatic.com; connect-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
        if (self::isHttps()) {
            header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
        }
    }

    public static function enforceHttps(): void
    {
        if (PHP_SAPI === 'cli' || self::isHttps() || !Config::get('app.force_https')) {
            return;
        }
        $host = (string) ($_SERVER['HTTP_HOST'] ?? '');
        if (!preg_match('/^[A-Za-z0-9.\-]+(:\d+)?$/', $host)) {
            throw new HttpException(400, 'Bad request.');
        }
        header('Location: https://' . $host . ($_SERVER['REQUEST_URI'] ?? '/'), true, 301);
        exit;
    }

    public static function redirect(string $path, array $query = []): never
    {
        header('Location: ' . url($path, $query), true, 303);
        exit;
    }
}
