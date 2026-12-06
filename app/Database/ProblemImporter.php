<?php
declare(strict_types=1);

namespace App\Database;

use App\Scheduling\Problem;
use App\Support\Database;

/**
 * Writes an in-memory scheduling Problem (e.g. from DatasetGenerator) into the
 * database as a new term with its own halls, lecturers, cohorts, courses and
 * offerings. Used by the demo seeder and the end-to-end benchmark. All names get
 * $prefix so imported data never collides with existing records. One transaction.
 */
final class ProblemImporter
{
    public function __construct(private Database $db)
    {
    }

    public function import(Problem $p, string $yearName, string $termName, string $prefix): int
    {
        return $this->db->transaction(function () use ($p, $yearName, $termName, $prefix): int {
            $cfg = $p->config;
            $year = $this->db->value('SELECT id FROM academic_years WHERE name = ?', [$yearName])
                ?? $this->db->insert('INSERT INTO academic_years (name) VALUES (?)', [$yearName]);
            $termId = $this->db->insert("INSERT INTO terms (academic_year_id, name, status, teaching_days, day_start_minute, day_end_minute,
                    slot_minutes, break_start_minute, break_end_minute, max_course_sessions_per_day, max_consecutive_minutes,
                    preferred_start_minute, preferred_end_minute, created_at, updated_at)
                VALUES (?, ?, 'planning', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
                [(int) $year, $termName, implode(',', $cfg->days), $cfg->dayStart, $cfg->dayEnd, $cfg->slotMinutes, $cfg->breakStart, $cfg->breakEnd,
                    $cfg->maxCourseSessionsPerDay, $cfg->maxConsecutiveMinutes, $cfg->preferredStart, $cfg->preferredEnd]);
            $hall = $lect = $coh = $course = $off = [];
            foreach ($p->halls as $id => $h) {
                $hall[$id] = $this->db->insert('INSERT INTO halls (name, capacity, room_type, campus, is_active) VALUES (?, ?, ?, ?, ?)',
                    [$prefix . $h->name, $h->capacity, $h->roomType, $h->campus, $h->active ? 1 : 0]);
            }
            foreach ($p->lecturers as $id => $name) {
                $lect[$id] = $this->db->insert('INSERT INTO lecturers (name) VALUES (?)', [$prefix . $name]);
            }
            foreach ($p->cohorts as $id => $c) {
                $coh[$id] = $this->db->insert('INSERT INTO cohorts (name, size) VALUES (?, ?)', [$prefix . $c['name'], $c['size']]);
            }
            foreach ($p->requirements as $r) {
                if (!isset($course[$r->courseId])) {
                    $course[$r->courseId] = $this->db->insert('INSERT INTO courses (code, title) VALUES (?, ?)',
                        [mb_substr($prefix . $r->courseCode, 0, 20), $prefix . $r->courseTitle]);
                }
                if (!isset($off[$r->offeringId])) {
                    $off[$r->offeringId] = $this->db->insert('INSERT INTO course_offerings (course_id, term_id, created_at, updated_at)
                        VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [$course[$r->courseId], $termId]);
                    foreach ($r->lecturerIds as $l) {
                        $this->db->run('INSERT INTO offering_lecturers (offering_id, lecturer_id) VALUES (?, ?)', [$off[$r->offeringId], $lect[$l]]);
                    }
                    foreach ($r->cohortIds as $c) {
                        $this->db->run('INSERT INTO offering_cohorts (offering_id, cohort_id) VALUES (?, ?)', [$off[$r->offeringId], $coh[$c]]);
                    }
                }
                $this->db->run('INSERT INTO session_requirements (offering_id, session_type, sessions_per_week, duration_minutes, required_room_type)
                    VALUES (?, ?, ?, ?, ?)', [$off[$r->offeringId], $r->sessionType, $r->sessionsPerWeek, $r->durationMinutes, $r->roomType]);
            }
            return $termId;
        });
    }
}
