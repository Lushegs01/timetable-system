<?php
declare(strict_types=1);

namespace App\Scheduling;

/**
 * Soft-constraint scoring. The result is a weighted PENALTY (lower is better,
 * 0 is ideal) with a per-component breakdown; there is no percentage because
 * there is no meaningful maximum. Hard constraints are never part of this score
 * - they are enforced by the solver and verified by TimetableValidator.
 *
 * Components (raw unit -> weight from TermConfig::weights):
 *   lecturer_gaps          idle hours between a lecturer's sessions on the same day (break excluded)
 *   cohort_gaps            idle hours between a cohort's sessions on the same day (break excluded)
 *   excess_consecutive     hours a lecturer teaches back-to-back beyond max_consecutive_minutes
 *   cohort_daily_imbalance sum over days of |daily hours - mean daily hours| per cohort
 *   avoid_windows          hours overlapping "avoid" windows of the session's lecturers/cohorts/hall
 *   outside_preferred      hours outside the preferred teaching period
 *   unused_seats           sum over sessions of empty-seat fraction (capacity-attendance)/capacity
 *   campus_changes         consecutive sessions of a lecturer/cohort on one day in different campuses
 */
final class QualityScorer
{
    public const UNITS = [
        'lecturer_gaps' => 'hours', 'cohort_gaps' => 'hours', 'excess_consecutive' => 'hours',
        'cohort_daily_imbalance' => 'hours', 'avoid_windows' => 'hours', 'outside_preferred' => 'hours',
        'unused_seats' => 'session-fraction', 'campus_changes' => 'moves',
    ];

    public function __construct(private Problem $p)
    {
    }

    /**
     * @param list<Placement> $placements
     * @return array{penalty:float, breakdown:array<string,array{raw:float,unit:string,weight:float,weighted:float}>}
     */
    public function score(array $placements): array
    {
        $raw = array_fill_keys(array_keys(self::UNITS), 0.0);
        $byLecturer = [];
        $byCohort = [];
        foreach ($placements as $pl) {
            $r = $this->p->requirements[$pl->requirementId] ?? null;
            $hall = $this->p->halls[$pl->hallId] ?? null;
            if (!$r || !$hall) {
                continue;
            }
            $item = [$pl->day, $pl->start, $pl->end, $hall->campus];
            foreach ($r->lecturerIds as $l) {
                $byLecturer[$l][] = $item;
            }
            foreach ($r->cohortIds as $c) {
                $byCohort[$c][] = $item;
            }
            foreach ($this->sessionRaw($r, $pl->day, $pl->start, $pl->end, $hall) as $k => $v) {
                $raw[$k] += $v;
            }
        }
        foreach ($byLecturer as $items) {
            foreach ($this->resourceRaw($items, true) as $k => $v) {
                $raw[$k] += $v;
            }
        }
        foreach ($byCohort as $items) {
            foreach ($this->resourceRaw($items, false) as $k => $v) {
                $raw[$k] += $v;
            }
        }
        return $this->weigh($raw);
    }

    /** @param array<string,float> $raw */
    public function weigh(array $raw): array
    {
        $breakdown = [];
        $total = 0.0;
        foreach (self::UNITS as $k => $unit) {
            $w = $this->p->config->weight($k);
            $weighted = round(($raw[$k] ?? 0.0) * $w, 4);
            $breakdown[$k] = ['raw' => round($raw[$k] ?? 0.0, 4), 'unit' => $unit, 'weight' => $w, 'weighted' => $weighted];
            $total += $weighted;
        }
        return ['penalty' => round($total, 2), 'breakdown' => $breakdown];
    }

    /** Weighted penalty of one lecturer's (or cohort's) week. @param list<array{0:string,1:int,2:int,3:?string}> $items */
    public function resourcePenalty(array $items, bool $isLecturer): float
    {
        $sum = 0.0;
        foreach ($this->resourceRaw($items, $isLecturer) as $k => $v) {
            $sum += $v * $this->p->config->weight($k);
        }
        return $sum;
    }

