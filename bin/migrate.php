<?php
declare(strict_types=1);

/*
 * Database migrations.
 *   php bin/migrate.php            apply pending migrations
 *   php bin/migrate.php status     list applied / pending migrations
 *   php bin/migrate.php rollback --confirm-destructive
 *                                  undo the most recent batch (take a backup first!)
 */
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database\Migrator;
use App\Support\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$cmd = $argv[1] ?? 'up';
$migrator = new Migrator(Database::instance(), APP_ROOT . '/database/migrations', static function (string $l): void {
    echo $l, PHP_EOL;
});

try {
    switch ($cmd) {
        case 'up':
        case 'migrate':
            $migrator->migrate();
            break;
        case 'status':
            $applied = $migrator->applied();
            foreach ($migrator->available() as $name) {
                printf("%-8s %s%s\n", isset($applied[$name]) ? 'applied' : 'PENDING', $name,
                    isset($applied[$name]) ? '  (batch ' . $applied[$name] . ')' : '');
            }
            break;
        case 'rollback':
            if (!in_array('--confirm-destructive', $argv, true)) {
                fwrite(STDERR, "Rollback can remove tables and the data in them. Back up the database, then re-run with --confirm-destructive.\n");
                exit(2);
            }
            $migrator->rollback();
            break;
        default:
            fwrite(STDERR, "Unknown command: $cmd\n");
            exit(2);
    }
} catch (Throwable $e) {
    fwrite(STDERR, $e->getMessage() . PHP_EOL);
    exit(1);
}
