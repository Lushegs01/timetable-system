<?php
declare(strict_types=1);

namespace App\Support;

use SessionHandlerInterface;
use SessionUpdateTimestampHandlerInterface;

/**
 * Stores PHP sessions in the `sessions` table so that every instance of the app
 * sees the same sign-ins. Works with session.use_strict_mode: validateId() only
 * accepts IDs that exist and have not expired, so attacker-chosen IDs are refused.
 */
final class DatabaseSessionHandler implements SessionHandlerInterface, SessionUpdateTimestampHandlerInterface
{
    public function __construct(private readonly Database $db, private readonly int $lifetimeSeconds)
    {
    }

    public function open(string $path, string $name): bool
    {
        return true;
    }

    public function close(): bool
    {
        return true;
    }

    public function read(string $id): string|false
    {
        $row = $this->db->one(
            'SELECT data FROM sessions WHERE id = ? AND last_activity >= ?',
            [$id, time() - $this->lifetimeSeconds]
        );
        return $row === null ? '' : (string) $row['data'];
    }

    public function write(string $id, string $data): bool
    {
        $this->db->run(
            'INSERT INTO sessions (id, data, last_activity) VALUES (?, ?, ?)
             ON DUPLICATE KEY UPDATE data = VALUES(data), last_activity = VALUES(last_activity)',
            [$id, $data, time()]
        );
        return true;
    }

    public function destroy(string $id): bool
    {
        $this->db->run('DELETE FROM sessions WHERE id = ?', [$id]);
        return true;
    }

    public function gc(int $max_lifetime): int|false
    {
        return $this->db->run('DELETE FROM sessions WHERE last_activity < ?', [time() - $max_lifetime])->rowCount();
    }

    public function validateId(string $id): bool
    {
        return $this->db->one(
            'SELECT 1 AS ok FROM sessions WHERE id = ? AND last_activity >= ?',
            [$id, time() - $this->lifetimeSeconds]
        ) !== null;
    }

    /** Called instead of write() when the data is unchanged (session.lazy_write). */
    public function updateTimestamp(string $id, string $data): bool
    {
        $this->db->run('UPDATE sessions SET last_activity = ? WHERE id = ?', [time(), $id]);
        return true;
    }
}
