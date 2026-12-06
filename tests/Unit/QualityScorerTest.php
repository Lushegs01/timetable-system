<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Scheduling\Placement;
use App\Scheduling\QualityScorer;
use PHPUnit\Framework\TestCase;
use Tests\Support\ProblemBuilder;

final class QualityScorerTest extends TestCase
{
    public function testComponentsAreComputedExactly(): void
    {
        $p = ProblemBuilder::make()->days('Mon', 'Tue')->window(480, 1080, 30)->break(720, 780)->preferred(540, 1020)
            ->hall(1, 100, 'lecture_hall', 'A')->hall(2, 50, 'lecture_hall', 'B')
            ->cohort(1, 50)->req(1, [1], [1])->req(2, [1], [1])->req(3, [1], [1])
            ->block('lecturer', 1, 'Mon', 900, 960, 'avoid')->build();
        $s = (new QualityScorer($p))->score([
            new Placement(1, 0, 'Mon', 480, 540, 1),  // 08:00 outside preferred (1h), half-empty hall A
            new Placement(2, 0, 'Mon', 660, 840, 2),  // hmm: 3h block 11:00-14:00 is not valid hard-wise but scoring is independent
            new Placement(3, 0, 'Mon', 900, 960, 2),  // avoid window 1h, campus B
        ]);
        $b = $s['breakdown'];
        $this->assertEqualsWithDelta(1.0, $b['outside_preferred']['raw'], 1e-9);
        $this->assertEqualsWithDelta(1.0, $b['avoid_windows']['raw'], 1e-9);
        $this->assertEqualsWithDelta(0.5, $b['unused_seats']['raw'], 1e-9);
        // gaps: 09:00-11:00 = 2h, 14:00-15:00 = 1h (break 12-13 lies inside a session, not a gap) -> 3h for lecturer and cohort
        $this->assertEqualsWithDelta(3.0, $b['lecturer_gaps']['raw'], 1e-9);
        $this->assertEqualsWithDelta(3.0, $b['cohort_gaps']['raw'], 1e-9);
        // campus A -> B once, for lecturer and for cohort
        $this->assertEqualsWithDelta(2.0, $b['campus_changes']['raw'], 1e-9);
        // cohort: Mon 5h, Tue 0h, mean 2.5 -> |2.5|+|2.5| = 5h
        $this->assertEqualsWithDelta(5.0, $b['cohort_daily_imbalance']['raw'], 1e-9);
        $this->assertEqualsWithDelta(0.0, $b['excess_consecutive']['raw'], 1e-9);
        $expected = 3 * 1.0 + 3 * 1.5 + 5 * 0.5 + 1 * 3.0 + 1 * 1.0 + 0.5 * 1.0 + 2 * 2.0;
        $this->assertEqualsWithDelta($expected, $s['penalty'], 0.01);
    }

    public function testBreakIsNotCountedAsGapAndConsecutiveLimit(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 1080, 30)->break(720, 780)->hall(1, 30)->build();
        $sc = new QualityScorer($p);
        $raw = $sc->resourceRaw([['Mon', 600, 720, null], ['Mon', 780, 840, null]], true);
        $this->assertEqualsWithDelta(0.0, $raw['lecturer_gaps'], 1e-9);
        $raw = $sc->resourceRaw([['Mon', 480, 600, null], ['Mon', 600, 720, null]], true); // 4h back-to-back, limit 3h
        $this->assertEqualsWithDelta(1.0, $raw['excess_consecutive'], 1e-9);
    }
}
