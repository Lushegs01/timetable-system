<?php
declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/** A business-rule failure whose message is safe to display to the user. */
class DomainException extends RuntimeException
{
}
