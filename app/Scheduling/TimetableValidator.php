<?php
declare(strict_types=1);

namespace App\Scheduling;

/**
 * Independent verification of a timetable against the CURRENT scheduling input.
 *
 * It deliberately shares no logic with the solver: it works on plain entries
 * (as persisted, including their snapshot of lecturers/cohorts/attendance),
 * uses real minute intervals rather than the solver's slot grid, and re-derives
 * every hard constraint from the Problem. A timetable is valid only when no hard
 * violation is found. Entry format:
 *   ['id'=>?int, 'requirement_id'=>?int, 'session_index'=>int, 'day'=>string,
 *    'start'=>int, 'end'=>int, 'hall_id'=>?int, 'lecturer_ids'=>list<int>,
 *    'cohort_ids'=>list<int>, 'attendance'=>int, 'course_code'=>string]
 */
final class TimetableValidator
{
    /** @param list<array> $entries */
    public function validate(Problem $p, array $entries, ?int $entriesTermId = null): array
    {
        $v = [];      // hard violations
        $w = [];      // warnings
        $cfg = $p->config;
        $ref = static fn(array $e) => $e['id'] ?? ($e['course_code'] . '#' . ($e['session_index'] ?? 0));

        if ($entriesTermId !== null && $entriesTermId !== $p->termId) {
            $v[] = ['type' => 'TERM_MISMATCH', 'message' => 'The timetable belongs to a different academic term.',
                'timetable_term_id' => $entriesTermId, 'term_id' => $p->termId];
        }
        foreach ($cfg->errors() as $msg) {
            $v[] = ['type' => 'INVALID_TERM_CONFIGURATION', 'message' => $msg];
        }

        $perRequirement = [];
        $perOfferingDay = [];
        $byLecturer = [];
        $byCohort = [];
        $byHall = [];
        foreach ($entries as $e) {
            $id = $ref($e);
            $day = (string) $e['day'];
            $s = (int) $e['start'];
            $en = (int) $e['end'];
            $r = $e['requirement_id'] !== null ? ($p->requirements[(int) $e['requirement_id']] ?? null) : null;

            if ($en <= $s) {
                $v[] = ['type' => 'INVALID_INTERVAL', 'entry' => $id, 'message' => 'Session ends before it starts.'];
                continue;
            }
            if (!in_array($day, $cfg->days, true)) {
                $v[] = ['type' => 'NOT_A_TEACHING_DAY', 'entry' => $id, 'day' => $day, 'message' => "$day is not a teaching day of this term."];
            }
            if ($s < $cfg->dayStart || $en > $cfg->dayEnd) {
                $v[] = ['type' => 'OUTSIDE_TEACHING_HOURS', 'entry' => $id, 'day' => $day,
                    'start' => self::t($s), 'end' => self::t($en), 'message' => 'Session lies outside the teaching window.'];
            }
            if ($cfg->breakStart !== null && $s < $cfg->breakEnd && $cfg->breakStart < $en) {
                $v[] = ['type' => 'OVERLAPS_BREAK', 'entry' => $id, 'day' => $day, 'message' => 'Session overlaps the institutional break.'];
            }

            if (!$r) {
                $v[] = ['type' => 'UNKNOWN_REQUIREMENT', 'entry' => $id, 'course' => $e['course_code'] ?? null,
                    'message' => 'This session no longer corresponds to any session requirement of the term (course or requirement was changed or removed).'];
            } else {
                $perRequirement[$r->id][] = $e;
                if ($en - $s !== $r->durationMinutes) {
                    $v[] = ['type' => 'DURATION_MISMATCH', 'entry' => $id, 'expected_minutes' => $r->durationMinutes,
                        'actual_minutes' => $en - $s, 'message' => "{$r->courseCode} must last {$r->durationMinutes} minutes."];
                }
                $el = array_map('intval', $e['lecturer_ids']);
                $ec = array_map('intval', $e['cohort_ids']);
                sort($el);
                sort($ec);
                $rl = $r->lecturerIds;
                $rc = $r->cohortIds;
                sort($rl);
                sort($rc);
                if ($el !== $rl) {
                    $v[] = ['type' => 'LECTURER_ASSIGNMENT_CHANGED', 'entry' => $id, 'course' => $r->courseCode,
                        'scheduled' => $el, 'required' => $rl, 'message' => "The lecturers of {$r->courseCode} changed since this timetable was generated."];
                }
                if ($ec !== $rc) {
                    $v[] = ['type' => 'COHORT_ASSIGNMENT_CHANGED', 'entry' => $id, 'course' => $r->courseCode,
                        'scheduled' => $ec, 'required' => $rc, 'message' => "The cohorts of {$r->courseCode} changed since this timetable was generated."];
                }
                if ((int) $e['attendance'] !== $r->attendance) {
                    $w[] = ['type' => 'ATTENDANCE_CHANGED', 'entry' => $id, 'course' => $r->courseCode, 'scheduled' => (int) $e['attendance'],
                        'current' => $r->attendance, 'message' => "Expected attendance of {$r->courseCode} changed from {$e['attendance']} to {$r->attendance}."];
                }
                $perOfferingDay[$r->offeringId][$day][] = $id;
            }

            // Hall checks use CURRENT hall data and CURRENT attendance.
            $attendance = $r ? $r->attendance : (int) $e['attendance'];
            $hall = $e['hall_id'] !== null ? ($p->halls[(int) $e['hall_id']] ?? null) : null;
            if (!$hall) {
                $v[] = ['type' => 'HALL_MISSING', 'entry' => $id, 'message' => 'The assigned hall no longer exists.'];
            } else {
                if (!$hall->active) {
                    $v[] = ['type' => 'HALL_INACTIVE', 'entry' => $id, 'hall_id' => $hall->id, 'message' => "{$hall->name} is no longer in use."];
                }
                if ($hall->capacity < $attendance) {
                    $v[] = ['type' => 'CAPACITY_EXCEEDED', 'entry' => $id, 'hall_id' => $hall->id, 'capacity' => $hall->capacity,
                        'attendance' => $attendance, 'message' => "{$hall->name} seats {$hall->capacity} but {$attendance} students attend."];
                }
                if ($r && $r->roomType !== null && $r->roomType !== $hall->roomType) {
                    $v[] = ['type' => 'ROOM_TYPE_MISMATCH', 'entry' => $id, 'hall_id' => $hall->id, 'required' => $r->roomType,
                        'actual' => $hall->roomType, 'message' => "{$r->courseCode} requires a " . str_replace('_', ' ', $r->roomType) . '.'];
                }
                $byHall[$hall->id][$day][] = [$s, $en, $id];
                foreach ($p->blocksFor('hall', $hall->id) as $b) {
                    $this->availability($b, $day, $s, $en, $id, 'HALL_UNAVAILABLE', $v, $w);
                }
            }
            foreach ($e['lecturer_ids'] as $l) {
                $byLecturer[(int) $l][$day][] = [$s, $en, $id];
                foreach ($p->blocksFor('lecturer', (int) $l) as $b) {
                    $this->availability($b, $day, $s, $en, $id, 'LECTURER_UNAVAILABLE', $v, $w);
                }
            }
            foreach ($e['cohort_ids'] as $c) {
                $byCohort[(int) $c][$day][] = [$s, $en, $id];
                foreach ($p->blocksFor('cohort', (int) $c) as $b) {
                    $this->availability($b, $day, $s, $en, $id, 'COHORT_UNAVAILABLE', $v, $w);
                }
            }
        }

        foreach ([['LECTURER_CONFLICT', 'lecturer_id', $byLecturer], ['COHORT_CONFLICT', 'cohort_id', $byCohort],
                  ['HALL_CONFLICT', 'hall_id', $byHall]] as [$type, $key, $groups]) {
            foreach ($groups as $rid => $daysMap) {
                foreach ($daysMap as $day => $list) {
                    foreach ($this->overlaps($list) as [$a, $b, $os, $oe]) {
                        $v[] = ['type' => $type, $key => $rid, 'affected_sessions' => [$a, $b], 'day' => $day,
                            'overlap_start' => self::t($os), 'overlap_end' => self::t($oe),
                            'message' => sprintf('%s double-booked on %s %s-%s.', ucfirst(str_replace('_id', '', $key)) . " #$rid", $day, self::t($os), self::t($oe))];
                    }
                }
            }
        }

        $required = 0;
        foreach ($p->requirements as $r) {
            $required += $r->sessionsPerWeek;
            $list = $perRequirement[$r->id] ?? [];
            $have = count($list);
            if ($have < $r->sessionsPerWeek) {
                $v[] = ['type' => 'MISSING_SESSIONS', 'requirement_id' => $r->id, 'course' => $r->courseCode, 'session_type' => $r->sessionType,
                    'required' => $r->sessionsPerWeek, 'scheduled' => $have,
                    'message' => "{$r->label()}: {$have} of {$r->sessionsPerWeek} weekly sessions scheduled."];
            } elseif ($have > $r->sessionsPerWeek) {
                $v[] = ['type' => 'EXTRA_SESSIONS', 'requirement_id' => $r->id, 'course' => $r->courseCode,
                    'required' => $r->sessionsPerWeek, 'scheduled' => $have, 'message' => "{$r->label()} is scheduled more often than required."];
            }
            $idx = array_map(static fn($e) => (int) ($e['session_index'] ?? 0), $list);
            if (count($idx) !== count(array_unique($idx))) {
                $v[] = ['type' => 'DUPLICATE_ALLOCATION', 'requirement_id' => $r->id, 'course' => $r->courseCode,
                    'message' => "{$r->label()} has the same weekly session allocated twice."];
            }
        }
        if ($cfg->maxCourseSessionsPerDay > 0) {
            foreach ($perOfferingDay as $oid => $daysMap) {
                foreach ($daysMap as $day => $ids) {
                    if (count($ids) > $cfg->maxCourseSessionsPerDay) {
                        $v[] = ['type' => 'DAILY_COURSE_LIMIT_EXCEEDED', 'offering_id' => $oid, 'day' => $day, 'affected_sessions' => $ids,
                            'message' => "A course has " . count($ids) . " sessions on $day; the limit is {$cfg->maxCourseSessionsPerDay}."];
                    }
                }
            }
        }

        $counts = [];
        foreach ($v as $x) {
            $counts[$x['type']] = ($counts[$x['type']] ?? 0) + 1;
        }
        return [
            'valid' => !$v,
            'hard_constraint_violations' => $v,
            'warnings' => $w,
            'summary' => [
                'required_sessions' => $required,
                'scheduled_sessions' => count($entries),
                'violations' => count($v),
                'warnings' => count($w),
                'violations_by_type' => $counts,
            ],
        ];
    }

