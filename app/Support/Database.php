<?php
declare(strict_types=1);

namespace App\Support;

use PDO;
use PDOStatement;
use Throwable;

/**
 * Thin PDO wrapper: one connection per request, exceptions on every error,
 * real (non-emulated) prepared statements, and a query counter used by the
 * performance tests.
 */
final class Database
{
    private static ?Database $instance = null;
    private PDO $pdo;
    public int $queryCount = 0;

    public function __construct(PDO $pdo)
    {
        $this->pdo = $pdo;
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
        $this->pdo->setAttribute(PDO::ATTR_EMULATE_PREPARES, false);
        $this->pdo->setAttribute(PDO::ATTR_STRINGIFY_FETCHES, false);
    }

    /** @param array<string,mixed> $cfg */
    public static function connect(array $cfg): self
    {
        if (!empty($cfg['socket'])) {
            $dsn = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $cfg['socket'], $cfg['database']);
        } else {
            $dsn = sprintf('mysql:host=%s;port=%d;dbname=%s;charset=utf8mb4', $cfg['host'], (int) $cfg['port'], $cfg['database']);
        }
        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_TIMEOUT => 5,
        ];
        if (!empty($cfg['ssl'])) {
            $ca = self::caFile((string) ($cfg['ssl_ca'] ?? ''));
            if ($ca !== '') {
                $options[PDO::MYSQL_ATTR_SSL_CA] = $ca;
            }
            $options[PDO::MYSQL_ATTR_SSL_VERIFY_SERVER_CERT] = (bool) ($cfg['ssl_verify'] ?? true);
        }
        $pdo = new PDO($dsn, (string) $cfg['username'], (string) $cfg['password'], $options);
        // Strict mode: reject invalid/truncated data instead of silently coercing it.
        $pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,ERROR_FOR_DIVISION_BY_ZERO,NO_ENGINE_SUBSTITUTION,NO_ZERO_DATE,NO_ZERO_IN_DATE'");
        $pdo->exec("SET time_zone = '+00:00'");
        return new self($pdo);
    }

    /**
     * DB_SSL_CA may be a file path or the certificate itself (PEM text), because
     * hosts such as Vercel only offer environment variables, not files. PEM text is
     * written once to a private temporary file. Empty means the system trust store.
     */
    public static function caFile(string $ca): string
    {
        $ca = trim($ca);
        if ($ca === '') {
            return (string) (openssl_get_cert_locations()['default_cert_file'] ?? '');
        }
        if (!str_contains($ca, '-----BEGIN')) {
            // A relative path is relative to the project root (e.g. DB_SSL_CA=ca.pem).
            return (!is_file($ca) && defined('APP_ROOT') && is_file(APP_ROOT . '/' . $ca)) ? APP_ROOT . '/' . $ca : $ca;
        }
        // Rebuild each certificate so PEM text survives being pasted on one line, with
        // literal "\n" separators, or with line breaks turned into spaces.
        $ca = str_replace(['\\r\\n', '\\n'], "\n", $ca);
        preg_match_all('/-----BEGIN CERTIFICATE-----(.*?)-----END CERTIFICATE-----/s', $ca, $m);
        $pem = '';
        foreach ($m[1] as $body) {
            $pem .= "-----BEGIN CERTIFICATE-----\n"
                . chunk_split((string) preg_replace('/[^A-Za-z0-9+\/=]/', '', $body), 64, "\n")
                . "-----END CERTIFICATE-----\n";
        }
        if ($pem === '') {
            throw new \RuntimeException('DB_SSL_CA contains no PEM certificate.');
        }
        $file = sys_get_temp_dir() . '/tt-db-ca-' . substr(hash('sha256', $pem), 0, 16) . '.pem';
        if (!is_file($file) || hash_file('sha256', $file) !== hash('sha256', $pem)) {
            $tmp = $file . '.' . bin2hex(random_bytes(4));
            file_put_contents($tmp, $pem);
            @chmod($tmp, 0600);
            rename($tmp, $file);
        }
        return $file;
    }

    public static function instance(): self
    {
        if (self::$instance === null) {
            self::$instance = self::connect((array) Config::get('db'));
        }
        return self::$instance;
    }

    public static function setInstance(?self $db): void
    {
        self::$instance = $db;
    }

    public function pdo(): PDO
    {
        return $this->pdo;
    }

    /** @param array<string|int,mixed> $params */
    public function run(string $sql, array $params = []): PDOStatement
    {
        $this->queryCount++;
        $stmt = $this->pdo->prepare($sql);
        foreach ($params as $k => $v) {
            $name = is_int($k) ? $k + 1 : (str_starts_with($k, ':') ? $k : ':' . $k);
            $type = match (true) {
                is_int($v) => PDO::PARAM_INT,
                is_bool($v) => PDO::PARAM_BOOL,
                $v === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            };
            $stmt->bindValue($name, $v, $type);
        }
        $stmt->execute();
        return $stmt;
    }

    /** @return array<string,mixed>|null */
    public function one(string $sql, array $params = []): ?array
    {
        $row = $this->run($sql, $params)->fetch();
        return $row === false ? null : $row;
    }

    /** @return list<array<string,mixed>> */
    public function all(string $sql, array $params = []): array
    {
        return $this->run($sql, $params)->fetchAll();
    }

    public function value(string $sql, array $params = []): mixed
    {
        $v = $this->run($sql, $params)->fetchColumn();
        return $v === false ? null : $v;
    }

    public function insert(string $sql, array $params = []): int
    {
        $this->run($sql, $params);
        return (int) $this->pdo->lastInsertId();
    }

    public function inTransaction(): bool
    {
        return $this->pdo->inTransaction();
    }

    /**
     * Run $fn inside a transaction. Commits only if $fn returns normally,
     * rolls back and rethrows on any exception.
     *
     * @template T
     * @param callable(self):T $fn
     * @return T
     */
    public function transaction(callable $fn): mixed
    {
        if ($this->pdo->inTransaction()) {
            return $fn($this); // nested: participate in the outer transaction
        }
        $this->pdo->beginTransaction();
        try {
            $result = $fn($this);
            $this->pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /** MySQL error code 1451/1452 (FK) and 1062 (duplicate) helpers. */
    public static function isDuplicateKey(Throwable $e): bool
    {
        return $e instanceof \PDOException && (int) ($e->errorInfo[1] ?? 0) === 1062;
    }

    public static function isForeignKeyViolation(Throwable $e): bool
    {
        return $e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [1451, 1452], true);
    }

    public static function isCheckViolation(Throwable $e): bool
    {
        // MySQL 3819 / MariaDB 4025
        return $e instanceof \PDOException && in_array((int) ($e->errorInfo[1] ?? 0), [3819, 4025], true);
    }
}
