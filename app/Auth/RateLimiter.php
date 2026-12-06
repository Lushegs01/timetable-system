<?php
declare(strict_types=1);

namespace App\Auth;

use App\Support\Database;

/**
 * Fixed-window failure counter stored in the database (works across PHP workers).
 * Keys are hashed so raw e-mail addresses / IPs are not stored in this table.
 */
final class RateLimiter
{
    public function __construct(private Database $db)
    {
    }

    public function tooManyAttempts(string $key, int $max, int $windowSeconds): bool
    {
        return $this->attempts($key, $windowSeconds) >= $max;
    }

    public function attempts(string $key, int $windowSeconds): int
    {
        return (int) $this->db->value(
            'SELECT COUNT(*) FROM rate_limit_hits WHERE key_hash = ? AND hit_at > (UTC_TIMESTAMP() - INTERVAL ? SECOND)',
            [self::hash($key), $windowSeconds]
        );
    }

    public function hit(string $key): void
    {
        $this->db->run('INSERT INTO rate_limit_hits (key_hash, hit_at) VALUES (?, UTC_TIMESTAMP())', [self::hash($key)]);
        // Opportunistic cleanup keeps the table small.
        if (random_int(1, 50) === 1) {
            $this->db->run('DELETE FROM rate_limit_hits WHERE hit_at < (UTC_TIMESTAMP() - INTERVAL 1 DAY)');
        }
    }

    public function clear(string $key): void
    {
        $this->db->run('DELETE FROM rate_limit_hits WHERE key_hash = ?', [self::hash($key)]);
    }

    private static function hash(string $key): string
    {
        return hash('sha256', $key);
    }
}
