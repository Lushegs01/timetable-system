<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\SchedulingInputRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\Diagnostic;
use App\Scheduling\FeasibilityChecker;
use App\Scheduling\Problem;
use App\Scheduling\QualityScorer;
use App\Scheduling\Solver;
use App\Scheduling\SolverOptions;
use App\Scheduling\SolverResult;
use App\Scheduling\TimetableValidator;
use App\Support\Config;
use App\Support\Database;
use App\Support\DomainException;
use App\Support\Logger;
use Throwable;

/**
 * Safe timetable generation lifecycle:
 *
 *  1. idempotency  - a repeated form submission (same request token) returns the first run
 *  2. lock         - MySQL GET_LOCK per term; a second concurrent run is refused immediately.
 *                    The lock is tied to the DB connection, so a crashed PHP process releases it.
 *  3. recovery     - runs left 'running' by a crashed process are marked failed
 *  4. record       - a 'running' generation row is committed (visible progress / history)
 *  5. pre-checks   - provably impossible input stops here with precise diagnostics
 *  6. solve        - bounded by time, node budget and cooperative cancellation
 *  7. persist      - in ONE transaction: insert entries + snapshots, re-read them, validate
 *                    them independently, then mark succeeded; any failure rolls back all entries
 *
 * The term's published timetable pointer is never modified here: a failed or
 * partial generation can never replace or damage the published version.
 */
class TimetableGenerationService
{
    public function __construct(
        protected Database $db,
        protected SchedulingInputRepository $inputs,
        protected TimetableRepository $timetables,
    ) {
    }

    public static function lockName(int $termId): string
    {
        return 'tt_generate_term_' . $termId;
    }

    public static function defaultOptions(): SolverOptions
    {
        return new SolverOptions(
            (float) Config::get('solver.time_limit_seconds', 20),
            (int) Config::get('solver.node_limit', 2_000_000),
            (float) Config::get('solver.improvement_seconds', 3),
        );
    }

    /**
     * @return array{generation_id:int, status:string, duplicate:bool, message:string}
     */
    public function generate(int $termId, ?int $userId, ?string $requestToken = null, ?SolverOptions $options = null): array
    {
        if ($requestToken !== null && !preg_match('/^[a-f0-9]{32}$/', $requestToken)) {
            throw new DomainException('Invalid generation request.');
        }
        if ($requestToken !== null && ($existing = $this->timetables->findByRequestToken($requestToken))) {
            return ['generation_id' => (int) $existing['id'], 'status' => $existing['status'], 'duplicate' => true,
                'message' => 'This generation request was already submitted.'];
        }
        $lock = self::lockName($termId);
        if ((int) $this->db->value('SELECT GET_LOCK(?, 0)', [$lock]) !== 1) {
            throw new GenerationInProgressException('A timetable is already being generated for this term. Please wait for it to finish.');
        }
        $genId = null;
        try {
            $recovered = $this->timetables->failOrphanedRuns($termId);
            if ($recovered) {
                Logger::warning('Recovered interrupted generation runs', ['term_id' => $termId, 'count' => $recovered]);
            }
            $problem = $this->inputs->loadProblem($termId);
            $options ??= self::defaultOptions();
            try {
                $genId = $this->timetables->createRunning($termId, $userId, $requestToken, $problem->fingerprint(),
                    $options->toArray(), $problem->requiredSessionCount());
            } catch (\PDOException $e) {
                if ($requestToken !== null && Database::isDuplicateKey($e) && ($existing = $this->timetables->findByRequestToken($requestToken))) {
                    return ['generation_id' => (int) $existing['id'], 'status' => $existing['status'], 'duplicate' => true,
                        'message' => 'This generation request was already submitted.'];
                }
                throw $e;
            }
            AuditLogger::record($this->db, $userId, 'timetable.generate.start', 'timetable_generation', $genId, ['term_id' => $termId]);
            $outcome = $this->run($genId, $problem, $options);
            AuditLogger::record($this->db, $userId, 'timetable.generate.finish', 'timetable_generation', $genId, ['status' => $outcome['status']]);
            return $outcome + ['generation_id' => $genId, 'duplicate' => false];
        } catch (Throwable $e) {
            if ($genId !== null) {
                Logger::error('Timetable generation failed', ['generation_id' => $genId, 'error' => $e->getMessage(), 'at' => $e->getFile() . ':' . $e->getLine()]);
                try {
                    $this->timetables->updateGeneration($genId, ['status' => 'failed', 'finished_at' => 'UTC_TIMESTAMP()',
                        'error_message' => $e instanceof DomainException ? $e->getMessage() : 'Internal error while generating; see the application log.']);
                } catch (Throwable $inner) {
                    Logger::error('Could not record generation failure', ['generation_id' => $genId, 'error' => $inner->getMessage()]);
                }
                return ['generation_id' => $genId, 'status' => 'failed', 'duplicate' => false,
                    'message' => 'Generation failed. The published timetable was not changed.'];
            }
            throw $e;
        } finally {
            try {
                $this->db->value('SELECT RELEASE_LOCK(?)', [$lock]);
            } catch (Throwable) {
                // the connection is gone; MySQL released the lock with it
            }
        }
    }

