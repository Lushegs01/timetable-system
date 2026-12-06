<?php
declare(strict_types=1);

namespace App\Export;

use App\Scheduling\Days;

/** Flattens timetable entries into the rows every export format shares. */
final class TimetableTable
{
    public const HEADERS = ['Day', 'Start', 'End', 'Course code', 'Course title', 'Session type', 'Hall', 'Campus', 'Lecturer(s)', 'Cohort(s)', 'Students'];

    /** @return list<list<string|int>> */
    public static function rows(array $entries): array
    {
        $out = [];
        foreach ($entries as $e) {
            $out[] = [
                Days::LABELS[$e['day']] ?? $e['day'],
                minutes_to_time((int) $e['start_minute']),
                minutes_to_time((int) $e['end_minute']),
                (string) $e['course_code'],
                (string) $e['course_title'],
                ucfirst((string) $e['session_type']),
                (string) $e['hall_name'],
                (string) ($e['hall_campus'] ?? ''),
                implode(', ', array_map(static fn($l) => (string) $l['lecturer_name'], $e['lecturers'])),
                implode(', ', array_map(static fn($c) => (string) $c['cohort_name'], $e['cohorts'])),
                (int) $e['attendance'],
            ];
        }
        return $out;
    }
}
