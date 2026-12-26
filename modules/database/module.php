<?php

declare(strict_types=1);

/**
 * DENOVA Database Module
 * Secure PDO wrapper enforcing prepared statements and strict identifier validation.
 */

if (!function_exists('DatabaseConnect')) {
    /**
     * Open and store a PDO database connection as the active connection.
     *
     * Supported $config shapes:
     * - ['driver' => 'sqlite', 'database' => ':memory:' | '/path/to/app.sqlite']
     * - ['driver' => 'mysql', 'host' => '127.0.0.1', 'port' => 3306, 'database' => 'app', 'username' => '...', 'password' => '...']
     * - ['dsn' => 'sqlite::memory:', 'username' => null, 'password' => null]
     *
     * @param array<string, mixed> $config
     */
    function DatabaseConnect(array $config, string $connection = 'default'): PDO
    {
        if (isset($config['dsn']) && is_string($config['dsn'])) {
            $dsn = $config['dsn'];
        } else {
            $driver = strtolower((string) ($config['driver'] ?? 'sqlite'));
            if ($driver === 'sqlite') {
                $db = (string) ($config['database'] ?? ':memory:');
                if ($db !== ':memory:') {
                    $dir = dirname($db);
                    if (!is_dir($dir)) {
                        mkdir($dir, 0755, true);
                    }
                }
                $dsn = "sqlite:{$db}";
            } elseif ($driver === 'mysql') {
                $host = (string) ($config['host'] ?? '127.0.0.1');
                $port = (int) ($config['port'] ?? 3306);
                $db = (string) ($config['database'] ?? '');
                $charset = (string) ($config['charset'] ?? 'utf8mb4');
                if ($db === '') {
                    throw new InvalidArgumentException("Database config 'database' is required for MySQL.");
                }
                $dsn = "mysql:host={$host};port={$port};dbname={$db};charset={$charset}";
            } else {
                throw new InvalidArgumentException("Unsupported database driver '{$driver}'. Supported: sqlite, mysql.");
            }
        }

        $username = isset($config['username']) ? (string) $config['username'] : null;
        $password = isset($config['password']) ? (string) $config['password'] : null;

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ];

        $pdo = new PDO($dsn, $username, $password, $options);
        return DenovaDatabaseStore($connection, $pdo);
    }
}

if (!function_exists('DenovaDatabaseStore')) {
    /**
     * Internal registry of named PDO connections.
     */
    function DenovaDatabaseStore(string $name = 'default', ?PDO $pdo = null): PDO
    {
        static $connections = [];

        if ($pdo !== null) {
            $connections[$name] = $pdo;
            return $pdo;
        }

        if (!isset($connections[$name])) {
            throw new RuntimeException(
                "Database connection '{$name}' is not initialized. Call DatabaseConnect() first."
            );
        }

        return $connections[$name];
    }
}

if (!function_exists('DatabaseConnection')) {
    function DatabaseConnection(string $name = 'default'): PDO
    {
        return DenovaDatabaseStore($name);
    }
}

if (!function_exists('DatabaseAssertIdentifier')) {
    /**
     * Reject unsafe SQL table or column names to prevent SQL injection in identifiers.
     */
    function DatabaseAssertIdentifier(string $identifier): string
    {
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $identifier) !== 1) {
            throw new InvalidArgumentException("Unsafe SQL identifier: '{$identifier}'.");
        }
        return $identifier;
    }
}

if (!function_exists('DatabaseExecute')) {
    /**
     * Execute a parameterized SQL statement and return the PDOStatement.
     *
     * @param array<int|string, mixed> $params
     */
    function DatabaseExecute(string $sql, array $params = [], string $connection = 'default'): PDOStatement
    {
        $stmt = DatabaseConnection($connection)->prepare($sql);
        foreach ($params as $key => $value) {
            $paramKey = is_int($key) ? $key + 1 : $key;
            if (is_int($value)) {
                $stmt->bindValue($paramKey, $value, PDO::PARAM_INT);
            } elseif (is_bool($value)) {
                $stmt->bindValue($paramKey, $value ? 1 : 0, PDO::PARAM_INT);
            } elseif ($value === null) {
                $stmt->bindValue($paramKey, null, PDO::PARAM_NULL);
            } else {
                $stmt->bindValue($paramKey, (string) $value, PDO::PARAM_STR);
            }
        }
        $stmt->execute();
        return $stmt;
    }
}

