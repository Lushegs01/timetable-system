<?php
declare(strict_types=1);

namespace App\Support;

use App\Repositories\TermRepository;

/** The academic term the user is working in (?term=ID, remembered in the session). */
final class TermContext
{
    private static array|null|false $current = false;

    public static function current(): ?array
    {
        if (self::$current !== false) {
            return self::$current;
        }
        $repo = new TermRepository(Database::instance());
        $id = int_param($_GET, 'term') ?? (is_int($_SESSION['_term'] ?? null) ? $_SESSION['_term'] : null);
        $term = $id ? $repo->findWithYear($id) : null;
        if (!$term && ($def = $repo->defaultTermId())) {
            $term = $repo->findWithYear($def);
        }
        if ($term) {
            $_SESSION['_term'] = (int) $term['id'];
        }
        return self::$current = $term;
    }

    public static function id(): ?int
    {
        $t = self::current();
        return $t ? (int) $t['id'] : null;
    }

    public static function all(): array
    {
        return (new TermRepository(Database::instance()))->listWithYear();
    }
}
