<?php
declare(strict_types=1);

/**
 * Reproducible performance measurements. Every number it prints is measured on
 * the machine it runs on; nothing is estimated.
 *
 *   php bin/benchmark.php [--sizes=small,medium,large] [--seeds=1,2,3] [--time=20] [--mode=solver|e2e] [--json=out.json]
 *
 * mode=solver (default) runs the in-memory solver + independent validator only.
 * mode=e2e imports each dataset into the configured database as a new term and runs
 * the full generation lifecycle (load, pre-checks, solve, transactional persist,
 * re-read, validate), also reporting the number of SQL queries. It only runs when the
 * database name contains "test" or "bench", because it writes data.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Database\ProblemImporter;
use App\Repositories\SchedulingInputRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\DatasetGenerator;
use App\Scheduling\QualityScorer;
use App\Scheduling\Solver;
use App\Scheduling\SolverOptions;
use App\Scheduling\TimetableValidator;
use App\Support\Config;
use App\Support\Database;
use App\Services\TimetableGenerationService;

$o = getopt('', ['sizes::', 'seeds::', 'time::', 'mode::', 'json::']);
$sizes = explode(',', $o['sizes'] ?? 'small,medium,large');
$seeds = array_map('intval', explode(',', $o['seeds'] ?? '1,2,3'));
$time = (float) ($o['time'] ?? 20);
$mode = $o['mode'] ?? 'solver';
$rows = [];

if ($mode === 'e2e') {
    $dbName = (string) Config::get('db.database');
    if (!preg_match('/test|bench/i', $dbName)) {
        fwrite(STDERR, "Refusing: e2e mode writes data and needs a database whose name contains 'test' or 'bench' (current: $dbName).\n");
        exit(1);
    }
}

printf("%-7s %5s %9s %-17s %9s %10s %9s %8s %9s %8s\n", 'size', 'seed', 'sessions', 'status', 'ms', 'nodes', 'mem MB', 'queries', 'penalty', 'valid');
foreach ($sizes as $size) {
    if (!isset(DatasetGenerator::SIZES[$size])) {
        fwrite(STDERR, "Unknown size $size\n");
        exit(2);
    }
    foreach ($seeds as $seed) {
        $problem = (new DatasetGenerator($seed))->generate(DatasetGenerator::SIZES[$size]);
        gc_collect_cycles();
        memory_reset_peak_usage();
        $row = ['size' => $size, 'seed' => $seed, 'sessions' => $problem->requiredSessionCount(), 'mode' => $mode,
            'php' => PHP_VERSION, 'time_limit_s' => $time];
        if ($mode === 'e2e') {
            $db = Database::instance();
            $termId = (new ProblemImporter($db))->import($problem, 'Benchmark', sprintf('bench %s s%d %s', $size, $seed, bin2hex(random_bytes(3))), 'B' . bin2hex(random_bytes(2)) . ' ');
            $q0 = $db->queryCount;
            $t0 = hrtime(true);
            $out = (new TimetableGenerationService($db, new SchedulingInputRepository($db), new TimetableRepository($db)))
                ->generate($termId, null, null, new SolverOptions($time, 5_000_000, 2));
            $ms = (hrtime(true) - $t0) / 1e6;
            $g = $db->one('SELECT * FROM timetable_generations WHERE id = ?', [$out['generation_id']]);
            $row += ['status' => $g['status'], 'ms' => round($ms), 'nodes' => (int) $g['search_nodes'], 'queries' => $db->queryCount - $q0,
                'penalty' => $g['quality_penalty'] !== null ? (float) $g['quality_penalty'] : null, 'valid' => $g['validation_status'] === 'valid'];
        } else {
            $t0 = hrtime(true);
            $res = (new Solver($problem, new SolverOptions($time, 5_000_000, 2)))->solve();
            $ms = (hrtime(true) - $t0) / 1e6;
            $valid = null;
            $penalty = null;
            if ($res->solved()) {
                $entries = [];
                foreach ($res->placements as $i => $pl) {
                    $r = $problem->requirements[$pl->requirementId];
                    $entries[] = ['id' => $i + 1, 'requirement_id' => $pl->requirementId, 'session_index' => $pl->sessionIndex, 'day' => $pl->day,
                        'start' => $pl->start, 'end' => $pl->end, 'hall_id' => $pl->hallId, 'lecturer_ids' => $r->lecturerIds,
                        'cohort_ids' => $r->cohortIds, 'attendance' => $r->attendance, 'course_code' => $r->courseCode];
                }
                $valid = (new TimetableValidator())->validate($problem, $entries, $problem->termId)['valid'];
                $penalty = (new QualityScorer($problem))->score($res->placements)['penalty'];
            }
            $row += ['status' => $res->status, 'ms' => round($ms), 'nodes' => $res->nodes, 'queries' => 0, 'penalty' => $penalty, 'valid' => $valid];
        }
        $row['peak_mem_mb'] = round(memory_get_peak_usage(true) / 1048576, 1);
        $rows[] = $row;
        printf("%-7s %5d %9d %-17s %9d %10d %9.1f %8d %9s %8s\n", $size, $seed, $row['sessions'], $row['status'], $row['ms'], $row['nodes'],
            $row['peak_mem_mb'], $row['queries'], $row['penalty'] ?? '-', $row['valid'] === null ? '-' : ($row['valid'] ? 'yes' : 'NO'));
    }
}
if (!empty($o['json'])) {
    file_put_contents($o['json'], json_encode(['generated_at' => gmdate('c'), 'host' => php_uname('m') . ' ' . PHP_OS, 'results' => $rows], JSON_PRETTY_PRINT));
}
