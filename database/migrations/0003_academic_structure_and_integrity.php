<?php
declare(strict_types=1);

use App\Database\Migrator;

/*
 * Academic periods (academic years and terms with their scheduling rules),
 * departments, and integrity constraints on the original entity tables.
 * Existing rows are checked first; the migration stops with a clear report
 * instead of altering or deleting data that would violate a new constraint.
 */
return [
    'up' => function (Migrator $m): void {
        foreach (['lecturers', 'cohorts', 'halls', 'courses'] as $t) {
            $cs = $m->db()->value('SELECT CCSA.CHARACTER_SET_NAME FROM information_schema.TABLES T
                JOIN information_schema.COLLATION_CHARACTER_SET_APPLICABILITY CCSA ON CCSA.COLLATION_NAME = T.TABLE_COLLATION
                WHERE T.TABLE_SCHEMA = DATABASE() AND T.TABLE_NAME = ?', [$t]);
            if ($cs !== 'utf8mb4') {
                // Lossless widening so names in any script can be stored.
                $m->exec("ALTER TABLE `$t` CONVERT TO CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
            }
        }

        $m->exec("CREATE TABLE IF NOT EXISTS departments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            code VARCHAR(20) NOT NULL,
            name VARCHAR(150) NOT NULL,
            faculty VARCHAR(150) NULL,
            UNIQUE KEY uq_departments_code (code)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS academic_years (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(30) NOT NULL,
            starts_on DATE NULL,
            ends_on DATE NULL,
            UNIQUE KEY uq_academic_years_name (name),
            CONSTRAINT chk_academic_years_dates CHECK (starts_on IS NULL OR ends_on IS NULL OR ends_on > starts_on)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        $m->exec("CREATE TABLE IF NOT EXISTS terms (
            id INT AUTO_INCREMENT PRIMARY KEY,
            academic_year_id INT NOT NULL,
            name VARCHAR(60) NOT NULL,
            starts_on DATE NULL,
            ends_on DATE NULL,
            status ENUM('planning','active','archived') NOT NULL DEFAULT 'planning',
            teaching_days VARCHAR(40) NOT NULL DEFAULT 'Mon,Tue,Wed,Thu,Fri',
            day_start_minute SMALLINT NOT NULL DEFAULT 480,
            day_end_minute SMALLINT NOT NULL DEFAULT 1080,
            slot_minutes SMALLINT NOT NULL DEFAULT 30,
            break_start_minute SMALLINT NULL,
            break_end_minute SMALLINT NULL,
            max_course_sessions_per_day TINYINT NOT NULL DEFAULT 1,
            max_consecutive_minutes SMALLINT NOT NULL DEFAULT 180,
            preferred_start_minute SMALLINT NULL,
            preferred_end_minute SMALLINT NULL,
            soft_weights TEXT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            UNIQUE KEY uq_terms_year_name (academic_year_id, name),
            KEY idx_terms_status (status),
            CONSTRAINT fk_terms_year FOREIGN KEY (academic_year_id) REFERENCES academic_years(id) ON DELETE RESTRICT,
            CONSTRAINT chk_terms_window CHECK (day_start_minute >= 0 AND day_end_minute <= 1440 AND day_end_minute > day_start_minute),
            CONSTRAINT chk_terms_slot CHECK (slot_minutes IN (5,10,15,20,30,45,60)),
            CONSTRAINT chk_terms_break CHECK ((break_start_minute IS NULL AND break_end_minute IS NULL)
                OR (break_start_minute IS NOT NULL AND break_end_minute IS NOT NULL AND break_end_minute > break_start_minute)),
            CONSTRAINT chk_terms_max_daily CHECK (max_course_sessions_per_day >= 0),
            CONSTRAINT chk_terms_consecutive CHECK (max_consecutive_minutes > 0),
            CONSTRAINT chk_terms_dates CHECK (starts_on IS NULL OR ends_on IS NULL OR ends_on > starts_on)
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

        // ---------- lecturers
        $m->exec("UPDATE lecturers SET email = NULL WHERE email = ''"); // the old form stored '' for "no email"
        $m->exec('ALTER TABLE lecturers MODIFY name VARCHAR(150) NOT NULL, MODIFY email VARCHAR(190) NULL');
        $m->addColumn('lecturers', 'staff_number', 'VARCHAR(30) NULL AFTER id');
        $m->addColumn('lecturers', 'department_id', 'INT NULL');
        if (!$m->hasIndex('lecturers', 'uq_lecturers_email')) {
            $m->assertNoRows('SELECT email, COUNT(*) n FROM lecturers WHERE email IS NOT NULL GROUP BY email HAVING n > 1',
                'Several lecturers share an e-mail address. Give each lecturer a distinct e-mail (or clear it) and re-run.');
        }
        $m->addIndex('lecturers', 'uq_lecturers_email', 'UNIQUE KEY uq_lecturers_email (email)');
        $m->addIndex('lecturers', 'uq_lecturers_staff_number', 'UNIQUE KEY uq_lecturers_staff_number (staff_number)');
        $m->addIndex('lecturers', 'idx_lecturers_name', 'KEY idx_lecturers_name (name)');
        $m->addConstraint('lecturers', 'fk_lecturers_department', 'FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL');

        // ---------- cohorts
        $m->exec('ALTER TABLE cohorts MODIFY name VARCHAR(100) NOT NULL');
        $m->addColumn('cohorts', 'programme', 'VARCHAR(150) NULL');
        $m->addColumn('cohorts', 'level', 'VARCHAR(30) NULL');
        $m->addColumn('cohorts', 'department_id', 'INT NULL');
        if (!$m->hasIndex('cohorts', 'uq_cohorts_name')) {
            $m->assertNoRows('SELECT name, COUNT(*) n FROM cohorts GROUP BY name HAVING n > 1',
                'Several cohorts share a name. Rename them so each is unique and re-run.');
        }
        $m->addIndex('cohorts', 'uq_cohorts_name', 'UNIQUE KEY uq_cohorts_name (name)');
        if (!$m->hasConstraint('cohorts', 'chk_cohorts_size')) {
            $m->assertNoRows('SELECT id, name, size FROM cohorts WHERE size <= 0 OR size > 100000',
                'Some cohorts have a non-positive size. Correct them and re-run.');
        }
        $m->addConstraint('cohorts', 'chk_cohorts_size', 'CHECK (size > 0 AND size <= 100000)');
        $m->addConstraint('cohorts', 'fk_cohorts_department', 'FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL');

        // ---------- halls
        $m->exec('ALTER TABLE halls MODIFY name VARCHAR(100) NOT NULL');
        $m->addColumn('halls', 'room_type', "ENUM('lecture_hall','laboratory','computer_lab','seminar_room','studio','other') NOT NULL DEFAULT 'lecture_hall'");
        $m->addColumn('halls', 'campus', 'VARCHAR(60) NULL');
        $m->addColumn('halls', 'is_active', 'TINYINT(1) NOT NULL DEFAULT 1');
        if (!$m->hasIndex('halls', 'uq_halls_name')) {
            $m->assertNoRows('SELECT name, COUNT(*) n FROM halls GROUP BY name HAVING n > 1',
                'Several halls share a name. Rename them so each is unique and re-run.');
        }
        $m->addIndex('halls', 'uq_halls_name', 'UNIQUE KEY uq_halls_name (name)');
        $m->addIndex('halls', 'idx_halls_type_capacity', 'KEY idx_halls_type_capacity (room_type, capacity)');
        if (!$m->hasConstraint('halls', 'chk_halls_capacity')) {
            $m->assertNoRows('SELECT id, name, capacity FROM halls WHERE capacity <= 0 OR capacity > 100000',
                'Some halls have a non-positive capacity. Correct them and re-run.');
        }
        $m->addConstraint('halls', 'chk_halls_capacity', 'CHECK (capacity > 0 AND capacity <= 100000)');

        // ---------- courses (catalogue)
        $m->exec('ALTER TABLE courses MODIFY title VARCHAR(150) NOT NULL');
        $m->addColumn('courses', 'department_id', 'INT NULL');
        if (!$m->hasIndex('courses', 'uq_courses_code')) {
            $m->assertNoRows('SELECT code, COUNT(*) n FROM courses GROUP BY code HAVING n > 1',
                'Several courses share a course code. Merge or rename them and re-run.');
        }
        $m->addIndex('courses', 'uq_courses_code', 'UNIQUE KEY uq_courses_code (code)');
        $m->addConstraint('courses', 'fk_courses_department', 'FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL');
    },
    'down' => function (Migrator $m): void {
        $m->dropConstraintIfExists('courses', 'fk_courses_department');
        $m->dropConstraintIfExists('cohorts', 'fk_cohorts_department');
        $m->dropConstraintIfExists('lecturers', 'fk_lecturers_department');
        $m->dropConstraintIfExists('cohorts', 'chk_cohorts_size', 'CHECK');
        $m->dropConstraintIfExists('halls', 'chk_halls_capacity', 'CHECK');
        foreach ([['lecturers', 'uq_lecturers_email'], ['lecturers', 'uq_lecturers_staff_number'], ['lecturers', 'idx_lecturers_name'],
                  ['cohorts', 'uq_cohorts_name'], ['halls', 'uq_halls_name'], ['halls', 'idx_halls_type_capacity'], ['courses', 'uq_courses_code']] as [$t, $i]) {
            if ($m->hasIndex($t, $i)) {
                $m->exec("ALTER TABLE `$t` DROP INDEX `$i`");
            }
        }
        $m->exec('DROP TABLE IF EXISTS terms');
        $m->exec('DROP TABLE IF EXISTS academic_years');
        // Added columns are kept on rollback: they may hold data entered since the upgrade.
        // departments is kept for the same reason (FKs to it were removed above).
    },
];
