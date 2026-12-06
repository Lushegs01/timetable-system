<?php
declare(strict_types=1);

namespace App\Scheduling;

final class AvailabilityBlock
{
    public const UNAVAILABLE = 'unavailable';
    public const AVOID = 'avoid';

    /** @param 'lecturer'|'cohort'|'hall' $resourceType */
    public function __construct(
        public readonly string $resourceType,
        public readonly int $resourceId,
        public readonly string $day,
        public readonly int $start,
        public readonly int $end,
        public readonly string $kind = self::UNAVAILABLE,
    ) {
    }

    public function overlaps(string $day, int $start, int $end): bool
    {
        return $this->day === $day && $start < $this->end && $this->start < $end;
    }

    public function overlapMinutes(string $day, int $start, int $end): int
    {
        if ($this->day !== $day) {
            return 0;
        }
        return max(0, min($end, $this->end) - max($start, $this->start));
    }
}
