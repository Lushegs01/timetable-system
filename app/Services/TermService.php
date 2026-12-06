<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\TermRepository;
use App\Scheduling\Days;
use App\Scheduling\TermConfig;
use App\Support\Database;
use App\Support\DomainException;
use App\Validation\ValidationException;
use App\Validation\Validator;
use PDOException;

final class TermService
{
    private TermRepository $repo;

    public function __construct(private Database $db)
    {
        $this->repo = new TermRepository($db);
    }

    public function createYear(array $input, ?int $userId): int
    {
        $d = Validator::validate($input, ['name' => 'required|string:30|regex:/^[A-Za-z0-9\/ \-]+$/',
            'starts_on' => 'nullable|regex:/^\d{4}-\d{2}-\d{2}$/', 'ends_on' => 'nullable|regex:/^\d{4}-\d{2}-\d{2}$/'],
            ['name' => 'Academic year', 'starts_on' => 'Start date', 'ends_on' => 'End date']);
        if ($d['starts_on'] && $d['ends_on'] && $d['ends_on'] <= $d['starts_on']) {
            throw new ValidationException(['ends_on' => 'The academic year must end after it starts.']);
        }
        try {
            $id = $this->repo->insertYear($d['name'], $d['starts_on'], $d['ends_on']);
        } catch (PDOException $e) {
            if (Database::isDuplicateKey($e)) {
                throw new ValidationException(['name' => 'This academic year already exists.']);
            }
            throw $e;
        }
        AuditLogger::record($this->db, $userId, 'academic_year.create', 'academic_year', $id);
        return $id;
    }

    public function save(?int $id, array $input, ?int $userId): int
    {
        $d = Validator::validate($input, [
            'academic_year_id' => 'required|int:1', 'name' => 'required|string:60',
            'starts_on' => 'nullable|regex:/^\d{4}-\d{2}-\d{2}$/', 'ends_on' => 'nullable|regex:/^\d{4}-\d{2}-\d{2}$/',
            'status' => 'required|in:planning,active,archived',
            'teaching_days' => 'required', 'day_start' => 'required|time', 'day_end' => 'required|time',
            'slot_minutes' => 'required|in:5,10,15,20,30,45,60',
            'break_start' => 'nullable|time', 'break_end' => 'nullable|time',
            'max_course_sessions_per_day' => 'required|int:0:20', 'max_consecutive_minutes' => 'required|int:30:720',
            'preferred_start' => 'nullable|time', 'preferred_end' => 'nullable|time',
        ], ['academic_year_id' => 'Academic year', 'day_start' => 'Day starts', 'day_end' => 'Day ends', 'slot_minutes' => 'Slot size',
            'max_course_sessions_per_day' => 'Max sessions of a course per day', 'max_consecutive_minutes' => 'Max consecutive teaching']);
        $days = is_array($d['teaching_days']) ? $d['teaching_days'] : [$d['teaching_days']];
        foreach ($days as $day) {
            if (!is_string($day) || !Days::isValid($day)) {
                throw new ValidationException(['teaching_days' => 'Invalid teaching day.']);
            }
        }
        $days = Days::normalise($days);
        $weights = [];
        foreach (TermConfig::DEFAULT_WEIGHTS as $k => $default) {
            $raw = $input['weights'][$k] ?? null;
            if ($raw === null || $raw === '') {
                continue;
            }
            if (!is_string($raw) || !is_numeric($raw) || (float) $raw < 0 || (float) $raw > 1000) {
                throw new ValidationException(['weights' => 'Soft-constraint weights must be numbers between 0 and 1000.']);
            }
            if ((float) $raw !== $default) {
                $weights[$k] = (float) $raw;
            }
        }
        $cfg = new TermConfig($days, $d['day_start'], $d['day_end'], (int) $d['slot_minutes'], $d['break_start'], $d['break_end'],
            $d['max_course_sessions_per_day'], $d['max_consecutive_minutes'], $d['preferred_start'], $d['preferred_end']);
        if ($errors = $cfg->errors()) {
            throw new ValidationException(['teaching_days' => implode(' ', $errors)]);
        }
        if ($d['starts_on'] && $d['ends_on'] && $d['ends_on'] <= $d['starts_on']) {
            throw new ValidationException(['ends_on' => 'The term must end after it starts.']);
        }
        if (!$this->db->value('SELECT 1 FROM academic_years WHERE id = ?', [$d['academic_year_id']])) {
            throw new ValidationException(['academic_year_id' => 'The selected academic year does not exist.']);
        }
        $row = [
            'academic_year_id' => $d['academic_year_id'], 'name' => $d['name'], 'starts_on' => $d['starts_on'], 'ends_on' => $d['ends_on'],
            'status' => $d['status'], 'teaching_days' => implode(',', $days), 'day_start_minute' => $d['day_start'],
            'day_end_minute' => $d['day_end'], 'slot_minutes' => (int) $d['slot_minutes'], 'break_start_minute' => $d['break_start'],
            'break_end_minute' => $d['break_end'], 'max_course_sessions_per_day' => $d['max_course_sessions_per_day'],
            'max_consecutive_minutes' => $d['max_consecutive_minutes'], 'preferred_start_minute' => $d['preferred_start'],
            'preferred_end_minute' => $d['preferred_end'], 'soft_weights' => $weights ? json_encode($weights) : null,
            'updated_at' => gmdate('Y-m-d H:i:s'),
        ];
        try {
            if ($id === null) {
                $row['created_at'] = $row['updated_at'];
                $id = $this->repo->insert($row);
                AuditLogger::record($this->db, $userId, 'term.create', 'term', $id);
            } else {
                if (!$this->repo->find($id)) {
                    throw new DomainException('Academic term not found.');
                }
                $this->repo->update($id, $row);
                AuditLogger::record($this->db, $userId, 'term.update', 'term', $id);
            }
        } catch (PDOException $e) {
            if (Database::isDuplicateKey($e)) {
                throw new ValidationException(['name' => 'This academic year already has a term with that name.']);
            }
            if (Database::isCheckViolation($e)) {
                throw new ValidationException(['teaching_days' => 'The scheduling configuration is outside the allowed ranges.']);
            }
            throw $e;
        }
        return $id;
    }

