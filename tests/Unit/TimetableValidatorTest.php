<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Scheduling\TimetableValidator;
use PHPUnit\Framework\TestCase;
use Tests\Support\Entries as E;
use Tests\Support\ProblemBuilder;

final class TimetableValidatorTest extends TestCase
{
    private function types(array $report): array
    {
        return array_values(array_unique(array_map(fn($v) => $v['type'], $report['hard_constraint_violations'])));
    }

    private function problem(): \App\Scheduling\Problem
    {
        return ProblemBuilder::make()->days('Mon', 'Tue')->window(480, 720, 30)->break(660, 690)
            ->hall(1, 100)->hall(2, 40, 'laboratory')->hall(3, 500, 'lecture_hall', null, false)
            ->cohort(1, 80)->cohort(2, 30)
            ->req(1, [1], [1], 1, 60)->req(2, [1], [2], 1, 90)->req(3, [2], [2], 1, 60, 'laboratory', 'laboratory')
            ->block('lecturer', 2, 'Tue', 480, 720)->block('cohort', 1, 'Mon', 600, 660, 'avoid')
            ->build();
    }

    public function testValidTimetablePasses(): void
    {
        $p = $this->problem();
        $r = (new TimetableValidator())->validate($p, [
            E::entry(1, 1, 0, 'Mon', 480, 540, 1, [1], [1], 80),
            E::entry(2, 2, 0, 'Mon', 540, 630, 1, [1], [2], 30),  // back-to-back with entry 1, same hall & lecturer
            E::entry(3, 3, 0, 'Mon', 540, 600, 2, [2], [2], 30) + [],
        ]);
        // cohort 2 attends entries 2 and 3 at overlapping times -> must be caught
        $this->assertFalse($r['valid']);
        $this->assertSame(['COHORT_CONFLICT'], $this->types($r));
        $c = $r['hard_constraint_violations'][0];
        $this->assertSame(2, $c['cohort_id']);
        $this->assertSame('09:00', $c['overlap_start']);
        $this->assertSame('10:00', $c['overlap_end']);

        $ok = (new TimetableValidator())->validate($p, [
            E::entry(1, 1, 0, 'Mon', 480, 540, 1, [1], [1], 80),
            E::entry(2, 2, 0, 'Mon', 540, 630, 1, [1], [2], 30),
            E::entry(3, 3, 0, 'Tue', 480, 540, 2, [2], [2], 30),
        ]);
        // lecturer 2 is unavailable all Tuesday
        $this->assertSame(['LECTURER_UNAVAILABLE'], $this->types($ok));

        $good = (new TimetableValidator())->validate($p, [
            E::entry(1, 1, 0, 'Mon', 480, 540, 1, [1], [1], 80),
            E::entry(2, 2, 0, 'Mon', 540, 630, 1, [1], [2], 30),
            E::entry(3, 3, 0, 'Mon', 630, 660, 2, [2], [2], 30) + ['end' => 690],
        ]);
        $this->assertFalse($good['valid'], '10:30-11:30 overlaps the 11:00 break and is 60 min');

        $good = (new TimetableValidator())->validate($p, [
            E::entry(1, 1, 0, 'Mon', 600, 660, 1, [1], [1], 80),
            E::entry(2, 2, 0, 'Mon', 480, 570, 1, [1], [2], 30),
            E::entry(3, 3, 0, 'Mon', 570, 630, 2, [2], [2], 30),
        ]);
        $this->assertTrue($good['valid'], json_encode($good['hard_constraint_violations']));
        $this->assertSame('PREFERENCE_NOT_MET', $good['warnings'][0]['type']);
        $this->assertSame(['required_sessions' => 3, 'scheduled_sessions' => 3, 'violations' => 0, 'warnings' => 1, 'violations_by_type' => []], $good['summary']);
    }