    public function sessionPenalty(Requirement $r, string $day, int $start, int $end, Hall $hall): float
    {
        $sum = 0.0;
        foreach ($this->sessionRaw($r, $day, $start, $end, $hall) as $k => $v) {
            $sum += $v * $this->p->config->weight($k);
        }
        return $sum;
    }

    /** @return array<string,float> */
    public function sessionRaw(Requirement $r, string $day, int $start, int $end, Hall $hall): array
    {
        $cfg = $this->p->config;
        $avoid = 0;
        foreach ($r->lecturerIds as $id) {
            foreach ($this->p->blocksFor('lecturer', $id, AvailabilityBlock::AVOID) as $b) {
                $avoid += $b->overlapMinutes($day, $start, $end);
            }
        }
        foreach ($r->cohortIds as $id) {
            foreach ($this->p->blocksFor('cohort', $id, AvailabilityBlock::AVOID) as $b) {
                $avoid += $b->overlapMinutes($day, $start, $end);
            }
        }
        foreach ($this->p->blocksFor('hall', $hall->id, AvailabilityBlock::AVOID) as $b) {
            $avoid += $b->overlapMinutes($day, $start, $end);
        }
        $outside = 0;
        if ($cfg->preferredStart !== null && $start < $cfg->preferredStart) {
            $outside += min($end, $cfg->preferredStart) - $start;
        }
        if ($cfg->preferredEnd !== null && $end > $cfg->preferredEnd) {
            $outside += $end - max($start, $cfg->preferredEnd);
        }
        return [
            'avoid_windows' => $avoid / 60,
            'outside_preferred' => $outside / 60,
            'unused_seats' => $hall->capacity > 0 ? max(0, $hall->capacity - $r->attendance) / $hall->capacity : 0.0,
        ];
    }

    /**
     * @param list<array{0:string,1:int,2:int,3:?string}> $items [day, start, end, campus]
     * @return array<string,float>
     */
    public function resourceRaw(array $items, bool $isLecturer): array
    {
        $cfg = $this->p->config;
        $byDay = [];
        foreach ($items as $it) {
            $byDay[$it[0]][] = $it;
        }
        $gaps = 0;
        $excess = 0;
        $moves = 0;
        $daily = [];
        foreach ($byDay as $day => $list) {
            usort($list, static fn($a, $b) => $a[1] <=> $b[1]);
            $minutes = 0;
            $blockStart = null;
            $blockEnd = null;
            $prev = null;
            foreach ($list as $it) {
                $minutes += $it[2] - $it[1];
                if ($prev !== null) {
                    $gap = $it[1] - $prev[2];
                    if ($gap > 0) {
                        if ($cfg->breakStart !== null) {
                            $gap -= max(0, min($it[1], $cfg->breakEnd) - max($prev[2], $cfg->breakStart));
                        }
                        $gaps += max(0, $gap);
                    }
                    if ($prev[3] !== null && $it[3] !== null && $prev[3] !== $it[3]) {
                        $moves++;
                    }
                }
                if ($blockEnd !== null && $it[1] <= $blockEnd) {
                    $blockEnd = max($blockEnd, $it[2]);
                } else {
                    if ($blockEnd !== null) {
                        $excess += max(0, ($blockEnd - $blockStart) - $cfg->maxConsecutiveMinutes);
                    }
                    [$blockStart, $blockEnd] = [$it[1], $it[2]];
                }
                $prev = $it;
            }
            if ($blockEnd !== null) {
                $excess += max(0, ($blockEnd - $blockStart) - $cfg->maxConsecutiveMinutes);
            }
            $daily[$day] = $minutes;
        }
        $out = ['campus_changes' => (float) $moves];
        if ($isLecturer) {
            $out['lecturer_gaps'] = $gaps / 60;
            $out['excess_consecutive'] = $excess / 60;
        } else {
            $out['cohort_gaps'] = $gaps / 60;
            $nDays = max(1, count($cfg->days));
            $mean = array_sum($daily) / $nDays;
            $imb = 0.0;
            foreach ($cfg->days as $d) {
                $imb += abs(($daily[$d] ?? 0) - $mean);
            }
            $out['cohort_daily_imbalance'] = $imb / 60;
        }
        return $out;
    }
}
