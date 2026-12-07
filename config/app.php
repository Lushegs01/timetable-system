<?php
declare(strict_types=1);

use App\Support\Env;

/*
 * Central configuration. Every value comes from the environment (.env) so that
 * no credentials or environment-specific settings live in version control.
 */
$env = Env::get('APP_ENV', 'production');

return [
    'app' => [
        'name'       => Env::get('APP_NAME', 'Lecture Timetable'),
        'env'        => $env,
        // Debug can never be switched on in production, even by mistake.
        'debug'      => $env !== 'production' && Env::bool('APP_DEBUG', false),
        'base_path'  => rtrim((string) Env::get('APP_BASE_PATH', ''), '/'),
        'force_https'=> Env::bool('APP_FORCE_HTTPS', $env === 'production'),
        'timezone'   => Env::get('APP_TIMEZONE', 'UTC'),
        'public_view'=> Env::bool('ALLOW_PUBLIC_VIEW', false),
    ],
    'db' => [
        'host'     => Env::get('DB_HOST', '127.0.0.1'),
        'port'     => Env::int('DB_PORT', 3306),
        'database' => Env::get('DB_DATABASE', 'timetable_db'),
        'username' => Env::get('DB_USERNAME', ''),
        'password' => Env::get('DB_PASSWORD', ''),
        'socket'   => Env::get('DB_SOCKET', ''),
        // Encrypt the connection (needed by most hosted MySQL services). DB_SSL_CA is the
        // provider's CA certificate: a file path or the PEM text itself. Empty uses the
        // system trust store. DB_SSL_VERIFY=false skips certificate checks (last resort).
        'ssl'        => Env::bool('DB_SSL', false),
        'ssl_ca'     => Env::get('DB_SSL_CA', ''),
        'ssl_verify' => Env::bool('DB_SSL_VERIFY', true),
    ],
    'session' => [
        'name'             => Env::get('SESSION_NAME', 'tt_session'),
        // "file" (PHP default) or "database" (required when running several instances, e.g. on Vercel).
        'driver'           => Env::get('SESSION_DRIVER', 'file') === 'database' ? 'database' : 'file',
        'idle_minutes'     => Env::int('SESSION_IDLE_MINUTES', 30),
        'absolute_minutes' => Env::int('SESSION_ABSOLUTE_MINUTES', 480),
    ],
    'auth' => [
        'max_attempts'   => Env::int('LOGIN_MAX_ATTEMPTS', 5),
        'window_minutes' => Env::int('LOGIN_WINDOW_MINUTES', 15),
    ],
    'solver' => [
        'time_limit_seconds'  => Env::int('SOLVER_TIME_LIMIT_SECONDS', 20),
        'node_limit'          => Env::int('SOLVER_NODE_LIMIT', 2000000),
        'improvement_seconds' => Env::int('SOLVER_IMPROVEMENT_SECONDS', 3),
        // Large terms (~550 weekly sessions) peak at roughly 150-300 MB; raised only for generation runs.
        'memory_limit'        => Env::get('SOLVER_MEMORY_LIMIT', '512M'),
    ],
    'log' => [
        // A path relative to the project, an absolute path, or php://stderr (container hosts).
        'file'  => Env::get('LOG_FILE', 'storage/logs/app.log'),
        'level' => Env::get('LOG_LEVEL', 'info'),
    ],
    'limits' => [
        // Reject request bodies larger than this many bytes (form posts are small).
        'max_post_bytes' => 262144,
    ],
];
