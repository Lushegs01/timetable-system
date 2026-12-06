<?php
declare(strict_types=1);

namespace Tests\Feature;

use App\Auth\AuthenticationService;
use Tests\Support\WebTestCase;

final class AuthenticationTest extends WebTestCase
{
    public function test_protected_pages_redirect_anonymous_users_to_login_with_safe_next(): void
    {
        foreach (['index.php', 'view.php', 'generate.php', 'lecturers.php', 'users.php', 'export.php?format=csv'] as $p) {
            $r = $this->client()->get($p);
            self::assertSame(303, $r->status, $p);
            self::assertStringStartsWith('/login.php?next=', (string) $r->location(), $p);
        }
    }

    public function test_there_is_no_default_account(): void
    {
        self::assertSame(0, (int) $this->db()->value('SELECT COUNT(*) FROM users'));
        foreach ([['admin@example.com', 'admin'], ['admin', 'admin123'], ['admin@localhost', 'password']] as [$e, $p]) {
            $r = $this->client()->submit('login.php', ['email' => $e, 'password' => $p]);
            self::assertSame(422, $r->status);
        }
    }

    public function test_login_success_regenerates_session_id_and_failure_is_generic(): void
    {
        $this->fixtures()->user('ada@example.test', 'admin', self::PASSWORD);
        $c = $this->client();
        $page = $c->get('login.php');
        $before = $c->cookies['tt_session'] ?? null;
        self::assertNotNull($before);
        self::assertStringContainsString('HttpOnly', (string) $page->header('set-cookie'));
        self::assertStringContainsString('SameSite=Lax', (string) $page->header('set-cookie'));

        $wrongPw = $c->post('login.php', ['_token' => $page->csrfToken(), 'email' => 'ada@example.test', 'password' => 'wrong password 1']);
        $unknown = $this->client()->submit('login.php', ['email' => 'nobody@example.test', 'password' => 'wrong password 1']);
        self::assertSame(422, $wrongPw->status);
        self::assertSame(422, $unknown->status);
        self::assertStringContainsString(AuthenticationService::GENERIC_FAILURE, $wrongPw->body);
        self::assertStringContainsString(AuthenticationService::GENERIC_FAILURE, $unknown->body); // no account enumeration

        $ok = $c->post('login.php', ['_token' => $c->get('login.php')->csrfToken(), 'email' => 'ada@example.test', 'password' => self::PASSWORD]);
        self::assertSame(303, $ok->status);
        self::assertNotSame($before, $c->cookies['tt_session'], 'session id must change on login (fixation)');
        self::assertSame(200, $c->get('index.php')->status);
        self::assertSame(1, (int) $this->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'auth.login'"));
    }

    public function test_passwords_are_stored_as_password_hash(): void
    {
        $this->fixtures()->user('hash@example.test', 'viewer', self::PASSWORD);
        $hash = (string) $this->db()->value('SELECT password_hash FROM users WHERE email = ?', ['hash@example.test']);
        self::assertNotSame(self::PASSWORD, $hash);
        self::assertTrue(password_verify(self::PASSWORD, $hash));
        self::assertNotEmpty(password_get_info($hash)['algo']);
    }

    public function test_brute_force_is_rate_limited_even_with_the_right_password(): void
    {
        $this->fixtures()->user('target@example.test', 'admin', self::PASSWORD);
        $c = $this->client();
        for ($i = 0; $i < 5; $i++) {
            self::assertSame(422, $c->submit('login.php', ['email' => 'target@example.test', 'password' => 'guess ' . $i])->status);
        }
        $r = $c->submit('login.php', ['email' => 'target@example.test', 'password' => self::PASSWORD]);
        self::assertSame(429, $r->status);
        self::assertStringContainsString('Too many failed sign-in attempts', $r->body);
        self::assertSame(1, (int) $this->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'auth.throttled'"));
        self::assertSame(5, (int) $this->db()->value("SELECT COUNT(*) FROM audit_log WHERE action = 'auth.failed'"));
    }

    public function test_open_redirect_is_blocked(): void
    {
        $this->fixtures()->user('redirect.user@example.test', 'admin', self::PASSWORD);
        foreach (['https://evil.example/', '//evil.example/x', 'javascript:alert(1)', '/\\evil.example'] as $next) {
            $c = $this->client();
            $token = $c->get('login.php?next=' . rawurlencode($next))->csrfToken();
            $r = $c->post('login.php?next=' . rawurlencode($next), ['_token' => $token, 'email' => 'redirect.user@example.test', 'password' => self::PASSWORD]);
            self::assertSame('/index.php', $r->location(), $next);
        }
        $c = $this->client();
        $r = $c->post('login.php?next=' . rawurlencode('/view.php?term=3'), ['_token' => $c->get('login.php')->csrfToken(), 'email' => 'redirect.user@example.test', 'password' => self::PASSWORD]);
        self::assertSame('/view.php?term=3', $r->location());
    }

    public function test_logout_requires_post_with_csrf_and_destroys_the_session(): void
    {
        $c = $this->as('officer');
        self::assertSame(303, $c->get('logout.php')->status);
        self::assertSame(200, $c->get('index.php')->status, 'GET logout must not log out');
        self::assertSame(419, $c->post('logout.php', [])->status);
        self::assertSame(303, $c->submit('index.php', [], 'logout.php')->status);
        self::assertStringStartsWith('/login.php', (string) $c->get('index.php')->location());
    }

    public function test_deactivating_a_user_ends_their_existing_session(): void
    {
        $c = $this->as('officer');
        self::assertSame(200, $c->get('index.php')->status);
        $this->db()->run("UPDATE users SET is_active = 0 WHERE role = 'officer'");
        self::assertStringStartsWith('/login.php', (string) $c->get('index.php')->location());
    }

    public function test_password_change_signs_out_other_sessions(): void
    {
        $this->fixtures()->user('pw@example.test', 'officer', self::PASSWORD);
        $a = $this->client();
        $a->submit('login.php', ['email' => 'pw@example.test', 'password' => self::PASSWORD]);
        $b = $this->client();
        $b->submit('login.php', ['email' => 'pw@example.test', 'password' => self::PASSWORD]);
        $r = $a->submit('account.php', ['current_password' => self::PASSWORD, 'new_password' => 'a brand new passphrase', 'confirm_password' => 'a brand new passphrase']);
        self::assertSame(303, $r->status);
        self::assertSame(200, $a->get('index.php')->status, 'the session that changed the password stays signed in');
        self::assertStringStartsWith('/login.php', (string) $b->get('index.php')->location(), 'other sessions end');
    }
}
