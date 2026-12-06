<?php
declare(strict_types=1);

namespace Tests\Feature;

use Tests\Support\HttpClient;
use Tests\Support\WebTestCase;

/**
 * The complete user journey through the real web forms: set up a term and data,
 * generate a draft, review, publish, view, filter and export. Also a regression
 * net: every page must render for every role allowed to open it.
 */
final class WorkflowRegressionTest extends WebTestCase
{
    private function create(HttpClient $c, string $page, array $data, string $table, string $where, array $params): int
    {
        $r = $c->submit($page, ['action' => 'save'] + $data);
        self::assertSame(303, $r->status, "$page: " . strip_tags(substr($r->body, 0, 0)) . ($r->status === 200 ? $this->errorsIn($r->body) : ''));
        return (int) $this->db()->value("SELECT id FROM $table WHERE $where", $params);
    }

    private function errorsIn(string $html): string
    {
        preg_match_all('/class="field-error"[^>]*>([^<]+)/', $html, $m);
        return implode('; ', $m[1]);
    }

    public function test_full_journey_from_empty_system_to_published_exports(): void
    {
        $admin = $this->as('admin');
        // academic year and term
        self::assertSame(303, $admin->submit('terms.php', ['action' => 'add_year', 'name' => '2026/2027'])->status);
        $yearId = (int) $this->db()->value("SELECT id FROM academic_years WHERE name = '2026/2027'");
        $r = $admin->submit('terms.php', ['action' => 'save', 'academic_year_id' => $yearId, 'name' => 'First semester', 'status' => 'active',
            'teaching_days' => ['Mon', 'Tue', 'Wed'], 'day_start' => '09:00', 'day_end' => '13:00', 'slot_minutes' => '30',
            'max_course_sessions_per_day' => '1', 'max_consecutive_minutes' => '180', 'weights' => ['lecturer_gaps' => '2']]);
        self::assertSame(303, $r->status, $this->errorsIn($r->body));
        $term = (int) $this->db()->value("SELECT id FROM terms WHERE name = 'First semester'");

        $l1 = $this->create($admin, 'lecturers.php', ['name' => 'Dr. Ada Lovelace', 'email' => 'ada@example.test'], 'lecturers', 'name = ?', ['Dr. Ada Lovelace']);
        $l2 = $this->create($admin, 'lecturers.php', ['name' => 'Prof. Alan Turing'], 'lecturers', 'name = ?', ['Prof. Alan Turing']);
        $k1 = $this->create($admin, 'cohorts.php', ['name' => 'CS Year 1', 'size' => '90'], 'cohorts', 'name = ?', ['CS Year 1']);
        $k2 = $this->create($admin, 'cohorts.php', ['name' => 'Maths Year 1', 'size' => '40'], 'cohorts', 'name = ?', ['Maths Year 1']);
        $this->create($admin, 'halls.php', ['name' => 'Main Hall', 'capacity' => '150', 'room_type' => 'lecture_hall', 'is_active' => '1'], 'halls', 'name = ?', ['Main Hall']);
        $this->create($admin, 'halls.php', ['name' => 'Lab 1', 'capacity' => '50', 'room_type' => 'laboratory', 'is_active' => '1'], 'halls', 'name = ?', ['Lab 1']);
        $c1 = $this->create($admin, 'courses.php', ['code' => 'CS101', 'title' => 'Programming'], 'courses', 'code = ?', ['CS101']);
        $c2 = $this->create($admin, 'courses.php', ['code' => 'MA101', 'title' => 'Calculus'], 'courses', 'code = ?', ['MA101']);

        // a jointly taught course for two cohorts with a lecture and a lab
        $r = $admin->submit('offerings.php?term=' . $term, ['action' => 'save', 'course_id' => $c1, 'lecturer_ids' => [$l1, $l2], 'cohort_ids' => [$k1, $k2],
            'session_type' => 'lecture', 'sessions_per_week' => '2', 'duration_minutes' => '90']);
        self::assertSame(303, $r->status, $this->errorsIn($r->body));
        $o1 = (int) $this->db()->value('SELECT id FROM course_offerings WHERE course_id = ?', [$c1]);
        $r = $admin->submit('offerings.php?term=' . $term, ['action' => 'add_requirement', 'offering_id' => $o1, 'session_type' => 'laboratory',
            'sessions_per_week' => '1', 'duration_minutes' => '120', 'required_room_type' => 'laboratory', 'cohort_id' => $k2]);
        self::assertSame(303, $r->status, $this->errorsIn($r->body));
        $r = $admin->submit('offerings.php?term=' . $term, ['action' => 'save', 'course_id' => $c2, 'lecturer_ids' => [$l2], 'cohort_ids' => [$k2],
            'session_type' => 'lecture', 'sessions_per_week' => '1', 'duration_minutes' => '60']);
        self::assertSame(303, $r->status, $this->errorsIn($r->body));
        // Turing is away on Monday morning
        $r = $admin->submit('availability.php?term=' . $term, ['action' => 'add', 'resource_type' => 'lecturer', 'lecturer_id' => $l2, 'day' => 'Mon',
            'start' => '09:00', 'end' => '11:00', 'kind' => 'unavailable']);
        self::assertSame(303, $r->status, $this->errorsIn($r->body));

        // generate (twice with the same token -> one run)
        $page = $admin->get('generate.php?term=' . $term);
        self::assertStringContainsString('4 weekly session(s)', $page->body);
        $token = $page->input('request_token');
        $form = ['_token' => $page->csrfToken(), 'action' => 'generate', 'term_id' => $term, 'request_token' => $token];
        $r1 = $admin->post('generate.php', $form);
        $r2 = $admin->post('generate.php', $form);
        self::assertSame(303, $r1->status);
        self::assertSame($r1->location(), $r2->location());
        self::assertSame(1, (int) $this->db()->value('SELECT COUNT(*) FROM timetable_generations'));
        $gid = (int) $this->db()->value('SELECT id FROM timetable_generations');
        self::assertSame('succeeded', $this->db()->value('SELECT status FROM timetable_generations WHERE id = ?', [$gid]));
        self::assertSame(4, (int) $this->db()->value('SELECT COUNT(*) FROM timetable_entries WHERE generation_id = ?', [$gid]));
        $monTuring = (int) $this->db()->value("SELECT COUNT(*) FROM timetable_entries e JOIN timetable_entry_lecturers l ON l.entry_id = e.id
            WHERE e.generation_id = ? AND l.lecturer_id = ? AND e.day = 'Mon' AND e.start_minute < 660", [$gid, $l2]);
        self::assertSame(0, $monTuring, 'availability is a hard constraint');
        $lab = $this->db()->one("SELECT hall_name FROM timetable_entries WHERE generation_id = ? AND session_type = 'laboratory'", [$gid]);
        self::assertSame('Lab 1', $lab['hall_name']);

        // nothing is visible to a viewer until published
        $viewer = $this->as('viewer');
        self::assertStringContainsString('No timetable has been published', $viewer->get('view.php?term=' . $term)->body);
        $detail = $admin->get('generate.php?id=' . $gid);
        self::assertStringContainsString('No hard-constraint violations', $detail->body);
        self::assertSame(303, $admin->submit('generate.php?id=' . $gid, ['action' => 'publish', 'id' => $gid], 'generate.php')->status);
        $v = $viewer->get('view.php?term=' . $term);
        self::assertStringContainsString('CS101', $v->body);
        self::assertStringContainsString('Published', $v->body);
        self::assertSame(4, substr_count($v->body, 'class="session '));

        // filters: Maths cohort sees CS101 lectures, lab and MA101; CS cohort does not see MA101
        $cs = $viewer->get('view.php?view=list&all=1&term=' . $term . '&cohort_id=' . $k1)->body;
        self::assertStringNotContainsString('<strong>MA101</strong>', $cs);
        self::assertStringContainsString('2 session(s)', $cs);
        $ma = $viewer->get('view.php?view=list&all=1&term=' . $term . '&cohort_id=' . $k2)->body;
        self::assertStringContainsString('4 session(s)', $ma);

        // exports are valid files with the same rows
        $csv = $viewer->get('export.php?format=csv&term=' . $term . '&all=1');
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv->body);
        $rows = array_map('str_getcsv', array_filter(explode("\n", substr($csv->body, 3))));
        self::assertCount(5, $rows);
        self::assertSame('Lecturer(s)', $rows[0][8]);
        $xlsx = $viewer->get('export.php?format=xlsx&term=' . $term . '&all=1');
        $tmp = tempnam(sys_get_temp_dir(), 'x');
        file_put_contents($tmp, $xlsx->body);
        $zip = new \ZipArchive();
        self::assertTrue($zip->open($tmp) === true);
        $sheet = (string) $zip->getFromName('xl/worksheets/sheet1.xml');
        $zip->close();
        unlink($tmp);
        self::assertNotFalse(simplexml_load_string($sheet));
        self::assertSame(5, substr_count($sheet, '<row '));
        $pdf = $viewer->get('export.php?format=pdf&term=' . $term . '&all=1');
        self::assertStringStartsWith('%PDF-1.4', $pdf->body);
        self::assertStringContainsString('%%EOF', $pdf->body);
        self::assertSame('application/pdf', $pdf->header('content-type'));

        // editing data after publication marks it stale; publishing a now-invalid version is refused
        $this->db()->run("INSERT INTO availability_blocks (lecturer_id, day, start_minute, end_minute, kind) SELECT lecturer_id, e.day, e.start_minute, e.end_minute, 'unavailable'
            FROM timetable_entries e JOIN timetable_entry_lecturers l ON l.entry_id = e.id WHERE e.generation_id = ? AND l.lecturer_id = ? LIMIT 1", [$gid, $l1]);
        $stale = $admin->get('view.php?term=' . $term);
        self::assertStringContainsString('Scheduling data has changed', $stale->body);
        self::assertStringContainsString('should be regenerated', $stale->body);
        self::assertSame(303, $admin->submit('generate.php?term=' . $term, ['action' => 'unpublish', 'term_id' => $term], 'generate.php')->status);
        $admin->submit('generate.php?id=' . $gid, ['action' => 'publish', 'id' => $gid], 'generate.php');
        self::assertNull($this->db()->value('SELECT published_generation_id FROM terms WHERE id = ?', [$term]));
        self::assertSame('invalid', $this->db()->value('SELECT validation_status FROM timetable_generations WHERE id = ?', [$gid]));

        // reports
        $rep = $admin->get('reports.php?term=' . $term . '&generation=' . $gid);
        self::assertSame(200, $rep->status);
        self::assertStringContainsString('Main Hall', $rep->body);
        self::assertStringContainsString('Prof. Alan Turing', $admin->get('reports.php?generation=' . $gid . '&csv=lecturers')->body);
    }

    public function test_lecturer_sees_own_schedule_by_default(): void
    {
        $term = $this->fixtures()->originalSeed();
        $adminId = $this->fixtures()->user('boss@example.test', 'admin', self::PASSWORD);
        $inputs = new \App\Repositories\SchedulingInputRepository($this->db());
        $repo = new \App\Repositories\TimetableRepository($this->db());
        $gid = (new \App\Services\TimetableGenerationService($this->db(), $inputs, $repo))->generate($term, $adminId, null, new \App\Scheduling\SolverOptions(5, 100000, 0))['generation_id'];
        (new \App\Services\TimetablePublicationService($this->db(), $inputs, $repo))->publish($gid, $adminId);
        $musa = (int) $this->db()->value("SELECT id FROM lecturers WHERE name = 'Dr. Musa'");
        $c = $this->as('lecturer', $musa);
        $mine = $c->get('view.php?view=list&term=' . $term);
        self::assertStringContainsString('Showing your own teaching schedule', $mine->body);
        self::assertStringContainsString('<strong>CS202</strong>', $mine->body);
        self::assertStringNotContainsString('<strong>CS101</strong>', $mine->body);
        self::assertStringContainsString('<strong>CS101</strong>', $c->get('view.php?view=list&all=1&term=' . $term)->body);
    }

    public function test_every_page_renders_for_every_role_allowed_to_open_it(): void
    {
        $term = $this->fixtures()->originalSeed();
        $pages = [
            'admin' => ['index.php', 'view.php', 'view.php?view=list', 'generate.php', 'reports.php', 'offerings.php', 'courses.php', 'lecturers.php',
                'cohorts.php', 'halls.php', 'availability.php', 'departments.php', 'terms.php', 'users.php', 'audit.php', 'account.php',
                'terms.php?edit=' . $term, 'lecturers.php?edit=' . (int) $this->db()->value('SELECT MIN(id) FROM lecturers')],
            'officer' => ['index.php', 'view.php', 'generate.php', 'reports.php', 'offerings.php', 'availability.php', 'account.php'],
            'lecturer' => ['index.php', 'view.php', 'account.php'],
            'viewer' => ['index.php', 'view.php', 'account.php'],
        ];
        foreach ($pages as $role => $list) {
            $c = $this->as($role);
            foreach ($list as $p) {
                $r = $c->get($p);
                self::assertSame(200, $r->status, "$role $p");
                self::assertStringContainsString('</html>', $r->body, "$role $p complete");
                self::assertStringNotContainsString('went wrong', $r->body, "$role $p");
            }
        }
        $this->client()->get('login.php');
        self::assertSame(200, $this->client()->get('login.php')->status);
        self::assertSame(200, $this->client()->get('css/style.css')->status);
        self::assertSame(200, $this->client()->get('js/app.js')->status);
    }
}
