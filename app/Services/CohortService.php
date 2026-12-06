<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\CohortRepository;
use App\Support\Database;
use App\Support\DomainException;

final class CohortService extends CrudService
{
    protected const ENTITY = 'cohort';
    protected const UNIQUE = ['uq_cohorts_name' => ['name', 'A cohort with this name already exists.']];

    public function __construct(Database $db)
    {
        parent::__construct($db, new CohortRepository($db));
    }

    protected function rules(): array
    {
        return ['name' => 'required|string:100', 'size' => 'required|int:1:100000', 'programme' => 'nullable|string:150',
            'level' => 'nullable|string:30', 'department_id' => 'nullable|int:1'];
    }

    protected function labels(): array
    {
        return ['size' => 'Number of students'];
    }

    protected function check(array $data, ?int $id): void
    {
        $this->assertExists('departments', $data['department_id'], 'department_id', 'department');
    }

    protected function assertDeletable(int $id): void
    {
        $usage = (new CohortRepository($this->db))->usage($id);
        if ($usage) {
            throw new DomainException('This cohort takes ' . implode(', ', array_map(fn($u) => $u['code'] . ' (' . $u['term'] . ')', $usage))
                . '. Remove it from those course offerings first.');
        }
    }
}
