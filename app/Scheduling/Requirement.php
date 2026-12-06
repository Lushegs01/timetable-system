<?php
declare(strict_types=1);

namespace App\Scheduling;

/**
 * One kind of weekly session of a course offering, e.g. "CS101 lecture, 2 x 90 min,
 * taught by lecturers {3}, attended by cohorts {1,2}". The solver creates one
 * variable per required weekly session.
 */
final class Requirement
{
    /**
     * @param list<int> $lecturerIds
     * @param list<int> $cohortIds
     */
    public function __construct(
        public readonly int $id,
        public readonly int $offeringId,
        public readonly int $courseId,
        public readonly string $courseCode,
        public readonly string $courseTitle,
        public readonly string $sessionType,
        public readonly int $sessionsPerWeek,
        public readonly int $durationMinutes,
        public readonly ?string $roomType,
        public readonly array $lecturerIds,
        public readonly array $cohortIds,
        public readonly int $attendance,
    ) {
    }

    public function label(): string
    {
        return $this->courseCode . ' ' . $this->sessionType;
    }
}
