<?php
declare(strict_types=1);

// Tests read their database settings from .env.testing (or real environment variables).
// They never fall back to .env, so the suite cannot touch a development/production database.
$root = dirname(__DIR__);
if (!getenv('APP_ENV_FILE')) {
    putenv('APP_ENV_FILE=' . $root . '/.env.testing');
}
putenv('APP_ENV=testing');
require $root . '/vendor/autoload.php';
require $root . '/app/bootstrap.php';
restore_exception_handler(); // let PHPUnit report exceptions itself
