<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Support\Database;

/**
 * Generic CRUD for a single table. TABLE, COLUMNS and ORDER are class constants,
 * never user input, so the only dynamic SQL fragments are allow-listed identifiers.
 */
abstract class TableRepository
{
    protected const TABLE = '';
    /** @var list<string> writable columns */
    protected const COLUMNS = [];
    protected const ORDER = 'id';

    public function __construct(protected Database $db)
    {
    }

    /** @return list<array<string,mixed>> */
    public function all(): array
    {
        return $this->db->all('SELECT * FROM `' . static::TABLE . '` ORDER BY ' . static::ORDER);
    }

    /** @return array<string,mixed>|null */
    public function find(int $id): ?array
    {
        return $this->db->one('SELECT * FROM `' . static::TABLE . '` WHERE id = ?', [$id]);
    }

    public function insert(array $data): int
    {
        $data = $this->filter($data);
        $cols = array_keys($data);
        $sql = sprintf('INSERT INTO `%s` (%s) VALUES (%s)', static::TABLE,
            implode(', ', array_map(static fn($c) => "`$c`", $cols)), implode(', ', array_fill(0, count($cols), '?')));
        return $this->db->insert($sql, array_values($data));
    }

    public function update(int $id, array $data): bool
    {
        $data = $this->filter($data);
        if (!$data) {
            return false;
        }
        $set = implode(', ', array_map(static fn($c) => "`$c` = ?", array_keys($data)));
        $stmt = $this->db->run(sprintf('UPDATE `%s` SET %s WHERE id = ?', static::TABLE, $set), [...array_values($data), $id]);
        return $stmt->rowCount() > 0 || $this->find($id) !== null;
    }

    public function delete(int $id): bool
    {
        return $this->db->run('DELETE FROM `' . static::TABLE . '` WHERE id = ?', [$id])->rowCount() > 0;
    }

    public function count(): int
    {
        return (int) $this->db->value('SELECT COUNT(*) FROM `' . static::TABLE . '`');
    }

    private function filter(array $data): array
    {
        return array_intersect_key($data, array_flip(static::COLUMNS));
    }
}
