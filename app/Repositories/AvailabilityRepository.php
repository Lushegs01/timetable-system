<?php
declare(strict_types=1);

namespace App\Repositories;

final class AvailabilityRepository extends TableRepository
{
    protected const TABLE = 'availability_blocks';
    protected const COLUMNS = ['term_id', 'lecturer_id', 'cohort_id', 'hall_id', 'day', 'start_minute', 'end_minute', 'kind', 'note'];

    public function listDetailed(?int $termId): array
    {
        return $this->db->all("SELECT a.*, l.name AS lecturer_name, k.name AS cohort_name, h.name AS hall_name, t.name AS term_name
            FROM availability_blocks a
            LEFT JOIN lecturers l ON l.id = a.lecturer_id LEFT JOIN cohorts k ON k.id = a.cohort_id
            LEFT JOIN halls h ON h.id = a.hall_id LEFT JOIN terms t ON t.id = a.term_id
            WHERE a.term_id IS NULL OR a.term_id = ?
            ORDER BY FIELD(a.day,'Mon','Tue','Wed','Thu','Fri','Sat','Sun'), a.start_minute", [$termId ?? 0]);
    }
}
