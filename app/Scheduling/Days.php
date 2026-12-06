<?php
declare(strict_types=1);

namespace App\Scheduling;

final class Days
{
    public const ALL = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    public const LABELS = ['Mon' => 'Monday', 'Tue' => 'Tuesday', 'Wed' => 'Wednesday', 'Thu' => 'Thursday',
        'Fri' => 'Friday', 'Sat' => 'Saturday', 'Sun' => 'Sunday'];

    public static function isValid(string $d): bool
    {
        return in_array($d, self::ALL, true);
    }

    /** @param list<string> $days @return list<string> in calendar order, de-duplicated */
    public static function normalise(array $days): array
    {
        return array_values(array_filter(self::ALL, static fn($d) => in_array($d, $days, true)));
    }

    public static function order(string $d): int
    {
        $i = array_search($d, self::ALL, true);
        return $i === false ? 99 : (int) $i;
    }
}
