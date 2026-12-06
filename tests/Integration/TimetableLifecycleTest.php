<?php
declare(strict_types=1);

namespace Tests\Integration;

use App\Repositories\SchedulingInputRepository;
use App\Repositories\TimetableRepository;
use App\Scheduling\Problem;
use App\Scheduling\SolverOptions;
use App\Scheduling\SolverResult;
use App\Services\GenerationInProgressException;
use App\Services\PublicationRejected;
use App\Services\TimetableGenerationService;
use App\Services\TimetablePublicationService;
use App\Support\Config;
use App\Support\Database;
use Tests\Support\DatabaseTestCase;

final class TimetableLifecycleTest extends DatabaseTestCase
{
    private function gen(?Database $db = null): TimetableGenerationService
    {
        $db ??= $this->db();
        return new TimetableGenerationService($db, new SchedulingInputRepository($db), new TimetableRepository($db));
    }

    private function pub(): TimetablePublicationService
    {
        return new TimetablePublicationService($this->db(), new SchedulingInputRepository($this->db()), new TimetableRepository($this->db()));
    }

    private function opts(): SolverOptions
    {
        return new SolverOptions(10, 500_000, 0.2);
    }

    public function testGenerateOriginalSeedValidatesAndPublishes(): void
    {
        $f = $this->fixtures();
        $admin = $f->user('admin@example.test');
        $term = $f->originalSeed();
        $out = $this->gen()->generate($term, $admin, bin2hex(random_bytes(16)), $this->opts());
        $this->assertSame('succeeded', $out['status'], $out['message']);
        $g = (new TimetableRepository($this->db()))->findGeneration($out['generation_id']);
        $this->assertSame('valid', $g['validation_status']);
        $this->assertSame(9, (int) $g['scheduled_sessions']);
        $this->assertNotNull($g['quality_penalty']);
        $this->assertNull((new TimetableRepository($this->db()))->publishedGenerationId($term), 'not auto-published');

        $report = $this->pub()->publish($out['generation_id'], $admin);
        $this->assertTrue($report['valid']);
        $this->assertSame($out['generation_id'], (new TimetableRepository($this->db()))->publishedGenerationId($term));
        // snapshot rows exist for every entry
        $this->assertSame(9, (int) $this->db()->value('SELECT COUNT(*) FROM timetable_entry_lecturers l JOIN timetable_entries e ON e.id = l.entry_id WHERE e.generation_id = ?', [$out['generation_id']]));
        $this->assertSame(1, (int) $this->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'timetable.publish'"));
    }

    /** Test L: a failed generation never destroys or replaces the published timetable. */
    public function testL_failedGenerationLeavesPublishedTimetableIntact(): void
    {
        $f = $this->fixtures();
        $admin = $f->user('admin@example.test');
        $term = $f->originalSeed();
        $first = $this->gen()->generate($term, $admin, null, $this->opts())['generation_id'];
        $this->pub()->publish($first, $admin);
        $before = $this->db()->all('SELECT day, start_minute, hall_id, course_code FROM timetable_entries WHERE generation_id = ? ORDER BY id', [$first]);

        // (a) the database write fails half way through
        $db = $this->db();
        $failing = new class($db, new SchedulingInputRepository($db), new TimetableRepository($db)) extends TimetableGenerationService {
            protected function persist(int $genId, Problem $problem, SolverResult $result): void
            {
                $half = array_slice($result->placements, 0, intdiv(count($result->placements), 2));
                $this->timetables->insertEntries($genId, $problem, $half);
                throw new \RuntimeException('simulated connection loss during write');
            }
        };
        $out = $failing->generate($term, $admin, null, $this->opts());
        $this->assertSame('failed', $out['status']);
        $this->assertSame(0, (new TimetableRepository($db))->entryCount($out['generation_id']), 'partial write rolled back');
        $this->assertSame('failed', $db->value('SELECT status FROM timetable_generations WHERE id = ?', [$out['generation_id']]));

        // (b) the input becomes impossible
        $db->run("UPDATE halls SET capacity = 10");
        $out2 = $this->gen()->generate($term, $admin, null, $this->opts());
        $this->assertSame('infeasible', $out2['status']);

        $this->assertSame($first, (new TimetableRepository($db))->publishedGenerationId($term));
        $after = $db->all('SELECT day, start_minute, hall_id, course_code FROM timetable_entries WHERE generation_id = ? ORDER BY id', [$first]);
        $this->assertSame($before, $after, 'published entries untouched');
    }

    /** Test M: concurrent generation is refused instead of corrupting state. */
    public function testM_concurrentGenerationIsRefused(): void
    {
        $f = $this->fixtures();
        $term = $f->originalSeed();
        // Another "request" (separate DB connection) holds the term's generation lock.
        $other = Database::connect((array) Config::get('db'));
        $this->assertSame(1, (int) $other->value('SELECT GET_LOCK(?, 0)', [TimetableGenerationService::lockName($term)]));
        try {
            $this->gen()->generate($term, null, null, $this->opts());
            $this->fail('second generation should be refused');
        } catch (GenerationInProgressException $e) {
            $this->assertStringContainsString('already being generated', $e->getMessage());
        }
        $this->assertSame(0, (int) $this->db()->value('SELECT COUNT(*) FROM timetable_generations'));
        // other terms are not blocked
        $term2 = $f->term('Semester 2');
        $f->offering($term2, $f->course('X1'), [$f->lecturer('LX')], [$f->cohort('CX', 10)]);
        $this->assertSame('succeeded', $this->gen()->generate($term2, null, null, $this->opts())['status']);
        $other->value('SELECT RELEASE_LOCK(?)', [TimetableGenerationService::lockName($term)]);
        $this->assertSame('succeeded', $this->gen()->generate($term, null, null, $this->opts())['status']);
    }

    public function testM_parallelProcessesProduceConsistentState(): void
    {
        $f = $this->fixtures();
        $term = $f->originalSeed();
        $script = APP_ROOT . '/tests/fixtures/generate_once.php';
        $procs = [];
        for ($i = 0; $i < 4; $i++) {
            $procs[] = proc_open([PHP_BINARY, $script, (string) $term], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes[$i], null, null);
        }
        $results = [];
        foreach ($procs as $i => $p) {
            $results[] = trim(stream_get_contents($pipes[$i][1]) . stream_get_contents($pipes[$i][2]));
            proc_close($p);
        }
        foreach ($results as $r) {
            $this->assertMatchesRegularExpression('/^(succeeded|in_progress)$/', $r, 'unexpected outcome: ' . $r);
        }
        $this->assertContains('succeeded', $results);
        $this->assertSame(0, (int) $this->db()->value("SELECT COUNT(*) FROM timetable_generations WHERE status NOT IN ('succeeded')"));
        foreach ($this->db()->all('SELECT id, scheduled_sessions FROM timetable_generations') as $g) {
            $this->assertSame((int) $g['scheduled_sessions'], (new TimetableRepository($this->db()))->entryCount((int) $g['id']));
        }
    }

    public function testIdempotentRequestTokenAndOrphanRecovery(): void
    {
        $f = $this->fixtures();
        $term = $f->originalSeed();
        $token = bin2hex(random_bytes(16));
        $a = $this->gen()->generate($term, null, $token, $this->opts());
        $b = $this->gen()->generate($term, null, $token, $this->opts());
        $this->assertTrue($b['duplicate']);
        $this->assertSame($a['generation_id'], $b['generation_id']);
        $this->assertSame(1, (int) $this->db()->value('SELECT COUNT(*) FROM timetable_generations'));

        // a run left 'running' by a killed process is recovered on the next generation
        $this->db()->run("INSERT INTO timetable_generations (term_id, status, started_at) VALUES (?, 'running', UTC_TIMESTAMP())", [$term]);
        $this->gen()->generate($term, null, null, $this->opts());
        $this->assertSame(0, (int) $this->db()->value("SELECT COUNT(*) FROM timetable_generations WHERE status = 'running'"));
        $this->assertSame(1, (int) $this->db()->value("SELECT COUNT(*) FROM timetable_generations WHERE status = 'failed' AND error_message LIKE 'Interrupted%'"));
    }

    /** Test N: changing scheduling input makes the timetable stale and blocks invalid re-publication. */
    public function testN_staleInputIsDetectedAndRevalidated(): void
    {
        $f = $this->fixtures();
        $admin = $f->user('admin@example.test');
        $term = $f->originalSeed();
        $gid = $this->gen()->generate($term, $admin, null, $this->opts())['generation_id'];
        $this->pub()->publish($gid, $admin);
        $repo = new TimetableRepository($this->db());

        $fresh = $this->pub()->freshness($repo->findGeneration($gid));
        $this->assertFalse($fresh['stale']);

        // Harmless change (a new, unused hall): stale, but still valid.
        $f->hall('Hall C', 30);
        $s = $this->pub()->freshness($repo->findGeneration($gid));
        $this->assertTrue($s['stale']);
        $this->assertTrue($s['valid_now']);

        // Year 1 grows beyond every hall: stale AND invalid; publication must be refused.
        $this->db()->run("UPDATE cohorts SET size = 500 WHERE name = 'Year 1'");
        $s = $this->pub()->freshness($repo->findGeneration($gid));
        $this->assertTrue($s['stale']);
        $this->assertFalse($s['valid_now']);
        $this->assertContains('CAPACITY_EXCEEDED', array_column($s['report']['hard_constraint_violations'], 'type'));
        try {
            $this->pub()->publish($gid, $admin);
            $this->fail('stale invalid timetable must not be publishable');
        } catch (PublicationRejected $e) {
            $this->assertFalse($e->report['valid']);
        }
        $this->assertSame('invalid', $repo->findGeneration($gid)['validation_status']);

        // Lecturer swap on a course is also detected.
        $this->db()->run("UPDATE cohorts SET size = 75 WHERE name = 'Year 1'");
        $this->db()->run("UPDATE offering_lecturers ol JOIN course_offerings o ON o.id = ol.offering_id JOIN courses c ON c.id = o.course_id
            SET ol.lecturer_id = (SELECT id FROM lecturers WHERE name = 'Dr. Musa') WHERE c.code = 'CS101'");
        $report = $this->pub()->revalidate($gid, $admin);
        $this->assertContains('LECTURER_ASSIGNMENT_CHANGED', array_column($report['hard_constraint_violations'], 'type'));
    }

    /** Test O: timetables of different terms never overwrite or contaminate each other. */
    public function testO_academicPeriodsAreSeparated(): void
    {
        $f = $this->fixtures();
        $admin = $f->user('admin@example.test');
        $t1 = $f->originalSeed();
        $t2 = $f->term('Semester 2', 'Mon,Tue', 480, 720, 30);
        $l = $f->lecturer('Dr. Two');
        $k = $f->cohort('Year 9', 20);
        $f->hall('Room 2', 30);
        $f->offering($t2, $f->course('CS900'), [$l], [$k], 2, 90);

        $g1 = $this->gen()->generate($t1, $admin, null, $this->opts())['generation_id'];
        $this->pub()->publish($g1, $admin);
        $g2 = $this->gen()->generate($t2, $admin, null, $this->opts())['generation_id'];
        $this->pub()->publish($g2, $admin);
        $repo = new TimetableRepository($this->db());
        $this->assertSame($g1, $repo->publishedGenerationId($t1));
        $this->assertSame($g2, $repo->publishedGenerationId($t2));
        $this->assertSame(['CS900'], array_values(array_unique(array_column($repo->entries($g2), 'course_code'))));
        $this->assertNotContains('CS900', array_column($repo->entries($g1), 'course_code'));
        $this->assertSame(2, count($repo->entries($g2)));
        foreach ($repo->entries($g2) as $e) {
            $this->assertSame(90, $e['end_minute'] - $e['start_minute']);
        }
        // Validating a term-2 timetable against term-1 input is flagged.
        $p1 = (new SchedulingInputRepository($this->db()))->loadProblem($t1);
        $report = (new \App\Scheduling\TimetableValidator())->validate($p1, TimetableRepository::toValidatorEntries($repo->entries($g2)), $t2);
        $this->assertContains('TERM_MISMATCH', array_column($report['hard_constraint_violations'], 'type'));
        // Re-publishing an older version of term 1 works and leaves term 2 alone.
        $g1b = $this->gen()->generate($t1, $admin, null, $this->opts())['generation_id'];
        $this->pub()->publish($g1b, $admin);
        $this->pub()->publish($g1, $admin);
        $this->assertSame($g1, $repo->publishedGenerationId($t1));
        $this->assertSame($g2, $repo->publishedGenerationId($t2));
    }

    public function testCancellationRequestStopsRunningSearch(): void
    {
        $f = $this->fixtures();
        $term = $f->term('Big', 'Mon,Tue,Wed,Thu,Fri', 480, 1080, 30, 1);
        // A load large enough that the search needs well over 256 nodes.
        $p = (new \App\Scheduling\DatasetGenerator(3))->generate(\App\Scheduling\DatasetGenerator::SIZES['large']);
        $halls = [];
        foreach ($p->halls as $h) {
            $halls[$h->id] = $f->hall($h->name, $h->capacity, $h->roomType);
        }
        $lect = [];
        $coh = [];
        foreach ($p->requirements as $r) {
            foreach ($r->lecturerIds as $l) {
                $lect[$l] ??= $f->lecturer("Lecturer $l");
            }
            foreach ($r->cohortIds as $c) {
                $coh[$c] ??= $f->cohort($p->cohorts[$c]['name'], $p->cohorts[$c]['size']);
            }
            $f->offering($term, $f->course('K' . $r->id), array_map(fn($l) => $lect[$l], $r->lecturerIds),
                array_map(fn($c) => $coh[$c], $r->cohortIds), $r->sessionsPerWeek, $r->durationMinutes, $r->sessionType, $r->roomType);
        }
        $opts = new SolverOptions(10, PHP_INT_MAX, 0, 1_500_000, fn() => true);
        $out = $this->gen()->generate($term, null, null, $opts);
        $this->assertSame('cancelled', $out['status']);
        $this->assertSame(0, (new TimetableRepository($this->db()))->entryCount($out['generation_id']));
        $this->assertSame(0, (int) $this->db()->value("SELECT COUNT(*) FROM timetable_generations WHERE status = 'running'"));
    }
}
