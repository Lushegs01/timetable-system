<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Scheduling\Placement;
use App\Scheduling\Problem;

final class Entries
{
    /** @param list<Placement> $placements */
    public static function fromPlacements(Problem $p, array $placements): array
    {
        $out = [];
        foreach ($placements as $i => $pl) {
            $r = $p->requirements[$pl->requirementId];
            $out[] = ['id' => $i + 1, 'requirement_id' => $pl->requirementId, 'session_index' => $pl->sessionIndex,
                'day' => $pl->day, 'start' => $pl->start, 'end' => $pl->end, 'hall_id' => $pl->hallId,
                'lecturer_ids' => $r->lecturerIds, 'cohort_ids' => $r->cohortIds, 'attendance' => $r->attendance,
                'course_code' => $r->courseCode];
        }
        return $out;
    }

    public static function entry(int $id, int $req, int $idx, string $day, int $s, int $e, int $hall, array $lec, array $coh, int $att): array
    {
        return ['id' => $id, 'requirement_id' => $req, 'session_index' => $idx, 'day' => $day, 'start' => $s, 'end' => $e,
            'hall_id' => $hall, 'lecturer_ids' => $lec, 'cohort_ids' => $coh, 'attendance' => $att, 'course_code' => "C$req"];
    }
}
