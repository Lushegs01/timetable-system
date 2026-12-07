<?php
declare(strict_types=1);

namespace Tests\Unit;

use App\Auth\Roles;
use App\Export\CsvExporter;
use App\Export\PdfExporter;
use App\Services\TimetableGrid;
use App\Support\Config;
use App\Support\Csrf;
use App\Support\Database;
use App\Support\Http;
use App\Support\Logger;
use App\Support\Kernel;
use App\Validation\ValidationException;
use App\Validation\Validator;
use PHPUnit\Framework\TestCase;

final class SupportUnitTest extends TestCase
{
    public function test_validator_normalises_valid_input(): void
    {
        $d = Validator::validate(
            ['name' => '  Hall A ', 'cap' => '120', 'start' => '08:30', 'ids' => ['3', '3', '7'], 'on' => '1', 'mail' => 'A@Example.edu', 'opt' => ''],
            ['name' => 'required|string:50', 'cap' => 'required|int:1:1000', 'start' => 'required|time', 'ids' => 'required|ids', 'on' => 'bool',
                'mail' => 'required|email', 'opt' => 'nullable|int:1']
        );
        self::assertSame('Hall A', $d['name']);
        self::assertSame(120, $d['cap']);
        self::assertSame(510, $d['start']);
        self::assertSame([3, 7], $d['ids']);
        self::assertTrue($d['on']);
        self::assertNull($d['opt']);
        self::assertSame('a@example.edu', strtolower($d['mail']));
    }

    public function test_validator_rejects_bad_input_with_field_errors(): void
    {
        try {
            Validator::validate(['cap' => '12abc', 'start' => '25:00', 'ids' => ['1', 'x'], 'role' => 'root', 'name' => str_repeat('a', 51), 'mail' => 'nope'],
                ['cap' => 'required|int:1', 'start' => 'required|time', 'ids' => 'required|ids', 'role' => 'required|in:admin,viewer',
                    'name' => 'required|string:50', 'mail' => 'required|email', 'missing' => 'required']);
            self::fail('expected ValidationException');
        } catch (ValidationException $e) {
            self::assertEqualsCanonicalizing(['cap', 'start', 'ids', 'role', 'name', 'mail', 'missing'], array_keys($e->errors));
        }
    }

    public function test_validator_rejects_arrays_where_scalars_are_expected(): void
    {
        $this->expectException(ValidationException::class);
        Validator::validate(['name' => ['injected']], ['name' => 'required|string:50']);
    }

    public function test_role_permission_matrix(): void
    {
        foreach (['timetable.view_published', 'timetable.export', 'dashboard.view'] as $p) {
            foreach (Roles::all() as $r) {
                self::assertTrue(Roles::allows($r, $p), "$r $p");
            }
        }
        self::assertTrue(Roles::allows('officer', 'timetable.generate'));
        self::assertFalse(Roles::allows('officer', 'timetable.publish'));
        self::assertFalse(Roles::allows('officer', 'users.manage'));
        self::assertFalse(Roles::allows('lecturer', 'timetable.view_drafts'));
        self::assertFalse(Roles::allows('viewer', 'data.manage'));
        foreach (Roles::permissions() as $p) {
            self::assertTrue(Roles::allows('admin', $p), "admin $p");
        }
        self::assertFalse(Roles::allows(null, 'dashboard.view'));
        self::assertFalse(Roles::allows('superuser', 'dashboard.view'));
        // a misspelt permission is a programming error and fails closed, loudly
        $this->expectException(\InvalidArgumentException::class);
        Roles::allows('admin', 'no.such.permission');
    }

    public function test_csrf_tokens_are_session_bound_and_compared_safely(): void
    {
        $_SESSION = [];
        $t = Csrf::token();
        self::assertSame(64, strlen($t));
        self::assertSame($t, Csrf::token());
        self::assertTrue(Csrf::verify($t));
        self::assertFalse(Csrf::verify(null));
        self::assertFalse(Csrf::verify(''));
        self::assertFalse(Csrf::verify(strtoupper($t)));
        Csrf::rotate();
        self::assertFalse(Csrf::verify($t));
        $_SESSION = [];
        self::assertFalse(Csrf::verify($t));
    }

    public function test_safe_next_only_allows_local_application_paths(): void
    {
        self::assertSame('view.php?term=2', Kernel::safeNext('/view.php?term=2'));
        foreach (['https://evil.example', '//evil.example', '/\\evil', 'javascript:alert(1)', '../etc/passwd', 'login.php', 'view.php?x="><', ''] as $bad) {
            self::assertSame('index.php', Kernel::safeNext($bad), $bad);
        }
    }

    public function test_csv_guards_against_formula_injection(): void
    {
        $csv = (new CsvExporter())->render(['a', 'b'], [['=1+1', '+SUM(A1)'], ['-2', '@cmd'], ['plain', 5]]);
        self::assertStringStartsWith("\xEF\xBB\xBF", $csv);
        self::assertStringContainsString("'=1+1", $csv);
        self::assertStringContainsString("'+SUM(A1)", $csv);
        self::assertStringContainsString("'@cmd", $csv);
        self::assertStringContainsString("plain,5", $csv);
    }

