<?php
declare(strict_types=1);

// Router for the PHP built-in server used by the feature tests ONLY. It serves
// public/ exactly like a web server would, plus one test hook that throws an
// unexpected exception so the production error page can be verified.
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($path === '/__test_boom.php') {
    define('APP_TESTING_HTTP', true);
    require dirname(__DIR__, 2) . '/app/bootstrap.php';
    \App\Support\Kernel::page(null);
    throw new RuntimeException('Secret internal detail: SELECT password_hash FROM users /var/www/app.php');
}
$file = dirname(__DIR__, 2) . '/public' . $path;
if ($path !== '/' && is_file($file) && !str_ends_with($path, '.php')) {
    return false; // static asset
}
if ($path === '/') {
    $file = dirname(__DIR__, 2) . '/public/index.php';
}
if (!is_file($file) || !str_ends_with($file, '.php') || str_contains($path, '..')) {
    http_response_code(404);
    echo 'Not found';
    return true;
}
$_SERVER['SCRIPT_NAME'] = $path === '/' ? '/index.php' : $path;
chdir(dirname($file));
require $file;
