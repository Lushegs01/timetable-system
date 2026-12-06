<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Export\CsvExporter;
use App\Services\ReportService;
use App\Support\HttpException;
use App\Support\Kernel;
use App\Support\View;

final class ReportController extends Controller
{
    public function handle(): void
    {
        Kernel::page('reports.view');
        $sel = TimetableSelection::fromRequest($this->db, array_diff_key($_GET, array_flip(['lecturer_id', 'cohort_id', 'hall_id', 'course_id', 'day'])) + ['all' => 1]);
        $data = ($sel->term && $sel->generation) ? (new ReportService($this->db))->build($sel->term, (int) $sel->generation['id']) : null;

        if ($data && ($which = str_param($_GET, 'csv')) !== '') {
            $map = [
                'halls' => [['Hall', 'Room type', 'Capacity', 'Sessions', 'Hours/week', 'Utilisation %', 'Average seat fill %'],
                    static fn($r) => [$r['name'], $r['room_type'], $r['capacity'], $r['sessions'], $r['hours'], $r['utilisation_pct'], $r['avg_seat_fill_pct'] ?? '']],
                'lecturers' => [['Lecturer', 'Sessions', 'Hours/week', 'Teaching days', 'Busiest day (hours)'],
                    static fn($r) => [$r['name'], $r['sessions'], $r['hours'], $r['teaching_days'], $r['busiest_day_hours']]],
                'cohorts' => [['Cohort', 'Size', 'Sessions', 'Hours/week', 'Teaching days', 'Busiest day (hours)'],
                    static fn($r) => [$r['name'], $r['size'], $r['sessions'], $r['hours'], $r['teaching_days'], $r['busiest_day_hours']]],
            ];
            if (!isset($map[$which])) {
                throw new HttpException(400, 'Unknown report.');
            }
            [$headers, $fn] = $map[$which];
            ExportController::download((new CsvExporter())->render($headers, array_map($fn, $data[$which])), 'text/csv; charset=UTF-8',
                'report-' . $which . '-v' . (int) $sel->generation['id'] . '.csv');
        }
        View::page('reports', ['sel' => $sel, 'data' => $data], 'Reports');
    }
}
