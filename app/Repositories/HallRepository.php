<?php
declare(strict_types=1);

namespace App\Repositories;

final class HallRepository extends TableRepository
{
    protected const TABLE = 'halls';
    protected const COLUMNS = ['name', 'capacity', 'room_type', 'campus', 'is_active'];
    protected const ORDER = 'name, id';

    public const ROOM_TYPES = [
        'lecture_hall' => 'Lecture hall', 'laboratory' => 'Laboratory', 'computer_lab' => 'Computer lab',
        'seminar_room' => 'Seminar room', 'studio' => 'Studio', 'other' => 'Other',
    ];

    /** Published timetables that place sessions in this hall. */
    public function publishedUsage(int $id): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM timetable_entries e
            JOIN terms t ON t.published_generation_id = e.generation_id WHERE e.hall_id = ?', [$id]);
    }
}
