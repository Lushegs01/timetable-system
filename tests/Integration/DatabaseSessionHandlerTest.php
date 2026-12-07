<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Support\DatabaseSessionHandler;
use Tests\Support\DatabaseTestCase;

final class DatabaseSessionHandlerTest extends DatabaseTestCase
{
    public function test_sessions_are_shared_through_the_database(): void
    {
        $a = new DatabaseSessionHandler(self::$db, 3600);
        $b = new DatabaseSessionHandler(self::$db, 3600); // a second app instance
        $id = str_repeat('a', 48);

        self::assertFalse($b->validateId($id), 'unknown IDs are refused (strict mode)');
        self::assertSame('', $a->read($id));
        self::assertTrue($a->write($id, 'user|i:7;'));
        self::assertTrue($b->validateId($id));
        self::assertSame('user|i:7;', $b->read($id));

        self::assertTrue($b->write($id, 'user|i:8;'));
        self::assertSame('user|i:8;', $a->read($id));

        self::assertTrue($a->destroy($id));
        self::assertFalse($b->validateId($id));
        self::assertSame('', $b->read($id));
    }

    public function test_expired_sessions_are_neither_read_nor_kept(): void
    {
        $h = new DatabaseSessionHandler(self::$db, 600);
        $old = str_repeat('o', 48);
        $fresh = str_repeat('f', 48);
        self::$db->run('INSERT INTO sessions (id, data, last_activity) VALUES (?, ?, ?)', [$old, 'x', time() - 3600]);
        $h->write($fresh, 'y');

        self::assertFalse($h->validateId($old));
        self::assertSame('', $h->read($old));
        self::assertSame(1, $h->gc(600));
        self::assertSame(['f'], array_map(static fn($r) => $r['id'][0], self::$db->all('SELECT id FROM sessions')));

        self::$db->run('UPDATE sessions SET last_activity = ? WHERE id = ?', [time() - 300, $fresh]);
        self::assertTrue($h->updateTimestamp($fresh, 'y'));
        self::assertGreaterThan(time() - 5, (int) self::$db->one('SELECT last_activity FROM sessions WHERE id = ?', [$fresh])['last_activity']);
    }
}
