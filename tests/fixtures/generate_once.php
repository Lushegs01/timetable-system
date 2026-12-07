<?php
// Helper for the concurrent-generation test: runs one generation in a separate PHP process.
if (!getenv('APP_ENV_FILE')) {
    putenv('APP_ENV_FILE=' . dirname(__DIR__, 2) . '/.env.testing');
}
putenv('APP_ENV=testing');
require dirname(__DIR__, 2) . '/vendor/autoload.php';
require dirname(__DIR__, 2) . '/app/bootstrap.php';

use App\Repositories\SchedulingInputRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\SolverOptions;
use App\Services\GenerationInProgressException;
use App\Services\TimetableGenerationService;
use App\Support\Database;

$db = Database::instance();
$svc = new TimetableGenerationService($db, new SchedulingInputRepository($db), new TimetableRepository($db));
try {
    $out = $svc->generate((int) $argv[1], null, null, new SolverOptions(10, 500000, 0.5));
    echo $out['status'];
} catch (GenerationInProgressException) {
    echo 'in_progress';
}
