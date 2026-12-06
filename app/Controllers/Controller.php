<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Auth\Auth;
use App\Support\Database;
use App\Support\DomainException;
use App\Support\Flash;
use App\Support\Http;
use App\Support\HttpException;
use App\Validation\ValidationException;

abstract class Controller
{
    protected Database $db;

    public function __construct()
    {
        $this->db = Database::instance();
    }

    protected function userId(): ?int
    {
        return Auth::id();
    }

    protected function action(array $allowed): string
    {
        $a = str_param($_POST, 'action');
        if (!in_array($a, $allowed, true)) {
            throw new HttpException(400, 'Unknown action.');
        }
        return $a;
    }

    /**
     * Run a write operation; on success flash + redirect (Post/Redirect/Get), on
     * validation failure return the field errors so the form is re-rendered with
     * the submitted values, on a business-rule failure flash it and redirect.
     *
     * @return array<string,string> validation errors (only when the form must be re-shown)
     */
    protected function attempt(callable $fn, string $success, string $redirect, ?string $failRedirect = null): array
    {
        try {
            $fn();
        } catch (ValidationException $e) {
            return $e->errors;
        } catch (DomainException $e) {
            Flash::error($e->getMessage());
            Http::redirect($failRedirect ?? $redirect);
        }
        Flash::success($success);
        Http::redirect($redirect);
    }

    protected function requireId(array $src, string $key = 'id'): int
    {
        return int_param($src, $key) ?? throw new HttpException(400, 'A valid record id is required.');
    }
}
