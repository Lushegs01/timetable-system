<?php
declare(strict_types=1);

namespace App\Repositories;

final class LecturerRepository extends TableRepository
{
    protected const TABLE = 'lecturers';
    protected const COLUMNS = ['name', 'email', 'staff_number', 'department_id'];
    protected const ORDER = 'name, id';

    public function listWithDepartment(): array
    {
        return $this->db->all('SELECT l.*, d.code AS department_code FROM lecturers l
            LEFT JOIN departments d ON d.id = l.department_id ORDER BY l.name, l.id');
    }

    /** Course offerings (any term) that would block deletion. */
    public function usage(int $id): array
    {
        return $this->db->all('SELECT DISTINCT c.code, t.name AS term FROM course_offerings o
            JOIN courses c ON c.id = o.course_id JOIN terms t ON t.id = o.term_id
            LEFT JOIN offering_lecturers ol ON ol.offering_id = o.id AND ol.lecturer_id = :id
            LEFT JOIN session_requirements r ON r.offering_id = o.id AND r.lecturer_id = :id2
            WHERE ol.lecturer_id IS NOT NULL OR r.id IS NOT NULL ORDER BY c.code LIMIT 20', ['id' => $id, 'id2' => $id]);
    }
}
