<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\TermRepository;
use App\Repositories\TimetableRepository;
use App\Support\Database;

/** Utilisation and workload figures computed from a stored timetable version. */
final class ReportService
{
    public function __construct(private Database $db)
    {
    }

    /** @return array{halls:list<array>, lecturers:list<array>, cohorts:list<array>, teaching_minutes_per_week:int} */
    public function build(array $term, int $generationId): array
    {
        $cfg = TermRepository::config($term);
        $dayMinutes = $cfg->dayEnd - $cfg->dayStart;
        if ($cfg->breakStart !== null && $cfg->breakEnd !== null) {
            $dayMinutes -= max(0, min($cfg->breakEnd, $cfg->dayEnd) - max($cfg->breakStart, $cfg->dayStart));
        }
        $week = $dayMinutes * count($cfg->days);
        $entries = (new TimetableRepository($this->db))->entries($generationId);

        $halls = [];
        foreach ($this->db->all('SELECT id, name, capacity, room_type, campus, is_active FROM halls ORDER BY name') as $h) {
            $halls[(int) $h['id']] = ['name' => $h['name'], 'capacity' => (int) $h['capacity'], 'room_type' => $h['room_type'],
                'active' => (int) $h['is_active'] === 1, 'sessions' => 0, 'minutes' => 0, 'seat_fill_sum' => 0.0];
        }
        $lect = [];
        $coh = [];
        foreach ($entries as $e) {
            $len = (int) $e['end_minute'] - (int) $e['start_minute'];
            $hid = (int) $e['hall_id'];
            if (isset($halls[$hid])) {
                $halls[$hid]['sessions']++;
                $halls[$hid]['minutes'] += $len;
                $halls[$hid]['seat_fill_sum'] += $halls[$hid]['capacity'] > 0 ? min(1, (int) $e['attendance'] / $halls[$hid]['capacity']) : 0;
            }
            foreach ($e['lecturers'] as $l) {
                $k = (int) $l['lecturer_id'];
                $lect[$k] ??= ['name' => $l['lecturer_name'], 'sessions' => 0, 'minutes' => 0, 'days' => [], 'per_day' => []];
                $lect[$k]['sessions']++;
                $lect[$k]['minutes'] += $len;
                $lect[$k]['per_day'][$e['day']] = ($lect[$k]['per_day'][$e['day']] ?? 0) + $len;
            }
            foreach ($e['cohorts'] as $c) {
                $k = (int) $c['cohort_id'];
                $coh[$k] ??= ['name' => $c['cohort_name'], 'size' => (int) $c['cohort_size'], 'sessions' => 0, 'minutes' => 0, 'per_day' => []];
                $coh[$k]['sessions']++;
                $coh[$k]['minutes'] += $len;
                $coh[$k]['per_day'][$e['day']] = ($coh[$k]['per_day'][$e['day']] ?? 0) + $len;
            }
        }
        $hallRows = [];
        foreach ($halls as $id => $h) {
            if (!$h['active'] && $h['sessions'] === 0) {
                continue;
            }
            $hallRows[] = ['id' => $id, 'name' => $h['name'], 'room_type' => $h['room_type'], 'capacity' => $h['capacity'], 'sessions' => $h['sessions'],
                'hours' => round($h['minutes'] / 60, 1), 'utilisation_pct' => $week > 0 ? round(100 * $h['minutes'] / $week, 1) : 0.0,
                'avg_seat_fill_pct' => $h['sessions'] ? round(100 * $h['seat_fill_sum'] / $h['sessions'], 1) : null];
        }
        usort($hallRows, static fn($a, $b) => $b['utilisation_pct'] <=> $a['utilisation_pct']);
        $load = static function (array $rows): array {
            $out = [];
            foreach ($rows as $id => $r) {
                $out[] = ['id' => $id, 'name' => $r['name'], 'size' => $r['size'] ?? null, 'sessions' => $r['sessions'], 'hours' => round($r['minutes'] / 60, 1),
                    'teaching_days' => count($r['per_day']), 'busiest_day_hours' => $r['per_day'] ? round(max($r['per_day']) / 60, 1) : 0.0];
            }
            usort($out, static fn($a, $b) => [$b['hours'], $a['name']] <=> [$a['hours'], $b['name']]);
            return $out;
        };
        return ['halls' => $hallRows, 'lecturers' => $load($lect), 'cohorts' => $load($coh), 'teaching_minutes_per_week' => $week];
    }
}
