<?php
declare(strict_types=1);

namespace App\Auth;

use App\Services\AuditLogger;
use App\Support\Database;

final class AuthenticationService
{
    public const GENERIC_FAILURE = 'Invalid email or password.';
    public const THROTTLED = 'Too many failed sign-in attempts. Please wait a few minutes and try again.';

    /** A real bcrypt/argon hash used to equalise timing when the account does not exist. */
    private const DUMMY_HASH = '$2y$10$F6bc3e.yL9Oe9vGrbJM.2.DeqSYxLN4Nlr5ODlJvo35HpFykApSZi';

    public function __construct(
        private Database $db,
        private RateLimiter $limiter,
        private int $maxAttempts = 5,
        private int $windowSeconds = 900,
    ) {
    }

    /**
     * @return array{ok:bool, user?:array<string,mixed>, error?:string}
     */
    public function attempt(string $email, string $password, string $ip): array
    {
        $email = strtolower(trim($email));
        $accountKey = 'login:acct:' . $email . '|' . $ip;
        $ipKey = 'login:ip:' . $ip;
        if ($this->limiter->tooManyAttempts($accountKey, $this->maxAttempts, $this->windowSeconds)
            || $this->limiter->tooManyAttempts($ipKey, $this->maxAttempts * 6, $this->windowSeconds)) {
            AuditLogger::record($this->db, null, 'auth.throttled', 'user', null, ['ip' => $ip]);
            return ['ok' => false, 'error' => self::THROTTLED];
        }

        $user = $email === '' || strlen($email) > 190 ? null
            : $this->db->one('SELECT * FROM users WHERE email = ?', [$email]);

        $valid = password_verify($password, $user['password_hash'] ?? self::DUMMY_HASH);
        if (!$user || !$valid || (int) $user['is_active'] !== 1) {
            $this->limiter->hit($accountKey);
            $this->limiter->hit($ipKey);
            AuditLogger::record($this->db, $user ? (int) $user['id'] : null, 'auth.failed', 'user', $user ? (int) $user['id'] : null, ['ip' => $ip]);
            return ['ok' => false, 'error' => self::GENERIC_FAILURE];
        }

        $this->limiter->clear($accountKey);
        if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
            $this->db->run('UPDATE users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
        }
        $this->db->run('UPDATE users SET last_login_at = UTC_TIMESTAMP() WHERE id = ?', [$user['id']]);
        AuditLogger::record($this->db, (int) $user['id'], 'auth.login', 'user', (int) $user['id'], ['ip' => $ip]);
        return ['ok' => true, 'user' => $user];
    }
}
