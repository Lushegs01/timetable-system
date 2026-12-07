<?php
declare(strict_types=1);

namespace App\Support;

/**
 * Hardened session handling: strict mode (rejects attacker-supplied IDs),
 * cookie-only IDs, HttpOnly/Secure/SameSite cookies, idle and absolute timeouts.
 */
final class Session
{
    public static function start(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        if (PHP_SAPI === 'cli' && !defined('APP_TESTING_HTTP')) {
            // CLI scripts and unit tests use an in-memory array instead of a real session.
            $_SESSION ??= [];
            return;
        }
        ini_set('session.use_strict_mode', '1');
        ini_set('session.use_only_cookies', '1');
        ini_set('session.use_trans_sid', '0');
        ini_set('session.sid_length', '48');
        ini_set('session.sid_bits_per_character', '6');
        ini_set('session.gc_maxlifetime', (string) (60 * (int) Config::get('session.absolute_minutes', 480)));
        session_name((string) Config::get('session.name', 'tt_session'));
        if (Config::get('session.driver') === 'database') {
            // Shared storage, so every instance of the app sees the same sign-ins.
            session_set_save_handler(
                new DatabaseSessionHandler(Database::instance(), 60 * (int) Config::get('session.absolute_minutes', 480)),
                true
            );
        }
        session_set_cookie_params([
            'lifetime' => 0,
            'path' => (Config::get('app.base_path') ?: '') . '/',
            'secure' => Http::isHttps() || (bool) Config::get('app.force_https'),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();

        $now = time();
        $idle = 60 * (int) Config::get('session.idle_minutes', 30);
        $absolute = 60 * (int) Config::get('session.absolute_minutes', 480);
        $created = (int) ($_SESSION['_created'] ?? $now);
        $last = (int) ($_SESSION['_last'] ?? $now);
        if (isset($_SESSION['_user_id']) && ($now - $last > $idle || $now - $created > $absolute)) {
            self::destroy();
            session_start();
            $_SESSION['_flash'][] = ['type' => 'info', 'message' => 'Your session expired. Please sign in again.'];
            $created = $now;
        }
        $_SESSION['_created'] = $created;
        $_SESSION['_last'] = $now;
    }

    /** Issue a new session ID (after login/privilege change) to defeat fixation. */
    public static function regenerate(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['_created'] = time();
        $_SESSION['_last'] = time();
        Csrf::rotate();
    }

    public static function destroy(): void
    {
        $_SESSION = [];
        if (session_status() === PHP_SESSION_ACTIVE) {
            $p = session_get_cookie_params();
            setcookie(session_name(), '', [
                'expires' => time() - 42000,
                'path' => $p['path'],
                'secure' => $p['secure'],
                'httponly' => true,
                'samesite' => $p['samesite'] ?: 'Lax',
            ]);
            session_destroy();
            // Any session started later in this request gets a brand-new ID.
            session_id(session_create_id());
        }
    }
}
