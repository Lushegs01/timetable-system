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
        $mode = in_array($_GET['view'] ?? '', ['week', 'list'], true) ? $_GET['view'] : 'week';
        $entries = $sel->entries($this->db);
        $grid = null;
        $days = [];
        if ($sel->term) {
            $cfg = TermRepository::config($sel->term);
            $present = array_unique(array_merge($cfg->days, array_column($entries, 'day')));
            $days = isset($sel->filters['day']) ? [$sel->filters['day']] : array_values(array_intersect(Days::ALL, $present));
            if ($mode === 'week') {
                $grid = new TimetableGrid($entries, $days, $cfg->dayStart, $cfg->dayEnd, $cfg->slotMinutes);
            }
        }
        $fresh = null;
        if ($sel->generation) {
            // Staff get a full live re-validation; everyone else only the cheap fingerprint check.
            $fresh = (new TimetablePublicationService($this->db, new SchedulingInputRepository($this->db), new TimetableRepository($this->db)))
                ->freshness($sel->generation, Auth::can('timetable.view_drafts'));
        }
        View::page('timetable', [
            'sel' => $sel, 'entries' => $entries, 'grid' => $grid, 'days' => $days, 'mode' => $mode, 'fresh' => $fresh,
            'lecturers' => (new LecturerRepository($this->db))->all(), 'cohorts' => (new CohortRepository($this->db))->all(),
            'halls' => (new HallRepository($this->db))->all(), 'courses' => (new CourseRepository($this->db))->all(),
            'dayLabels' => Days::LABELS,
        ], 'Timetable');
    }
}