    public function test_pdf_is_well_formed_with_correct_xref_offsets(): void
    {
        $rows = array_fill(0, 120, ['Mon', 'Café (α) \\ test', 3]);
        $pdf = (new PdfExporter())->render('Title', 'Sub', ['A', 'B', 'C'], $rows, [1, 3, 1]);
        self::assertStringStartsWith('%PDF-1.4', $pdf);
        preg_match('/startxref\n(\d+)/', $pdf, $m);
        self::assertSame('xref', substr($pdf, (int) $m[1], 4));
        preg_match_all('/(\d{10}) 00000 n /', $pdf, $offs);
        foreach ($offs[1] as $i => $off) {
            self::assertMatchesRegularExpression('/^' . ($i + 1) . ' 0 obj/', substr($pdf, (int) $off, 12));
        }
        self::assertGreaterThan(1, substr_count($pdf, '/Type /Page '));
    }

    public function test_grid_places_overlapping_sessions_in_separate_lanes(): void
    {
        $e = static fn(int $id, string $d, int $s, int $t) => ['id' => $id, 'day' => $d, 'start_minute' => $s, 'end_minute' => $t, 'course_id' => $id, 'course_code' => "C$id"];
        $g = new TimetableGrid([$e(1, 'Mon', 480, 600), $e(2, 'Mon', 540, 600), $e(3, 'Mon', 600, 660), $e(4, 'Tue', 510, 570)], ['Mon', 'Tue'], 480, 720, 30);
        self::assertSame(30, $g->step);
        self::assertSame(2, $g->lanes['Mon']);
        self::assertSame(1, $g->lanes['Tue']);
        self::assertSame(4, $g->cells['Mon'][0][0]['span']);
        self::assertSame(2, $g->cells['Mon'][1][2]['span']);
        self::assertSame(3, $g->cells['Mon'][0][4]['entry']['id'], 'lane 0 is reused after the first session ends');
        self::assertSame('covered', $g->cells['Mon'][0][1]);
        // hourly data on a 30-minute term grid is displayed hourly
        self::assertSame(60, (new TimetableGrid([$e(1, 'Mon', 480, 540)], ['Mon'], 480, 720, 30))->step);
    }

    public function test_client_ip_uses_forwarded_for_only_behind_a_trusted_proxy(): void
    {
        $saved = [$_SERVER['REMOTE_ADDR'] ?? null, $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null, getenv('TRUST_PROXY_HEADERS')];
        try {
            $_SERVER['REMOTE_ADDR'] = '10.0.0.5';
            $_SERVER['HTTP_X_FORWARDED_FOR'] = '198.51.100.7, 203.0.113.9';
            putenv('TRUST_PROXY_HEADERS=false');
            self::assertSame('10.0.0.5', Http::clientIp(), 'forwarded headers are ignored unless trusted');
            putenv('TRUST_PROXY_HEADERS=true');
            self::assertSame('203.0.113.9', Http::clientIp(), 'the address appended by the trusted proxy wins');
            $_SERVER['HTTP_X_FORWARDED_FOR'] = 'not-an-ip';
            self::assertSame('10.0.0.5', Http::clientIp());
        } finally {
            [$addr, $xff, $trust] = $saved;
            $addr === null ? (function () { unset($_SERVER['REMOTE_ADDR']); })() : $_SERVER['REMOTE_ADDR'] = $addr;
            if ($xff === null) {
                unset($_SERVER['HTTP_X_FORWARDED_FOR']);
            } else {
                $_SERVER['HTTP_X_FORWARDED_FOR'] = $xff;
            }
            putenv($trust === false ? 'TRUST_PROXY_HEADERS' : 'TRUST_PROXY_HEADERS=' . $trust);
        }
    }

    public function test_logger_can_write_to_a_php_stream(): void
    {
        $saved = Config::get('log.file');
        Config::set('log.file', 'php://output');
        try {
            $this->expectOutputRegex('/^\{"ts":"[^"]+","level":"error","message":"Stream check".*\}\n$/');
            Logger::error('Stream check', ['n' => 1]);
        } finally {
            Config::set('log.file', $saved);
        }
    }

    public function test_database_ca_can_be_given_as_pem_text(): void
    {
        $body = str_repeat('QUJDREVGR0hJSktMTU5PUFFSU1RVVldYWVo', 4) . '=';
        $pem = "-----BEGIN CERTIFICATE-----\n" . chunk_split($body, 64, "\n") . "-----END CERTIFICATE-----";
        $file = Database::caFile($pem);
        self::assertFileExists($file);
        self::assertSame($pem . "\n", file_get_contents($file));
        // Pasted on one line with literal \n, or with line breaks turned into spaces: same file.
        self::assertSame($file, Database::caFile(str_replace("\n", '\n', $pem)));
        self::assertSame($file, Database::caFile(str_replace("\n", ' ', $pem)));
        self::assertSame('/etc/ssl/custom-ca.pem', Database::caFile('/etc/ssl/custom-ca.pem'), 'a path is used as is');
        $this->expectException(\RuntimeException::class);
        Database::caFile('-----BEGIN PRIVATE KEY----- abc -----END PRIVATE KEY-----');
    }
}
