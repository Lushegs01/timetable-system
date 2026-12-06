<?php
declare(strict_types=1);

namespace App\Services;

/**
 * Lays timetable entries out as an HTML-table grid without inline styles (the CSP
 * forbids them): one row per time slot, one or more "lanes" per day so sessions that
 * overlap in time (different halls/cohorts) sit side by side instead of hiding each
 * other. Lanes are assigned greedily by start time, which is optimal for intervals.
 */
final class TimetableGrid
{
    /** @var list<int> slot start minutes */
    public array $rows = [];
    /** @var array<string,int> day => lane count */
    public array $lanes = [];
    /** @var array<string,array<int,array<int,array{entry:array,span:int}|'covered'>>> day => lane => rowIdx => cell */
    public array $cells = [];

    /** @param list<string> $days */
    public function __construct(array $entries, array $days, int $dayStart, int $dayEnd, int $slot)
    {
        // Extend the window if (stale) entries fall outside the configured day.
        foreach ($entries as $e) {
            $dayStart = min($dayStart, (int) $e['start_minute']);
            $dayEnd = max($dayEnd, (int) $e['end_minute']);
        }
        // Display rows as coarse as possible while every session still starts on a row
        // boundary: gcd of 60 and all start offsets, never finer than the term's grid.
        $step = 60;
        foreach ($entries as $e) {
            $step = self::gcd($step, (int) $e['start_minute'] - $dayStart);
        }
        $slot = max(5, min(60, $slot), $step);
        $this->step = $slot;
        for ($m = $dayStart; $m < $dayEnd; $m += $slot) {
            $this->rows[] = $m;
        }
        $byDay = array_fill_keys($days, []);
        foreach ($entries as $e) {
            if (isset($byDay[$e['day']])) {
                $byDay[$e['day']][] = $e;
            }
        }
        foreach ($byDay as $day => $list) {
            usort($list, static fn($a, $b) => [$a['start_minute'], $a['end_minute']] <=> [$b['start_minute'], $b['end_minute']]);
            $laneEnds = [];
            $this->cells[$day] = [];
            foreach ($list as $e) {
                $first = intdiv((int) $e['start_minute'] - $dayStart, $slot);
                $span = max(1, (int) ceil(((int) $e['end_minute'] - $dayStart) / $slot) - $first);
                $lane = null;
                foreach ($laneEnds as $i => $endRow) {
                    if ($endRow <= $first) {
                        $lane = $i;
                        break;
                    }
                }
                $lane ??= count($laneEnds);
                $laneEnds[$lane] = $first + $span;
                $this->cells[$day][$lane][$first] = ['entry' => $e, 'span' => $span];
                for ($r = $first + 1; $r < $first + $span; $r++) {
                    $this->cells[$day][$lane][$r] = 'covered';
                }
            }
            $this->lanes[$day] = max(1, count($laneEnds));
        }
    }

    public int $step = 60;
    /** Row containing the current time (today's column only), and its quarter offset 0-3. */
    public ?int $nowRow = null;
    public int $nowQuarter = 0;
    public ?int $nowMinute = null;

    public function markNow(?int $minute): void
    {
        $this->nowRow = null;
        $this->nowMinute = $minute;
        if ($minute === null || !$this->rows || $minute < $this->rows[0] || $minute >= end($this->rows) + $this->step) {
            return;
        }
        $this->nowRow = intdiv($minute - $this->rows[0], $this->step);
        $this->nowQuarter = min(3, intdiv(($minute - $this->rows[$this->nowRow]) * 4, $this->step));
    }

    private static function gcd(int $a, int $b): int
    {
        $a = abs($a);
        $b = abs($b);
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }
        return $a;
    }

    /** Stable palette class per course, so a course keeps its colour across views. */
    public static function colorClass(array $entry): string
    {
        return 'c' . (((int) ($entry['course_id'] ?? 0) ?: crc32((string) $entry['course_code'])) % 10);
    }
}
