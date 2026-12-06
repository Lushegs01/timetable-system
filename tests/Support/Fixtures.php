<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Services\UserService;
use App\Support\Database;

/** Minimal deterministic data builders for integration tests (direct inserts). */
final class Fixtures
{
    public function __construct(private Database $db)
    {
    }

    public function term(string $name = 'Semester 1', string $days = 'Mon,Tue,Wed,Thu,Fri', int $start = 480, int $end = 1020, int $slot = 60, int $maxPerDay = 1, string $year = '2026/2027'): int
    {
        $y = $this->db->value('SELECT id FROM academic_years WHERE name = ?', [$year])
            ?? $this->db->insert('INSERT INTO academic_years (name) VALUES (?)', [$year]);
        return $this->db->insert("INSERT INTO terms (academic_year_id, name, status, teaching_days, day_start_minute, day_end_minute, slot_minutes,
                max_course_sessions_per_day, created_at, updated_at) VALUES (?, ?, 'active', ?, ?, ?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())",
            [(int) $y, $name, $days, $start, $end, $slot, $maxPerDay]);
    }

    public function lecturer(string $name, ?string $email = null): int
    {
        return $this->db->insert('INSERT INTO lecturers (name, email) VALUES (?, ?)', [$name, $email]);
    }

    public function cohort(string $name, int $size): int
    {
        return $this->db->insert('INSERT INTO cohorts (name, size) VALUES (?, ?)', [$name, $size]);
    }

    public function hall(string $name, int $capacity, string $type = 'lecture_hall', ?string $campus = null): int
    {
        return $this->db->insert('INSERT INTO halls (name, capacity, room_type, campus) VALUES (?, ?, ?, ?)', [$name, $capacity, $type, $campus]);
    }

    public function course(string $code, string $title = 'Course'): int
    {
        return $this->db->insert('INSERT INTO courses (code, title) VALUES (?, ?)', [$code, $title]);
    }

    /** Offering with one requirement. @return array{offering:int, requirement:int} */
    public function offering(int $termId, int $courseId, array $lecturers, array $cohorts, int $sessions = 1, int $duration = 60, string $type = 'lecture', ?string $roomType = null): array
    {
        $o = $this->db->insert('INSERT INTO course_offerings (course_id, term_id, created_at, updated_at) VALUES (?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [$courseId, $termId]);
        foreach ($lecturers as $l) {
            $this->db->run('INSERT INTO offering_lecturers (offering_id, lecturer_id) VALUES (?, ?)', [$o, $l]);
        }
        foreach ($cohorts as $c) {
            $this->db->run('INSERT INTO offering_cohorts (offering_id, cohort_id) VALUES (?, ?)', [$o, $c]);
        }
        $r = $this->db->insert('INSERT INTO session_requirements (offering_id, session_type, sessions_per_week, duration_minutes, required_room_type)
            VALUES (?, ?, ?, ?, ?)', [$o, $type, $sessions, $duration, $roomType]);
        return ['offering' => $o, 'requirement' => $r];
    }

    public function user(string $email, string $role = 'admin', string $password = 'correct horse battery staple', ?int $lecturerId = null): int
    {
        return (new UserService($this->db))->create(['name' => ucfirst($role) . ' User', 'email' => $email, 'role' => $role,
            'password' => $password, 'lecturer_id' => $lecturerId !== null ? (string) $lecturerId : null], null);
    }

    /** The original repository's seed data, in one term with the original settings. @return int term id */
    public function originalSeed(?int $termId = null): int
    {
        $termId ??= $this->term('Imported term', 'Mon,Tue,Wed', 480, 660, 60, 1);
        $h = [$this->hall('Hall A', 80), $this->hall('Hall B', 40)];
        $l = [$this->lecturer('Dr. Adeyemi'), $this->lecturer('Prof. Bello'), $this->lecturer('Dr. Musa')];
        $k = [$this->cohort('Year 1', 75), $this->cohort('Year 2', 55), $this->cohort('Year 3', 35)];
        foreach ([['CS101', 0, 0, 2], ['CS102', 1, 0, 1], ['CS201', 0, 1, 2], ['CS202', 2, 1, 1], ['CS301', 1, 2, 2], ['CS302', 2, 2, 1]] as [$code, $li, $ki, $n]) {
            $this->offering($termId, $this->course($code), [$l[$li]], [$k[$ki]], $n, 60);
        }
        return $termId;
    }
}
