<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Database\MigrationException;
use App\Database\Migrator;
use App\Support\Config;
use App\Support\Database;
use PDOException;
use Tests\Support\DatabaseTestCase;

final class MigrationTest extends DatabaseTestCase
{
    private function scratch(): Database
    {
        $cfg = (array) Config::get('db');
        $name = $cfg['database'] . '_mig';
        self::$db->pdo()->exec("DROP DATABASE IF EXISTS `$name`");
        self::$db->pdo()->exec("CREATE DATABASE `$name` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        return Database::connect(['database' => $name] + $cfg);
    }

    private function migrator(Database $db): Migrator
    {
        return new Migrator($db, APP_ROOT . '/database/migrations');
    }

    public function testFreshInstallAppliesAllMigrationsAndIsIdempotent(): void
    {
        $db = $this->scratch();
        $m = $this->migrator($db);
        $this->assertSame($m->available(), $m->migrate());
        $this->assertSame([], $m->pending());
        $this->assertSame([], $m->migrate(), 'a second run does nothing');
        foreach (['users', 'terms', 'course_offerings', 'session_requirements', 'timetable_generations', 'timetable_entries', 'audit_log', 'legacy_timetable'] as $t) {
            $this->assertTrue($m->hasTable($t), $t);
        }
        $this->assertFalse($m->hasTable('timetable'), 'legacy table is renamed, not left in place');
    }

    public function testUpgradeFromOriginalSchemaPreservesAndImportsData(): void
    {
        $db = $this->scratch();
        $sql = file_get_contents(APP_ROOT . '/tests/fixtures/original_database.sql');
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            $db->pdo()->exec($stmt);
        }
        $db->pdo()->exec("INSERT INTO timetable (course_id, hall_id, day, start_hour) VALUES (1,1,'Mon',8),(1,1,'Tue',8),(3,2,'Mon',9)");
        $db->pdo()->exec("INSERT INTO lecturers (name, email) VALUES ('No Mail A', ''), ('No Mail B', '')");

        $this->migrator($db)->migrate();

        $this->assertSame(5, (int) $db->value('SELECT COUNT(*) FROM lecturers'), 'no lecturer lost');
        $this->assertSame(0, (int) $db->value("SELECT COUNT(*) FROM lecturers WHERE email = ''"), "'' e-mails normalised to NULL");
        $this->assertSame(6, (int) $db->value('SELECT COUNT(*) FROM courses'));
        $termId = (int) $db->value("SELECT id FROM terms WHERE name = 'Imported term'");
        $this->assertSame('Mon,Tue,Wed', $db->value('SELECT teaching_days FROM terms WHERE id = ?', [$termId]));
        $this->assertSame(6, (int) $db->value('SELECT COUNT(*) FROM course_offerings WHERE term_id = ?', [$termId]));
        $this->assertSame(9, (int) $db->value('SELECT SUM(sessions_per_week) FROM session_requirements'));
        $this->assertSame(3, (int) $db->value('SELECT COUNT(*) FROM legacy_timetable'), 'legacy rows kept');
        $gen = $db->one('SELECT * FROM timetable_generations WHERE term_id = ?', [$termId]);
        $this->assertSame('pending', $gen['validation_status']);
        $this->assertNull($db->value('SELECT published_generation_id FROM terms WHERE id = ?', [$termId]), 'never auto-published');
        $this->assertSame(3, (int) $db->value('SELECT COUNT(*) FROM timetable_entries WHERE generation_id = ?', [(int) $gen['id']]));
        $this->assertSame(['CS101'], array_values(array_unique(array_column($db->all(
            "SELECT e.course_code FROM timetable_entries e JOIN timetable_entry_lecturers l ON l.entry_id = e.id WHERE l.lecturer_name = 'Dr. Adeyemi' AND e.day = 'Mon' AND e.start_minute = 480"), 'course_code'))));
        // the legacy columns no longer block deleting a lecturer
        $db->run('DELETE FROM offering_lecturers WHERE lecturer_id = 3');
        $db->run('DELETE FROM lecturers WHERE id = 3');
        $this->assertNull($db->value("SELECT lecturer_id FROM courses WHERE code = 'CS202'"));
    }

