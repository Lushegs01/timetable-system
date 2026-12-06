<?php
declare(strict_types=1);

namespace App\Repositories;

final class CohortRepository extends TableRepository
{
    protected const TABLE = 'cohorts';
    protected const COLUMNS = ['name', 'size', 'programme', 'level', 'department_id'];
    protected const ORDER = 'name, id';

    public function listWithDepartment(): array
    {
        return $this->db->all('SELECT k.*, d.code AS department_code FROM cohorts k
            LEFT JOIN departments d ON d.id = k.department_id ORDER BY k.name, k.id');
    }

    public function usage(int $id): array
    {
        return $this->db->all('SELECT DISTINCT c.code, t.name AS term FROM course_offerings o
            JOIN courses c ON c.id = o.course_id JOIN terms t ON t.id = o.term_id
            LEFT JOIN offering_cohorts oc ON oc.offering_id = o.id AND oc.cohort_id = :id
            LEFT JOIN session_requirements r ON r.offering_id = o.id AND r.cohort_id = :id2
            WHERE oc.cohort_id IS NOT NULL OR r.id IS NOT NULL ORDER BY c.code LIMIT 20', ['id' => $id, 'id2' => $id]);
    }
}