if (!function_exists('DatabaseGetAll')) {
    /**
     * Query multiple rows using a parameterized SQL query.
     *
     * @param array<int|string, mixed> $params
     * @return array<int, array<string, mixed>>
     */
    function DatabaseGetAll(string $sql, array $params = [], string $connection = 'default'): array
    {
        return DatabaseExecute($sql, $params, $connection)->fetchAll();
    }
}

if (!function_exists('DatabaseGet')) {
    /**
     * Query a single row using a parameterized SQL query. Returns null when not found.
     *
     * @param array<int|string, mixed> $params
     * @return array<string, mixed>|null
     */
    function DatabaseGet(string $sql, array $params = [], string $connection = 'default'): ?array
    {
        $row = DatabaseExecute($sql, $params, $connection)->fetch();
        return is_array($row) ? $row : null;
    }
}

if (!function_exists('DatabaseInsert')) {
    /**
     * Insert a row into a table using bound parameters and return the last insert ID.
     *
     * @param array<string, mixed> $data
     */
    function DatabaseInsert(string $table, array $data, string $connection = 'default'): string
    {
        if ($data === []) {
            throw new InvalidArgumentException('DatabaseInsert() requires at least one column value.');
        }

        $safeTable = DatabaseAssertIdentifier($table);
        $columns = [];
        $placeholders = [];
        $params = [];

        foreach ($data as $column => $value) {
            $safeCol = DatabaseAssertIdentifier((string) $column);
            $columns[] = $safeCol;
            $placeholders[] = ':' . $safeCol;
            $params[':' . $safeCol] = $value;
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $safeTable,
            implode(', ', $columns),
            implode(', ', $placeholders)
        );

        $pdo = DatabaseConnection($connection);
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return (string) $pdo->lastInsertId();
    }
}

if (!function_exists('DatabaseUpdate')) {
    /**
     * Update matching rows using bound parameters and return affected row count.
     * Requires a non-empty $where array so accidental full-table updates cannot occur.
     *
     * @param array<string, mixed> $data
     * @param array<string, mixed> $where
     */
    function DatabaseUpdate(string $table, array $data, array $where, string $connection = 'default'): int
    {
        if ($data === []) {
            throw new InvalidArgumentException('DatabaseUpdate() requires at least one column to update.');
        }
        if ($where === []) {
            throw new InvalidArgumentException('DatabaseUpdate() requires a non-empty WHERE condition.');
        }

        $safeTable = DatabaseAssertIdentifier($table);
        $sets = [];
        $conditions = [];
        $params = [];

        foreach ($data as $column => $value) {
            $safeCol = DatabaseAssertIdentifier((string) $column);
            $param = ':set_' . $safeCol;
            $sets[] = "{$safeCol} = {$param}";
            $params[$param] = $value;
        }

        foreach ($where as $column => $value) {
            $safeCol = DatabaseAssertIdentifier((string) $column);
            $param = ':where_' . $safeCol;
            $conditions[] = "{$safeCol} = {$param}";
            $params[$param] = $value;
        }

        $sql = sprintf(
            'UPDATE %s SET %s WHERE %s',
            $safeTable,
            implode(', ', $sets),
            implode(' AND ', $conditions)
        );

        return DatabaseExecute($sql, $params, $connection)->rowCount();
    }
}

