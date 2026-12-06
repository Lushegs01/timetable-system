<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\DomainException;

final class PublicationRejected extends DomainException
{
    public function __construct(public readonly array $report)
    {
        parent::__construct('This timetable no longer satisfies every hard constraint with the current data ('
            . $report['summary']['violations'] . ' violation(s)) and cannot be published. Generate a new timetable.');
    }
}
