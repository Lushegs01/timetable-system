<?php
declare(strict_types=1);

namespace App\Repositories;

final class CourseRepository extends TableRepository
{
    protected const TABLE = 'courses';
    protected const COLUMNS = ['code', 'title', 'department_id'];
    protected const ORDER = 'code';

    public function listWithStats(): array
    {
        return $this->db->all('SELECT c.id, c.code, c.title, c.department_id, d.code AS department_code,
                (SELECT COUNT(*) FROM course_offerings o WHERE o.course_id = c.id) AS offerings
            FROM courses c LEFT JOIN departments d ON d.id = c.department_id ORDER BY c.code');
    }

    public function offeringCount(int $id): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM course_offerings WHERE course_id = ?', [$id]);
    }
}
