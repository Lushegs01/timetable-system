<?php
declare(strict_types=1);

namespace App\Scheduling;

/**
 * Deterministic synthetic datasets for benchmarking and load tests. Uses its own
 * LCG so results are identical across PHP versions and machines.
 */
final class DatasetGenerator
{
    private int $state;

    public function __construct(int $seed = 42)
    {
        $this->state = $seed;
    }

    private function rand(int $min, int $max): int
    {
        $this->state = ($this->state * 1103515245 + 12345) & 0x7fffffff;
        return $min + ($this->state % ($max - $min + 1));
    }

    /**
     * @param array{departments:int,cohorts_per_dept:int,courses_per_cohort:int,lecturers_per_dept:int,halls:int,labs:int} $size
     */
    public function generate(array $size, ?TermConfig $cfg = null): Problem
    {
        $cfg ??= new TermConfig(['Mon', 'Tue', 'Wed', 'Thu', 'Fri'], 480, 1080, 30, 780, 840, 1, 180, 540, 1020);
        $halls = [];
        $hid = 1;
        for ($i = 0; $i < $size['halls']; $i++, $hid++) {
            $halls[$hid] = new Hall($hid, "Hall $hid", [40, 60, 80, 120, 150, 200, 300][$this->rand(0, 6)], 'lecture_hall', 'Campus ' . ($i % 2 ? 'B' : 'A'));
        }
        for ($i = 0; $i < $size['labs']; $i++, $hid++) {
            $halls[$hid] = new Hall($hid, "Lab $hid", [40, 60][$this->rand(0, 1)], 'laboratory', 'Campus A');
        }
        $lecturers = [];
        $cohorts = [];
        $reqs = [];
        $lid = 1;
        $cid = 1;
        $rid = 1;
        $oid = 1;
        for ($d = 0; $d < $size['departments']; $d++) {
            $deptLecturers = [];
            for ($i = 0; $i < $size['lecturers_per_dept']; $i++) {
                $lecturers[$lid] = "Lecturer $lid";
                $deptLecturers[] = $lid++;
            }
            for ($c = 0; $c < $size['cohorts_per_dept']; $c++) {
                $cohortId = $cid++;
                $cohorts[$cohortId] = ['name' => "D{$d}Y" . ($c + 1), 'size' => $this->rand(25, 140)];
                for ($k = 0; $k < $size['courses_per_cohort']; $k++) {
                    $lec = $deptLecturers[$this->rand(0, count($deptLecturers) - 1)];
                    $code = sprintf('D%dC%d%02d', $d, $c + 1, $k);
                    $att = $cohorts[$cohortId]['size'];
                    $dur = [60, 60, 90, 120][$this->rand(0, 3)];
                    $reqs[$rid] = new Requirement($rid, $oid, $oid, $code, $code, 'lecture', $this->rand(1, 2), $dur, null, [$lec], [$cohortId], $att);
                    $rid++;
                    if ($size['labs'] > 0 && $this->rand(0, 3) === 0 && $att <= 60) {
                        $reqs[$rid] = new Requirement($rid, $oid, $oid, $code, $code, 'laboratory', 1, 120, 'laboratory', [$lec], [$cohortId], $att);
                        $rid++;
                    }
                    $oid++;
                }
            }
        }
        return new Problem(1, $cfg, $halls, $lecturers, $cohorts, $reqs, []);
    }

    public const SIZES = [
        'small'  => ['departments' => 1, 'cohorts_per_dept' => 4, 'courses_per_cohort' => 5, 'lecturers_per_dept' => 6, 'halls' => 4, 'labs' => 1],
        'medium' => ['departments' => 4, 'cohorts_per_dept' => 4, 'courses_per_cohort' => 6, 'lecturers_per_dept' => 8, 'halls' => 12, 'labs' => 3],
        'large'  => ['departments' => 10, 'cohorts_per_dept' => 5, 'courses_per_cohort' => 7, 'lecturers_per_dept' => 10, 'halls' => 30, 'labs' => 8],
    ];
}
