<?php
declare(strict_types=1);

namespace App\Scheduling;

/** A structured, user-presentable finding about the scheduling input or outcome. */
final class Diagnostic
{
    public const ERROR = 'error';     // proven to make a valid timetable impossible
    public const WARNING = 'warning'; // suspicious but not proven blocking

    public function __construct(
        public readonly string $level,
        public readonly string $code,
        public readonly string $message,
        public readonly array $affected = [],
    ) {
    }

    public function toArray(): array
    {
        return ['level' => $this->level, 'code' => $this->code, 'message' => $this->message, 'affected' => $this->affected];
    }

    /** @param list<array> $rows @return list<self> */
    public static function fromArrays(array $rows): array
    {
        return array_map(static fn(array $r) => new self((string) $r['level'], (string) $r['code'], (string) $r['message'], (array) ($r['affected'] ?? [])), $rows);
    }
}
