<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Scheduling\DatasetGenerator;
use App\Scheduling\Placement;
use App\Scheduling\Problem;
use App\Scheduling\Solver;
use App\Scheduling\SolverOptions;
use App\Scheduling\SolverResult;
use App\Scheduling\TimetableValidator;
use PHPUnit\Framework\TestCase;
use Tests\Support\Entries;
use Tests\Support\ProblemBuilder;

/** Scheduling correctness tests A-K (see README, "Testing"). */
final class SolverTest extends TestCase
{
    private function solve(Problem $p, ?SolverOptions $o = null): SolverResult
    {
        $r = (new Solver($p, $o ?? new SolverOptions(10, 1_000_000, 0.2)))->solve();
        if ($r->solved()) {
            $report = (new TimetableValidator())->validate($p, Entries::fromPlacements($p, $r->placements));
            $this->assertTrue($report['valid'], 'independent validator rejected solver output: ' . json_encode($report['hard_constraint_violations']));
        }
        return $r;
    }

    private static function overlap(Placement $a, Placement $b): bool
    {
        return $a->day === $b->day && $a->start < $b->end && $b->start < $a->end;
    }

    /** @return list<Placement> */
    private static function of(SolverResult $r, int $req): array
    {
        return array_values(array_filter($r->placements, fn(Placement $p) => $p->requirementId === $req));
    }

    public function testA_lecturerNeverDoubleBooked(): void
    {
        // One day, one hour-long window per 60 min: two courses of the same lecturer, two halls, different cohorts.
        $p = ProblemBuilder::make()->days('Mon')->window(480, 600, 60)->hall(1, 100)->hall(2, 100)
            ->req(1, [7], [1])->req(2, [7], [2])->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $this->assertFalse(self::overlap(self::of($r, 1)[0], self::of($r, 2)[0]));
    }

