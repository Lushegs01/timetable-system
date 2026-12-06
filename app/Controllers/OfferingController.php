<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\CohortRepository;
use App\Repositories\CourseRepository;
use App\Repositories\LecturerRepository;
use App\Repositories\OfferingRepository;
use App\Services\OfferingService;
use App\Services\TermService;
use App\Support\Http;
use App\Support\HttpException;
use App\Support\Kernel;
use App\Support\TermContext;
use App\Support\View;

final class OfferingController extends Controller
{
    public function handle(): void
    {
        Kernel::page('data.manage');
        $term = TermContext::current();
        $svc = new OfferingService($this->db);
        $repo = new OfferingRepository($this->db);
        $errors = [];
        $old = null;
        if (Http::isPost()) {
            if (!$term) {
                throw new HttpException(400, 'Create an academic term first.');
            }
            $tid = (int) $term['id'];
            $back = 'offerings.php?term=' . $tid;
            switch ($this->action(['save', 'delete', 'add_requirement', 'delete_requirement', 'copy'])) {
                case 'delete':
                    $id = $this->requireId($_POST);
                    $this->attempt(fn() => $svc->delete($id, $tid, $this->userId()), 'Course offering removed from this term.', $back);
                    break;
                case 'delete_requirement':
                    $id = $this->requireId($_POST);
                    $this->attempt(fn() => $svc->deleteRequirement($id, $tid, $this->userId()), 'Session requirement removed.', $back);
                    break;
                case 'add_requirement':
                    $oid = $this->requireId($_POST, 'offering_id');
                    $o = $repo->find($oid);
                    if (!$o || (int) $o['term_id'] !== $tid) {
                        throw new HttpException(404, 'Course offering not found in this term.');
                    }
                    $errors = $this->attempt(fn() => $svc->addRequirement($oid, $_POST, $this->userId()), 'Session requirement added.', $back . '#o' . $oid);
                    $errors = array_combine(array_map(fn($k) => "req_$oid.$k", array_keys($errors)), $errors);
                    break;
                case 'copy':
                    $from = $this->requireId($_POST, 'from_term');
                    $n = 0;
                    $this->attempt(function () use ($from, $tid, &$n) {
                        $n = (new TermService($this->db))->copyOfferings($from, $tid, $this->userId());
                    }, 'Offerings copied from the selected term.', $back);
                    break;
                default: // save
                    $id = int_param($_POST, 'id');
                    $errors = $this->attempt(function () use ($svc, $id, $tid) {
                        $this->db->transaction(function () use ($svc, $id, $tid) {
                            $newId = $svc->save($id, $tid, $_POST, $this->userId());
                            if ($id === null && str_param($_POST, 'session_type') !== '') {
                                $svc->addRequirement($newId, $_POST, $this->userId());
                            }
                        });
                    }, $id ? 'Course offering updated.' : 'Course offering added.', $back);
                    $old = $_POST;
            }
        }
        $edit = null;
        if ($term && ($eid = int_param($_GET, 'edit')) !== null) {
            $edit = $repo->find($eid);
            if (!$edit || (int) $edit['term_id'] !== (int) $term['id']) {
                throw new HttpException(404, 'Course offering not found in this term.');
            }
        }
        View::page('offerings', [
            'term' => $term, 'errors' => $errors, 'old' => $old, 'edit' => $edit,
            'offerings' => $term ? $repo->listForTerm((int) $term['id']) : [],
            'courses' => (new CourseRepository($this->db))->all(),
            'lecturers' => (new LecturerRepository($this->db))->all(),
            'cohorts' => (new CohortRepository($this->db))->all(),
            'terms' => TermContext::all(),
        ], 'Course offerings');
    }
}
