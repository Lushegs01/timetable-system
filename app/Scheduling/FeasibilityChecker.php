<?php
declare(strict_types=1);

namespace App\Scheduling;

/**
 * Cheap necessary-condition checks run before the search. Every ERROR returned
 * here is a proof that no timetable satisfying the hard constraints exists, so
 * the expensive search is skipped and the administrator gets a precise reason.
 * (Passing these checks does NOT prove a timetable exists.)
 */
final class FeasibilityChecker
{
    /** @return list<Diagnostic> */
    public function check(Problem $p): array
    {
        $out = [];
        $cfg = $p->config;
        foreach ($cfg->errors() as $msg) {
            $out[] = new Diagnostic(Diagnostic::ERROR, 'INVALID_TERM_CONFIGURATION', $msg);
        }
        if ($out) {
            return $out; // nothing else is meaningful with a broken calendar
        }
        if (!$p->requirements) {
            return [new Diagnostic(Diagnostic::ERROR, 'NOTHING_TO_SCHEDULE',
                'This term has no course offerings with session requirements. Add offerings before generating.')];
        }
        $activeHalls = array_filter($p->halls, static fn(Hall $h) => $h->active);
        if (!$activeHalls) {
            return [new Diagnostic(Diagnostic::ERROR, 'NO_HALLS', 'There are no active lecture halls.')];
        }

        $days = $cfg->days;
        $perOffering = [];
        foreach ($p->requirements as $r) {
            $who = ['course' => $r->courseCode, 'session_type' => $r->sessionType, 'requirement_id' => $r->id];
            if (!$r->lecturerIds) {
                $out[] = new Diagnostic(Diagnostic::ERROR, 'NO_LECTURER', "{$r->label()} has no lecturer assigned.", $who);
            }
            foreach ($r->lecturerIds as $l) {
                if (!isset($p->lecturers[$l])) {
                    $out[] = new Diagnostic(Diagnostic::ERROR, 'UNKNOWN_LECTURER', "{$r->label()} refers to a lecturer that no longer exists.", $who + ['lecturer_id' => $l]);
                }
            }
            if (!$r->cohortIds) {
                $out[] = new Diagnostic(Diagnostic::ERROR, 'NO_COHORT', "{$r->label()} has no student cohort assigned.", $who);
            }
            $perOffering[$r->offeringId]['code'] = $r->courseCode;
            $perOffering[$r->offeringId]['n'] = ($perOffering[$r->offeringId]['n'] ?? 0) + $r->sessionsPerWeek;
            if ($r->durationMinutes > $cfg->longestStretch()) {
                $out[] = new Diagnostic(Diagnostic::ERROR, 'DURATION_EXCEEDS_DAY', sprintf(
                    '%s lasts %d minutes but the longest uninterrupted teaching period is %d minutes.',
                    $r->label(), $r->durationMinutes, $cfg->longestStretch()), $who);
                continue;
            }

            $halls = $this->suitableHalls($p, $r);
            if (!$halls) {
                $bigger = array_filter($activeHalls, static fn(Hall $h) => $h->capacity >= $r->attendance);
                $out[] = $r->roomType !== null && $bigger
                    ? new Diagnostic(Diagnostic::ERROR, 'NO_HALL_OF_REQUIRED_TYPE', sprintf(
                        '%s needs a %s for %d students, but no active room of that type is large enough.',
                        $r->label(), str_replace('_', ' ', $r->roomType), $r->attendance), $who + ['attendance' => $r->attendance, 'room_type' => $r->roomType])
                    : new Diagnostic(Diagnostic::ERROR, 'NO_HALL_LARGE_ENOUGH', sprintf(
                        '%s has %d students but the largest suitable active hall seats %d.',
                        $r->label(), $r->attendance, max(array_map(static fn(Hall $h) => $h->capacity, $activeHalls))),
                        $who + ['attendance' => $r->attendance]);
                continue;
            }
            if (!$this->hasAnyStaticSlot($p, $r, $halls)) {
                $out[] = new Diagnostic(Diagnostic::ERROR, 'NO_AVAILABLE_SLOT', sprintf(
                    '%s cannot be placed anywhere: every start time is blocked by the teaching window, the break, or the availability of its lecturer(s), cohort(s) or suitable halls.',
                    $r->label()), $who + ['lecturer_ids' => $r->lecturerIds, 'cohort_ids' => $r->cohortIds]);
            }
        }

        if ($cfg->maxCourseSessionsPerDay > 0) {
            $cap = count($days) * $cfg->maxCourseSessionsPerDay;
            foreach ($perOffering as $oid => $o) {
                if ($o['n'] > $cap) {
                    $out[] = new Diagnostic(Diagnostic::ERROR, 'TOO_MANY_SESSIONS_FOR_DAILY_LIMIT', sprintf(
                        '%s needs %d sessions a week, but with %d teaching day(s) and at most %d session(s) of a course per day only %d fit.',
                        $o['code'], $o['n'], count($days), $cfg->maxCourseSessionsPerDay, $cap), ['course' => $o['code'], 'offering_id' => $oid]);
                }
            }
        }

        // Weekly load of each lecturer and cohort vs. the minutes they are available.
        foreach (['lecturer' => 'lecturerIds', 'cohort' => 'cohortIds'] as $type => $prop) {
            $demand = [];
            foreach ($p->requirements as $r) {
                foreach ($r->{$prop} as $id) {
                    $demand[$id] = ($demand[$id] ?? 0) + $r->sessionsPerWeek * $r->durationMinutes;
                }
            }
            foreach ($demand as $id => $minutes) {
                $supply = $this->availableMinutes($p, $type, $id);
                if ($minutes > $supply) {
                    $name = $type === 'lecturer' ? ($p->lecturers[$id] ?? "#$id") : ($p->cohorts[$id]['name'] ?? "#$id");
                    $out[] = new Diagnostic(Diagnostic::ERROR, strtoupper($type) . '_OVERLOADED', sprintf(
                        '%s %s needs %s of teaching per week but is only available for %s within the teaching window.',
                        ucfirst($type), $name, self::hours($minutes), self::hours($supply)), [$type . '_id' => $id]);
                }
            }
        }

        // Hall-time capacity (Hall's condition on aggregated minutes): any group of
        // requirements must fit into the total time of the halls able to host them.
        $suitable = [];
        foreach ($p->requirements as $r) {
            $ids = array_map(static fn(Hall $h) => $h->id, $this->suitableHalls($p, $r));
            if ($ids) {
                sort($ids);
                $suitable[$r->id] = $ids;
            }
        }
        $hallSupply = [];
        foreach ($activeHalls as $h) {
            $hallSupply[$h->id] = $this->availableMinutes($p, 'hall', $h->id);
        }
        $checked = [];
        foreach ($suitable as $set) {
            $key = implode(',', $set);
            if (isset($checked[$key])) {
                continue;
            }
            $checked[$key] = true;
            $setLookup = array_flip($set);
            $demand = 0;
            $courses = [];
            foreach ($suitable as $rid => $other) {
                $inside = true;
                foreach ($other as $hid) {
                    if (!isset($setLookup[$hid])) {
                        $inside = false;
                        break;
                    }
                }
                if ($inside) {
                    $r = $p->requirements[$rid];
                    $demand += $r->sessionsPerWeek * $r->durationMinutes;
                    $courses[] = $r->courseCode;
                }
            }
            $supply = array_sum(array_map(static fn($hid) => $hallSupply[$hid], $set));
            if ($demand > $supply) {
                $names = array_map(static fn($hid) => $p->halls[$hid]->name, $set);
                $out[] = new Diagnostic(Diagnostic::ERROR, 'HALL_CAPACITY_EXHAUSTED', sprintf(
                    'Sessions of %s need %s per week in halls large/equipped enough (%s), which offer only %s.',
                    implode(', ', array_slice(array_unique($courses), 0, 8)) . (count(array_unique($courses)) > 8 ? ', ...' : ''),
                    self::hours($demand), implode(', ', $names), self::hours($supply)), ['hall_ids' => $set, 'courses' => array_values(array_unique($courses))]);
            }
        }
        return $out;
    }

