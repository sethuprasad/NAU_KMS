<?php

declare(strict_types=1);

namespace App\Database;

use PDO;
use PDOException;

/**
 * PDO abstraction layer.
 *
 * Per project architecture, PDO is the only database access layer used for
 * CRUD, joins, transactions, aggregate reports, bulk operations, search,
 * and pagination against PostgreSQL (Supabase). Supabase itself is used
 * only for Authentication, JWT issuance, password reset, and email
 * verification — the browser never talks to Postgres directly.
 */
class DB
{
    private static ?PDO $instance = null;

    public static function pdo(): PDO
    {
        if (self::$instance === null) {
            self::$instance = self::connect();
        }
        return self::$instance;
    }

    private static function connect(): PDO
    {
        $driver = $_ENV['DB_DRIVER'] ?? 'pgsql';
        $host   = $_ENV['DB_HOST'];
        $port   = $_ENV['DB_PORT'] ?? ($driver === 'pgsql' ? '5432' : '1433');
        $name   = $_ENV['DB_NAME'];
        $user   = $_ENV['DB_USER'];
        $pass   = $_ENV['DB_PASS'];

        $dsn = match ($driver) {
            'pgsql'  => "pgsql:host={$host};port={$port};dbname={$name};sslmode=require",
            'sqlsrv' => "sqlsrv:Server={$host},{$port};Database={$name};Encrypt=1;TrustServerCertificate=0",
            default  => throw new \InvalidArgumentException("Unsupported DB driver: {$driver}"),
        };

        $options = [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ];

        try {
            return new PDO($dsn, $user, $pass, $options);
        } catch (PDOException $e) {
            if (APP_DEBUG) {
                throw $e;
            }
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(503);
            die(json_encode(['success' => false, 'message' => 'Database unavailable']));
        }
    }

    /**
     * Execute a prepared query and return the statement.
     * Always parameterized — never concatenate user input into $sql.
     */
    public static function query(string $sql, array $params = []): \PDOStatement
    {
        $stmt = self::pdo()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** Fetch a single row, or null if no match. */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $result = self::query($sql, $params)->fetch();
        return $result ?: null;
    }

    /** Fetch all matching rows. */
    public static function fetchAll(string $sql, array $params = []): array
    {
        return self::query($sql, $params)->fetchAll();
    }

    /** Execute INSERT/UPDATE/DELETE, return affected row count. */
    public static function execute(string $sql, array $params = []): int
    {
        return self::query($sql, $params)->rowCount();
    }

    public static function begin(): void
    {
        self::pdo()->beginTransaction();
    }

    public static function commit(): void
    {
        self::pdo()->commit();
    }

    public static function rollback(): void
    {
        self::pdo()->rollBack();
    }

    /** Generate a new UUID (v4) — used for app-generated primary keys. */
    public static function uuid(): string
    {
        return \Ramsey\Uuid\Uuid::uuid4()->toString();
    }
}
