<?php
declare(strict_types=1);

namespace Tests\Support;

/**
 * Black-box tests through real HTTP against PHP's built-in server, which serves
 * public/ with the test database. The server runs with APP_DEBUG=false so the
 * responses are what a production deployment would send.
 */
abstract class WebTestCase extends DatabaseTestCase
{
    private static $proc = null;
    protected static string $base = '';
    protected const PASSWORD = 'correct horse battery staple';

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass();
        if (self::$proc !== null) {
            return;
        }
        $sock = stream_socket_server('tcp://127.0.0.1:0');
        $port = (int) substr(strrchr((string) stream_socket_get_name($sock, false), ':'), 1);
        fclose($sock);
        $env = getenv() + ['APP_ENV_FILE' => getenv('APP_ENV_FILE')];
        $env['APP_DEBUG'] = 'false';
        $env['APP_FORCE_HTTPS'] = 'false';
        $env['ALLOW_PUBLIC_VIEW'] = 'false';
        $log = sys_get_temp_dir() . '/tt-test-server-' . $port . '.log';
        self::$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:' . $port, '-t', APP_ROOT . '/public', APP_ROOT . '/tests/fixtures/router.php'],
            [0 => ['pipe', 'r'], 1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes, APP_ROOT, $env);
        self::$base = 'http://127.0.0.1:' . $port;
        for ($i = 0; $i < 100; $i++) {
            $c = @fsockopen('127.0.0.1', $port, $e1, $e2, 0.1);
            if ($c) {
                fclose($c);
                register_shutdown_function(static function (): void {
                    if (self::$proc) {
                        proc_terminate(self::$proc);
                    }
                });
                return;
            }
            usleep(50_000);
        }
        self::fail('The PHP built-in server did not start (see ' . $log . ').');
    }

    protected function client(): HttpClient
    {
        return new HttpClient(self::$base);
    }

    /** A logged-in client for a new user of $role. */
    protected function as(string $role, ?int $lecturerId = null): HttpClient
    {
        $email = $role . uniqid() . '@example.test';
        $this->fixtures()->user($email, $role, self::PASSWORD, $lecturerId);
        $c = $this->client();
        $r = $c->submit('login.php', ['email' => $email, 'password' => self::PASSWORD]);
        self::assertSame(303, $r->status, 'login should succeed for ' . $role);
        return $c;
    }
}