    /** @return array{status:string, message:string} */
    protected function run(int $genId, Problem $problem, SolverOptions $options): array
    {
        $t0 = microtime(true);
        $errors = array_values(array_filter((new FeasibilityChecker())->check($problem), static fn(Diagnostic $d) => $d->level === Diagnostic::ERROR));
        if ($errors) {
            $this->timetables->updateGeneration($genId, [
                'status' => 'infeasible', 'finished_at' => 'UTC_TIMESTAMP()', 'unscheduled_sessions' => $problem->requiredSessionCount(),
                'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
                'diagnostics' => ['kind' => 'precheck', 'proof' => true, 'items' => array_map(static fn(Diagnostic $d) => $d->toArray(), $errors)],
                'error_message' => count($errors) . ' input problem(s) make a valid timetable impossible.',
            ]);
            return ['status' => 'infeasible', 'message' => 'The input data cannot produce a valid timetable. See the listed problems.'];
        }

        $timeLimit = (int) ceil($options->timeLimitSeconds + $options->improvementSeconds) + 60;
        if (function_exists('set_time_limit')) {
            @set_time_limit($timeLimit);
        }
        self::raiseMemoryLimit((string) Config::get('solver.memory_limit', '512M'));
        $lastCheck = 0.0;
        $cancel = function () use ($genId, &$lastCheck, $options): bool {
            if ($options->shouldCancel && ($options->shouldCancel)()) {
                return true;
            }
            $now = microtime(true);
            if ($now - $lastCheck < 0.5) {
                return false;
            }
            $lastCheck = $now;
            return $this->timetables->cancelRequested($genId);
        };
        $solverOptions = new SolverOptions($options->timeLimitSeconds, $options->nodeLimit, $options->improvementSeconds,
            $options->maxDomainValues, $cancel);
        $result = (new Solver($problem, $solverOptions))->solve();
        $metrics = [
            'search_nodes' => $result->nodes,
            'duration_ms' => (int) round((microtime(true) - $t0) * 1000),
            'peak_memory_kb' => (int) (memory_get_peak_usage(true) / 1024),
        ];

        if (!$result->solved()) {
            [$status, $message] = match ($result->status) {
                SolverResult::INFEASIBLE => ['infeasible', 'An exhaustive search proved that no timetable satisfies every hard constraint.'],
                SolverResult::CANCELLED => ['cancelled', 'Generation was cancelled.'],
                SolverResult::BUDGET_EXHAUSTED => ['timed_out', 'The search stopped (' . $result->budgetReason . ') before finding a timetable. '
                    . 'This does not prove that none exists: raise the limits, relax constraints or add capacity.'],
                default => ['failed', 'The search ended without a timetable but was not exhaustive, so this is not a proof that none exists.'],
            };
            $this->timetables->updateGeneration($genId, $metrics + [
                'status' => $status, 'finished_at' => 'UTC_TIMESTAMP()',
                'scheduled_sessions' => 0, 'unscheduled_sessions' => $problem->requiredSessionCount(),
                'error_message' => mb_substr($message, 0, 500),
                'diagnostics' => ['kind' => 'search', 'proof' => $status === 'infeasible', 'solver_status' => $result->status,
                    'budget_reason' => $result->budgetReason, 'best_partial_placed' => count($result->placements),
                    'unplaced' => array_slice($result->unplaced, 0, 50), 'unplaced_total' => count($result->unplaced)],
            ]);
            return ['status' => $status, 'message' => $message];
        }

        $quality = (new QualityScorer($problem))->score($result->placements);
        $fingerprint = $problem->fingerprint();
        try {
            $this->db->transaction(function () use ($genId, $problem, $result, $metrics, $quality, $fingerprint): void {
            $this->persist($genId, $problem, $result);
            // Validate what is actually stored, not the solver's in-memory answer.
            $stored = TimetableRepository::toValidatorEntries($this->timetables->entries($genId));
            $report = (new TimetableValidator())->validate($problem, $stored, $problem->termId);
            if (!$report['valid'] || count($stored) !== count($result->placements)) {
                throw new GenerationValidationFailed($report);
            }
            $this->timetables->updateGeneration($genId, $metrics + [
                'status' => 'succeeded', 'validation_status' => 'valid', 'validated_fingerprint' => $fingerprint,
                'validated_at' => 'UTC_TIMESTAMP()', 'finished_at' => 'UTC_TIMESTAMP()',
                'scheduled_sessions' => count($stored), 'unscheduled_sessions' => 0,
                'quality_penalty' => $quality['penalty'], 'quality_breakdown' => $quality + ['improvement' => $result->improvement],
                'validation_report' => $report,
                'diagnostics' => ['kind' => 'success', 'complete_search' => $result->complete],
            ]);
            });
        } catch (GenerationValidationFailed $e) {
            // All entries were rolled back; record why, outside the failed transaction.
            Logger::error('Generated timetable failed independent validation', ['generation_id' => $genId, 'summary' => $e->report['summary']]);
            $this->timetables->updateGeneration($genId, $metrics + ['status' => 'failed', 'validation_status' => 'invalid',
                'finished_at' => 'UTC_TIMESTAMP()', 'validation_report' => $e->report, 'error_message' => mb_substr($e->getMessage(), 0, 500)]);
            return ['status' => 'failed', 'message' => $e->getMessage() . ' The published timetable was not changed.'];
        }
        return ['status' => 'succeeded', 'message' => sprintf('Timetable generated: %d sessions scheduled, all hard constraints verified. Review it, then publish.', count($result->placements))];
    }

    /** Raise memory_limit to $wanted for this request only; never lowers it. */
    public static function raiseMemoryLimit(string $wanted): void
    {
        $bytes = static function (string $v): int {
            $v = trim($v);
            if ($v === '-1') {
                return PHP_INT_MAX;
            }
            $n = (int) $v;
            return match (strtoupper(substr($v, -1))) { 'G' => $n << 30, 'M' => $n << 20, 'K' => $n << 10, default => $n };
        };
        if ($bytes($wanted) > $bytes((string) ini_get('memory_limit'))) {
            @ini_set('memory_limit', $wanted);
        }
    }

    /** Separate method so tests can inject a failure in the middle of the write. */
    protected function persist(int $genId, Problem $problem, SolverResult $result): void
    {
        $this->timetables->insertEntries($genId, $problem, $result->placements);
    }
}
