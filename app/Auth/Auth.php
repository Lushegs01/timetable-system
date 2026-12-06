<?php
declare(strict_types=1);

namespace App\Auth;

use App\Support\Config;
use App\Support\Database;
use App\Support\HttpException;
use App\Support\Session;

/** Authentication state for the current request plus central authorization checks. */
final class Auth
{
    /** @var array<string,mixed>|null|false false = not loaded yet */
    private static array|null|false $user = false;

    /** @return array<string,mixed>|null */
    public static function user(): ?array
    {
        if (self::$user === false) {
            self::$user = null;
            $id = $_SESSION['_user_id'] ?? null;
            if (is_int($id)) {
                $row = Database::instance()->one(
                    'SELECT id, name, email, role, lecturer_id, is_active, password_changed_at FROM users WHERE id = ?',
                    [$id]
                );
                // A deactivated account or a password change elsewhere ends existing sessions.
                if ($row && (int) $row['is_active'] === 1
                    && (string) ($row['password_changed_at'] ?? '') === (string) ($_SESSION['_pwd_stamp'] ?? '')) {
                    self::$user = $row;
                } else {
                    Session::destroy();
                }
            }
        }
        return self::$user ?: null;
    }

    public static function id(): ?int
    {
        $u = self::user();
        return $u ? (int) $u['id'] : null;
    }

    public static function role(): ?string
    {
        return self::user()['role'] ?? null;
    }

    public static function check(): bool
    {
        return self::user() !== null;
    }

    public static function can(string $permission): bool
    {
        return Roles::allows(self::role(), $permission);
    }

    /**
     * Enforce a permission for the current request. Unauthenticated users are sent
     * to the login page (401 for non-GET); authenticated users without the
     * permission get 403.
     */
    public static function authorize(string $permission): void
    {
        if (!self::check()) {
            if ($permission === 'timetable.view_published' || $permission === 'timetable.export') {
                if (Config::get('app.public_view')) {
                    return;
                }
            }
            throw new HttpException(401, 'Please sign in to continue.');
        }
        if (!self::can($permission)) {
            throw new HttpException(403, 'You do not have permission to do that.');
        }
    }

    /** @param array<string,mixed> $user */
    public static function login(array $user): void
    {
        Session::regenerate();
        $_SESSION['_user_id'] = (int) $user['id'];
        $_SESSION['_pwd_stamp'] = (string) ($user['password_changed_at'] ?? '');
        self::$user = false;
    }

    public static function logout(): void
    {
        Session::destroy();
        self::$user = false;
    }

    /** Test helper / CLI: forget cached user. */
    public static function reset(): void
    {
        self::$user = false;
    }
}
