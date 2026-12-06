<?php
declare(strict_types=1);

use App\Database\Migrator;

/*
 * Baseline: the five tables of the original database.sql, created only if they
 * do not exist. On an existing installation (which ran the old database.sql)
 * this is a no-op, so existing data is adopted as-is. No DROP DATABASE ever.
 */
return [
    'up' => function (Migrator $m): void {
        $m->exec("CREATE TABLE IF NOT EXISTS lecturers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $m->exec("CREATE TABLE IF NOT EXISTS cohorts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            size INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $m->exec("CREATE TABLE IF NOT EXISTS halls (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            capacity INT NOT NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        $m->exec("CREATE TABLE IF NOT EXISTS courses (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(20) NOT NULL,
            title VARCHAR(100) NOT NULL,
            lecturer_id INT NOT NULL,
            cohort_id INT NOT NULL,
            sessions_per_week INT DEFAULT 1,
            duration_hours INT DEFAULT 1,
            FOREIGN KEY (lecturer_id) REFERENCES lecturers(id),
            FOREIGN KEY (cohort_id) REFERENCES cohorts(id)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        // The legacy table may already have been renamed by migration 0005.
        if (!$m->hasTable('legacy_timetable')) {
            $m->exec("CREATE TABLE IF NOT EXISTS timetable (
                id INT AUTO_INCREMENT PRIMARY KEY,
                course_id INT NOT NULL,
                hall_id INT NOT NULL,
                day ENUM('Mon','Tue','Wed','Thu','Fri') NOT NULL,
                start_hour INT NOT NULL,
                FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE CASCADE,
                FOREIGN KEY (hall_id) REFERENCES halls(id)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
        }
    },
    // Dropping the baseline would delete institutional data; restore from backup instead.
    'down' => null,
];
