<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Repositories\TableRepository;
use App\Services\CrudService;
use App\Support\HttpException;
use App\Support\Kernel;
use App\Support\View;

/**
 * Generic list / create / edit / delete page for reference data. Each page is
 * declared in ReferenceDataPages; all writes go through a CrudService which
 * validates server-side and translates database constraint errors.
 */
final class CrudController extends Controller
{
    /**
     * @param array{file:string,title:string,singular:string,service:CrudService,repo:TableRepository,
     *   rows:callable():array, fields:list<array>, columns:list<array>, intro?:string} $def
     */
    public function __construct(private array $def)
    {
        parent::__construct();
    }

    public function handle(): void
    {
        Kernel::page('data.manage');
        $d = $this->def;
        $errors = [];
        $old = null;
        if (\App\Support\Http::isPost()) {
            $action = $this->action(['save', 'delete']);
            if ($action === 'delete') {
                $id = $this->requireId($_POST);
                $this->attempt(fn() => $d['service']->delete($id, $this->userId()), ucfirst($d['singular']) . ' deleted.', $d['file']);
            }
            $id = int_param($_POST, 'id');
            $errors = $this->attempt(fn() => $d['service']->save($id, $_POST, $this->userId()),
                ucfirst($d['singular']) . ($id ? ' updated.' : ' added.'), $d['file']);
            $old = $_POST;
        }
        $edit = null;
        if (($editId = int_param($_GET, 'edit')) !== null) {
            $edit = $d['repo']->find($editId) ?? throw new HttpException(404, ucfirst($d['singular']) . ' not found.');
        }
        $values = $old ?? $edit ?? [];
        if ($old === null && $edit === null) {
            foreach ($d['fields'] as $f) {
                if (array_key_exists('default', $f)) {
                    $values[$f['name']] = $f['default'];
                }
            }
        }
        View::page('crud', [
            'def' => $d, 'rows' => ($d['rows'])(), 'values' => $values, 'errors' => $errors,
            'editing' => $edit !== null || int_param($old ?? [], 'id') !== null,
            'editId' => $edit['id'] ?? int_param($old ?? [], 'id'),
        ], $d['title']);
    }
}
