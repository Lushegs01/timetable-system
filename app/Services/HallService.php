<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\HallRepository;
use App\Support\Database;
use App\Support\DomainException;

final class HallService extends CrudService
{
    protected const ENTITY = 'hall';
    protected const UNIQUE = ['uq_halls_name' => ['name', 'A hall with this name already exists.']];

    public function __construct(Database $db)
    {
        parent::__construct($db, new HallRepository($db));
    }

    protected function rules(): array
    {
        return ['name' => 'required|string:100', 'capacity' => 'required|int:1:100000',
            'room_type' => 'required|in:' . implode(',', array_keys(HallRepository::ROOM_TYPES)),
            'campus' => 'nullable|string:60', 'is_active' => 'bool'];
    }

    protected function prepare(array $data, ?int $id): array
    {
        $data['is_active'] = $data['is_active'] ? 1 : 0;
        return $data;
    }

    protected function assertDeletable(int $id): void
    {
        $n = (new HallRepository($this->db))->publishedUsage($id);
        if ($n > 0) {
            throw new DomainException("This hall hosts $n session(s) of a published timetable. Mark it inactive instead, or publish a new timetable first.");
        }
    }
}
