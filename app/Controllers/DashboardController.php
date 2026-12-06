<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Repositories\SchedulingInputRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\Diagnostic;
use App\Scheduling\FeasibilityChecker;
use App\Services\TimetablePublicationService;
use App\Support\Kernel;
use App\Support\TermContext;
use App\Support\View;

final class DashboardController extends Controller
{
    public function handle(): void
    {
        Kernel::page('dashboard.view');
        $term = TermContext::current();
        $count = fn(string $sql, array $p = []) => (int) $this->db->value($sql, $p);
        $stats = [
            'courses' => $count('SELECT COUNT(*) FROM courses'),
            'lecturers' => $count('SELECT COUNT(*) FROM lecturers'),
            'halls' => $count('SELECT COUNT(*) FROM halls WHERE is_active = 1'),
            'cohorts' => $count('SELECT COUNT(*) FROM cohorts'),
            'offerings' => $term ? $count('SELECT COUNT(*) FROM course_offerings WHERE term_id = ?', [$term['id']]) : 0,
            'sessions' => $term ? $count('SELECT COALESCE(SUM(r.sessions_per_week),0) FROM session_requirements r
                JOIN course_offerings o ON o.id = r.offering_id WHERE o.term_id = ?', [$term['id']]) : 0,
        ];
        $published = null;
        $freshness = null;
        $latest = null;
        $readiness = [];
        $todayEntries = [];
        $week = [];
        $today = \App\Scheduling\Days::ALL[(int) date('N') - 1];
        $mine = false;
        if ($term) {
            $repo = new TimetableRepository($this->db);
            $pubId = $repo->publishedGenerationId((int) $term['id']);
            if ($pubId) {
                $published = $repo->findGeneration($pubId);
                $freshness = (new TimetablePublicationService($this->db, new SchedulingInputRepository($this->db), $repo))->freshness($published);
                // "Today" on the dashboard: a linked lecturer sees their own sessions.
                $lect = Auth::user()['lecturer_id'] ?? null;
                $mine = $lect !== null;
                $filter = $mine ? ['lecturer_id' => (int) $lect] : [];
                $all = $repo->entries($pubId, $filter);
                foreach ($all as $en) {
                    $week[$en['day']] = ($week[$en['day']] ?? 0) + 1;
                    if ($en['day'] === $today) {
                        $todayEntries[] = $en;
                    }
                }
            }
            if (Auth::can('timetable.generate')) {
                $gens = $repo->generationsForTerm((int) $term['id'], 1);
                $latest = $gens[0] ?? null;
                if ($stats['sessions'] > 0) {
                    $problem = (new SchedulingInputRepository($this->db))->loadProblem((int) $term['id']);
                    $readiness = array_filter((new FeasibilityChecker())->check($problem), fn(Diagnostic $d) => $d->level === Diagnostic::ERROR);
                }
            }
        }
        View::page('dashboard', compact('term', 'stats', 'published', 'freshness', 'latest', 'readiness', 'todayEntries', 'week', 'today', 'mine'), 'Dashboard');
    }
}
