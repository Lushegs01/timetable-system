<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Support\Database;

final class OfferingRepository
{
    public const SESSION_TYPES = ['lecture' => 'Lecture', 'laboratory' => 'Laboratory', 'practical' => 'Practical',
        'tutorial' => 'Tutorial', 'seminar' => 'Seminar'];

    public function __construct(private Database $db)
    {
    }

    /** Offerings of a term with lecturer / cohort names and requirement summary (3 queries, no N+1). */
    public function listForTerm(int $termId): array
    {
        $rows = $this->db->all('SELECT o.id, o.course_id, o.notes, c.code, c.title FROM course_offerings o
            JOIN courses c ON c.id = o.course_id WHERE o.term_id = ? ORDER BY c.code', [$termId]);
        if (!$rows) {
            return [];
        }
        $byId = [];
        foreach ($rows as $r) {
            $r['lecturers'] = [];
            $r['cohorts'] = [];
            $r['requirements'] = [];
            $byId[(int) $r['id']] = $r;
        }
        foreach ($this->db->all('SELECT ol.offering_id, l.id, l.name FROM offering_lecturers ol JOIN lecturers l ON l.id = ol.lecturer_id
                JOIN course_offerings o ON o.id = ol.offering_id WHERE o.term_id = ? ORDER BY l.name', [$termId]) as $l) {
            $byId[(int) $l['offering_id']]['lecturers'][] = $l;
        }
        foreach ($this->db->all('SELECT oc.offering_id, k.id, k.name, k.size FROM offering_cohorts oc JOIN cohorts k ON k.id = oc.cohort_id
                JOIN course_offerings o ON o.id = oc.offering_id WHERE o.term_id = ? ORDER BY k.name', [$termId]) as $k) {
            $byId[(int) $k['offering_id']]['cohorts'][] = $k;
        }
        foreach ($this->db->all('SELECT r.*, l.name AS lecturer_name, k.name AS cohort_name FROM session_requirements r
                JOIN course_offerings o ON o.id = r.offering_id LEFT JOIN lecturers l ON l.id = r.lecturer_id
                LEFT JOIN cohorts k ON k.id = r.cohort_id WHERE o.term_id = ? ORDER BY r.id', [$termId]) as $q) {
            $byId[(int) $q['offering_id']]['requirements'][] = $q;
        }
        return array_values($byId);
    }

    public function find(int $id): ?array
    {
        $o = $this->db->one('SELECT o.*, c.code, c.title FROM course_offerings o JOIN courses c ON c.id = o.course_id WHERE o.id = ?', [$id]);
        if (!$o) {
            return null;
        }
        $o['lecturer_ids'] = array_map('intval', array_column($this->db->all('SELECT lecturer_id FROM offering_lecturers WHERE offering_id = ?', [$id]), 'lecturer_id'));
        $o['cohort_ids'] = array_map('intval', array_column($this->db->all('SELECT cohort_id FROM offering_cohorts WHERE offering_id = ?', [$id]), 'cohort_id'));
        $o['requirements'] = $this->db->all('SELECT * FROM session_requirements WHERE offering_id = ? ORDER BY id', [$id]);
        return $o;
    }

    public function create(int $courseId, int $termId, ?string $notes): int
    {
        return $this->db->insert('INSERT INTO course_offerings (course_id, term_id, notes, created_at, updated_at)
            VALUES (?, ?, ?, UTC_TIMESTAMP(), UTC_TIMESTAMP())', [$courseId, $termId, $notes]);
    }

    public function updateNotes(int $id, ?string $notes): void
    {
        $this->db->run('UPDATE course_offerings SET notes = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$notes, $id]);
    }

    /** @param list<int> $lecturerIds @param list<int> $cohortIds */
    public function replaceAssignments(int $id, array $lecturerIds, array $cohortIds): void
    {
        $this->db->run('DELETE FROM offering_lecturers WHERE offering_id = ?', [$id]);
        $this->db->run('DELETE FROM offering_cohorts WHERE offering_id = ?', [$id]);
        foreach ($lecturerIds as $l) {
            $this->db->run('INSERT INTO offering_lecturers (offering_id, lecturer_id) VALUES (?, ?)', [$id, $l]);
        }
        foreach ($cohortIds as $c) {
            $this->db->run('INSERT INTO offering_cohorts (offering_id, cohort_id) VALUES (?, ?)', [$id, $c]);
        }
    }

    public function addRequirement(int $offeringId, array $r): int
    {
        return $this->db->insert('INSERT INTO session_requirements (offering_id, session_type, sessions_per_week, duration_minutes,
                required_room_type, lecturer_id, cohort_id) VALUES (?, ?, ?, ?, ?, ?, ?)',
            [$offeringId, $r['session_type'], $r['sessions_per_week'], $r['duration_minutes'], $r['required_room_type'], $r['lecturer_id'], $r['cohort_id']]);
    }

    public function findRequirement(int $id): ?array
    {
        return $this->db->one('SELECT * FROM session_requirements WHERE id = ?', [$id]);
    }

    public function deleteRequirement(int $id): bool
    {
        return $this->db->run('DELETE FROM session_requirements WHERE id = ?', [$id])->rowCount() > 0;
    }

    public function delete(int $id): bool
    {
        return $this->db->run('DELETE FROM course_offerings WHERE id = ?', [$id])->rowCount() > 0;
    }

    public function countForTerm(int $termId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM course_offerings WHERE term_id = ?', [$termId]);
    }
}