    public function testA_lecturerConflictMakesSingleSlotInfeasible(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 540, 60)->hall(1, 100)->hall(2, 100)
            ->req(1, [7], [1])->req(2, [7], [2])->build();
        $this->assertSame(SolverResult::INFEASIBLE, $this->solve($p)->status);
    }

    public function testB_cohortNeverDoubleBooked(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 600, 60)->hall(1, 100)->hall(2, 100)
            ->req(1, [1], [5])->req(2, [2], [5])->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $this->assertFalse(self::overlap(self::of($r, 1)[0], self::of($r, 2)[0]));

        $tight = ProblemBuilder::make()->days('Mon')->window(480, 540, 60)->hall(1, 100)->hall(2, 100)
            ->req(1, [1], [5])->req(2, [2], [5])->build();
        $this->assertSame(SolverResult::INFEASIBLE, $this->solve($tight)->status);
    }

    public function testC_hallNeverDoubleBooked(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 600, 60)->hall(1, 100)
            ->req(1, [1], [1])->req(2, [2], [2])->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $this->assertFalse(self::overlap(self::of($r, 1)[0], self::of($r, 2)[0]));
    }

    public function testD_capacityIsRespected(): void
    {
        $p = ProblemBuilder::make()->days('Mon', 'Tue')->hall(1, 30)->hall(2, 200)
            ->cohort(1, 150)->req(1, [1], [1], 2)->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        foreach ($r->placements as $pl) {
            $this->assertSame(2, $pl->hallId, 'only the 200-seat hall fits 150 students');
        }
        // Combined cohorts: attendance is the sum of both cohorts.
        $q = ProblemBuilder::make()->hall(1, 100)->cohort(1, 60)->cohort(2, 60)->req(1, [1], [1, 2])->build();
        $this->assertNotSame(SolverResult::SOLVED, $this->solve($q)->status);
    }

    public function testE_multiHourSessionReservesWholeInterval(): void
    {
        // 08:00-12:00, hourly grid, one hall. A 2h session + two 1h sessions fill the day exactly.
        $p = ProblemBuilder::make()->days('Mon')->window(480, 720, 60)->hall(1, 100)
            ->req(1, [1], [1], 1, 120)->req(2, [2], [2])->req(3, [3], [3])->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $long = self::of($r, 1)[0];
        $this->assertSame(120, $long->end - $long->start);
        foreach ([2, 3] as $req) {
            $this->assertFalse(self::overlap($long, self::of($r, $req)[0]));
        }
        // A fourth hour is impossible: the 2h block must not be double counted as free.
        $q = ProblemBuilder::make()->days('Mon')->window(480, 720, 60)->hall(1, 100)
            ->req(1, [1], [1], 1, 120)->req(2, [2], [2])->req(3, [3], [3])->req(4, [4], [4])->build();
        $this->assertSame(SolverResult::INFEASIBLE, $this->solve($q)->status);
    }

    public function testF_mixedDurationsUseRealIntervalOverlap(): void
    {
        // 30-min grid, window 09:00-11:30 (150 min), one hall: 90 + 60 = 150 fits exactly.
        $p = ProblemBuilder::make()->days('Mon')->window(540, 690, 30)->hall(1, 100)
            ->req(1, [1], [1], 1, 90)->req(2, [2], [2], 1, 60)->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $this->assertFalse(self::overlap(self::of($r, 1)[0], self::of($r, 2)[0]));
        // 90 + 90 does not fit in 150 minutes.
        $q = ProblemBuilder::make()->days('Mon')->window(540, 690, 30)->hall(1, 100)
            ->req(1, [1], [1], 1, 90)->req(2, [2], [2], 1, 90)->build();
        $this->assertSame(SolverResult::INFEASIBLE, $this->solve($q)->status);
        // A 45-minute session on a 15-minute grid: two of them fit in 90 minutes back to back.
        $s = ProblemBuilder::make()->days('Mon')->window(540, 630, 15)->hall(1, 100)
            ->req(1, [1], [1], 1, 45)->req(2, [1], [2], 1, 45)->build();
        $this->assertSame(SolverResult::SOLVED, $this->solve($s)->status);
    }

    public function testG_backToBackSessionsAreAllowed(): void
    {
        // Two hours, same lecturer, same cohort, same hall: only possible as 09:00-10:00 and 10:00-11:00.
        $p = ProblemBuilder::make()->days('Mon')->window(540, 660, 60)->hall(1, 100)
            ->req(1, [1], [1])->req(2, [1], [1])->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $times = array_map(fn($pl) => [$pl->start, $pl->end], $r->placements);
        sort($times);
        $this->assertSame([[540, 600], [600, 660]], $times);
    }

    public function testH_everyRequiredSessionIsScheduled(): void
    {
        $p = ProblemBuilder::make()->hall(1, 100)->hall(2, 100)
            ->req(1, [1], [1], 3, 60)->req(2, [2], [1], 2, 120, 'laboratory')->req(3, [1], [2], 4, 90)->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $this->assertCount(9, $r->placements);
        foreach ([1 => 3, 2 => 2, 3 => 4] as $req => $n) {
            $idx = array_map(fn($pl) => $pl->sessionIndex, self::of($r, $req));
            sort($idx);
            $this->assertSame(range(0, $n - 1), $idx);
            // default rule: at most one session of a course per day
            $days = array_map(fn($pl) => $pl->day, self::of($r, $req));
            $this->assertSame(count($days), count(array_unique($days)));
        }
    }

    public function testH_dailyLimitIsConfigurable(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->maxPerDay(3)->hall(1, 100)->req(1, [1], [1], 3)->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $q = ProblemBuilder::make()->days('Mon')->maxPerDay(2)->hall(1, 100)->req(1, [1], [1], 3)->build();
        $this->assertSame(SolverResult::INFEASIBLE, $this->solve($q)->status);
        $u = ProblemBuilder::make()->days('Mon')->maxPerDay(0)->hall(1, 100)->req(1, [1], [1], 5)->build(); // 0 = unlimited
        $this->assertSame(SolverResult::SOLVED, $this->solve($u)->status);
    }

    public function testI_availabilityIsRespected(): void
    {
        $p = ProblemBuilder::make()->days('Mon', 'Tue')->window(480, 600, 60)->hall(1, 100)->hall(2, 100)
            ->req(1, [1], [1])->req(2, [2], [2])->req(3, [3], [3])
            ->block('lecturer', 1, 'Mon', 0, 1440)             // lecturer 1 away all Monday
            ->block('cohort', 2, 'Tue', 480, 600)               // cohort 2 busy all Tuesday
            ->block('hall', 1, 'Mon', 480, 540)->block('hall', 2, 'Mon', 480, 540)
            ->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $this->assertSame('Tue', self::of($r, 1)[0]->day);
        $this->assertSame('Mon', self::of($r, 2)[0]->day);
        foreach ($r->placements as $pl) {
            $this->assertFalse($pl->day === 'Mon' && $pl->start < 540, 'halls are blocked Mon 08:00-09:00');
        }
    }

    public function testI_roomTypeAndBreakRespected(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 720, 60)->break(600, 660)
            ->hall(1, 100)->hall(2, 40, 'laboratory')
            ->req(1, [1], [1], 1, 120, 'laboratory', 'laboratory')->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $pl = $r->placements[0];
        $this->assertSame(2, $pl->hallId);
        $this->assertSame([480, 600], [$pl->start, $pl->end], 'only 08:00-10:00 avoids the 10:00-11:00 break');
    }

    public function testK_budgetExhaustionIsNotReportedAsInfeasible(): void
    {
        $p = (new DatasetGenerator(3))->generate(DatasetGenerator::SIZES['large']);
        $r = (new Solver($p, new SolverOptions(10, 50, 0)))->solve();
        $this->assertSame(SolverResult::BUDGET_EXHAUSTED, $r->status);
        $this->assertStringContainsString('node limit', $r->budgetReason);
        $this->assertNotEmpty($r->unplaced, 'best partial result lists the unplaced sessions');
        $this->assertLessThanOrEqual(50 + 1, $r->nodes);

        $t = (new Solver($p, new SolverOptions(0.05, PHP_INT_MAX, 0)))->solve();
        $this->assertContains($t->status, [SolverResult::BUDGET_EXHAUSTED, SolverResult::SOLVED]);
        $this->assertNotSame(SolverResult::INFEASIBLE, $t->status);
    }

    public function testCancellation(): void
    {
        $p = (new DatasetGenerator(3))->generate(DatasetGenerator::SIZES['large']);
        $polls = 0;
        $r = (new Solver($p, new SolverOptions(30, PHP_INT_MAX, 0, 1_500_000, function () use (&$polls) {
            return ++$polls >= 2;
        })))->solve();
        $this->assertSame(SolverResult::CANCELLED, $r->status);
        $this->assertSame(2, $polls);
        $this->assertLessThanOrEqual(512, $r->nodes);
    }

    public function testDeterministicAndGeneratedDatasetsValidate(): void
    {
        $p = (new DatasetGenerator(13))->generate(DatasetGenerator::SIZES['medium']);
        // Search (incl. restarts) is deterministic; the time-bounded improvement phase is disabled here.
        $a = $this->solve($p, new SolverOptions(20, 1_000_000, 0));
        $b = $this->solve($p, new SolverOptions(20, 1_000_000, 0));
        $this->assertSame(SolverResult::SOLVED, $a->status);
        $this->assertCount($p->requiredSessionCount(), $a->placements);
        $this->assertEquals(array_map(fn($x) => (array) $x, $a->placements), array_map(fn($x) => (array) $x, $b->placements));
    }

    public function testLocalSearchNeverWorsensPenalty(): void
    {
        $p = (new DatasetGenerator(5))->generate(DatasetGenerator::SIZES['small']);
        $r = $this->solve($p, new SolverOptions(10, 1_000_000, 1.0));
        $this->assertSame(SolverResult::SOLVED, $r->status);
        $this->assertLessThanOrEqual($r->improvement['penalty_before'], $r->improvement['penalty_after']);
    }

    public function testUnplacedDiagnosticsNameTheBlockingLecturer(): void
    {
        // Lecturer 1 teaches 3 one-hour courses but only 2 hours exist: proven infeasible.
        $p = ProblemBuilder::make()->days('Mon')->window(480, 600, 60)->hall(1, 100)->hall(2, 100)->hall(3, 100)
            ->req(1, [1], [1])->req(2, [1], [2])->req(3, [1], [3])->build();
        $r = $this->solve($p);
        $this->assertSame(SolverResult::INFEASIBLE, $r->status);
        // Forward checking refuses the 2nd placement already (it would leave the 3rd course without
        // any slot), so the best partial assignment holds one course and lists the other two.
        $this->assertNotEmpty($r->unplaced);
        $this->assertCount(3, array_merge($r->placements, $r->unplaced));
        foreach ($r->unplaced as $u) {
            $this->assertArrayHasKey('lecturer_busy', $u['blocked_by']);
            $this->assertSame(['L1'], $u['blocking_resources']['lecturer']);
        }
    }
}
