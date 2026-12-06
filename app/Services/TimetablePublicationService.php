<?php
declare(strict_types=1);

namespace App\Services;

use App\Repositories\SchedulingInputRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\TimetableValidator;
use App\Support\Database;
use App\Support\DomainException;

/**
 * Validation, publication and staleness of timetable versions.
 *
 * A generation's "validated_fingerprint" records the exact scheduling input it
 * was last proven valid against. When the current input fingerprint differs the
 * timetable is STALE; publishing always re-validates against the current data,
 * so an outdated schedule can never be (re)published as valid.
 */
final class TimetablePublicationService
{
    public function __construct(
        private Database $db,
        private SchedulingInputRepository $inputs,
        private TimetableRepository $timetables,
    ) {
    }

    /** Re-run the independent validator against current data and store the result. */
    public function revalidate(int $generationId, ?int $userId = null): array
    {
        $gen = $this->timetables->findGeneration($generationId) ?? throw new DomainException('Timetable version not found.');
        if ($gen['status'] !== 'succeeded') {
            throw new DomainException('Only successfully generated timetables can be validated.');
        }
        $problem = $this->inputs->loadProblem((int) $gen['term_id']);
        $entries = TimetableRepository::toValidatorEntries($this->timetables->entries($generationId));
        $report = (new TimetableValidator())->validate($problem, $entries, (int) $gen['term_id']);
        $this->timetables->updateGeneration($generationId, [
            'validation_status' => $report['valid'] ? 'valid' : 'invalid',
            'validated_fingerprint' => $report['valid'] ? $problem->fingerprint() : null,
            'validated_at' => 'UTC_TIMESTAMP()',
            'validation_report' => $report,
        ]);
        AuditLogger::record($this->db, $userId, 'timetable.validate', 'timetable_generation', $generationId, ['valid' => $report['valid']]);
        return $report;
    }

    /**
     * Atomically make $generationId the published timetable of its term. The term
     * row is locked, the generation is re-validated against current data inside
     * the same transaction, and only then is the pointer switched. The previously
     * published version stays stored and can be re-published later.
     */
    public function publish(int $generationId, int $userId): array
    {
        try {
            return $this->publishInTransaction($generationId, $userId);
        } catch (PublicationRejected $e) {
            $this->timetables->updateGeneration($generationId, ['validation_status' => 'invalid', 'validated_fingerprint' => null,
                'validated_at' => 'UTC_TIMESTAMP()', 'validation_report' => $e->report]);
            AuditLogger::record($this->db, $userId, 'timetable.publish.rejected', 'timetable_generation', $generationId,
                ['violations' => $e->report['summary']['violations']]);
            throw $e;
        }
    }

    private function publishInTransaction(int $generationId, int $userId): array
    {
        return $this->db->transaction(function () use ($generationId, $userId): array {
            $gen = $this->db->one('SELECT * FROM timetable_generations WHERE id = ? FOR UPDATE', [$generationId])
                ?? throw new DomainException('Timetable version not found.');
            $term = $this->db->one('SELECT id, published_generation_id FROM terms WHERE id = ? FOR UPDATE', [(int) $gen['term_id']]);
            if ($gen['status'] !== 'succeeded') {
                throw new DomainException('Only a successfully generated timetable can be published.');
            }
            $problem = $this->inputs->loadProblem((int) $gen['term_id']);
            $entries = TimetableRepository::toValidatorEntries($this->timetables->entries($generationId));
            $report = (new TimetableValidator())->validate($problem, $entries, (int) $gen['term_id']);
            if (!$report['valid']) {
                // Persist the failed validation outside this (rolled back) transaction.
                throw new PublicationRejected($report);
            }
            $this->db->run('UPDATE terms SET published_generation_id = ?, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$generationId, (int) $gen['term_id']]);
            $this->timetables->updateGeneration($generationId, [
                'validation_status' => 'valid', 'validated_fingerprint' => $problem->fingerprint(),
                'validated_at' => 'UTC_TIMESTAMP()', 'validation_report' => $report,
            ]);
            $this->db->run('UPDATE timetable_generations SET published_at = UTC_TIMESTAMP(), published_by = ? WHERE id = ?', [$userId, $generationId]);
            AuditLogger::record($this->db, $userId, 'timetable.publish', 'timetable_generation', $generationId,
                ['term_id' => (int) $gen['term_id'], 'previous' => $term['published_generation_id']]);
            return $report;
        });
    }

    public function unpublish(int $termId, int $userId): void
    {
        $this->db->transaction(function () use ($termId, $userId): void {
            $prev = $this->db->value('SELECT published_generation_id FROM terms WHERE id = ? FOR UPDATE', [$termId]);
            $this->db->run('UPDATE terms SET published_generation_id = NULL, updated_at = UTC_TIMESTAMP() WHERE id = ?', [$termId]);
            AuditLogger::record($this->db, $userId, 'timetable.unpublish', 'term', $termId, ['previous' => $prev]);
        });
    }

    /**
     * Status of a generation relative to the current data.
     * @return array{stale:bool, current_fingerprint:string, valid_now:?bool, report:?array}
     */
    public function freshness(array $generation, bool $revalidateIfStale = true): array
    {
        $problem = $this->inputs->loadProblem((int) $generation['term_id']);
        $current = $problem->fingerprint();
        $stale = $generation['validated_fingerprint'] === null || $generation['validated_fingerprint'] !== $current;
        $report = null;
        if ($stale && $revalidateIfStale && $generation['status'] === 'succeeded') {
            $entries = TimetableRepository::toValidatorEntries($this->timetables->entries((int) $generation['id']));
            $report = (new TimetableValidator())->validate($problem, $entries, (int) $generation['term_id']);
        }
        return ['stale' => $stale, 'current_fingerprint' => $current, 'valid_now' => $stale ? ($report['valid'] ?? null) : true, 'report' => $report];
    }
}
