<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\LecturerRepository;
use App\Support\Database;
use App\Support\DomainException;

final class LecturerService extends CrudService
{
    protected const ENTITY = 'lecturer';
    protected const UNIQUE = [
        'uq_lecturers_email' => ['email', 'Another lecturer already uses this e-mail address.'],
        'uq_lecturers_staff_number' => ['staff_number', 'Another lecturer already has this staff number.'],
    ];

    public function __construct(Database $db)
    {
        parent::__construct($db, new LecturerRepository($db));
    }

    protected function rules(): array
    {
        return ['name' => 'required|string:150', 'email' => 'nullable|email', 'staff_number' => 'nullable|string:30|regex:/^[A-Za-z0-9\/\-._]+$/',
            'department_id' => 'nullable|int:1'];
    }

    protected function check(array $data, ?int $id): void
    {
        $this->assertExists('departments', $data['department_id'], 'department_id', 'department');
    }

    protected function assertDeletable(int $id): void
    {
        $usage = (new LecturerRepository($this->db))->usage($id);
        if ($usage) {
            throw new DomainException('This lecturer is assigned to ' . implode(', ', array_map(fn($u) => $u['code'] . ' (' . $u['term'] . ')', $usage))
                . '. Remove those assignments first.');
        }
    }
}
