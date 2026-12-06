<?php
declare(strict_types=1);

namespace App\Scheduling;

/** One scheduled weekly session. */
final class Placement
{
    public function __construct(
        public readonly int $requirementId,
        public readonly int $sessionIndex,
        public readonly string $day,
        public readonly int $start,
        public readonly int $end,
        public readonly int $hallId,
    ) {
    }
}
