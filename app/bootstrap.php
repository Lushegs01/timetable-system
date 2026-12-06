<?php
declare(strict_types=1);

/*
 * Application bootstrap. Included exactly once by every entry point (web pages
 * via public/_init.php, CLI scripts and the test suite). It loads configuration,
 * the autoloader, error handling and timezone; it does NOT open a database
 * connection or start a session until something actually needs one.
 */

if (defined('APP_ROOT')) {
    return;
}
define('APP_ROOT', dirname(__DIR__));

if (is_file(APP_ROOT . '/vendor/autoload.php')) {
    require APP_ROOT . '/vendor/autoload.php';
} else {
    // Composer is only needed for development tools; production can run without it.
    spl_autoload_register(static function (string $class): void {
        if (str_starts_with($class, 'App\\')) {
            $file = APP_ROOT . '/app/' . str_replace('\\', '/', substr($class, 4)) . '.php';
            if (is_file($file)) {
                require $file;
            }
        }
    });
}
require_once APP_ROOT . '/app/helpers.php';

use App\Support\Config;
use App\Support\Env;
use App\Support\ErrorHandler;

$envFile = getenv('APP_ENV_FILE') ?: APP_ROOT . '/.env';
Env::load($envFile);
Config::init(require APP_ROOT . '/config/app.php');
date_default_timezone_set((string) Config::get('app.timezone', 'UTC'));
if (function_exists('mb_internal_encoding')) {
    mb_internal_encoding('UTF-8');
}
ErrorHandler::register();
