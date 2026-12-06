<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Auth\Auth;
use App\Database\Migrator;
use App\Support\Config;
use App\Support\Database;
use PHPUnit\Framework\TestCase;

/**
 * Integration tests run against the THROWAWAY database configured in .env.testing.
 * Safety: refuses to run unless APP_ENV=testing and the database name contains "test".
 * The schema is rebuilt from the migrations once per test class; each test starts
 * from empty tables.
 */
abstract class DatabaseTestCase extends TestCase
{
    protected static ?Database $db = null;
    private static bool $migrated = false;

    public static function setUpBeforeClass(): void
    {
        $cfg = (array) Config::get('db');
        if (Config::get('app.env') !== 'testing' || !str_contains((string) $cfg['database'], 'test')) {
            self::markTestSkipped('Integration tests require APP_ENV=testing and a database whose name contains "test".');
        }
        try {
            self::$db ??= Database::connect($cfg);
        } catch (\PDOException $e) {
            self::fail('Cannot connect to the test database (' . $cfg['database'] . '). Configure .env.testing: ' . $e->getMessage());
        }
        Database::setInstance(self::$db);
        if (!self::$migrated) {
            self::resetSchema(self::$db);
            (new Migrator(self::$db, APP_ROOT . '/database/migrations'))->migrate();
            self::$migrated = true;
        }
    }

    public static function resetSchema(Database $db): void
    {
        $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->all('SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE()') as $t) {
            $db->pdo()->exec('DROP TABLE IF EXISTS `' . $t['TABLE_NAME'] . '`');
        }
        $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
    }

    protected function setUp(): void
    {
        $db = self::$db;
        $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 0');
        foreach ($db->all("SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME <> 'schema_migrations'") as $t) {
            $db->pdo()->exec('DELETE FROM `' . $t['TABLE_NAME'] . '`');
        }
        $db->pdo()->exec('SET FOREIGN_KEY_CHECKS = 1');
        $_SESSION = [];
        Auth::reset();
    }

    protected function db(): Database
    {
        return self::$db;
    }

    protected function fixtures(): Fixtures
    {
        return new Fixtures(self::$db);
    }
}
