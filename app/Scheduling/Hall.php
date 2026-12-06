<?php
declare(strict_types=1);

namespace App\Scheduling;

final class Hall
{
    public function __construct(
        public readonly int $id,
        public readonly string $name,
        public readonly int $capacity,
        public readonly string $roomType = 'lecture_hall',
        public readonly ?string $campus = null,
        public readonly bool $active = true,
    ) {
    }
}
