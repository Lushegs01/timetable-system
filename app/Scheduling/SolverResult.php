<?php
declare(strict_types=1);

namespace App\Scheduling;

final class SolverResult
{
    public const SOLVED = 'solved';
    /** Exhaustive search finished without a solution: no valid timetable exists. */
    public const INFEASIBLE = 'infeasible';
    /** Time or node budget ran out. This is NOT a proof that no timetable exists. */
    public const BUDGET_EXHAUSTED = 'budget_exhausted';
    public const CANCELLED = 'cancelled';
    /** Search finished without a solution, but hall candidates were trimmed: not a proof. */
    public const NOT_FOUND_INCOMPLETE = 'not_found_incomplete';

    /**
     * @param list<Placement> $placements  complete solution, or best partial assignment when not solved
     * @param list<array> $unplaced        sessions missing from $placements with reasons
     */
    public function __construct(
        public readonly string $status,
        public readonly array $placements,
        public readonly array $unplaced,
        public readonly int $nodes,
        public readonly int $elapsedMs,
        public readonly bool $complete,
        public readonly string $budgetReason = '',
        public readonly array $improvement = [],
    ) {
    }

    public function solved(): bool
    {
        return $this->status === self::SOLVED;
    }
}
