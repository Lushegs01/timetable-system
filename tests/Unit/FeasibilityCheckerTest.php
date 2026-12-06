<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Scheduling\FeasibilityChecker;
use App\Scheduling\Problem;
use App\Scheduling\TermConfig;
use PHPUnit\Framework\TestCase;
use Tests\Support\ProblemBuilder;

/** Test J: obviously impossible inputs are rejected before any search. */
final class FeasibilityCheckerTest extends TestCase
{
    private function codes(Problem $p): array
    {
        return array_values(array_unique(array_map(fn($d) => $d->code, (new FeasibilityChecker())->check($p))));
    }

    public function testFeasibleInputHasNoErrors(): void
    {
        $this->assertSame([], $this->codes(ProblemBuilder::make()->hall(1, 100)->req(1, [1], [1], 2)->build()));
    }

    public function testOriginalSettingsInconsistencyIsDetected(): void
    {
        // The old UI allowed 5 sessions/week x 4h, but settings had 3 days x 3 hourly slots.
        $p = ProblemBuilder::make()->days('Mon', 'Tue', 'Wed')->window(480, 660, 60)->hall(1, 100)
            ->req(1, [1], [1], 5, 240)->build();
        $codes = $this->codes($p);
        $this->assertContains('DURATION_EXCEEDS_DAY', $codes);
        $this->assertContains('TOO_MANY_SESSIONS_FOR_DAILY_LIMIT', $codes);
        $this->assertContains('LECTURER_OVERLOADED', $codes); // 20h requested, 9h available
    }

    public function testCapacityExhaustion(): void
    {
        // 3 days x 3h = 9 hall-hours but 10 one-hour sessions need the single big hall.
        $b = ProblemBuilder::make()->days('Mon', 'Tue', 'Wed')->window(480, 660, 60)->maxPerDay(0)->hall(1, 200)->hall(2, 20);
        for ($i = 1; $i <= 10; $i++) {
            $b->cohort($i, 100)->req($i, [$i], [$i]);
        }
        $this->assertSame(['HALL_CAPACITY_EXHAUSTED'], $this->codes($b->build()));
    }

    public function testResourceOverload(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 600, 60)->maxPerDay(0)->hall(1, 100)->hall(2, 100)->hall(3, 100)
            ->req(1, [1], [1])->req(2, [1], [2])->req(3, [1], [3])->build();
        $this->assertSame(['LECTURER_OVERLOADED'], $this->codes($p));

        $q = ProblemBuilder::make()->days('Mon')->window(480, 600, 60)->maxPerDay(0)->hall(1, 100)->hall(2, 100)
            ->req(1, [1], [5])->req(2, [2], [5])->req(3, [3], [5])->build();
        $this->assertSame(['COHORT_OVERLOADED'], $this->codes($q));
    }

    public function testNoSuitableHall(): void
    {
        $this->assertSame(['NO_HALL_LARGE_ENOUGH'], $this->codes(ProblemBuilder::make()->hall(1, 50)->cohort(1, 80)->req(1, [1], [1])->build()));
        $this->assertSame(['NO_HALL_OF_REQUIRED_TYPE'], $this->codes(ProblemBuilder::make()->hall(1, 200)->req(1, [1], [1], 1, 60, 'laboratory', 'laboratory')->build()));
        $this->assertSame(['NO_HALLS'], $this->codes(ProblemBuilder::make()->hall(1, 200, 'lecture_hall', null, false)->req(1, [1], [1])->build()));
    }

    public function testAvailabilityLeavesNoSlot(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 600, 60)->hall(1, 100)->req(1, [1], [1], 1, 60)
            ->block('lecturer', 1, 'Mon', 480, 540)->block('cohort', 1, 'Mon', 540, 600)->build();
        $this->assertContains('NO_AVAILABLE_SLOT', $this->codes($p));
    }

    public function testMissingAssignmentsAndConfig(): void
    {
        $this->assertEqualsCanonicalizing(['NO_LECTURER', 'NO_COHORT'], $this->codes(ProblemBuilder::make()->hall(1, 100)->req(1, [], [])->build()));
        $this->assertSame(['NOTHING_TO_SCHEDULE'], $this->codes(ProblemBuilder::make()->hall(1, 100)->build()));
        $bad = new Problem(1, new TermConfig([], 600, 500, 7), [], [], [], []);
        $this->assertSame(['INVALID_TERM_CONFIGURATION'], $this->codes($bad));
        $this->assertNotEmpty((new TermConfig(['Mon'], 0, 1440, 5))->errors(), 'too many slots per day');
        $this->assertSame([], (new TermConfig(['Mon'], 480, 1080, 15))->errors());
    }

    public function testAvailableMinutesMergesOverlappingBlocks(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 720, 60)->break(600, 660)
            ->block('lecturer', 1, 'Mon', 470, 540)->block('lecturer', 1, 'Mon', 500, 630)->build();
        // window 240 - [480,660) merged 180 = 60
        $this->assertSame(60, (new FeasibilityChecker())->availableMinutes($p, 'lecturer', 1));
    }
}
