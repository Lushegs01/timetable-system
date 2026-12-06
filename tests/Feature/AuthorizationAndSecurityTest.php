<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Repositories\SchedulingInputRepository;
use App\Repositories\TimetableRepository;
use App\Services\TimetableGenerationService;
use App\Services\TimetablePublicationService;
use App\Scheduling\SolverOptions;
use Tests\Support\WebTestCase;

final class AuthorizationAndSecurityTest extends WebTestCase
{
    /** @return array{term:int, published:int, draft:int, admin:int} */
    private function scenario(): array
    {
        $term = $this->fixtures()->originalSeed();
        $admin = $this->fixtures()->user('owner@example.test', 'admin', self::PASSWORD);
        $inputs = new SchedulingInputRepository($this->db());
        $repo = new TimetableRepository($this->db());
        $gen = new TimetableGenerationService($this->db(), $inputs, $repo);
        $opt = new SolverOptions(10, 100000, 0);
        $published = $gen->generate($term, $admin, null, $opt)['generation_id'];
        (new TimetablePublicationService($this->db(), $inputs, $repo))->publish($published, $admin);
        $draft = $gen->generate($term, $admin, null, $opt)['generation_id'];
        return ['term' => $term, 'published' => $published, 'draft' => $draft, 'admin' => $admin];
    }

    public static function forbiddenPages(): array
    {
        return [
            'viewer' => ['viewer', ['generate.php', 'lecturers.php', 'offerings.php', 'availability.php', 'reports.php', 'terms.php', 'users.php', 'audit.php']],
            'lecturer' => ['lecturer', ['generate.php', 'halls.php', 'courses.php', 'reports.php', 'users.php', 'audit.php']],
            'officer' => ['officer', ['terms.php', 'users.php', 'audit.php']],
        ];
    }

    #[\PHPUnit\Framework\Attributes\DataProvider('forbiddenPages')]
    public function test_roles_are_denied_pages_outside_their_permissions(string $role, array $pages): void
    {
        $c = $this->as($role);
        foreach ($pages as $p) {
            self::assertSame(403, $c->get($p)->status, "$role must not open $p");
        }
        self::assertSame(200, $c->get('view.php')->status, "$role can view the published timetable");
    }

    public function test_admin_and_officer_permissions_on_write_actions(): void
    {
        $s = $this->scenario();
        $officer = $this->as('officer');
        // officers generate and manage data, but cannot publish
        self::assertSame(200, $officer->get('generate.php?id=' . $s['draft'])->status);
        self::assertSame(403, $officer->submit('generate.php?id=' . $s['draft'], ['action' => 'publish', 'id' => $s['draft']], 'generate.php')->status);
        self::assertSame(403, $officer->submit('generate.php?id=' . $s['draft'], ['action' => 'unpublish', 'term_id' => $s['term']], 'generate.php')->status);
        self::assertSame($s['published'], (new TimetableRepository($this->db()))->publishedGenerationId($s['term']));

        // a viewer's forged POST is refused before any change
        $viewer = $this->as('viewer');
        $r = $viewer->submit('view.php', ['action' => 'save', 'name' => 'Mallory', 'email' => 'm@example.test'], 'lecturers.php');
        self::assertSame(403, $r->status);
        self::assertSame(0, (int) $this->db()->value("SELECT COUNT(*) FROM lecturers WHERE name = 'Mallory'"));

        $admin = $this->as('admin');
        self::assertSame(303, $admin->submit('generate.php?id=' . $s['draft'], ['action' => 'publish', 'id' => $s['draft']], 'generate.php')->status);
        self::assertSame($s['draft'], (new TimetableRepository($this->db()))->publishedGenerationId($s['term']));
    }

