<?php
declare(strict_types=1);

namespace App\Support;

use RuntimeException;

/** An exception whose message is safe to show to the user, with an HTTP status. */
class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message, $status);
    }
}
