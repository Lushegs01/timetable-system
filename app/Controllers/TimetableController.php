<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Repositories\CohortRepository;
use App\Repositories\CourseRepository;
use App\Repositories\HallRepository;
use App\Repositories\LecturerRepository;
use App\Repositories\SchedulingInputRepository;
use App\Repositories\TermRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\Days;
use App\Services\TimetableGrid;
use App\Services\TimetablePublicationService;
use App\Support\Kernel;
use App\Support\View;

final class TimetableController extends Controller
{
    public function handle(): void
    {
        Kernel::page('timetable.view_published');
        $sel = TimetableSelection::fromRequest($this->db, $_GET);
        $mode = ($_GET['view'] ?? '') === 'list' ? 'list' : (isset($sel->filters['day']) ? 'day' : 'week');
        $entries = $sel->entries($this->db);
        $grid = null;
        $days = [];
        $termDays = [];
        $today = Days::ALL[(int) date('N') - 1];
        $nowMinute = (int) date('G') * 60 + (int) date('i');
        if ($sel->term) {
            $cfg = TermRepository::config($sel->term);
            $termDays = $cfg->days;
            $present = array_unique(array_merge($cfg->days, array_column($entries, 'day')));
            $days = isset($sel->filters['day']) ? [$sel->filters['day']] : array_values(array_intersect(Days::ALL, $present));
            if ($mode !== 'list') {
                $grid = new TimetableGrid($entries, $days, $cfg->dayStart, $cfg->dayEnd, $cfg->slotMinutes);
                $grid->markNow(in_array($today, $days, true) ? $nowMinute : null);
            }
        }
        $byDay = array_fill_keys($days ?: Days::ALL, []);
        foreach ($entries as $en) {
            $byDay[$en['day']][] = $en;
        }
        $fresh = null;
        if ($sel->generation) {
            // Staff get a full live re-validation; everyone else only the cheap fingerprint check.
            $fresh = (new TimetablePublicationService($this->db, new SchedulingInputRepository($this->db), new TimetableRepository($this->db)))
                ->freshness($sel->generation, Auth::can('timetable.view_drafts'));
        }
        // Day navigation cycles through the term's teaching days.
        $focusDay = $sel->filters['day'] ?? (in_array($today, $termDays, true) ? $today : ($termDays[0] ?? 'Mon'));
        $i = array_search($focusDay, $termDays, true);
        $n = count($termDays);
        $prevDay = $n && $i !== false ? $termDays[($i - 1 + $n) % $n] : null;
        $nextDay = $n && $i !== false ? $termDays[($i + 1) % $n] : null;
        View::page('timetable', [
            'sel' => $sel, 'entries' => $entries, 'grid' => $grid, 'days' => $days, 'byDay' => $byDay, 'mode' => $mode, 'fresh' => $fresh,
            'today' => $today, 'termDays' => $termDays, 'focusDay' => $focusDay, 'prevDay' => $prevDay, 'nextDay' => $nextDay,
            'lecturers' => (new LecturerRepository($this->db))->all(), 'cohorts' => (new CohortRepository($this->db))->all(),
            'halls' => (new HallRepository($this->db))->all(), 'courses' => (new CourseRepository($this->db))->all(),
            'dayLabels' => Days::LABELS,
        ], 'Timetable');
    }
}