    public function delete(int $id, ?int $userId): void
    {
        if (!$this->repo->find($id)) {
            throw new DomainException('Academic term not found.');
        }
        $offerings = (int) $this->db->value('SELECT COUNT(*) FROM course_offerings WHERE term_id = ?', [$id]);
        $gens = (int) $this->db->value('SELECT COUNT(*) FROM timetable_generations WHERE term_id = ?', [$id]);
        if ($offerings || $gens) {
            throw new DomainException("This term has $offerings course offering(s) and $gens timetable version(s). Archive it instead of deleting it.");
        }
        $this->repo->delete($id);
        AuditLogger::record($this->db, $userId, 'term.delete', 'term', $id);
    }

    /** Copy offerings, assignments and requirements of one term into another (e.g. same semester next year). */
    public function copyOfferings(int $fromTermId, int $toTermId, ?int $userId): int
    {
        if ($fromTermId === $toTermId || !$this->repo->find($fromTermId) || !$this->repo->find($toTermId)) {
            throw new DomainException('Choose two different, existing terms.');
        }
        return $this->db->transaction(function () use ($fromTermId, $toTermId, $userId): int {
            $copied = 0;
            foreach ($this->db->all('SELECT * FROM course_offerings WHERE term_id = ?', [$fromTermId]) as $o) {
                if ($this->db->value('SELECT 1 FROM course_offerings WHERE term_id = ? AND course_id = ?', [$toTermId, $o['course_id']])) {
                    continue;
                }
                $new = $this->db->insert('INSERT INTO course_offerings (course_id, term_id, notes, created_at, updated_at)
                    VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [(int) $o['course_id'], $toTermId, $o['notes']]);
                $this->db->run('INSERT INTO offering_lecturers (offering_id, lecturer_id) SELECT ?, lecturer_id FROM offering_lecturers WHERE offering_id = ?', [$new, (int) $o['id']]);
                $this->db->run('INSERT INTO offering_cohorts (offering_id, cohort_id) SELECT ?, cohort_id FROM offering_cohorts WHERE offering_id = ?', [$new, (int) $o['id']]);
                $this->db->run('INSERT INTO session_requirements (offering_id, session_type, sessions_per_week, duration_minutes, required_room_type, lecturer_id, cohort_id)
                    SELECT ?, session_type, sessions_per_week, duration_minutes, required_room_type, lecturer_id, cohort_id FROM session_requirements WHERE offering_id = ?', [$new, (int) $o['id']]);
                $copied++;
            }
            AuditLogger::record($this->db, $userId, 'term.copy_offerings', 'term', $toTermId, ['from' => $fromTermId, 'copied' => $copied]);
            return $copied;
        });
    }
}
