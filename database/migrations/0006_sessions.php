<?php
declare(strict_types=1);

use App\Database\Migrator;

/*
 * Shared session storage. Used when SESSION_DRIVER=database, which is required on
 * hosts that run several short-lived instances (Vercel, autoscaling containers),
 * because PHP's default file sessions are local to one instance.
 */
return [
    'up' => function (Migrator $m): void {
        $m->exec("CREATE TABLE IF NOT EXISTS sessions (
            id VARCHAR(128) CHARACTER SET ascii COLLATE ascii_bin NOT NULL PRIMARY KEY,
            data MEDIUMBLOB NOT NULL,
            last_activity INT UNSIGNED NOT NULL,
            KEY idx_sessions_activity (last_activity)
        ) ENGINE=InnoDB");
    },
    'down' => function (Migrator $m): void {
        $m->exec('DROP TABLE IF EXISTS sessions');
    },
];
