<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Auth\AuthenticationService;
use App\Auth\RateLimiter;
use App\Services\AuditLogger;
use App\Services\UserService;
use App\Support\Config;
use App\Support\Flash;
use App\Support\Http;
use App\Support\Kernel;
use App\Support\View;
use App\Validation\ValidationException;

final class AuthController extends Controller
{
    public function login(): void
    {
        Kernel::page(null);
        $next = Kernel::safeNext(str_param($_GET, 'next', str_param($_POST, 'next')));
        if (Auth::check()) {
            Http::redirect($next);
        }
        $error = null;
        $email = '';
        if (Http::isPost()) {
            $email = substr(str_param($_POST, 'email'), 0, 190);
            $password = substr(str_param($_POST, 'password'), 0, 200);
            $svc = new AuthenticationService($this->db, new RateLimiter($this->db),
                (int) Config::get('auth.max_attempts', 5), 60 * (int) Config::get('auth.window_minutes', 15));
            $result = $svc->attempt($email, $password, Http::clientIp());
            if ($result['ok']) {
                Auth::login($result['user']);
                Http::redirect($next);
            }
            $error = $result['error'];
            http_response_code($error === AuthenticationService::THROTTLED ? 429 : 422);
        }
        View::page('login', ['error' => $error, 'email' => $email, 'next' => $next], 'Sign in');
    }

    public function logout(): void
    {
        Kernel::page(null);
        if (!Http::isPost()) {
            // Logging out changes state, so it is POST + CSRF only (no logout via image tags / links).
            Http::redirect('index.php');
        }
        $id = Auth::id();
        if ($id) {
            AuditLogger::record($this->db, $id, 'auth.logout', 'user', $id);
        }
        Auth::logout();
        \App\Support\Session::start();
        Flash::info('You have been signed out.');
        Http::redirect('login.php');
    }

    public function account(): void
    {
        Kernel::page('dashboard.view');
        $errors = [];
        if (Http::isPost()) {
            $user = $this->db->one('SELECT * FROM users WHERE id = ?', [Auth::id()]);
            $current = str_param($_POST, 'current_password');
            $new = str_param($_POST, 'new_password');
            if (!password_verify($current, (string) $user['password_hash'])) {
                $errors['current_password'] = 'Your current password is incorrect.';
            } elseif ($new !== str_param($_POST, 'confirm_password')) {
                $errors['confirm_password'] = 'The new passwords do not match.';
            } else {
                try {
                    (new UserService($this->db))->setPassword((int) $user['id'], $new, (int) $user['id']);
                    // keep this session valid, all others end
                    Auth::login($this->db->one('SELECT * FROM users WHERE id = ?', [$user['id']]));
                    Flash::success('Password changed. Other sessions have been signed out.');
                    Http::redirect('account.php');
                } catch (ValidationException $e) {
                    $errors = ['new_password' => $e->errors['password'] ?? 'Invalid password.'];
                }
            }
        }
        View::page('account', ['errors' => $errors, 'user' => Auth::user()], 'My account');
    }
}
