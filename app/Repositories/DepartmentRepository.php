<?php
declare(strict_types=1);

namespace App\Repositories;

final class DepartmentRepository extends TableRepository
{
    protected const TABLE = 'departments';
    protected const COLUMNS = ['code', 'name', 'faculty'];
    protected const ORDER = 'code';
}
