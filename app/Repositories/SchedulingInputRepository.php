<?php
declare(strict_types=1);

namespace App\Repositories;

use App\Scheduling\AvailabilityBlock;
use App\Scheduling\Hall;
use App\Scheduling\Problem;
use App\Scheduling\Requirement;
use App\Support\Database;
use App\Support\DomainException;

/** Loads the complete scheduling input of one term in a fixed, small number of queries. */
final class SchedulingInputRepository
{
    public function __construct(private Database $db)
    {
    }

    public function loadProblem(int $termId): Problem
    {
        $term = $this->db->one('SELECT * FROM terms WHERE id = ?', [$termId]);
        if (!$term) {
            throw new DomainException('Academic term not found.');
        }
        $config = TermRepository::config($term);

        $halls = [];
        foreach ($this->db->all('SELECT id, name, capacity, room_type, campus, is_active FROM halls') as $h) {
            $halls[(int) $h['id']] = new Hall((int) $h['id'], $h['name'], (int) $h['capacity'], $h['room_type'],
                $h['campus'] !== null && $h['campus'] !== '' ? $h['campus'] : null, (int) $h['is_active'] === 1);
        }
        $lecturers = [];
        foreach ($this->db->all('SELECT id, name FROM lecturers') as $l) {
            $lecturers[(int) $l['id']] = $l['name'];
        }
        $cohorts = [];
        foreach ($this->db->all('SELECT id, name, size FROM cohorts') as $c) {
            $cohorts[(int) $c['id']] = ['name' => $c['name'], 'size' => (int) $c['size']];
        }

        $offLect = [];
        foreach ($this->db->all('SELECT ol.offering_id, ol.lecturer_id FROM offering_lecturers ol
                JOIN course_offerings o ON o.id = ol.offering_id WHERE o.term_id = ?', [$termId]) as $r) {
            $offLect[(int) $r['offering_id']][] = (int) $r['lecturer_id'];
        }
        $offCoh = [];
        foreach ($this->db->all('SELECT oc.offering_id, oc.cohort_id FROM offering_cohorts oc
                JOIN course_offerings o ON o.id = oc.offering_id WHERE o.term_id = ?', [$termId]) as $r) {
            $offCoh[(int) $r['offering_id']][] = (int) $r['cohort_id'];
        }
        $requirements = [];
        foreach ($this->db->all('SELECT r.*, o.course_id, c.code, c.title FROM session_requirements r
                JOIN course_offerings o ON o.id = r.offering_id JOIN courses c ON c.id = o.course_id
                WHERE o.term_id = ? ORDER BY r.id', [$termId]) as $r) {
            $oid = (int) $r['offering_id'];
            // A requirement-level lecturer/cohort overrides the offering's (e.g. a lab group).
            $lect = $r['lecturer_id'] !== null ? [(int) $r['lecturer_id']] : ($offLect[$oid] ?? []);
            $coh = $r['cohort_id'] !== null ? [(int) $r['cohort_id']] : ($offCoh[$oid] ?? []);
            sort($lect);
            sort($coh);
            $attendance = 0;
            foreach ($coh as $c) {
                $attendance += $cohorts[$c]['size'] ?? 0;
            }
            $requirements[(int) $r['id']] = new Requirement((int) $r['id'], $oid, (int) $r['course_id'], $r['code'], $r['title'],
                $r['session_type'], (int) $r['sessions_per_week'], (int) $r['duration_minutes'], $r['required_room_type'],
                $lect, $coh, $attendance);
        }

        $blocks = [];
        foreach ($this->db->all('SELECT * FROM availability_blocks WHERE term_id IS NULL OR term_id = ?', [$termId]) as $b) {
            [$type, $id] = $b['lecturer_id'] !== null ? ['lecturer', $b['lecturer_id']]
                : ($b['cohort_id'] !== null ? ['cohort', $b['cohort_id']] : ['hall', $b['hall_id']]);
            if ($id === null) {
                continue;
            }
            $blocks[] = new AvailabilityBlock($type, (int) $id, $b['day'], (int) $b['start_minute'], (int) $b['end_minute'], $b['kind']);
        }
        return new Problem($termId, $config, $halls, $lecturers, $cohorts, $requirements, $blocks);
    }
}
