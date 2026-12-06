<?php
declare(strict_types=1);

use App\Database\Migrator;

/*
 * Normalised scheduling model:
 *   courses (catalogue) 1--* course_offerings (course taught in a term)
 *   course_offerings *--* lecturers  (offering_lecturers)
 *   course_offerings *--* cohorts    (offering_cohorts: shared / combined classes)
 *   course_offerings 1--* session_requirements (lecture, lab, tutorial ... each with
 *                                               its own count, duration, room type and
 *                                               optional lecturer / cohort override)
 *   availability_blocks: unavailable or "avoid" windows for lecturers, cohorts, halls.
 *
 * Existing single-lecturer/single-cohort courses are imported into an "Imported"
 * term that reproduces the old config/settings.php (Mon-Wed, 08:00-11:00, hourly,
 * at most one session of a course per day). The legacy columns on `courses` are
 * kept (now nullable) for rollback and audit; the application no longer reads them.
 */
return [
    'up' => function (Migrator $m): void {
        $m->exec("CREATE TABLE IF NOT EXISTS course_offerings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            course_id INT NOT NULL,
            term_id INT NOT NULL,
            notes VARCHAR(255) NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_offerings_course_term (course_id, term_id),
            KEY idx_offerings_term (term_id),
            CONSTRAINT fk_offerings_course FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT,
            CONSTRAINT fk_offerings_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS offering_lecturers (
            offering_id INT NOT NULL,
            lecturer_id INT NOT NULL,
            PRIMARY KEY (offering_id, lecturer_id),
            KEY idx_offering_lecturers_lecturer (lecturer_id),
            CONSTRAINT fk_ol_offering FOREIGN KEY (offering_id) REFERENCES course_offerings(id) ON DELETE CASCADE,
            CONSTRAINT fk_ol_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS offering_cohorts (
            offering_id INT NOT NULL,
            cohort_id INT NOT NULL,
            PRIMARY KEY (offering_id, cohort_id),
            KEY idx_offering_cohorts_cohort (cohort_id),
            CONSTRAINT fk_oc_offering FOREIGN KEY (offering_id) REFERENCES course_offerings(id) ON DELETE CASCADE,
            CONSTRAINT fk_oc_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts(id) ON DELETE RESTRICT
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS session_requirements (
            id INT AUTO_INCREMENT PRIMARY KEY,
            offering_id INT NOT NULL,
            session_type ENUM('lecture','laboratory','practical','tutorial','seminar') NOT NULL DEFAULT 'lecture',
            sessions_per_week TINYINT NOT NULL DEFAULT 1,
            duration_minutes SMALLINT NOT NULL DEFAULT 60,
            required_room_type ENUM('lecture_hall','laboratory','computer_lab','seminar_room','studio','other') NULL,
            lecturer_id INT NULL,
            cohort_id INT NULL,
            KEY idx_requirements_offering (offering_id),
            KEY idx_requirements_lecturer (lecturer_id),
            KEY idx_requirements_cohort (cohort_id),
            CONSTRAINT fk_req_offering FOREIGN KEY (offering_id) REFERENCES course_offerings(id) ON DELETE CASCADE,
            CONSTRAINT fk_req_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers(id) ON DELETE RESTRICT,
            CONSTRAINT fk_req_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts(id) ON DELETE RESTRICT,
            CONSTRAINT chk_req_sessions CHECK (sessions_per_week BETWEEN 1 AND 20),
            CONSTRAINT chk_req_duration CHECK (duration_minutes BETWEEN 5 AND 720)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // Exactly one of lecturer_id / cohort_id / hall_id is set; enforced by the
        // application because MySQL forbids CHECK constraints on columns that have
        // ON DELETE CASCADE foreign-key actions.
        $m->exec("CREATE TABLE IF NOT EXISTS availability_blocks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            term_id INT NULL,
            lecturer_id INT NULL,
            cohort_id INT NULL,
            hall_id INT NULL,
            day ENUM('Mon','Tue','Wed','Thu','Fri','Sat','Sun') NOT NULL,
            start_minute SMALLINT NOT NULL,
            end_minute SMALLINT NOT NULL,
            kind ENUM('unavailable','avoid') NOT NULL DEFAULT 'unavailable',
            note VARCHAR(190) NULL,
            KEY idx_avail_lecturer (lecturer_id),
            KEY idx_avail_cohort (cohort_id),
            KEY idx_avail_hall (hall_id),
            KEY idx_avail_term (term_id),
            CONSTRAINT fk_avail_term FOREIGN KEY (term_id) REFERENCES terms(id) ON DELETE CASCADE,
            CONSTRAINT fk_avail_lecturer FOREIGN KEY (lecturer_id) REFERENCES lecturers(id) ON DELETE CASCADE,
            CONSTRAINT fk_avail_cohort FOREIGN KEY (cohort_id) REFERENCES cohorts(id) ON DELETE CASCADE,
            CONSTRAINT fk_avail_hall FOREIGN KEY (hall_id) REFERENCES halls(id) ON DELETE CASCADE,
            CONSTRAINT chk_avail_window CHECK (start_minute >= 0 AND end_minute <= 1440 AND end_minute > start_minute)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // ---------- import legacy course assignments
        $db = $m->db();
        if ($m->hasColumn('courses', 'lecturer_id')) {
            $legacy = (int) $db->value('SELECT COUNT(*) FROM courses WHERE lecturer_id IS NOT NULL AND cohort_id IS NOT NULL');
            if ($legacy > 0) {
                $m->assertNoRows('SELECT code, sessions_per_week, duration_hours FROM courses
                    WHERE lecturer_id IS NOT NULL AND (COALESCE(sessions_per_week,1) NOT BETWEEN 1 AND 20 OR COALESCE(duration_hours,1) NOT BETWEEN 1 AND 12)',
                    'Some courses have invalid sessions_per_week / duration_hours. Correct them and re-run.');
                $db->run("INSERT INTO academic_years (name) SELECT 'Imported' FROM DUAL
                          WHERE NOT EXISTS (SELECT 1 FROM academic_years WHERE name = 'Imported')");
                $yearId = (int) $db->value("SELECT id FROM academic_years WHERE name = 'Imported'");
                $db->run("INSERT INTO terms (academic_year_id, name, status, teaching_days, day_start_minute, day_end_minute,
                              slot_minutes, max_course_sessions_per_day, created_at, updated_at)
                          SELECT ?, 'Imported term', 'active', 'Mon,Tue,Wed', 480, 660, 60, 1, UTC_TIMESTAMP(), UTC_TIMESTAMP() FROM DUAL
                          WHERE NOT EXISTS (SELECT 1 FROM terms WHERE academic_year_id = ? AND name = 'Imported term')", [$yearId, $yearId]);
                $termId = (int) $db->value("SELECT id FROM terms WHERE academic_year_id = ? AND name = 'Imported term'", [$yearId]);

                $courses = $db->all('SELECT c.id, c.lecturer_id, c.cohort_id, COALESCE(c.sessions_per_week,1) spw, COALESCE(c.duration_hours,1) dh
                                     FROM courses c WHERE c.lecturer_id IS NOT NULL AND c.cohort_id IS NOT NULL
                                     AND NOT EXISTS (SELECT 1 FROM course_offerings o WHERE o.course_id = c.id AND o.term_id = ?)', [$termId]);
                foreach ($courses as $c) {
                    $db->transaction(function () use ($db, $c, $termId): void {
                        $offeringId = $db->insert('INSERT INTO course_offerings (course_id, term_id, created_at, updated_at) VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [(int) $c['id'], $termId]);
                        $db->run('INSERT INTO offering_lecturers (offering_id, lecturer_id) VALUES (?, ?)', [$offeringId, (int) $c['lecturer_id']]);
                        $db->run('INSERT INTO offering_cohorts (offering_id, cohort_id) VALUES (?, ?)', [$offeringId, (int) $c['cohort_id']]);
                        $db->run("INSERT INTO session_requirements (offering_id, session_type, sessions_per_week, duration_minutes) VALUES (?, 'lecture', ?, ?)",
                            [$offeringId, (int) $c['spw'], 60 * (int) $c['dh']]);
                    });
                }
                $m->say('  imported ' . count($courses) . ' legacy course assignment(s) into term "Imported term"');
            }

            // Legacy columns become optional and no longer block deleting lecturers/cohorts.
            foreach (['lecturer_id' => 'lecturers', 'cohort_id' => 'cohorts'] as $col => $ref) {
                $name = "fk_courses_legacy_$col";
                if (!$m->hasConstraint('courses', $name)) {
                    foreach ($m->foreignKeysOn('courses', $col) as $fk) {
                        $m->exec("ALTER TABLE courses DROP FOREIGN KEY `$fk`");
                    }
                    $m->exec("ALTER TABLE courses MODIFY `$col` INT NULL COMMENT 'DEPRECATED: replaced by offering_* tables'");
                    $m->exec("ALTER TABLE courses ADD CONSTRAINT `$name` FOREIGN KEY (`$col`) REFERENCES `$ref`(id) ON DELETE SET NULL");
                }
            }
            $m->exec("ALTER TABLE courses MODIFY sessions_per_week INT NULL DEFAULT NULL COMMENT 'DEPRECATED: see session_requirements',
                                          MODIFY duration_hours INT NULL DEFAULT NULL COMMENT 'DEPRECATED: see session_requirements'");
        }
    },
    'down' => function (Migrator $m): void {
        // Destructive for data entered after the upgrade: offerings/requirements/availability are removed.
        $m->exec('DROP TABLE IF EXISTS availability_blocks');
        $m->exec('DROP TABLE IF EXISTS session_requirements');
        $m->exec('DROP TABLE IF EXISTS offering_cohorts');
        $m->exec('DROP TABLE IF EXISTS offering_lecturers');
        $m->exec('DROP TABLE IF EXISTS course_offerings');
    },
];