    /** @return list<Hall> */
    public function suitableHalls(Problem $p, Requirement $r): array
    {
        $out = [];
        foreach ($p->halls as $h) {
            if ($h->active && $h->capacity >= $r->attendance && ($r->roomType === null || $r->roomType === $h->roomType)) {
                $out[] = $h;
            }
        }
        return $out;
    }

    /** @param list<Hall> $halls */
    private function hasAnyStaticSlot(Problem $p, Requirement $r, array $halls): bool
    {
        $cfg = $p->config;
        $blocks = [];
        foreach ($r->lecturerIds as $id) {
            array_push($blocks, ...$p->blocksFor('lecturer', $id, AvailabilityBlock::UNAVAILABLE));
        }
        foreach ($r->cohortIds as $id) {
            array_push($blocks, ...$p->blocksFor('cohort', $id, AvailabilityBlock::UNAVAILABLE));
        }
        foreach ($cfg->days as $day) {
            for ($s = $cfg->dayStart; $s + $r->durationMinutes <= $cfg->dayEnd; $s += $cfg->slotMinutes) {
                $e = $s + $r->durationMinutes;
                if (!$cfg->fitsWindow($s, $e)) {
                    continue;
                }
                foreach ($blocks as $b) {
                    if ($b->overlaps($day, $s, $e)) {
                        continue 2;
                    }
                }
                foreach ($halls as $h) {
                    $free = true;
                    foreach ($p->blocksFor('hall', $h->id, AvailabilityBlock::UNAVAILABLE) as $b) {
                        if ($b->overlaps($day, $s, $e)) {
                            $free = false;
                            break;
                        }
                    }
                    if ($free) {
                        return true;
                    }
                }
            }
        }
        return false;
    }

    /** Minutes per week a resource can be used: teaching window minus break minus unavailability (merged). */
    public function availableMinutes(Problem $p, string $type, int $id): int
    {
        $cfg = $p->config;
        $total = 0;
        foreach ($cfg->days as $day) {
            $blocked = [];
            if ($cfg->breakStart !== null) {
                $blocked[] = [$cfg->breakStart, $cfg->breakEnd];
            }
            foreach ($p->blocksFor($type, $id, AvailabilityBlock::UNAVAILABLE) as $b) {
                if ($b->day === $day) {
                    $blocked[] = [$b->start, $b->end];
                }
            }
            $free = $cfg->dayEnd - $cfg->dayStart;
            usort($blocked, static fn($a, $b) => $a[0] <=> $b[0]);
            $curS = null;
            $curE = null;
            $covered = 0;
            foreach ($blocked as [$s, $e]) {
                $s = max($s, $cfg->dayStart);
                $e = min($e, $cfg->dayEnd);
                if ($e <= $s) {
                    continue;
                }
                if ($curE === null || $s > $curE) {
                    if ($curE !== null) {
                        $covered += $curE - $curS;
                    }
                    [$curS, $curE] = [$s, $e];
                } else {
                    $curE = max($curE, $e);
                }
            }
            if ($curE !== null) {
                $covered += $curE - $curS;
            }
            $total += max(0, $free - $covered);
        }
        return $total;
    }

    private static function hours(int $minutes): string
    {
        $h = intdiv($minutes, 60);
        $m = $minutes % 60;
        return $m ? sprintf('%dh %02dm', $h, $m) : $h . 'h';
    }
}
