<?php
declare(strict_types=1);

namespace App\Scheduling;

final class SolverOptions
{
    /** @param (callable():bool)|null $shouldCancel polled periodically; return true to stop */
    public function __construct(
        public readonly float $timeLimitSeconds = 20.0,
        public readonly int $nodeLimit = 2_000_000,
        public readonly float $improvementSeconds = 2.0,
        public readonly int $maxDomainValues = 1_500_000,
        public $shouldCancel = null,
    ) {
    }

    public function toArray(): array
    {
        return ['time_limit_seconds' => $this->timeLimitSeconds, 'node_limit' => $this->nodeLimit,
            'improvement_seconds' => $this->improvementSeconds, 'max_domain_values' => $this->maxDomainValues];
    }
}
