<?php
declare(strict_types=1);

namespace App\Scheduling;

/** Complete, self-contained input of one scheduling run. */
final class Problem
{
    /**
     * @param array<int,Hall> $halls                  id => hall (inactive halls included)
     * @param array<int,string> $lecturers            id => name
     * @param array<int,array{name:string,size:int}> $cohorts id => cohort
     * @param array<int,Requirement> $requirements    id => requirement
     * @param list<AvailabilityBlock> $availability
     */
    public function __construct(
        public readonly int $termId,
        public readonly TermConfig $config,
        public readonly array $halls,
        public readonly array $lecturers,
        public readonly array $cohorts,
        public readonly array $requirements,
        public readonly array $availability = [],
    ) {
    }

    public function requiredSessionCount(): int
    {
        $n = 0;
        foreach ($this->requirements as $r) {
            $n += $r->sessionsPerWeek;
        }
        return $n;
    }

    /** @return list<AvailabilityBlock> */
    public function blocksFor(string $resourceType, int $id, ?string $kind = null): array
    {
        $out = [];
        foreach ($this->availability as $b) {
            if ($b->resourceType === $resourceType && $b->resourceId === $id && ($kind === null || $b->kind === $kind)) {
                $out[] = $b;
            }
        }
        return $out;
    }

    /**
     * Hash of every input that affects hard or soft constraints. Two problems with
     * the same fingerprint admit exactly the same set of valid timetables.
     */
    public function fingerprint(): string
    {
        $reqs = [];
        foreach ($this->requirements as $r) {
            $l = $r->lecturerIds;
            sort($l);
            $c = $r->cohortIds;
            sort($c);
            $reqs[$r->id] = [$r->offeringId, $r->courseId, $r->sessionType, $r->sessionsPerWeek, $r->durationMinutes, $r->roomType, $l, $c, $r->attendance];
        }
        ksort($reqs);
        $halls = [];
        foreach ($this->halls as $h) {
            $halls[$h->id] = [$h->capacity, $h->roomType, $h->campus, $h->active];
        }
        ksort($halls);
        $avail = array_map(static fn(AvailabilityBlock $b) => [$b->resourceType, $b->resourceId, $b->day, $b->start, $b->end, $b->kind], $this->availability);
        sort($avail);
        $cfg = $this->config->toArray();
        ksort($cfg['weights']);
        return hash('sha256', json_encode([$this->termId, $cfg, $reqs, $halls, $avail]));
    }
}
