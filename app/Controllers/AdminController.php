<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Roles;
use App\Repositories\AvailabilityRepository;
use App\Repositories\CohortRepository;
use App\Repositories\HallRepository;
use App\Repositories\LecturerRepository;
use App\Repositories\TermRepository;
use App\Repositories\UserRepository;
use App\Services\AvailabilityService;
use App\Services\TermService;
use App\Services\UserService;
use App\Support\Http;
use App\Support\HttpException;
use App\Support\Kernel;
use App\Support\TermContext;
use App\Support\View;

/** Terms, availability, users and the audit log. */
final class AdminController extends Controller
{
    public function terms(): void
    {
        Kernel::page('terms.manage');
        $svc = new TermService($this->db);
        $repo = new TermRepository($this->db);
        $errors = [];
        $old = null;
        $yearErrors = [];
        if (Http::isPost()) {
            switch ($this->action(['save', 'delete', 'add_year'])) {
                case 'add_year':
                    $yearErrors = $this->attempt(fn() => $svc->createYear($_POST, $this->userId()), 'Academic year added.', 'terms.php');
                    break;
                case 'delete':
                    $id = $this->requireId($_POST);
                    $this->attempt(fn() => $svc->delete($id, $this->userId()), 'Term deleted.', 'terms.php');
                    break;
                default:
                    $id = int_param($_POST, 'id');
                    $errors = $this->attempt(fn() => $svc->save($id, $_POST, $this->userId()), $id ? 'Term updated.' : 'Term created.', 'terms.php');
                    $old = $_POST;
            }
        }
        $edit = null;
        if (($eid = int_param($_GET, 'edit')) !== null) {
            $edit = $repo->find($eid) ?? throw new HttpException(404, 'Term not found.');
        }
        View::page('terms', ['terms' => $repo->listWithYear(), 'years' => $repo->years(), 'errors' => $errors, 'yearErrors' => $yearErrors,
            'old' => $old, 'edit' => $edit], 'Academic terms');
    }

    public function availability(): void
    {
        Kernel::page('data.manage');
        $term = TermContext::current();
        $svc = new AvailabilityService($this->db);
        $errors = [];
        $old = null;
        if (Http::isPost()) {
            $back = 'availability.php' . ($term ? '?term=' . (int) $term['id'] : '');
            if ($this->action(['add', 'delete']) === 'delete') {
                $id = $this->requireId($_POST);
                $this->attempt(fn() => $svc->delete($id, $this->userId()), 'Availability entry removed.', $back);
            }
            $input = $_POST;
            $type = str_param($_POST, 'resource_type');
            $input['resource_id'] = $_POST[$type . '_id'] ?? null;
            $errors = $this->attempt(fn() => $svc->add($input, $this->userId()), 'Availability entry added.', $back);
            $old = $_POST;
        }
        View::page('availability', [
            'term' => $term, 'errors' => $errors, 'old' => $old,
            'blocks' => (new AvailabilityRepository($this->db))->listDetailed($term ? (int) $term['id'] : null),
            'lecturers' => (new LecturerRepository($this->db))->all(), 'cohorts' => (new CohortRepository($this->db))->all(),
            'halls' => (new HallRepository($this->db))->all(),
        ], 'Availability');
    }

    public function users(): void
    {
        Kernel::page('users.manage');
        $svc = new UserService($this->db);
        $repo = new UserRepository($this->db);
        $errors = [];
        $old = null;
        if (Http::isPost()) {
            switch ($this->action(['create', 'update', 'password'])) {
                case 'update':
                    $id = $this->requireId($_POST);
                    $errors = $this->attempt(fn() => $svc->update($id, $_POST, (int) $this->userId()), 'User updated.', 'users.php');
                    break;
                case 'password':
                    $id = $this->requireId($_POST);
                    $errors = $this->attempt(fn() => $svc->setPassword($id, str_param($_POST, 'password'), $this->userId()),
                        'Password reset. The user\'s existing sessions have been ended.', 'users.php');
                    break;
                default:
                    $errors = $this->attempt(fn() => $svc->create($_POST, $this->userId()), 'User created.', 'users.php');
                    $old = $_POST;
                    unset($old['password']);
            }
        }
        $edit = null;
        if (($eid = int_param($_GET, 'edit')) !== null) {
            $edit = $repo->find($eid) ?? throw new HttpException(404, 'User not found.');
            unset($edit['password_hash']);
        }
        View::page('users', ['users' => $repo->listSafe(), 'errors' => $errors, 'old' => $old, 'edit' => $edit,
            'lecturers' => (new LecturerRepository($this->db))->all(), 'roles' => Roles::LABELS], 'Users');
    }

    public function audit(): void
    {
        Kernel::page('audit.view');
        $page = max(1, int_param($_GET, 'page') ?? 1);
        $per = 50;
        $action = str_param($_GET, 'action');
        $where = '';
        $params = [];
        if ($action !== '' && preg_match('/^[a-z_.]{1,64}$/', $action)) {
            $where = 'WHERE a.action LIKE ?';
            $params[] = $action . '%';
        }
        $rows = $this->db->all("SELECT a.*, u.name AS user_name, u.email AS user_email FROM audit_log a LEFT JOIN users u ON u.id = a.user_id
            $where ORDER BY a.id DESC LIMIT " . $per . ' OFFSET ' . (($page - 1) * $per), $params);
        $total = (int) $this->db->value("SELECT COUNT(*) FROM audit_log a $where", $params);
        View::page('audit', ['rows' => $rows, 'page' => $page, 'pages' => max(1, (int) ceil($total / $per)), 'action' => $action], 'Audit log');
    }
}
