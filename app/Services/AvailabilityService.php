<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\AvailabilityRepository;
use App\Scheduling\Days;
use App\Support\Database;
use App\Support\DomainException;
use App\Validation\ValidationException;
use App\Validation\Validator;

final class AvailabilityService
{
    public function __construct(private Database $db)
    {
    }

    public function add(array $input, ?int $userId): int
    {
        $d = Validator::validate($input, [
            'resource_type' => 'required|in:lecturer,cohort,hall', 'resource_id' => 'required|int:1',
            'term_id' => 'nullable|int:1', 'day' => 'required|in:' . implode(',', Days::ALL),
            'start' => 'required|time', 'end' => 'required|time', 'kind' => 'required|in:unavailable,avoid',
            'note' => 'nullable|string:190',
        ], ['resource_id' => 'Lecturer / cohort / hall', 'start' => 'From', 'end' => 'Until']);
        if ($d['end'] <= $d['start']) {
            throw new ValidationException(['end' => 'The end time must be after the start time.']);
        }
        $table = ['lecturer' => 'lecturers', 'cohort' => 'cohorts', 'hall' => 'halls'][$d['resource_type']];
        if (!$this->db->value("SELECT 1 FROM `$table` WHERE id = ?", [$d['resource_id']])) {
            throw new ValidationException(['resource_id' => 'The selected ' . $d['resource_type'] . ' does not exist.']);
        }
        if ($d['term_id'] !== null && !$this->db->value('SELECT 1 FROM terms WHERE id = ?', [$d['term_id']])) {
            throw new ValidationException(['term_id' => 'The selected term does not exist.']);
        }
        // exactly one resource column is set (enforced here; see migration 0004)
        $row = ['term_id' => $d['term_id'], 'lecturer_id' => null, 'cohort_id' => null, 'hall_id' => null,
            'day' => $d['day'], 'start_minute' => $d['start'], 'end_minute' => $d['end'], 'kind' => $d['kind'], 'note' => $d['note']];
        $row[$d['resource_type'] . '_id'] = $d['resource_id'];
        $id = (new AvailabilityRepository($this->db))->insert($row);
        AuditLogger::record($this->db, $userId, 'availability.create', 'availability_block', $id);
        return $id;
    }

    public function delete(int $id, ?int $userId): void
    {
        if (!(new AvailabilityRepository($this->db))->delete($id)) {
            throw new DomainException('Availability entry not found.');
        }
        AuditLogger::record($this->db, $userId, 'availability.delete', 'availability_block', $id);
    }
}
