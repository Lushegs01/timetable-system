<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Repositories\SchedulingInputRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\Diagnostic;
use App\Scheduling\FeasibilityChecker;
use App\Services\GenerationInProgressException;
use App\Services\PublicationRejected;
use App\Services\TimetableGenerationService;
use App\Services\TimetablePublicationService;
use App\Support\Flash;
use App\Support\Http;
use App\Support\HttpException;
use App\Support\Kernel;
use App\Support\TermContext;
use App\Support\View;

/** Readiness check -> generate (draft) -> review -> publish workflow. */
final class GenerateController extends Controller
{
    public function handle(): void
    {
        Kernel::page('timetable.generate');
        $inputs = new SchedulingInputRepository($this->db);
        $repo = new TimetableRepository($this->db);
        $publication = new TimetablePublicationService($this->db, $inputs, $repo);

        if (Http::isPost()) {
            $this->post($inputs, $repo, $publication);
        }

        if (($id = int_param($_GET, 'id')) !== null) {
            $this->detail($id, $repo, $publication);
            return;
        }

        $term = TermContext::current();
        $checks = [];
        $counts = null;
        if ($term) {
            $problem = $inputs->loadProblem((int) $term['id']);
            $checks = (new FeasibilityChecker())->check($problem);
            $counts = ['offerings' => count(array_unique(array_map(static fn($r) => $r->offeringId, $problem->requirements))),
                'sessions' => $problem->requiredSessionCount(), 'halls' => count($problem->halls)];
        }
        $_SESSION['_gen_token'] = bin2hex(random_bytes(16));
        View::page('generate', [
            'term' => $term, 'checks' => $checks, 'counts' => $counts, 'token' => $_SESSION['_gen_token'],
            'history' => $term ? $repo->generationsForTerm((int) $term['id']) : [],
            'publishedId' => $term ? $repo->publishedGenerationId((int) $term['id']) : null,
        ], 'Generate timetable');
    }

    private function post(SchedulingInputRepository $inputs, TimetableRepository $repo, TimetablePublicationService $publication): void
    {
        $action = $this->action(['generate', 'publish', 'unpublish', 'revalidate', 'cancel']);
        $uid = (int) $this->userId();
        if ($action === 'generate') {
            $termId = $this->requireId($_POST, 'term_id');
            $token = str_param($_POST, 'request_token');
            try {
                $out = (new TimetableGenerationService($this->db, $inputs, $repo))->generate($termId, $uid, $token !== '' ? $token : null);
            } catch (GenerationInProgressException $e) {
                Flash::error($e->getMessage());
                Http::redirect('generate.php', ['term' => $termId]);
            }
            $out['duplicate'] ? Flash::info($out['message']) : ($out['status'] === 'succeeded' ? Flash::success($out['message']) : Flash::error($out['message']));
            Http::redirect('generate.php', ['id' => $out['generation_id']]);
        }
        if ($action === 'unpublish') {
            Auth::authorize('timetable.publish');
            $termId = $this->requireId($_POST, 'term_id');
            $publication->unpublish($termId, $uid);
            Flash::success('The timetable was unpublished. Viewers will see no timetable for this term until one is published.');
            Http::redirect('generate.php', ['term' => $termId]);
        }
        $id = $this->requireId($_POST);
        $gen = $repo->findGeneration($id) ?? throw new HttpException(404, 'Timetable version not found.');
        if ($action === 'cancel') {
            $repo->requestCancel($id)
                ? Flash::info('Cancellation requested. The run stops at its next checkpoint; nothing is published.')
                : Flash::error('That run is no longer running.');
        } elseif ($action === 'revalidate') {
            $this->attempt(function () use ($publication, $id, $uid) {
                $r = $publication->revalidate($id, $uid);
                if (!$r['valid']) {
                    throw new \App\Support\DomainException(sprintf('Validation against the current data found %d hard-constraint violation(s).', $r['summary']['violations']));
                }
            }, 'Re-validated against the current data: no hard-constraint violations.', 'generate.php?id=' . $id);
        } else { // publish
            Auth::authorize('timetable.publish');
            try {
                $publication->publish($id, $uid);
                Flash::success('Version #' . $id . ' is now the published timetable for this term.');
            } catch (PublicationRejected $e) {
                Flash::error('Not published: the timetable no longer satisfies all hard constraints with the current data ('
                    . $e->report['summary']['violations'] . ' violation(s)). Generate a new version.');
            } catch (\App\Support\DomainException $e) {
                Flash::error($e->getMessage());
            }
        }
        Http::redirect('generate.php', ['id' => (int) $gen['id']]);
    }

    private function detail(int $id, TimetableRepository $repo, TimetablePublicationService $publication): void
    {
        $gen = $repo->findGeneration($id) ?? throw new HttpException(404, 'Timetable version not found.');
        $dec = static fn(?string $j) => $j ? (json_decode($j, true) ?: null) : null;
        $fresh = $gen['status'] === 'succeeded' ? $publication->freshness($gen) : null;
        $term = (new \App\Repositories\TermRepository($this->db))->findWithYear((int) $gen['term_id']);
        View::page('generation', [
            'gen' => $gen, 'term' => $term, 'fresh' => $fresh,
            'diagnostics' => $dec($gen['diagnostics']), 'report' => $dec($gen['validation_report']),
            'quality' => $dec($gen['quality_breakdown']), 'config' => $dec($gen['solver_config']),
            'isPublished' => $repo->publishedGenerationId((int) $gen['term_id']) === (int) $gen['id'],
        ], 'Timetable version #' . $id);
    }

    /** Human label for a diagnostic level, used by the templates. */
    public static function levelClass(string $level): string
    {
        return $level === Diagnostic::ERROR ? 'bad' : 'warn';
    }
}