if (!function_exists('DatabaseDelete')) {
    /**
     * Delete matching rows using bound parameters and return affected row count.
     * Requires a non-empty $where array so accidental full-table deletes cannot occur.
     *
     * @param array<string, mixed> $where
     */
    function DatabaseDelete(string $table, array $where, string $connection = 'default'): int
    {
        if ($where === []) {
            throw new InvalidArgumentException('DatabaseDelete() requires a non-empty WHERE condition.');
        }

        $safeTable = DatabaseAssertIdentifier($table);
        $conditions = [];
        $params = [];

        foreach ($where as $column => $value) {
            $safeCol = DatabaseAssertIdentifier((string) $column);
            $param = ':where_' . $safeCol;
            $conditions[] = "{$safeCol} = {$param}";
            $params[$param] = $value;
        }

        $sql = sprintf(
            'DELETE FROM %s WHERE %s',
            $safeTable,
            implode(' AND ', $conditions)
        );

        return DatabaseExecute($sql, $params, $connection)->rowCount();
    }
}

if (!function_exists('DatabaseTransaction')) {
    /**
     * Run a callback inside a database transaction, rolling back automatically on error.
     *
     * @template T
     * @param callable(PDO): T $callback
     * @return T
     */
    function DatabaseTransaction(callable $callback, string $connection = 'default'): mixed
    {
        $pdo = DatabaseConnection($connection);
        $pdo->beginTransaction();

        try {
            $result = $callback($pdo);
            $pdo->commit();
            return $result;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}

require_once __DIR__ . '/QueryBuilder.php';
require_once __DIR__ . '/Migrator.php';

if (!function_exists('DatabaseQuery')) {
    /**
     * Start a fluent, parameterized query builder for the given table.
     */
    function DatabaseQuery(string $table, string $connection = 'default'): DenovaQueryBuilder
    {
        return new DenovaQueryBuilder($table, $connection);
    }
}

if (!function_exists('DatabaseSchemaCreate')) {
    /**
     * Create a table using portable SQLite/MySQL column definitions.
     *
     * @param array<string, string|array<string, mixed>> $columns
     */
    function DatabaseSchemaCreate(string $table, array $columns, string $connection = 'default'): void
    {
        DenovaMigrator::createTable($table, $columns, $connection);
    }
}

if (!function_exists('DatabaseSchemaDrop')) {
    function DatabaseSchemaDrop(string $table, string $connection = 'default'): void
    {
        DenovaMigrator::dropTable($table, $connection);
    }
}

if (!function_exists('DatabaseSchemaHasTable')) {
    function DatabaseSchemaHasTable(string $table, string $connection = 'default'): bool
    {
        return DenovaMigrator::hasTable($table, $connection);
    }
}

if (!function_exists('DatabaseMigrate')) {
    /**
     * Run pending migrations from a directory path or associative array definition.
     *
     * @param string|array<string, array{up: callable, down?: callable}> $source
     * @return array{batch: int, applied: array<int, string>}
     */
    function DatabaseMigrate(string|array $source, string $connection = 'default'): array
    {
        return DenovaMigrator::migrate($source, $connection);
    }
}

if (!function_exists('DatabaseMigrateRollback')) {
    /**
     * Roll back the most recent migration batch(es).
     *
     * @param string|array<string, array{up: callable, down?: callable}> $source
     * @return array{rolled_back: array<int, string>}
     */
    function DatabaseMigrateRollback(string|array $source, int $steps = 1, string $connection = 'default'): array
    {
        return DenovaMigrator::rollback($source, $steps, $connection);
    }
}

if (!function_exists('DatabaseMigrationStatus')) {
    /**
     * Inspect status ('ran' or 'pending') for every defined migration.
     *
     * @param string|array<string, array{up: callable, down?: callable}> $source
     * @return array<int, array{migration: string, status: string, batch: int|null, ran_at: string|null}>
     */
    function DatabaseMigrationStatus(string|array $source, string $connection = 'default'): array
    {
        return DenovaMigrator::status($source, $connection);
    }
}