    public function testUpgradeStopsWithoutTouchingDataWhenConstraintsWouldBeViolated(): void
    {
        $db = $this->scratch();
        $sql = file_get_contents(APP_ROOT . '/tests/fixtures/original_database.sql');
        foreach (array_filter(array_map('trim', explode(';', $sql))) as $stmt) {
            $db->pdo()->exec($stmt);
        }
        $db->pdo()->exec("INSERT INTO halls (name, capacity) VALUES ('Hall A', 10)"); // duplicate hall name
        try {
            $this->migrator($db)->migrate();
            $this->fail('migration should refuse');
        } catch (MigrationException $e) {
            $this->assertStringContainsString('Several halls share a name', $e->getMessage());
            $this->assertStringContainsString('Hall A', $e->getMessage());
        }
        $this->assertSame(3, (int) $db->value('SELECT COUNT(*) FROM halls'), 'nothing deleted');
        // fix the data and re-run: completed steps are skipped, migration finishes
        $db->pdo()->exec("UPDATE halls SET name = 'Hall A2' WHERE capacity = 10");
        $this->migrator($db)->migrate();
        $this->assertSame([], $this->migrator($db)->pending());
    }

    public function testRollbackAndReapply(): void
    {
        $db = $this->scratch();
        $m = $this->migrator($db);
        $m->migrate();
        // A new batch with only the last migration so rollback is meaningful.
        $db->run("DELETE FROM schema_migrations WHERE migration = '0005_timetable_versions'");
        $m->migrate();
        $this->assertSame(['0005_timetable_versions'], $m->rollback());
        $this->assertFalse($m->hasTable('timetable_generations'));
        $this->assertSame(['0005_timetable_versions'], $m->migrate());
        $this->assertTrue($m->hasTable('timetable_generations'));
    }

    public function testDatabaseLevelConstraints(): void
    {
        $f = $this->fixtures();
        $cases = [
            "INSERT INTO cohorts (name, size) VALUES ('Zero', 0)",
            "INSERT INTO halls (name, capacity) VALUES ('Neg', -5)",
        ];
        foreach ($cases as $sql) {
            try {
                $this->db()->run($sql);
                $this->fail("CHECK not enforced: $sql");
            } catch (PDOException $e) {
                $this->assertTrue(Database::isCheckViolation($e), $e->getMessage());
            }
        }
        $f->course('CS101');
        try {
            $f->course('CS101');
            $this->fail('duplicate course code accepted');
        } catch (PDOException $e) {
            $this->assertTrue(Database::isDuplicateKey($e));
        }
        $term = $f->term();
        $o = $f->offering($term, $f->course('CS102'), [$f->lecturer('L')], [$f->cohort('C', 10)]);
        foreach (["UPDATE session_requirements SET duration_minutes = 0 WHERE id = {$o['requirement']}",
                  "UPDATE session_requirements SET sessions_per_week = 0 WHERE id = {$o['requirement']}",
                  "UPDATE terms SET day_end_minute = 100 WHERE id = $term",
                  "UPDATE terms SET slot_minutes = 7 WHERE id = $term"] as $sql) {
            try {
                $this->db()->run($sql);
                $this->fail("CHECK not enforced: $sql");
            } catch (PDOException $e) {
                $this->assertTrue(Database::isCheckViolation($e), $e->getMessage());
            }
        }
        try {
            $this->db()->run('INSERT INTO offering_lecturers (offering_id, lecturer_id) VALUES (?, 999999)', [$o['offering']]);
            $this->fail('FK not enforced');
        } catch (PDOException $e) {
            $this->assertTrue(Database::isForeignKeyViolation($e));
        }
        // strict mode: over-long values are rejected, not truncated
        $this->expectException(PDOException::class);
        $this->db()->run('INSERT INTO courses (code, title) VALUES (?, ?)', [str_repeat('X', 50), 'too long']);
    }
}
