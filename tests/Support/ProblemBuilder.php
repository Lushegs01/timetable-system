<?php
declare(strict_types=1);

namespace Tests\Support;

use App\Scheduling\AvailabilityBlock;
use App\Scheduling\Hall;
use App\Scheduling\Problem;
use App\Scheduling\Requirement;
use App\Scheduling\TermConfig;

/** Fluent builder for deterministic in-memory scheduling fixtures. */
final class ProblemBuilder
{
    private array $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri'];
    private int $start = 480;
    private int $end = 1020;
    private int $slot = 30;
    private ?int $breakStart = null;
    private ?int $breakEnd = null;
    private int $maxPerDay = 1;
    private ?int $prefStart = null;
    private ?int $prefEnd = null;
    private array $halls = [];
    private array $lecturers = [];
    private array $cohorts = [];
    private array $reqs = [];
    private array $blocks = [];
    private int $termId = 1;

    public static function make(): self
    {
        return new self();
    }

    public function term(int $id): self { $this->termId = $id; return $this; }
    public function days(string ...$d): self { $this->days = $d; return $this; }
    public function window(int $startMin, int $endMin, int $slot = 30): self { $this->start = $startMin; $this->end = $endMin; $this->slot = $slot; return $this; }
    public function break(int $s, int $e): self { $this->breakStart = $s; $this->breakEnd = $e; return $this; }
    public function maxPerDay(int $n): self { $this->maxPerDay = $n; return $this; }
    public function preferred(int $s, int $e): self { $this->prefStart = $s; $this->prefEnd = $e; return $this; }

    public function hall(int $id, int $capacity, string $type = 'lecture_hall', ?string $campus = null, bool $active = true): self
    {
        $this->halls[$id] = new Hall($id, "H$id", $capacity, $type, $campus, $active);
        return $this;
    }

    public function lecturer(int $id): self { $this->lecturers[$id] = "L$id"; return $this; }
    public function cohort(int $id, int $size): self { $this->cohorts[$id] = ['name' => "C$id", 'size' => $size]; return $this; }

    /** @param list<int> $lecturers @param list<int> $cohorts */
    public function req(int $id, array $lecturers, array $cohorts, int $sessions = 1, int $duration = 60, string $type = 'lecture', ?string $roomType = null, ?int $offering = null): self
    {
        foreach ($lecturers as $l) {
            $this->lecturers[$l] ??= "L$l";
        }
        $att = 0;
        foreach ($cohorts as $c) {
            $this->cohorts[$c] ??= ['name' => "C$c", 'size' => 30];
            $att += $this->cohorts[$c]['size'];
        }
        $this->reqs[$id] = [$lecturers, $cohorts, $sessions, $duration, $type, $roomType, $offering ?? $id];
        return $this;
    }

    public function block(string $type, int $id, string $day, int $s, int $e, string $kind = AvailabilityBlock::UNAVAILABLE): self
    {
        $this->blocks[] = new AvailabilityBlock($type, $id, $day, $s, $e, $kind);
        return $this;
    }

    public function build(): Problem
    {
        $reqs = [];
        foreach ($this->reqs as $id => [$l, $c, $n, $d, $t, $rt, $off]) {
            $att = array_sum(array_map(fn($x) => $this->cohorts[$x]['size'], $c));
            $reqs[$id] = new Requirement($id, $off, $off, "C$off", "Course $off", $t, $n, $d, $rt, $l, $c, $att);
        }
        $cfg = new TermConfig($this->days, $this->start, $this->end, $this->slot, $this->breakStart, $this->breakEnd,
            $this->maxPerDay, 180, $this->prefStart, $this->prefEnd);
        return new Problem($this->termId, $cfg, $this->halls, $this->lecturers, $this->cohorts, $reqs, $this->blocks);
    }
}
