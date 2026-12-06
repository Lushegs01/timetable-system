<?php
declare(strict_types=1);

namespace App\Scheduling;

/**
 * Institutional scheduling rules for one academic term. All times are minutes
 * since midnight; intervals are half-open [start, end) so back-to-back sessions
 * (one ending 10:00, the next starting 10:00) do not overlap.
 */
final class TermConfig
{
    public const MAX_SLOTS_PER_DAY = 62; // solver occupancy uses one 64-bit integer per resource-day

    public const DEFAULT_WEIGHTS = [
        'lecturer_gaps'        => 1.0,  // per idle hour between a lecturer's sessions on a day
        'cohort_gaps'          => 1.5,  // per idle hour between a cohort's sessions on a day
        'excess_consecutive'   => 2.0,  // per hour a lecturer teaches beyond max_consecutive_minutes without a break
        'cohort_daily_imbalance' => 0.5, // per hour of deviation from the cohort's mean daily load
        'avoid_windows'        => 3.0,  // per hour overlapping an "avoid" (preference) window
        'outside_preferred'    => 1.0,  // per hour outside the preferred teaching period
        'unused_seats'         => 1.0,  // per session, fraction of the hall left empty
        'campus_changes'       => 2.0,  // per back-to-back move between campuses (lecturer or cohort)
    ];

    /**
     * @param list<string> $days
     * @param array<string,float> $weights
     */
    public function __construct(
        public readonly array $days,
        public readonly int $dayStart,
        public readonly int $dayEnd,
        public readonly int $slotMinutes,
        public readonly ?int $breakStart = null,
        public readonly ?int $breakEnd = null,
        public readonly int $maxCourseSessionsPerDay = 1,
        public readonly int $maxConsecutiveMinutes = 180,
        public readonly ?int $preferredStart = null,
        public readonly ?int $preferredEnd = null,
        public readonly array $weights = self::DEFAULT_WEIGHTS,
    ) {
    }

    public function slotsPerDay(): int
    {
        return intdiv(max(0, $this->dayEnd - $this->dayStart), max(1, $this->slotMinutes));
    }

    public function weight(string $key): float
    {
        return (float) ($this->weights[$key] ?? self::DEFAULT_WEIGHTS[$key] ?? 0.0);
    }

    /** @return list<string> configuration errors */
    public function errors(): array
    {
        $e = [];
        if (!$this->days) {
            $e[] = 'No teaching days are configured.';
        }
        foreach ($this->days as $d) {
            if (!Days::isValid($d)) {
                $e[] = "Unknown teaching day '$d'.";
            }
        }
        if ($this->dayStart < 0 || $this->dayEnd > 1440 || $this->dayEnd <= $this->dayStart) {
            $e[] = 'The teaching day must end after it starts (between 00:00 and 24:00).';
        }
        if (!in_array($this->slotMinutes, [5, 10, 15, 20, 30, 45, 60], true)) {
            $e[] = 'Slot granularity must be 5, 10, 15, 20, 30, 45 or 60 minutes.';
        } elseif ($this->slotsPerDay() > self::MAX_SLOTS_PER_DAY) {
            $e[] = sprintf('The teaching day has %d slots of %d minutes; at most %d are supported. Use a coarser slot size or a shorter day.',
                $this->slotsPerDay(), $this->slotMinutes, self::MAX_SLOTS_PER_DAY);
        } elseif ($this->slotsPerDay() < 1) {
            $e[] = 'The teaching day is shorter than one slot.';
        }
        if (($this->breakStart === null) !== ($this->breakEnd === null)) {
            $e[] = 'A break needs both a start and an end time.';
        } elseif ($this->breakStart !== null && ($this->breakEnd <= $this->breakStart)) {
            $e[] = 'The break must end after it starts.';
        }
        if ($this->maxCourseSessionsPerDay < 0) {
            $e[] = 'Maximum sessions per course per day cannot be negative.';
        }
        if ($this->maxConsecutiveMinutes <= 0) {
            $e[] = 'Maximum consecutive teaching time must be positive.';
        }
        return $e;
    }

    /** True when [start,end) lies inside the teaching window and does not overlap the break. */
    public function fitsWindow(int $start, int $end): bool
    {
        if ($start < $this->dayStart || $end > $this->dayEnd || $end <= $start) {
            return false;
        }
        if ($this->breakStart !== null && $start < $this->breakEnd && $this->breakStart < $end) {
            return false;
        }
        return true;
    }

    /** Longest contiguous teachable stretch in minutes (accounts for the break). */
    public function longestStretch(): int
    {
        if ($this->breakStart === null || $this->breakEnd <= $this->dayStart || $this->breakStart >= $this->dayEnd) {
            return $this->dayEnd - $this->dayStart;
        }
        return max(max(0, $this->breakStart - $this->dayStart), max(0, $this->dayEnd - $this->breakEnd));
    }

    /** Teachable minutes per day (window minus break). */
    public function teachableMinutesPerDay(): int
    {
        $total = $this->dayEnd - $this->dayStart;
        if ($this->breakStart !== null) {
            $total -= max(0, min($this->breakEnd, $this->dayEnd) - max($this->breakStart, $this->dayStart));
        }
        return $total;
    }

    public function toArray(): array
    {
        return [
            'days' => $this->days, 'day_start' => $this->dayStart, 'day_end' => $this->dayEnd,
            'slot_minutes' => $this->slotMinutes, 'break_start' => $this->breakStart, 'break_end' => $this->breakEnd,
            'max_course_sessions_per_day' => $this->maxCourseSessionsPerDay,
            'max_consecutive_minutes' => $this->maxConsecutiveMinutes,
            'preferred_start' => $this->preferredStart, 'preferred_end' => $this->preferredEnd,
            'weights' => $this->weights,
        ];
    }
}
