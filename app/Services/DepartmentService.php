<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\DepartmentRepository;
use App\Support\Database;

final class DepartmentService extends CrudService
{
    protected const ENTITY = 'department';
    protected const UNIQUE = ['uq_departments_code' => ['code', 'A department with this code already exists.']];

    public function __construct(Database $db)
    {
        parent::__construct($db, new DepartmentRepository($db));
    }

    protected function rules(): array
    {
        return ['code' => 'required|string:20|regex:/^[A-Za-z0-9._\-]+$/', 'name' => 'required|string:150', 'faculty' => 'nullable|string:150'];
    }
}