    public function testDetectsEveryHardViolationKind(): void
    {
        $p = $this->problem();
        $r = (new TimetableValidator())->validate($p, [
            E::entry(1, 1, 0, 'Wed', 480, 540, 1, [1], [1], 80),          // not a teaching day
            E::entry(2, 1, 0, 'Mon', 420, 480, 2, [1], [1], 80),          // before window, capacity 40 < 80, duplicate index, extra
            E::entry(3, 2, 0, 'Mon', 480, 540, 1, [9], [2], 30),          // 60 != 90, lecturer changed
            E::entry(4, 3, 0, 'Mon', 480, 540, 3, [2], [2], 30),          // inactive hall, room type, cohort 2 clash with 3
            E::entry(5, 99, 0, 'Mon', 600, 660, 1, [1], [1], 10),         // unknown requirement
            E::entry(6, 1, 1, 'Mon', 540, 600, 99, [1], [1], 80),         // missing hall
        ], 7);
        $types = $this->types($r);
        foreach (['TERM_MISMATCH', 'NOT_A_TEACHING_DAY', 'OUTSIDE_TEACHING_HOURS', 'CAPACITY_EXCEEDED', 'DURATION_MISMATCH',
                  'LECTURER_ASSIGNMENT_CHANGED', 'HALL_INACTIVE', 'ROOM_TYPE_MISMATCH', 'COHORT_CONFLICT', 'UNKNOWN_REQUIREMENT',
                  'HALL_MISSING', 'EXTRA_SESSIONS', 'DUPLICATE_ALLOCATION'] as $t) {
            $this->assertContains($t, $types, "expected $t");
        }
        $this->assertFalse($r['valid']);
    }

    public function testMissingSessionsAndDailyLimit(): void
    {
        $p = ProblemBuilder::make()->days('Mon', 'Tue')->hall(1, 100)->req(1, [1], [1], 3)->build();
        $r = (new TimetableValidator())->validate($p, [
            E::entry(1, 1, 0, 'Mon', 480, 540, 1, [1], [1], 30),
            E::entry(2, 1, 1, 'Mon', 600, 660, 1, [1], [1], 30),
        ]);
        $this->assertSame(['MISSING_SESSIONS', 'DAILY_COURSE_LIMIT_EXCEEDED'], $this->types($r));
    }

    public function testStaleCohortSizeIsCheckedAgainstCurrentData(): void
    {
        // Timetable generated when the cohort had 30 students; it now has 120 and the hall seats 100.
        $p = ProblemBuilder::make()->days('Mon')->hall(1, 100)->cohort(1, 120)->req(1, [1], [1])->build();
        $r = (new TimetableValidator())->validate($p, [E::entry(1, 1, 0, 'Mon', 480, 540, 1, [1], [1], 30)]);
        $this->assertSame(['CAPACITY_EXCEEDED'], $this->types($r));
        $this->assertSame('ATTENDANCE_CHANGED', $r['warnings'][0]['type']);
    }

    public function testOverlapMathIsHalfOpen(): void
    {
        $p = ProblemBuilder::make()->days('Mon')->window(480, 720, 15)->hall(1, 100)
            ->req(1, [1], [1], 1, 90)->req(2, [1], [2], 1, 60)->build();
        $v = new TimetableValidator();
        $this->assertTrue($v->validate($p, [E::entry(1, 1, 0, 'Mon', 480, 570, 1, [1], [1], 30), E::entry(2, 2, 0, 'Mon', 570, 630, 1, [1], [2], 30)])['valid']);
        $bad = $v->validate($p, [E::entry(1, 1, 0, 'Mon', 480, 570, 1, [1], [1], 30), E::entry(2, 2, 0, 'Mon', 555, 615, 1, [1], [2], 30)]);
        $this->assertSame(['LECTURER_CONFLICT', 'HALL_CONFLICT'], $this->types($bad));
        $this->assertSame('09:15', $bad['hard_constraint_violations'][0]['overlap_start']);
        $this->assertSame('09:30', $bad['hard_constraint_violations'][0]['overlap_end']);
    }
}