    private function availability(AvailabilityBlock $b, string $day, int $s, int $e, mixed $id, string $type, array &$v, array &$w): void
    {
        if (!$b->overlaps($day, $s, $e)) {
            return;
        }
        $row = ['type' => $type, 'entry' => $id, $b->resourceType . '_id' => $b->resourceId, 'day' => $day,
            'window' => self::t($b->start) . '-' . self::t($b->end)];
        if ($b->kind === AvailabilityBlock::UNAVAILABLE) {
            $row['message'] = ucfirst($b->resourceType) . " #{$b->resourceId} is unavailable on $day " . $row['window'] . '.';
            $v[] = $row;
        } else {
            $row['type'] = 'PREFERENCE_NOT_MET';
            $row['message'] = ucfirst($b->resourceType) . " #{$b->resourceId} prefers not to teach/attend on $day " . $row['window'] . '.';
            $w[] = $row;
        }
    }

    /**
     * All overlapping pairs among half-open intervals (sweep over start-sorted list).
     * @param list<array{0:int,1:int,2:mixed}> $list
     * @return list<array{0:mixed,1:mixed,2:int,3:int}>
     */
    private function overlaps(array $list): array
    {
        usort($list, static fn($a, $b) => [$a[0], $a[1]] <=> [$b[0], $b[1]]);
        $out = [];
        $active = [];
        foreach ($list as $cur) {
            $active = array_values(array_filter($active, static fn($x) => $x[1] > $cur[0]));
            foreach ($active as $x) {
                $out[] = [$x[2], $cur[2], $cur[0], min($x[1], $cur[1])];
            }
            $active[] = $cur;
        }
        return $out;
    }

    private static function t(int $m): string
    {
        return sprintf('%02d:%02d', intdiv($m, 60), $m % 60);
    }
}
