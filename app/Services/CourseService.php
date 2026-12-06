<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\CourseRepository;
use App\Support\Database;
use App\Support\DomainException;

final class CourseService extends CrudService
{
    protected const ENTITY = 'course';
    protected const UNIQUE = ['uq_courses_code' => ['code', 'A course with this code already exists.']];

    public function __construct(Database $db)
    {
        parent::__construct($db, new CourseRepository($db));
    }

    protected function rules(): array
    {
        return ['code' => 'required|string:20|regex:/^[A-Za-z0-9][A-Za-z0-9 ._\-\/]*$/', 'title' => 'required|string:150', 'department_id' => 'nullable|int:1'];
    }

    protected function prepare(array $data, ?int $id): array
    {
        $data['code'] = strtoupper(preg_replace('/\s+/', ' ', $data['code']));
        return $data;
    }

    protected function check(array $data, ?int $id): void
    {
        $this->assertExists('departments', $data['department_id'], 'department_id', 'department');
    }

    protected function assertDeletable(int $id): void
    {
        $n = (new CourseRepository($this->db))->offeringCount($id);
        if ($n > 0) {
            throw new DomainException("This course is offered in $n term(s). Remove its offerings first.");
        }
    }
}
