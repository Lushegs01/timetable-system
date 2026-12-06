<?php
declare(strict_types=1);

use App\Auth\Auth;
use App\Support\Config;
use App\Support\Csrf;

/** HTML-escape for element content and quoted attribute values. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/** Build an application URL from a path relative to public/, with optional query parameters. */
function url(string $path = '', array $query = []): string
{
    $base = (string) Config::get('app.base_path', '');
    $path = ltrim($path, '/');
    $q = array_filter($query, static fn($v) => $v !== null && $v !== '' && $v !== 0 && $v !== '0');
    return $base . '/' . $path . ($q ? '?' . http_build_query($q) : '');
}

function asset(string $path): string
{
    $file = APP_ROOT . '/public/' . ltrim($path, '/');
    $v = is_file($file) ? substr(md5((string) filemtime($file)), 0, 8) : '';
    return url($path) . ($v ? '?v=' . $v : '');
}

function csrf_field(): string
{
    return '<input type="hidden" name="' . Csrf::FIELD . '" value="' . e(Csrf::token()) . '">';
}

function can(string $permission): bool
{
    return Auth::can($permission);
}

/** Read a validated positive integer from an input array; null when absent/invalid. */
function int_param(array $src, string $key): ?int
{
    $v = $src[$key] ?? null;
    if (is_int($v)) {
        return $v > 0 ? $v : null;
    }
    if (!is_string($v) || !preg_match('/^[1-9][0-9]{0,9}$/', $v)) {
        return null;
    }
    $i = (int) $v;
    return $i <= 2147483647 ? $i : null;
}

function str_param(array $src, string $key, string $default = ''): string
{
    $v = $src[$key] ?? $default;
    return is_string($v) ? $v : $default;
}

function minutes_to_time(int $minutes): string
{
    return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
}

function time_to_minutes(string $time): ?int
{
    if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', trim($time), $m)) {
        return null;
    }
    return (int) $m[1] * 60 + (int) $m[2];
}
