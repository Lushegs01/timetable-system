<?php
declare(strict_types=1);

namespace App\Support;

/**
 * File logger. Messages are written as one JSON object per line so they can be
 * shipped to any log collector. Never log passwords, tokens or full requests.
 */
final class Logger
{
    private const LEVELS = ['debug' => 0, 'info' => 1, 'warning' => 2, 'error' => 3];

    public static function log(string $level, string $message, array $context = []): void
    {
        $min = self::LEVELS[(string) Config::get('log.level', 'info')] ?? 1;
        if ((self::LEVELS[$level] ?? 3) < $min) {
            return;
        }
        $file = (string) Config::get('log.file', 'storage/logs/app.log');
        if ($file === '') {
            return;
        }
        if (str_starts_with($file, 'php://')) {
            // Container hosts (Vercel, Docker) collect stdout/stderr as the log.
            @file_put_contents($file, self::format($level, $message, $context));
            return;
        }
        if ($file[0] !== '/') {
            $file = APP_ROOT . '/' . $file;
        }
        $line = self::format($level, $message, $context);
        $dir = dirname($file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        @file_put_contents($file, $line, FILE_APPEND | LOCK_EX);
    }

    /** @param array<string,mixed> $context */
    private static function format(string $level, string $message, array $context): string
    {
        return json_encode([
            'ts' => gmdate('c'),
            'level' => $level,
            'message' => $message,
            'context' => $context,
        ], JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR) . "\n";
    }

    public static function info(string $m, array $c = []): void { self::log('info', $m, $c); }
    public static function warning(string $m, array $c = []): void { self::log('warning', $m, $c); }
    public static function error(string $m, array $c = []): void { self::log('error', $m, $c); }
    public static function debug(string $m, array $c = []): void { self::log('debug', $m, $c); }
}
