<?php

declare(strict_types=1);

/**
 * DENOVA Simple Schema & Migration Runner
 * Supports portable SQLite and MySQL table creation plus batch-tracked up/down migrations.
 */
class DenovaMigrator
{
    public const TABLE = 'denova_migrations';

    /**
     * Create a table using a portable column definition array.
     *
     * Supported shorthand strings:
     * - 'id'
     * - 'string', 'string:120', 'text', 'integer', 'float', 'boolean', 'datetime', 'json'
     * - modifiers separated by '|': 'string:120|unique|nullable|default:todo'
     *
     * Supported array definitions:
     * - ['type' => 'string', 'length' => 120, 'nullable' => false, 'unique' => true, 'default' => 'todo']
     *
     * @param array<string, string|array<string, mixed>> $columns
     */
    public static function createTable(string $table, array $columns, string $connection = 'default'): void
    {
        if ($columns === []) {
            throw new InvalidArgumentException('DatabaseSchemaCreate() requires at least one column definition.');
        }

        $pdo = DatabaseConnection($connection);
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
        $safeTable = DatabaseAssertIdentifier($table);

        $defs = [];
        foreach ($columns as $name => $spec) {
            $safeCol = DatabaseAssertIdentifier((string) $name);
            $defs[] = self::compileColumn($safeCol, $spec, $driver, $pdo);
        }

        $sql = sprintf('CREATE TABLE IF NOT EXISTS %s (%s)', $safeTable, implode(', ', $defs));
        $pdo->exec($sql);
    }

    public static function dropTable(string $table, string $connection = 'default'): void
    {
        $safeTable = DatabaseAssertIdentifier($table);
        DatabaseConnection($connection)->exec("DROP TABLE IF EXISTS {$safeTable}");
    }

