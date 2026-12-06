<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\HallRepository;
use App\Repositories\OfferingRepository;
use App\Support\Database;
use App\Support\DomainException;
use App\Validation\ValidationException;
use App\Validation\Validator;
use PDOException;

/** Course offerings of a term: assigned lecturers/cohorts and their session requirements. */
final class OfferingService
{
    private OfferingRepository $repo;

    public function __construct(private Database $db)
    {
        $this->repo = new OfferingRepository($db);
    }

    public function save(?int $id, int $termId, array $input, ?int $userId): int
    {
        $data = Validator::validate($input, [
            'course_id' => $id === null ? 'required|int:1' : 'nullable|int:1',
            'lecturer_ids' => 'required|ids', 'cohort_ids' => 'required|ids', 'notes' => 'nullable|string:255',
        ], ['course_id' => 'Course', 'lecturer_ids' => 'Lecturers', 'cohort_ids' => 'Cohorts']);
        if (!$this->db->value('SELECT 1 FROM terms WHERE id = ?', [$termId])) {
            throw new DomainException('Academic term not found.');
        }
        $this->assertAllExist('lecturers', $data['lecturer_ids'], 'lecturer_ids', 'lecturers');
        $this->assertAllExist('cohorts', $data['cohort_ids'], 'cohort_ids', 'cohorts');
        return $this->db->transaction(function () use ($id, $termId, $data, $userId): int {
            if ($id === null) {
                if (!$this->db->value('SELECT 1 FROM courses WHERE id = ?', [$data['course_id']])) {
                    throw new ValidationException(['course_id' => 'The selected course does not exist.']);
                }
                try {
                    $id = $this->repo->create($data['course_id'], $termId, $data['notes']);
                } catch (PDOException $e) {
                    if (Database::isDuplicateKey($e)) {
                        throw new ValidationException(['course_id' => 'This course is already offered in this term.']);
                    }
                    throw $e;
                }
            } else {
                $existing = $this->repo->find($id);
                if (!$existing || (int) $existing['term_id'] !== $termId) {
                    throw new DomainException('Course offering not found in this term.');
                }
                $this->repo->updateNotes($id, $data['notes']);
                // a requirement-level cohort override must stay one of the offering's cohorts
                foreach ($existing['requirements'] as $r) {
                    if ($r['cohort_id'] !== null && !in_array((int) $r['cohort_id'], $data['cohort_ids'], true)) {
                        throw new ValidationException(['cohort_ids' => 'A session requirement is limited to a cohort you are removing. Delete that requirement first.']);
                    }
                }
            }
            $this->repo->replaceAssignments($id, $data['lecturer_ids'], $data['cohort_ids']);
            AuditLogger::record($this->db, $userId, 'offering.save', 'course_offering', $id, ['term_id' => $termId]);
            return $id;
        });
    }

    public function addRequirement(int $offeringId, array $input, ?int $userId): int
    {
        $offering = $this->repo->find($offeringId) ?? throw new DomainException('Course offering not found.');
        $data = Validator::validate($input, [
            'session_type' => 'required|in:' . implode(',', array_keys(OfferingRepository::SESSION_TYPES)),
            'sessions_per_week' => 'required|int:1:20',
            'duration_minutes' => 'required|int:5:720',
            'required_room_type' => 'nullable|in:' . implode(',', array_keys(HallRepository::ROOM_TYPES)),
            'lecturer_id' => 'nullable|int:1',
            'cohort_id' => 'nullable|int:1',
        ], ['sessions_per_week' => 'Sessions per week', 'duration_minutes' => 'Duration (minutes)']);
        if ($data['duration_minutes'] % 5 !== 0) {
            throw new ValidationException(['duration_minutes' => 'Duration must be a multiple of 5 minutes.']);
        }
        if ($data['lecturer_id'] !== null && !$this->db->value('SELECT 1 FROM lecturers WHERE id = ?', [$data['lecturer_id']])) {
            throw new ValidationException(['lecturer_id' => 'The selected lecturer does not exist.']);
        }
        if ($data['cohort_id'] !== null && !in_array($data['cohort_id'], $offering['cohort_ids'], true)) {
            throw new ValidationException(['cohort_id' => 'A session can only be limited to one of the offering\'s cohorts.']);
        }
        $id = $this->repo->addRequirement($offeringId, $data);
        AuditLogger::record($this->db, $userId, 'requirement.create', 'session_requirement', $id, ['offering_id' => $offeringId]);
        return $id;
    }

    public function deleteRequirement(int $requirementId, int $termId, ?int $userId): void
    {
        $r = $this->repo->findRequirement($requirementId) ?? throw new DomainException('Session requirement not found.');
        $o = $this->repo->find((int) $r['offering_id']);
        if (!$o || (int) $o['term_id'] !== $termId) {
            throw new DomainException('Session requirement not found in this term.');
        }
        $this->repo->deleteRequirement($requirementId);
        AuditLogger::record($this->db, $userId, 'requirement.delete', 'session_requirement', $requirementId);
    }

    public function delete(int $offeringId, int $termId, ?int $userId): void
    {
        $o = $this->repo->find($offeringId);
        if (!$o || (int) $o['term_id'] !== $termId) {
            throw new DomainException('Course offering not found in this term.');
        }
        $this->repo->delete($offeringId); // cascades to assignments and requirements; timetable snapshots are kept
        AuditLogger::record($this->db, $userId, 'offering.delete', 'course_offering', $offeringId);
    }

    /** @param list<int> $ids */
    private function assertAllExist(string $table, array $ids, string $field, string $label): void
    {
        if (!$ids) {
            return;
        }
        $in = implode(',', array_fill(0, count($ids), '?'));
        if ((int) $this->db->value("SELECT COUNT(*) FROM `$table` WHERE id IN ($in)", $ids) !== count($ids)) {
            throw new ValidationException([$field => "One of the selected $label does not exist."]);
        }
    }
}
