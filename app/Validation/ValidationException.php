<?php
declare(strict_types=1);

namespace App\Validation;

/** Carries field => message errors back to the form, which re-displays the submitted values. */
final class ValidationException extends \RuntimeException
{
    /** @param array<string,string> $errors */
    public function __construct(public readonly array $errors)
    {
        parent::__construct('The submitted data is invalid.');
    }
}