    public static function hasTable(string $table, string $connection = 'default'): bool
    {
        $safeTable = DatabaseAssertIdentifier($table);
        $pdo = DatabaseConnection($connection);
        $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));

        if ($driver === 'sqlite') {
            $row = DatabaseGet(
                "SELECT name FROM sqlite_master WHERE type = 'table' AND name = :name LIMIT 1",
                [':name' => $safeTable],
                $connection
            );
            return $row !== null;
        }

        $row = DatabaseGet(
            'SELECT TABLE_NAME FROM information_schema.tables WHERE table_schema = DATABASE() AND table_name = :name LIMIT 1',
            [':name' => $safeTable],
            $connection
        );
        return $row !== null;
    }

    /**
     * Ensure the migration tracking table exists.
     */
    public static function ensureTrackingTable(string $connection = 'default'): void
    {
        self::createTable(self::TABLE, [
            'id' => 'id',
            'migration' => 'string:191|unique',
            'batch' => 'integer',
            'ran_at' => 'datetime',
        ], $connection);
    }

    /**
     * Run all pending migrations and return the newly applied names and batch number.
     *
     * @param string|array<string, array{up: callable, down?: callable}> $source
     * @return array{batch: int, applied: array<int, string>}
     */
    public static function migrate(string|array $source, string $connection = 'default'): array
    {
        self::ensureTrackingTable($connection);
        $definitions = self::loadDefinitions($source);
        $appliedMap = self::appliedMap($connection);
        $nextBatch = self::lastBatch($connection) + 1;
        $applied = [];

        $pdo = DatabaseConnection($connection);
        foreach ($definitions as $name => $def) {
            if (isset($appliedMap[$name])) {
                continue;
            }

            if (!isset($def['up']) || !is_callable($def['up'])) {
                throw new RuntimeException("Migration '{$name}' must define a callable 'up' handler.");
            }

            ($def['up'])($pdo);
            DatabaseInsert(self::TABLE, [
                'migration' => $name,
                'batch' => $nextBatch,
                'ran_at' => gmdate('Y-m-d\TH:i:s\Z'),
            ], $connection);
            $applied[] = $name;
        }

        return [
            'batch' => $applied === [] ? self::lastBatch($connection) : $nextBatch,
            'applied' => $applied,
        ];
    }

    /**
     * Roll back the most recent migration batch(es).
     *
     * @param string|array<string, array{up: callable, down?: callable}> $source
     * @return array{rolled_back: array<int, string>}
     */
    public static function rollback(string|array $source, int $steps = 1, string $connection = 'default'): array
    {
        self::ensureTrackingTable($connection);
        $definitions = self::loadDefinitions($source);
        $steps = max(1, $steps);
        $rolledBack = [];
        $pdo = DatabaseConnection($connection);

        for ($i = 0; $i < $steps; $i++) {
            $batch = self::lastBatch($connection);
            if ($batch === 0) {
                break;
            }

            $rows = DatabaseGetAll(
                'SELECT id, migration FROM ' . self::TABLE . ' WHERE batch = :batch ORDER BY id DESC',
                [':batch' => $batch],
                $connection
            );

            foreach ($rows as $row) {
                $name = (string) $row['migration'];
                $def = $definitions[$name] ?? null;
                if (is_array($def) && isset($def['down']) && is_callable($def['down'])) {
                    ($def['down'])($pdo);
                }

                DatabaseDelete(self::TABLE, ['id' => $row['id']], $connection);
                $rolledBack[] = $name;
            }
        }

        return ['rolled_back' => $rolledBack];
    }

    /**
     * Inspect migration status ('ran' or 'pending') for every defined migration.
     *
     * @param string|array<string, array{up: callable, down?: callable}> $source
     * @return array<int, array{migration: string, status: string, batch: int|null, ran_at: string|null}>
     */
    public static function status(string|array $source, string $connection = 'default'): array
    {
        self::ensureTrackingTable($connection);
        $definitions = self::loadDefinitions($source);
        $appliedMap = self::appliedMap($connection);
        $rows = [];

        foreach (array_keys($definitions) as $name) {
            $meta = $appliedMap[$name] ?? null;
            $rows[] = [
                'migration' => $name,
                'status' => $meta !== null ? 'ran' : 'pending',
                'batch' => $meta !== null ? (int) $meta['batch'] : null,
                'ran_at' => $meta !== null ? (string) $meta['ran_at'] : null,
            ];
        }

        return $rows;
    }

    /**
     * @param string|array<string, mixed> $spec
     */
    private static function compileColumn(string $name, string|array $spec, string $driver, PDO $pdo): string
    {
        if (is_string($spec)) {
            $spec = self::parseStringSpec($spec);
        }

        $type = strtolower((string) ($spec['type'] ?? 'string'));
        if ($type === 'id') {
            return $driver === 'mysql'
                ? "{$name} BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY"
                : "{$name} INTEGER PRIMARY KEY AUTOINCREMENT";
        }

        $length = isset($spec['length']) ? max(1, min(65535, (int) $spec['length'])) : 255;
        $nullable = (bool) ($spec['nullable'] ?? false);
        $unique = (bool) ($spec['unique'] ?? false);
        $primary = (bool) ($spec['primary'] ?? false);
        $hasDefault = array_key_exists('default', $spec);

        $sqlType = match ($type) {
            'string', 'varchar' => "VARCHAR({$length})",
            'text' => 'TEXT',
            'int', 'integer' => 'INTEGER',
            'bigint' => 'BIGINT',
            'float', 'double' => $driver === 'mysql' ? 'DOUBLE' : 'REAL',
            'bool', 'boolean' => $driver === 'mysql' ? 'TINYINT(1)' : 'INTEGER',
            'datetime', 'timestamp' => $driver === 'mysql' ? 'DATETIME' : 'TEXT',
            'json' => $driver === 'mysql' ? 'JSON' : 'TEXT',
            default => throw new InvalidArgumentException("Unsupported schema column type '{$type}' for '{$name}'."),
        };

        $parts = [$name, $sqlType];
        if ($primary) {
            $parts[] = 'PRIMARY KEY';
        }
        $parts[] = $nullable ? 'NULL' : 'NOT NULL';
        if ($unique) {
            $parts[] = 'UNIQUE';
        }
        if ($hasDefault) {
            $parts[] = 'DEFAULT ' . self::formatDefault($spec['default'], $pdo);
        }

        return implode(' ', $parts);
    }

    /**
     * @return array<string, mixed>
     */
    private static function parseStringSpec(string $spec): array
    {
        $tokens = array_values(array_filter(array_map('trim', explode('|', $spec)), static fn (string $t): bool => $t !== ''));
        if ($tokens === []) {
            throw new InvalidArgumentException('Empty schema column definition.');
        }

        $head = array_shift($tokens);
        $result = [];

        if (str_contains($head, ':')) {
            [$type, $len] = explode(':', $head, 2);
            $result['type'] = trim($type);
            $result['length'] = (int) trim($len);
        } else {
            $result['type'] = $head;
        }

        foreach ($tokens as $token) {
            $lower = strtolower($token);
            if ($lower === 'nullable' || $lower === 'null') {
                $result['nullable'] = true;
            } elseif ($lower === 'not_null') {
                $result['nullable'] = false;
            } elseif ($lower === 'unique') {
                $result['unique'] = true;
            } elseif ($lower === 'primary') {
                $result['primary'] = true;
            } elseif (str_starts_with($lower, 'default:')) {
                $rawDefault = substr($token, 8);
                if (strtolower($rawDefault) === 'null') {
                    $result['default'] = null;
                } elseif (strtolower($rawDefault) === 'true') {
                    $result['default'] = 1;
                } elseif (strtolower($rawDefault) === 'false') {
                    $result['default'] = 0;
                } elseif (is_numeric($rawDefault)) {
                    $result['default'] = str_contains($rawDefault, '.') ? (float) $rawDefault : (int) $rawDefault;
                } else {
                    $result['default'] = $rawDefault;
                }
            } else {
                throw new InvalidArgumentException("Unknown schema column modifier '{$token}'.");
            }
        }

        return $result;
    }

    private static function formatDefault(mixed $value, PDO $pdo): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_bool($value)) {
            return $value ? '1' : '0';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        $quoted = $pdo->quote((string) $value);
        if ($quoted === false) {
            throw new RuntimeException('Failed to quote SQL default value safely.');
        }
        return $quoted;
    }

    /**
     * @param string|array<string, array{up: callable, down?: callable}> $source
     * @return array<string, array{up: callable, down?: callable}>
     */
    private static function loadDefinitions(string|array $source): array
    {
        if (is_array($source)) {
            ksort($source);
            return $source;
        }

        if (!is_dir($source)) {
            throw new InvalidArgumentException("Migrations directory '{$source}' does not exist.");
        }

        $files = glob(rtrim($source, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR . '*.php') ?: [];
        sort($files);

        $defs = [];
        foreach ($files as $file) {
            $name = pathinfo($file, PATHINFO_FILENAME);
            $loaded = require $file;
            if (!is_array($loaded)) {
                throw new RuntimeException("Migration file '{$file}' must return an array with 'up' (and optional 'down') callables.");
            }
            $defs[$name] = $loaded;
        }

        return $defs;
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private static function appliedMap(string $connection): array
    {
        $rows = DatabaseGetAll(
            'SELECT id, migration, batch, ran_at FROM ' . self::TABLE . ' ORDER BY id ASC',
            [],
            $connection
        );

        $map = [];
        foreach ($rows as $row) {
            $map[(string) $row['migration']] = $row;
        }
        return $map;
    }

    private static function lastBatch(string $connection): int
    {
        $row = DatabaseGet('SELECT MAX(batch) AS max_batch FROM ' . self::TABLE, [], $connection);
        return (int) ($row['max_batch'] ?? 0);
    }
}
