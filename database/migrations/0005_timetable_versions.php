<?php
declare(strict_types=1);

use App\Database\Migrator;

/*
 * Versioned timetables. Each generation run is a row in timetable_generations;
 * its sessions live in timetable_entries together with a SNAPSHOT of the
 * scheduling-critical data (course code/title, duration, hall name/capacity,
 * lecturer and cohort names/sizes). A term points at its published generation,
 * so publishing is a single atomic pointer change and older versions remain
 * available for inspection and re-publication.
 *
 * The rows of the legacy `timetable` table are imported as an unpublished
 * generation of the "Imported term" (it was never validated); the table itself
 * is renamed to legacy_timetable, not dropped.
 */
return [
    'up' => function (Migrator $m): void {
        $m->exec("CREATE TABLE IF NOT EXISTS timetable_generations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            term_id INT NOT NULL,
            status ENUM('running','succeeded','infeasible','timed_out','cancelled','failed') NOT NULL DEFAULT 'running',
            validation_status ENUM('pending','valid','invalid') NOT NULL DEFAULT 'pending',
            label VARCHAR(120) NULL,
            created_by INT NULL,
            request_token CHAR(32) NULL,
            input_fingerprint CHAR(64) NULL,
            validated_fingerprint CHAR(64) NULL,
            validated_at DATETIME NULL,
            solver_config TEXT NULL,
            required_sessions INT NOT NULL DEFAULT 0,
            scheduled_sessions INT NOT NULL DEFAULT 0,
            unscheduled_sessions INT NOT NULL DEFAULT 0,
            search_nodes BIGINT NOT NULL DEFAULT 0,
            duration_ms INT NOT NULL DEFAULT 0,
            peak_memory_kb INT NOT NULL DEFAULT 0,
            quality_penalty DECIMAL(14,2) NULL,
            quality_breakdown TEXT NULL,
            diagnostics MEDIUMTEXT NULL,
            validation_report MEDIUMTEXT NULL,
            error_message VARCHAR(500) NULL,
            cancel_requested TINYINT(1) NOT NULL DEFAULT 0,
            started_at DATETIME NOT NULL,
            finished_at DATETIME NULL,
            published_at DATETIME NULL,
            published_by INT NULL,
            UNIQUE KEY uq_generations_request_token (request_token),
            KEY idx_generations_term_started (term_id, started_at),
            KEY idx_generations_term_status (term_id, status),
            CONSTRAINT fk_generations_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT,
            CONSTRAINT fk_generations_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT fk_generations_publisher FOREIGN KEY (published_by) REFERENCES users(id) ON DELETE SET NULL,
            CONSTRAINT chk_generations_counts CHECK (required_sessions >= 0 AND scheduled_sessions >= 0 AND unscheduled_sessions >= 0)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS timetable_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            generation_id INT NOT NULL,
            requirement_id INT NULL,
            offering_id INT NULL,
            course_id INT NULL,
            session_index TINYINT NOT NULL DEFAULT 0,
            course_code VARCHAR(20) NOT NULL,
            course_title VARCHAR(150) NOT NULL,
            session_type ENUM('lecture','laboratory','practical','tutorial','seminar') NOT NULL DEFAULT 'lecture',
            hall_id INT NULL,
            hall_name VARCHAR(100) NOT NULL,
            hall_capacity INT NOT NULL,
            hall_room_type VARCHAR(30) NULL,
            hall_campus VARCHAR(60) NULL,
            day ENUM('Mon','Tue','Wed','Thu','Fri','Sat','Sun') NOT NULL,
            start_minute SMALLINT NOT NULL,
            end_minute SMALLINT NOT NULL,
            attendance INT NOT NULL,
            KEY idx_entries_generation_day (generation_id, day, start_minute),
            KEY idx_entries_hall (hall_id),
            KEY idx_entries_course (course_id),
            KEY idx_entries_requirement (requirement_id),
            KEY idx_entries_offering (offering_id),
            CONSTRAINT fk_entries_generation FOREIGN KEY (generation_id) REFERENCES timetable_generations(id) ON DELETE CASCADE,
            CONSTRAINT fk_entries_requirement FOREIGN KEY (requirement_id) REFERENCES session_requirements(id) ON DELETE SET NULL,
            CONSTRAINT fk_entries_offering FOREIGN KEY (offering_id) REFERENCES course_offerings(id) ON DELETE SET NULL,
            CONSTRAINT fk_entries_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE SET NULL,
            CONSTRAINT fk_entries_hall FOREIGN KEY (hall_id) REFERENCES halls(id) ON DELETE SET NULL,
            CONSTRAINT chk_entries_interval CHECK (start_minute >= 0 AND end_minute <= 1440 AND end_minute > start_minute),
            CONSTRAINT chk_entries_attendance CHECK (attendance > 0)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS timetable_entry_lecturers (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entry_id INT NOT NULL,
            lecturer_id INT NULL,
            lecturer_name VARCHAR(150) NOT NULL,
            UNIQUE KEY uq_tel_entry_lecturer (entry_id, lecturer_id),
            KEY idx_tel_lecturer (lecturer_id),
            CONSTRAINT fk_tel_entry FOREIGN KEY (entry_id) REFERENCES timetable_entries(id) ON DELETE CASCADE,
            CONSTRAINT fk_tel_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS timetable_entry_cohorts (
            id INT AUTO_INCREMENT PRIMARY KEY,
            entry_id INT NOT NULL,
            cohort_id INT NULL,
            cohort_name VARCHAR(100) NOT NULL,
            cohort_size INT NOT NULL,
            UNIQUE KEY uq_tec_entry_cohort (entry_id, cohort_id),
            KEY idx_tec_cohort (cohort_id),
            CONSTRAINT fk_tec_entry FOREIGN KEY (entry_id) REFERENCES timetable_entries(id) ON DELETE CASCADE,
            CONSTRAINT fk_tec_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts(id) ON DELETE SET NULL
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->addColumn('terms', 'published_generation_id', 'INT NULL');
        $m->addConstraint('terms', 'fk_terms_published_generation',
            'FOREIGN KEY (published_generation_id) REFERENCES timetable_generations(id) ON DELETE SET NULL');

        // ---------- import the legacy timetable
        $db = $m->db();
        if ($m->hasTable('timetable')) {
            $termId = (int) $db->value("SELECT t.id FROM terms t JOIN academic_years y ON y.id = t.academic_year_id
                                        WHERE y.name = 'Imported' AND t.name = 'Imported term'");
            $rows = (int) $db->value('SELECT COUNT(*) FROM timetable');
            if ($rows > 0 && $termId > 0) {
                $db->transaction(function () use ($db, $termId, $rows, $m): void {
                    $genId = $db->insert("INSERT INTO timetable_generations (term_id, status, validation_status, label,
                            required_sessions, scheduled_sessions, solver_config, started_at, finished_at)
                        VALUES (?, 'succeeded', 'pending', 'Imported from previous version', ?, ?, '{\"source\":\"legacy\"}', UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                        [$termId, $rows, $rows]);
                    $legacy = $db->all('SELECT t.id, t.course_id, t.hall_id, t.day, t.start_hour, c.code, c.title,
                                COALESCE(c.duration_hours,1) dh, h.name hall_name, h.capacity, h.room_type, h.campus,
                                o.id offering_id, r.id requirement_id
                            FROM timetable t
                            JOIN courses c ON c.id = t.course_id
                            JOIN halls h ON h.id = t.hall_id
                            LEFT JOIN course_offerings o ON o.course_id = c.id AND o.term_id = ?
                            LEFT JOIN session_requirements r ON r.offering_id = o.id
                            ORDER BY t.course_id, t.day, t.start_hour', [$termId]);
                    $index = [];
                    foreach ($legacy as $r) {
                        $idx = $index[$r['course_id']] = ($index[$r['course_id']] ?? -1) + 1;
                        $lecturers = $db->all('SELECT l.id, l.name FROM offering_lecturers ol JOIN lecturers l ON l.id = ol.lecturer_id WHERE ol.offering_id = ?', [(int) $r['offering_id']]);
                        $cohorts = $db->all('SELECT k.id, k.name, k.size FROM offering_cohorts oc JOIN cohorts k ON k.id = oc.cohort_id WHERE oc.offering_id = ?', [(int) $r['offering_id']]);
                        $attendance = max(1, array_sum(array_map(static fn($k) => (int) $k['size'], $cohorts)));
                        $entryId = $db->insert('INSERT INTO timetable_entries (generation_id, requirement_id, offering_id, course_id, session_index,
                                course_code, course_title, session_type, hall_id, hall_name, hall_capacity, hall_room_type, hall_campus,
                                day, start_minute, end_minute, attendance)
                            VALUES (?, ?, ?, ?, ?, ?, ?, \'lecture\', ?, ?, ?, ?, ?, ?, ?, ?, ?)', [
                            $genId, $r['requirement_id'] !== null ? (int) $r['requirement_id'] : null,
                            $r['offering_id'] !== null ? (int) $r['offering_id'] : null, (int) $r['course_id'], $idx,
                            $r['code'], $r['title'], (int) $r['hall_id'], $r['hall_name'], (int) $r['capacity'], $r['room_type'], $r['campus'],
                            $r['day'], 60 * (int) $r['start_hour'], 60 * ((int) $r['start_hour'] + (int) $r['dh']), $attendance,
                        ]);
                        foreach ($lecturers as $l) {
                            $db->run('INSERT INTO timetable_entry_lecturers (entry_id, lecturer_id, lecturer_name) VALUES (?, ?, ?)', [$entryId, (int) $l['id'], $l['name']]);
                        }
                        foreach ($cohorts as $k) {
                            $db->run('INSERT INTO timetable_entry_cohorts (entry_id, cohort_id, cohort_name, cohort_size) VALUES (?, ?, ?, ?)', [$entryId, (int) $k['id'], $k['name'], (int) $k['size']]);
                        }
                    }
                    $m->say("  imported $rows legacy timetable row(s) as generation #$genId (unpublished; validate and publish it from the Generate page)");
                });
            }
            // Keep the data, but stop it from blocking hall deletion; rename so it is clearly historical.
            foreach ($m->foreignKeysOn('timetable', 'hall_id') as $fk) {
                $m->exec("ALTER TABLE timetable DROP FOREIGN KEY `$fk`");
            }
            $m->exec('RENAME TABLE timetable TO legacy_timetable');
        }
    },
    'down' => function (Migrator $m): void {
        if ($m->hasTable('legacy_timetable') && !$m->hasTable('timetable')) {
            $m->exec('RENAME TABLE legacy_timetable TO timetable');
        }
        $m->dropConstraintIfExists('terms', 'fk_terms_published_generation');
        if ($m->hasColumn('terms', 'published_generation_id')) {
            $m->exec('ALTER TABLE terms DROP COLUMN published_generation_id');
        }
        $m->exec('DROP TABLE IF EXISTS timetable_entry_cohorts');
        $m->exec('DROP TABLE IF EXISTS timetable_entry_lecturers');
        $m->exec('DROP TABLE IF EXISTS timetable_entries');
        $m->exec('DROP TABLE IF EXISTS timetable_generations');
    },
];
