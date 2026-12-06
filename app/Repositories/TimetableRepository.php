<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Scheduling\Placement;
use App\Scheduling\Problem;
use App\Support\Database;

/** Timetable generations (versions) and their snapshotted entries. */
final class TimetableRepository
{
    public function __construct(private Database $db)
    {
    }

    public function findGeneration(int $id): ?array
    {
        return $this->db->one('SELECT g.*, u.name AS created_by_name, p.name AS published_by_name, t.published_generation_id = g.id AS is_published,
                t.name AS term_name FROM timetable_generations g JOIN terms t ON t.id = g.term_id
            LEFT JOIN users u ON u.id = g.created_by LEFT JOIN users p ON p.id = g.published_by WHERE g.id = ?', [$id]);
    }

    public function findByRequestToken(string $token): ?array
    {
        return $this->db->one('SELECT * FROM timetable_generations WHERE request_token = ?', [$token]);
    }

    public function generationsForTerm(int $termId, int $limit = 50): array
    {
        return $this->db->all('SELECT g.id, g.status, g.validation_status, g.label, g.required_sessions, g.scheduled_sessions,
                g.unscheduled_sessions, g.search_nodes, g.duration_ms, g.quality_penalty, g.started_at, g.finished_at,
                g.published_at, g.input_fingerprint, g.validated_fingerprint, g.error_message, u.name AS created_by_name,
                (t.published_generation_id = g.id) AS is_published
            FROM timetable_generations g JOIN terms t ON t.id = g.term_id LEFT JOIN users u ON u.id = g.created_by
            WHERE g.term_id = ? ORDER BY g.id DESC LIMIT ' . max(1, min(500, $limit)), [$termId]);
    }

    public function publishedGenerationId(int $termId): ?int
    {
        $v = $this->db->value('SELECT published_generation_id FROM terms WHERE id = ?', [$termId]);
        return $v === null ? null : (int) $v;
    }

    public function latestSucceededId(int $termId): ?int
    {
        $v = $this->db->value("SELECT id FROM timetable_generations WHERE term_id = ? AND status = 'succeeded' ORDER BY id DESC LIMIT 1", [$termId]);
        return $v === null ? null : (int) $v;
    }

    public function createRunning(int $termId, ?int $userId, ?string $token, string $fingerprint, array $solverConfig, int $required): int
    {
        return $this->db->insert("INSERT INTO timetable_generations (term_id, status, validation_status, created_by, request_token,
                input_fingerprint, solver_config, required_sessions, started_at)
            VALUES (?, 'running', 'pending', ?, ?, ?, ?, ?, UTC_TIMESTAMP())",
            [$termId, $userId, $token, $fingerprint, json_encode($solverConfig), $required]);
    }

    /** @param array<string,mixed> $fields allow-listed columns only */
    public function updateGeneration(int $id, array $fields): void
    {
        $allowed = ['status', 'validation_status', 'scheduled_sessions', 'unscheduled_sessions', 'search_nodes', 'duration_ms',
            'peak_memory_kb', 'quality_penalty', 'quality_breakdown', 'diagnostics', 'validation_report', 'error_message',
            'validated_fingerprint', 'validated_at', 'finished_at', 'label'];
        $fields = array_intersect_key($fields, array_flip($allowed));
        if (!$fields) {
            return;
        }
        $set = [];
        $params = [];
        foreach ($fields as $k => $v) {
            if ($v === 'UTC_TIMESTAMP()') {
                $set[] = "`$k` = UTC_TIMESTAMP()";
                continue;
            }
            $set[] = "`$k` = ?";
            $params[] = is_array($v) ? json_encode($v, JSON_UNESCAPED_SLASHES) : $v;
        }
        $params[] = $id;
        $this->db->run('UPDATE timetable_generations SET ' . implode(', ', $set) . ' WHERE id = ?', $params);
    }

    public function cancelRequested(int $id): bool
    {
        return (int) $this->db->value('SELECT cancel_requested FROM timetable_generations WHERE id = ?', [$id]) === 1;
    }

    public function requestCancel(int $id): bool
    {
        return $this->db->run("UPDATE timetable_generations SET cancel_requested = 1 WHERE id = ? AND status = 'running'", [$id])->rowCount() > 0;
    }

    /** Mark generations left 'running' by a crashed process as failed (caller holds the term lock). */
    public function failOrphanedRuns(int $termId): int
    {
        return $this->db->run("UPDATE timetable_generations SET status = 'failed', finished_at = UTC_TIMESTAMP(),
                error_message = 'Interrupted: the generating process ended before completing (timeout or crash).'
            WHERE term_id = ? AND status = 'running'", [$termId])->rowCount();
    }

    /**
     * Persist placements with a snapshot of all scheduling-critical data.
     * @param list<Placement> $placements
     */
    public function insertEntries(int $generationId, Problem $p, array $placements): void
    {
        $entryStmt = $this->db->pdo()->prepare('INSERT INTO timetable_entries (generation_id, requirement_id, offering_id, course_id,
                session_index, course_code, course_title, session_type, hall_id, hall_name, hall_capacity, hall_room_type, hall_campus,
                day, start_minute, end_minute, attendance) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
        $lecStmt = $this->db->pdo()->prepare('INSERT INTO timetable_entry_lecturers (entry_id, lecturer_id, lecturer_name) VALUES (?,?,?)');
        $cohStmt = $this->db->pdo()->prepare('INSERT INTO timetable_entry_cohorts (entry_id, cohort_id, cohort_name, cohort_size) VALUES (?,?,?,?)');
        foreach ($placements as $pl) {
            $r = $p->requirements[$pl->requirementId];
            $h = $p->halls[$pl->hallId];
            $entryStmt->execute([$generationId, $r->id, $r->offeringId, $r->courseId, $pl->sessionIndex, $r->courseCode, $r->courseTitle,
                $r->sessionType, $h->id, $h->name, $h->capacity, $h->roomType, $h->campus, $pl->day, $pl->start, $pl->end, $r->attendance]);
            $this->db->queryCount++;
            $entryId = (int) $this->db->pdo()->lastInsertId();
            foreach ($r->lecturerIds as $l) {
                $lecStmt->execute([$entryId, $l, $p->lecturers[$l] ?? ('#' . $l)]);
                $this->db->queryCount++;
            }
            foreach ($r->cohortIds as $c) {
                $cohStmt->execute([$entryId, $c, $p->cohorts[$c]['name'] ?? ('#' . $c), $p->cohorts[$c]['size'] ?? 0]);
                $this->db->queryCount++;
            }
        }
    }

    /**
     * Entries of a generation in validator format plus display fields. Optional filters
     * are bound parameters; each filter is a validated positive integer or allow-listed day.
     *
     * @param array{lecturer_id?:?int,cohort_id?:?int,hall_id?:?int,course_id?:?int,day?:?string} $f
     */
    public function entries(int $generationId, array $f = []): array
    {
        $where = ['e.generation_id = :g'];
        $params = ['g' => $generationId];
        if (!empty($f['lecturer_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM timetable_entry_lecturers x WHERE x.entry_id = e.id AND x.lecturer_id = :l)';
            $params['l'] = (int) $f['lecturer_id'];
        }
        if (!empty($f['cohort_id'])) {
            $where[] = 'EXISTS (SELECT 1 FROM timetable_entry_cohorts x WHERE x.entry_id = e.id AND x.cohort_id = :c)';
            $params['c'] = (int) $f['cohort_id'];
        }
        if (!empty($f['hall_id'])) {
            $where[] = 'e.hall_id = :h';
            $params['h'] = (int) $f['hall_id'];
        }
        if (!empty($f['course_id'])) {
            $where[] = 'e.course_id = :co';
            $params['co'] = (int) $f['course_id'];
        }
        if (!empty($f['day'])) {
            $where[] = 'e.day = :d';
            $params['d'] = (string) $f['day'];
        }
        $rows = $this->db->all("SELECT e.* FROM timetable_entries e WHERE " . implode(' AND ', $where) . "
            ORDER BY FIELD(e.day,'Mon','Tue','Wed','Thu','Fri','Sat','Sun'), e.start_minute, e.course_code", $params);
        if (!$rows) {
            return [];
        }
        $byId = [];
        foreach ($rows as $r) {
            $r['lecturers'] = [];
            $r['cohorts'] = [];
            $byId[(int) $r['id']] = $r;
        }
        $ids = implode(',', array_map('intval', array_keys($byId))); // integers from the DB, safe to inline
        foreach ($this->db->all("SELECT entry_id, lecturer_id, lecturer_name FROM timetable_entry_lecturers WHERE entry_id IN ($ids)") as $l) {
            $byId[(int) $l['entry_id']]['lecturers'][] = $l;
        }
        foreach ($this->db->all("SELECT entry_id, cohort_id, cohort_name, cohort_size FROM timetable_entry_cohorts WHERE entry_id IN ($ids)") as $c) {
            $byId[(int) $c['entry_id']]['cohorts'][] = $c;
        }
        return array_values($byId);
    }

    /** Convert repository rows to the validator's entry format. */
    public static function toValidatorEntries(array $rows): array
    {
        return array_map(static fn(array $r) => [
            'id' => (int) $r['id'],
            'requirement_id' => $r['requirement_id'] !== null ? (int) $r['requirement_id'] : null,
            'session_index' => (int) $r['session_index'],
            'day' => $r['day'], 'start' => (int) $r['start_minute'], 'end' => (int) $r['end_minute'],
            'hall_id' => $r['hall_id'] !== null ? (int) $r['hall_id'] : null,
            'lecturer_ids' => array_values(array_filter(array_map(static fn($l) => $l['lecturer_id'] !== null ? (int) $l['lecturer_id'] : null, $r['lecturers']), static fn($x) => $x !== null)),
            'cohort_ids' => array_values(array_filter(array_map(static fn($c) => $c['cohort_id'] !== null ? (int) $c['cohort_id'] : null, $r['cohorts']), static fn($x) => $x !== null)),
            'attendance' => (int) $r['attendance'],
            'course_code' => $r['course_code'],
        ], $rows);
    }

    public function entryCount(int $generationId): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM timetable_entries WHERE generation_id = ?', [$generationId]);
    }

    public function deleteEntries(int $generationId): void
    {
        $this->db->run('DELETE FROM timetable_entries WHERE generation_id = ?', [$generationId]);
    }
}
