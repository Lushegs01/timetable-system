<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Scheduling\TermConfig;

final class TermRepository extends TableRepository
{
    protected const TABLE = 'terms';
    protected const COLUMNS = ['academic_year_id', 'name', 'starts_on', 'ends_on', 'status', 'teaching_days', 'day_start_minute',
        'day_end_minute', 'slot_minutes', 'break_start_minute', 'break_end_minute', 'max_course_sessions_per_day',
        'max_consecutive_minutes', 'preferred_start_minute', 'preferred_end_minute', 'soft_weights', 'created_at', 'updated_at'];
    protected const ORDER = 'id';

    /** Terms with their academic year, newest first. */
    public function listWithYear(): array
    {
        return $this->db->all("SELECT t.*, y.name AS year_name, CONCAT(y.name, ' - ', t.name) AS label
            FROM terms t JOIN academic_years y ON y.id = t.academic_year_id
            ORDER BY (t.status = 'archived'), y.name DESC, t.id DESC");
    }

    public function findWithYear(int $id): ?array
    {
        return $this->db->one("SELECT t.*, y.name AS year_name, CONCAT(y.name, ' - ', t.name) AS label
            FROM terms t JOIN academic_years y ON y.id = t.academic_year_id WHERE t.id = ?", [$id]);
    }

    public function years(): array
    {
        return $this->db->all('SELECT * FROM academic_years ORDER BY name DESC');
    }

    public function insertYear(string $name, ?string $start, ?string $end): int
    {
        return $this->db->insert('INSERT INTO academic_years (name, starts_on, ends_on) VALUES (?, ?, ?)', [$name, $start, $end]);
    }

    public function deleteYear(int $id): bool
    {
        return $this->db->run('DELETE FROM academic_years WHERE id = ?', [$id])->rowCount() > 0;
    }

    public function defaultTermId(): ?int
    {
        $id = $this->db->value("SELECT t.id FROM terms t ORDER BY (t.status = 'active') DESC, (t.status = 'planning') DESC, t.id DESC LIMIT 1");
        return $id === null ? null : (int) $id;
    }

    public static function config(array $t): TermConfig
    {
        $weights = TermConfig::DEFAULT_WEIGHTS;
        if (!empty($t['soft_weights'])) {
            $custom = json_decode((string) $t['soft_weights'], true);
            if (is_array($custom)) {
                foreach ($custom as $k => $v) {
                    if (isset($weights[$k]) && is_numeric($v) && $v >= 0) {
                        $weights[$k] = (float) $v;
                    }
                }
            }
        }
        $int = static fn($v) => $v === null ? null : (int) $v;
        return new TermConfig(
            array_values(array_filter(explode(',', (string) $t['teaching_days']))),
            (int) $t['day_start_minute'], (int) $t['day_end_minute'], (int) $t['slot_minutes'],
            $int($t['break_start_minute']), $int($t['break_end_minute']),
            (int) $t['max_course_sessions_per_day'], (int) $t['max_consecutive_minutes'],
            $int($t['preferred_start_minute']), $int($t['preferred_end_minute']), $weights,
        );
    }
}