    public function test_drafts_are_hidden_from_non_staff_including_exports(): void
    {
        $s = $this->scenario();
        $lect = $this->as('lecturer');
        self::assertSame(403, $lect->get('view.php?generation=' . $s['draft'])->status);
        self::assertSame(403, $lect->get('export.php?format=csv&generation=' . $s['draft'])->status);
        $own = $lect->get('view.php?term=' . $s['term'] . '&all=1');
        self::assertSame(200, $own->status);
        self::assertStringContainsString('Published', $own->body);
        $csv = $lect->get('export.php?format=csv&term=' . $s['term'] . '&all=1');
        self::assertSame(200, $csv->status);
        self::assertStringContainsString('attachment; filename="timetable-', (string) $csv->header('content-disposition'));
        self::assertSame(200, $this->as('officer')->get('view.php?generation=' . $s['draft'])->status);
    }

    public function test_csrf_is_required_for_every_state_change(): void
    {
        $c = $this->as('admin');
        $cases = [['lecturers.php', ['action' => 'save', 'name' => 'X']], ['generate.php', ['action' => 'generate', 'term_id' => 1]],
            ['users.php', ['action' => 'create', 'name' => 'X', 'email' => 'x@example.test', 'role' => 'admin', 'password' => 'long enough password']],
            ['account.php', ['current_password' => 'x']], ['logout.php', []]];
        foreach ($cases as [$page, $data]) {
            self::assertSame(419, $c->post($page, $data)->status, "$page without token");
            self::assertSame(419, $c->post($page, ['_token' => str_repeat('a', 64)] + $data)->status, "$page with forged token");
        }
        self::assertSame(0, (int) $this->db()->value('SELECT COUNT(*) FROM lecturers'));
        self::assertSame(1, (int) $this->db()->value('SELECT COUNT(*) FROM users'));
        // the header form is accepted too (for scripted clients)
        $token = $c->get('lecturers.php')->csrfToken();
        $r = $c->post('lecturers.php', ['action' => 'save', 'name' => 'Header Token'], ['X-CSRF-Token: ' . $token]);
        self::assertSame(303, $r->status);
        // a token from another session is useless
        $other = $this->as('admin');
        self::assertSame(419, $other->post('lecturers.php', ['_token' => $token, 'action' => 'save', 'name' => 'Stolen'])->status);
    }

    public function test_methods_other_than_get_and_post_are_rejected(): void
    {
        $c = $this->as('admin');
        self::assertSame(405, $c->request('PUT', 'lecturers.php', '')->status);
        self::assertSame(405, $c->request('DELETE', 'lecturers.php')->status);
    }

    public function test_sql_injection_attempts_are_inert(): void
    {
        $s = $this->scenario();
        $c = $this->as('admin');
        $before = (int) $this->db()->value('SELECT COUNT(*) FROM timetable_entries');
        foreach (["1 OR 1=1", "1; DROP TABLE users", "' OR '1'='1", "1 UNION SELECT password_hash FROM users"] as $evil) {
            $r = $c->get('view.php?term=' . $s['term'] . '&view=list&lecturer_id=' . rawurlencode($evil) . '&day=' . rawurlencode("Mon' OR 1=1 -- "));
            self::assertSame(200, $r->status);
            self::assertStringNotContainsString('$2y$', $r->body);
            self::assertContains($c->get('generate.php?id=' . rawurlencode($evil))->status, [200, 400, 404], 'malformed ids are rejected or ignored, never executed');
            $login = $this->client()->submit('login.php', ['email' => "owner@example.test' -- ", 'password' => $evil]);
            self::assertSame(422, $login->status);
        }
        self::assertSame(303, $c->submit('lecturers.php', ['action' => 'save', 'name' => "Robert'); DROP TABLE lecturers;--"])->status);
        self::assertSame(1, (int) $this->db()->value('SELECT COUNT(*) FROM lecturers WHERE name = ?', ["Robert'); DROP TABLE lecturers;--"]));
        self::assertSame($before, (int) $this->db()->value('SELECT COUNT(*) FROM timetable_entries'));
        self::assertGreaterThan(0, (int) $this->db()->value('SELECT COUNT(*) FROM users'));
    }

