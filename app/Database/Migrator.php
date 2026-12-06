<?php
declare(strict_types=1);

namespace App\Database;

use App\Support\Database;
use Throwable;

/**
 * Sequential, tracked schema migrations.
 *
 * Each file in database/migrations returns ['up' => callable(Migrator), 'down' => ?callable(Migrator)].
 * MySQL/MariaDB commit DDL implicitly, so migrations cannot be wrapped in one
 * transaction. Instead every migration is written to be re-runnable: it checks
 * the live schema (hasTable/hasColumn/...) before each change, so a migration
 * that failed half-way can simply be run again after the cause is fixed.
 * A named lock prevents two migrators from running at the same time.
 */
final class Migrator
{
    /** @var callable(string):void */
    private $output;

    public function __construct(private Database $db, private string $dir, ?callable $output = null)
    {
        $this->output = $output ?? static function (string $line): void {
        };
    }

    public function db(): Database
    {
        return $this->db;
    }

    public function say(string $line): void
    {
        ($this->output)($line);
    }

    public function ensureRepository(): void
    {
        $this->db->run('CREATE TABLE IF NOT EXISTS schema_migrations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            migration VARCHAR(190) NOT NULL,
            batch INT NOT NULL,
            applied_at DATETIME NOT NULL,
            UNIQUE KEY uq_schema_migrations_migration (migration)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci');
    }

    /** @return list<string> migration names in order */
    public function available(): array
    {
        $files = glob(rtrim($this->dir, '/') . '/*.php') ?: [];
        sort($files, SORT_STRING);
        return array_map(static fn(string $f) => basename($f, '.php'), $files);
    }

    /** @return array<string,int> name => batch */
    public function applied(): array
    {
        $this->ensureRepository();
        $rows = $this->db->all('SELECT migration, batch FROM schema_migrations ORDER BY id');
        $out = [];
        foreach ($rows as $r) {
            $out[$r['migration']] = (int) $r['batch'];
        }
        return $out;
    }

    /** @return list<string> */
    public function pending(): array
    {
        $applied = $this->applied();
        return array_values(array_filter($this->available(), static fn($m) => !isset($applied[$m])));
    }

    /** @return list<string> applied names */
    public function migrate(): array
    {
        return $this->withLock(function (): array {
            $pending = $this->pending();
            if (!$pending) {
                $this->say('Nothing to migrate.');
                return [];
            }
            $batch = (int) $this->db->value('SELECT COALESCE(MAX(batch), 0) FROM schema_migrations') + 1;
            $done = [];
            foreach ($pending as $name) {
                $this->say("Migrating: $name");
                $migration = $this->load($name);
                try {
                    ($migration['up'])($this);
                } catch (Throwable $e) {
                    throw new MigrationException("Migration $name failed: " . $e->getMessage()
                        . "\nNo later migrations were run. Fix the cause and run the migrator again;"
                        . ' completed steps of this migration are detected and skipped.', 0, $e);
                }
                $this->db->run('INSERT INTO schema_migrations (migration, batch, applied_at) VALUES (?, ?, UTC_TIMESTAMP())', [$name, $batch]);
                $this->say("Migrated:  $name");
                $done[] = $name;
            }
            return $done;
        });
    }

    /** Roll back the most recent batch. @return list<string> */
    public function rollback(): array
    {
        return $this->withLock(function (): array {
            $applied = $this->applied();
            if (!$applied) {
                $this->say('Nothing to roll back.');
                return [];
            }
            $last = max($applied);
            $names = array_reverse(array_keys(array_filter($applied, static fn($b) => $b === $last)));
            $done = [];
            foreach ($names as $name) {
                $migration = $this->load($name);
                if (empty($migration['down'])) {
                    throw new MigrationException("Migration $name cannot be rolled back automatically. Restore from backup instead.");
                }
                $this->say("Rolling back: $name");
                ($migration['down'])($this);
                $this->db->run('DELETE FROM schema_migrations WHERE migration = ?', [$name]);
                $done[] = $name;
            }
            return $done;
        });
    }

    /** @return array{up:callable, down?:callable|null} */
    private function load(string $name): array
    {
        $file = rtrim($this->dir, '/') . '/' . $name . '.php';
        $m = require $file;
        if (!is_array($m) || !isset($m['up']) || !is_callable($m['up'])) {
            throw new MigrationException("Invalid migration file: $name");
        }
        return $m;
    }

    private function withLock(callable $fn): mixed
    {
        $lock = 'tt_migrate_' . $this->databaseName();
        if ((int) $this->db->value('SELECT GET_LOCK(?, 10)', [$lock]) !== 1) {
            throw new MigrationException('Another migration is already running.');
        }
        try {
            return $fn();
        } finally {
            $this->db->value('SELECT RELEASE_LOCK(?)', [$lock]);
        }
    }

    // ----------------------------------------------------------------- schema helpers

    public function databaseName(): string
    {
        return (string) $this->db->value('SELECT DATABASE()');
    }

    public function exec(string $sql): void
    {
        $this->db->pdo()->exec($sql);
    }

    public function hasTable(string $table): bool
    {
        return (bool) $this->db->value(
            'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ?',
            [$table]
        );
    }

    public function hasColumn(string $table, string $column): bool
    {
        return (bool) $this->db->value(
            'SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        );
    }

    public function columnIsNullable(string $table, string $column): bool
    {
        return $this->db->value(
            'SELECT IS_NULLABLE FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$table, $column]
        ) === 'YES';
    }

    public function hasIndex(string $table, string $index): bool
    {
        return (bool) $this->db->value(
            'SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND INDEX_NAME = ?',
            [$table, $index]
        );
    }

    public function hasConstraint(string $table, string $name): bool
    {
        return (bool) $this->db->value(
            'SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = ? AND CONSTRAINT_NAME = ?',
            [$table, $name]
        );
    }

    /** @return list<string> names of FKs on $table.$column */
    public function foreignKeysOn(string $table, string $column): array
    {
        $rows = $this->db->all(
            'SELECT CONSTRAINT_NAME FROM information_schema.KEY_COLUMN_USAGE
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? AND REFERENCED_TABLE_NAME IS NOT NULL',
            [$table, $column]
        );
        return array_map(static fn($r) => (string) $r['CONSTRAINT_NAME'], $rows);
    }

    public function addColumn(string $table, string $column, string $definition): void
    {
        if (!$this->hasColumn($table, $column)) {
            $this->exec("ALTER TABLE `$table` ADD COLUMN `$column` $definition");
        }
    }

    public function addIndex(string $table, string $name, string $definition): void
    {
        if (!$this->hasIndex($table, $name)) {
            $this->exec("ALTER TABLE `$table` ADD $definition");
        }
    }

    public function addConstraint(string $table, string $name, string $definition): void
    {
        if (!$this->hasConstraint($table, $name)) {
            $this->exec("ALTER TABLE `$table` ADD CONSTRAINT `$name` $definition");
        }
    }

    public function dropConstraintIfExists(string $table, string $name, string $kind = 'FOREIGN KEY'): void
    {
        if ($this->hasConstraint($table, $name)) {
            $this->exec("ALTER TABLE `$table` DROP $kind `$name`");
        }
    }

    /**
     * Refuse to continue when existing rows would violate a new constraint.
     * Data is never modified or deleted to make a constraint fit.
     */
    public function assertNoRows(string $sql, string $explanation): void
    {
        $rows = $this->db->all($sql);
        if ($rows) {
            $sample = array_slice(array_map(static fn($r) => implode(' / ', array_map('strval', $r)), $rows), 0, 10);
            throw new MigrationException($explanation . "\nOffending rows (first 10): " . implode('; ', $sample));
        }
    }
}
