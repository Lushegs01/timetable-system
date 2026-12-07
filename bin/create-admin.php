<?php
declare(strict_types=1);

/**
 * Provision a user from the command line. There is no default account or password:
 * the first administrator is created here.
 *
 *   php bin/create-admin.php --email=admin@example.edu --name="Ada Admin" [--role=admin]
 *
 * The password is read from the terminal without echo (or from the TT_ADMIN_PASSWORD
 * environment variable for automated provisioning). It is never accepted as an argument,
 * because arguments are visible in the process list and shell history.
 */
if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/app/bootstrap.php';

use App\Services\UserService;
use App\Support\Database;
use App\Validation\ValidationException;

$opts = getopt('', ['email:', 'name:', 'role::', 'if-no-users', 'help']);
if (isset($opts['help']) || empty($opts['email']) || empty($opts['name'])) {
    fwrite(STDERR, "Usage: php bin/create-admin.php --email=EMAIL --name=NAME [--role=admin|officer|lecturer|viewer] [--if-no-users]\n");
    exit(isset($opts['help']) ? 0 : 2);
}

// --if-no-users: first-run provisioning (container start-up). Does nothing once any
// account exists, so it can never add a second admin or reset a password.
if (isset($opts['if-no-users'])
    && (int) Database::instance()->value('SELECT COUNT(*) FROM users') > 0) {
    fwrite(STDOUT, "Users already exist; no account created.\n");
    exit(0);
}

function read_secret(string $prompt): string
{
    fwrite(STDOUT, $prompt);
    $tty = stream_isatty(STDIN) && DIRECTORY_SEPARATOR === '/';
    if ($tty) {
        shell_exec('stty -echo');
    }
    $line = fgets(STDIN);
    if ($tty) {
        shell_exec('stty echo');
    }
    fwrite(STDOUT, "\n");
    return rtrim((string) $line, "\r\n");
}

$password = getenv('TT_ADMIN_PASSWORD');
if ($password === false || $password === '') {
    $password = read_secret('Password (min. 12 characters): ');
    if ($password !== read_secret('Repeat password: ')) {
        fwrite(STDERR, "Passwords do not match.\n");
        exit(1);
    }
}

try {
    $id = (new UserService(Database::instance()))->create([
        'email' => $opts['email'], 'name' => $opts['name'], 'role' => $opts['role'] ?? 'admin', 'password' => $password,
    ], null);
    fwrite(STDOUT, "Created user #$id ({$opts['email']}, role " . ($opts['role'] ?? 'admin') . ").\n");
} catch (ValidationException $e) {
    // Two instances starting together: the other one created the account first.
    if (isset($opts['if-no-users']) && (int) Database::instance()->value('SELECT COUNT(*) FROM users') > 0) {
        fwrite(STDOUT, "Users already exist; no account created.\n");
        exit(0);
    }
    foreach ($e->errors as $field => $msg) {
        fwrite(STDERR, "$field: $msg\n");
    }
    exit(1);
} catch (\App\Support\DomainException $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