    public function test_user_content_is_html_escaped_everywhere(): void
    {
        $s = $this->scenario();
        $payload = '<script>alert("x")</script><img src=x onerror=alert(1)>';
        $this->db()->run('UPDATE lecturers SET name = ? ORDER BY id LIMIT 1', [$payload]);
        $this->db()->run('UPDATE timetable_entry_lecturers SET lecturer_name = ?', [$payload]);
        $this->db()->run('UPDATE timetable_entries SET course_title = ?', [$payload]);
        $c = $this->as('admin');
        foreach (['lecturers.php', 'view.php?term=' . $s['term'], 'view.php?view=list&term=' . $s['term'] . '&all=1', 'offerings.php?term=' . $s['term'], 'reports.php?term=' . $s['term']] as $p) {
            $r = $c->get($p);
            self::assertSame(200, $r->status, $p);
            self::assertStringNotContainsString('<script>alert', $r->body, $p);
            self::assertStringNotContainsString('<img src=x', $r->body, $p);
        }
        self::assertStringContainsString('&lt;script&gt;', $c->get('lecturers.php')->body);
        // reflected input
        $r = $c->get('audit.php?action=' . rawurlencode('"><script>alert(1)</script>'));
        self::assertStringNotContainsString('<script>alert(1)', $r->body);
        // CSV formula injection guard
        $this->db()->run("UPDATE timetable_entries SET course_title = '=HYPERLINK(\"http://evil\")'");
        $csv = $c->get('export.php?format=csv&term=' . $s['term'] . '&all=1')->body;
        self::assertStringContainsString("'=HYPERLINK", $csv);
    }

    public function test_security_headers_and_content_security_policy(): void
    {
        $r = $this->client()->get('login.php');
        $csp = (string) $r->header('content-security-policy');
        self::assertStringContainsString("default-src 'self'", $csp);
        self::assertStringContainsString("script-src 'self'", $csp);
        self::assertStringNotContainsString('unsafe-inline', $csp);
        self::assertStringContainsString("frame-ancestors 'none'", $csp);
        self::assertSame('nosniff', $r->header('x-content-type-options'));
        self::assertSame('DENY', $r->header('x-frame-options'));
        self::assertNotNull($r->header('referrer-policy'));
        self::assertStringContainsString('no-store', (string) $r->header('cache-control'));
        // no inline scripts or event handlers in any rendered page (CSP would block them)
        $s = $this->scenario();
        $c = $this->as('admin');
        foreach (['index.php', 'view.php?term=' . $s['term'], 'generate.php?id=' . $s['draft'], 'terms.php', 'availability.php', 'users.php'] as $p) {
            $body = $c->get($p)->body;
            self::assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/i', $body, $p);
            self::assertDoesNotMatchRegularExpression('/\son(click|change|submit|load)=/i', $body, $p);
            self::assertDoesNotMatchRegularExpression('/\sstyle="/i', $body, $p);
        }
    }

    public function test_errors_do_not_leak_internals_in_production_mode(): void
    {
        $r = $this->client()->get('__test_boom.php');
        self::assertSame(500, $r->status);
        self::assertStringContainsString('reference', $r->body);
        self::assertStringNotContainsString('Secret internal detail', $r->body);
        self::assertStringNotContainsString('password_hash', $r->body);
        self::assertStringNotContainsString('RuntimeException', $r->body);
        self::assertStringNotContainsString(APP_ROOT, $r->body);

        $c = $this->as('admin');
        self::assertSame(404, $c->get('generate.php?id=999999')->status);
        self::assertSame(400, $c->get('export.php?format=exe')->status);
        foreach (['app/bootstrap.php', 'config/app.php', '.env', 'composer.json'] as $private) {
            self::assertSame(404, $this->client()->get($private)->status, $private . ' must not be reachable');
        }
    }

    public function test_oversized_posts_are_rejected(): void
    {
        $c = $this->as('admin');
        $r = $c->post('lecturers.php', ['_token' => 'x', 'name' => str_repeat('A', 300_000)]);
        self::assertSame(413, $r->status);
    }
}
