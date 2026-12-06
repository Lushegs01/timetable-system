<?php
declare(strict_types=1);

namespace App\Support;

use Throwable;

/**
 * Converts uncaught errors into a safe response. Details (SQL, paths, traces)
 * go to the log only; the browser gets a generic message plus a reference ID
 * unless APP_DEBUG is on in a non-production environment.
 */
final class ErrorHandler
{
    public static function register(): void
    {
        error_reporting(E_ALL);
        ini_set('display_errors', Config::get('app.debug') ? '1' : '0');
        ini_set('log_errors', '1');
        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $severity)) {
                return false;
            }
            throw new \ErrorException($message, 0, $severity, $file, $line);
        });
        set_exception_handler([self::class, 'handle']);
    }

    public static function handle(Throwable $e): void
    {
        $status = $e instanceof HttpException ? $e->status : 500;
        $ref = bin2hex(random_bytes(4));
        if ($status >= 500) {
            Logger::error('Unhandled exception', [
                'ref' => $ref,
                'type' => get_class($e),
                'message' => $e->getMessage(),
                'file' => $e->getFile() . ':' . $e->getLine(),
                'uri' => $_SERVER['REQUEST_URI'] ?? null,
            ]);
        }
        if (PHP_SAPI === 'cli' && !defined('APP_TESTING_HTTP')) {
            fwrite(STDERR, ($status >= 500 ? "Error [$ref]: " : '') . $e->getMessage() . "\n");
            exit(1);
        }
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=UTF-8');
            Http::sendSecurityHeaders();
        }
        $message = $e instanceof HttpException
            ? $e->getMessage()
            : 'Something went wrong on our side. The problem has been logged (reference ' . $ref . ').';
        $detail = Config::get('app.debug') && !($e instanceof HttpException)
            ? get_class($e) . ': ' . $e->getMessage() . "\n" . $e->getTraceAsString()
            : null;
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        try {
            View::page('error', ['status' => $status, 'message' => $message, 'detail' => $detail], 'Error');
        } catch (Throwable) {
            echo '<!DOCTYPE html><meta charset="utf-8"><title>Error</title><p>' . e($message) . '</p>';
        }
    }
}
