<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\DomainException;

/** The persisted candidate timetable failed independent validation; the write was rolled back. */
final class GenerationValidationFailed extends DomainException
{
    public function __construct(public readonly array $report)
    {
        parent::__construct('The generated timetable failed independent validation and was discarded ('
            . $report['summary']['violations'] . ' violation(s)).');
    }
}
