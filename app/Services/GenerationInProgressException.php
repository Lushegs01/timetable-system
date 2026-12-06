<?php
declare(strict_types=1);

namespace App\Services;

use App\Support\DomainException;

final class GenerationInProgressException extends DomainException
{
}
