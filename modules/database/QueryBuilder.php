<?php

declare(strict_types=1);

/**
 * DENOVA Lightweight Query Builder
 * Fluent, 100% parameterized SQL query builder with strict identifier validation.
 */
class DenovaQueryBuilder
{
    private const ALLOWED_OPERATORS = ['=', '!=', '<>', '<', '<=', '>', '>=', 'LIKE', 'NOT LIKE'];
    private const ALLOWED_JOIN_OPERATORS = ['=', '!=', '<>', '<', '<=', '>', '>='];
    private const ALLOWED_JOIN_TYPES = ['INNER', 'LEFT', 'RIGHT', 'CROSS'];
    private const ALLOWED_AGGREGATES = ['COUNT', 'SUM', 'AVG', 'MIN', 'MAX'];

    private string $table;
    private string $connection;

    /** @var array<int, string> */
    private array $columns = ['*'];

    /** @var array<int, string> */
    private array $joins = [];

    /** @var array<int, array{bool: string, sql: string}> */
    private array $wheres = [];

    /** @var array<int, string> */
    private array $groups = [];

    /** @var array<int, array{bool: string, sql: string}> */
    private array $havings = [];

    /** @var array<string, mixed> */
    private array $params = [];

    /** @var array<int, string> */
    private array $orders = [];

    private ?int $limit = null;
    private ?int $offset = null;
    private int $paramCounter = 0;

    public function __construct(string $table, string $connection = 'default')
    {
        $this->table = self::assertTableReference($table);
        $this->connection = $connection;
    }

    /**
     * Specify columns to select. Accepts '*', 'table.*', valid column identifiers,
     * 'table.col', optional 'AS alias', or safe aggregates like 'COUNT(posts.id) AS total'.
     *
     * @param string|array<int, string> ...$columns
     */
    public function select(string|array ...$columns): self
    {
        $flat = [];
        foreach ($columns as $item) {
            if (is_array($item)) {
                foreach ($item as $col) {
                    $flat[] = (string) $col;
                }
            } else {
                $flat[] = $item;
            }
        }

        if ($flat === []) {
            $this->columns = ['*'];
            return $this;
        }

        $safe = [];
        foreach ($flat as $col) {
            $safe[] = self::assertSelectExpression($col);
        }
        $this->columns = $safe;
        return $this;
    }

    /**
     * Add a SQL JOIN clause (INNER, LEFT, RIGHT, or CROSS).
     */
    public function join(string $table, string $first, string $operator, string $second, string $type = 'INNER'): self
    {
        $joinType = strtoupper(trim($type));
        if (!in_array($joinType, self::ALLOWED_JOIN_TYPES, true)) {
            throw new InvalidArgumentException(
                "Invalid JOIN type '{$type}'. Allowed: " . implode(', ', self::ALLOWED_JOIN_TYPES)
            );
        }

        $safeTable = self::assertTableReference($table);
        $safeFirst = self::assertQualifiedIdentifier($first);
        $safeSecond = self::assertQualifiedIdentifier($second);
        $op = strtoupper(trim($operator));
        if (!in_array($op, self::ALLOWED_JOIN_OPERATORS, true)) {
            throw new InvalidArgumentException(
                "Unsafe JOIN operator '{$operator}'. Allowed: " . implode(', ', self::ALLOWED_JOIN_OPERATORS)
            );
        }

        $this->joins[] = "{$joinType} JOIN {$safeTable} ON {$safeFirst} {$op} {$safeSecond}";
        return $this;
    }

    /**
     * Add a LEFT JOIN clause.
     */
    public function leftJoin(string $table, string $first, string $operator, string $second): self
    {
        return $this->join($table, $first, $operator, $second, 'LEFT');
    }

    public function where(string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        return $this->addWhere('AND', $column, $operatorOrValue, $value, func_num_args() === 2);
    }

    public function orWhere(string $column, mixed $operatorOrValue, mixed $value = null): self
    {
        return $this->addWhere('OR', $column, $operatorOrValue, $value, func_num_args() === 2);
    }

    /**
     * @param array<int, mixed> $values
     */
    public function whereIn(string $column, array $values, string $boolean = 'AND'): self
    {
        $safeCol = self::assertQualifiedIdentifier($column);
        $bool = strtoupper($boolean) === 'OR' ? 'OR' : 'AND';

        if ($values === []) {
            $this->wheres[] = ['bool' => $bool, 'sql' => '1 = 0'];
            return $this;
        }

        $placeholders = [];
        foreach ($values as $item) {
            $placeholder = $this->bind($item);
            $placeholders[] = $placeholder;
        }

        $this->wheres[] = [
            'bool' => $bool,
            'sql' => sprintf('%s IN (%s)', $safeCol, implode(', ', $placeholders)),
        ];
        return $this;
    }

    public function whereNull(string $column, string $boolean = 'AND'): self
    {
        $safeCol = self::assertQualifiedIdentifier($column);
        $bool = strtoupper($boolean) === 'OR' ? 'OR' : 'AND';
        $this->wheres[] = ['bool' => $bool, 'sql' => "{$safeCol} IS NULL"];
        return $this;
    }

    public function whereNotNull(string $column, string $boolean = 'AND'): self
    {
        $safeCol = self::assertQualifiedIdentifier($column);
        $bool = strtoupper($boolean) === 'OR' ? 'OR' : 'AND';
        $this->wheres[] = ['bool' => $bool, 'sql' => "{$safeCol} IS NOT NULL"];
        return $this;
    }

    /**
     * Add one or more GROUP BY columns.
     *
     * @param string|array<int, string> ...$columns
     */
    public function groupBy(string|array ...$columns): self
    {
        foreach ($columns as $item) {
            $list = is_array($item) ? $item : [$item];
            foreach ($list as $col) {
                $this->groups[] = self::assertQualifiedIdentifier((string) $col);
            }
        }
        return $this;
    }

    /**
     * Add a parameterized HAVING condition on a column, alias, or safe aggregate expression.
     */
    public function having(string $columnOrAggregate, mixed $operatorOrValue, mixed $value = null): self
    {
        $safeExpr = self::assertHavingExpression($columnOrAggregate);

        if (func_num_args() === 2) {
            $operator = '=';
            $boundValue = $operatorOrValue;
        } else {
            $operator = strtoupper(trim((string) $operatorOrValue));
            $boundValue = $value;
            if (!in_array($operator, self::ALLOWED_OPERATORS, true)) {
                throw new InvalidArgumentException(
                    "Unsafe SQL operator '{$operator}'. Allowed: " . implode(', ', self::ALLOWED_OPERATORS)
                );
            }
        }

        $placeholder = $this->bind($boundValue);
        $this->havings[] = [
            'bool' => 'AND',
            'sql' => "{$safeExpr} {$operator} {$placeholder}",
        ];
        return $this;
    }

    public function orderBy(string $column, string $direction = 'ASC'): self
    {
        $safeCol = self::assertQualifiedIdentifier($column);
        $dir = strtoupper(trim($direction));
        if ($dir !== 'ASC' && $dir !== 'DESC') {
            throw new InvalidArgumentException("Invalid ORDER BY direction '{$direction}'. Use ASC or DESC.");
        }
        $this->orders[] = "{$safeCol} {$dir}";
        return $this;
    }

    public function limit(int $limit): self
    {
        if ($limit < 0) {
            throw new InvalidArgumentException('LIMIT must be zero or positive.');
        }
        $this->limit = $limit;
        return $this;
    }

    public function offset(int $offset): self
    {
        if ($offset < 0) {
            throw new InvalidArgumentException('OFFSET must be zero or positive.');
        }
        $this->offset = $offset;
        return $this;
    }

    /**
     * Compile the SELECT statement and bound parameters without executing it.
     *
     * @return array{sql: string, params: array<string, mixed>}
     */
    public function toSql(): array
    {
        $sql = sprintf('SELECT %s FROM %s', implode(', ', $this->columns), $this->table);
        $sql .= $this->compileJoins();
        $sql .= $this->compileWhere();
        $sql .= $this->compileGroupBy();
        $sql .= $this->compileHaving();

        if ($this->orders !== []) {
            $sql .= ' ORDER BY ' . implode(', ', $this->orders);
        }

        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
        }

        if ($this->offset !== null) {
            $sql .= ' OFFSET ' . $this->offset;
        }

        return [
            'sql' => $sql,
            'params' => $this->params,
        ];
    }

    /**
     * Execute the SELECT query and return all matching rows.
     *
     * @return array<int, array<string, mixed>>
     */
    public function get(): array
    {
        $compiled = $this->toSql();
        return DatabaseGetAll($compiled['sql'], $compiled['params'], $this->connection);
    }

    /**
     * Execute the SELECT query with LIMIT 1 and return the first row or null.
     *
     * @return array<string, mixed>|null
     */
    public function first(): ?array
    {
        $clone = clone $this;
        $clone->limit = 1;
        $compiled = $clone->toSql();
        return DatabaseGet($compiled['sql'], $compiled['params'], $this->connection);
    }

    /**
     * Count matching rows (handles JOIN, GROUP BY, and HAVING accurately).
     */
    public function count(): int
    {
        if ($this->groups !== [] || $this->havings !== []) {
            $clone = clone $this;
            $clone->orders = [];
            $clone->limit = null;
            $clone->offset = null;
            $sub = $clone->toSql();
            $sql = "SELECT COUNT(*) AS aggregate_count FROM ({$sub['sql']}) AS denova_count_sub";
            $row = DatabaseGet($sql, $sub['params'], $this->connection);
            return (int) ($row['aggregate_count'] ?? 0);
        }

        $sql = sprintf('SELECT COUNT(*) AS aggregate_count FROM %s', $this->table)
            . $this->compileJoins()
            . $this->compileWhere();
        $row = DatabaseGet($sql, $this->params, $this->connection);
        return (int) ($row['aggregate_count'] ?? 0);
    }

    /**
     * Determine whether at least one matching row exists.
     */
    public function exists(): bool
    {
        return $this->count() > 0;
    }

    /**
     * Paginate matching rows cleanly for web pages or REST APIs.
     *
     * @return array{items: array<int, array<string, mixed>>, total: int, page: int, per_page: int, total_pages: int}
     */
    public function paginate(int $page = 1, int $perPage = 15): array
    {
        $page = max(1, $page);
        $perPage = max(1, min(200, $perPage));
        $total = $this->count();

        $clone = clone $this;
        $clone->limit = $perPage;
        $clone->offset = ($page - 1) * $perPage;

        return [
            'items' => $clone->get(),
            'total' => $total,
            'page' => $page,
            'per_page' => $perPage,
            'total_pages' => max(1, (int) ceil($total / $perPage)),
        ];
    }

    /**
     * Insert a row into the builder's table and return the last insert ID.
     *
     * @param array<string, mixed> $data
     */
    public function insert(array $data): string
    {
        $baseTable = self::stripAlias($this->table);
        return DatabaseInsert($baseTable, $data, $this->connection);
    }

    /**
     * Update matching rows. Refuses empty WHERE clauses to prevent accidental mass updates.
     *
     * @param array<string, mixed> $data
     */
    public function update(array $data): int
    {
        if ($data === []) {
            throw new InvalidArgumentException('QueryBuilder update() requires at least one column value.');
        }
        if ($this->wheres === []) {
            throw new InvalidArgumentException('QueryBuilder update() requires at least one WHERE condition.');
        }

        $sets = [];
        $params = $this->params;
        $idx = 0;

        foreach ($data as $column => $value) {
            $safeCol = DatabaseAssertIdentifier((string) $column);
            $placeholder = ':qb_set_' . (++$idx);
            $sets[] = "{$safeCol} = {$placeholder}";
            $params[$placeholder] = $value;
        }

        $sql = sprintf(
            'UPDATE %s SET %s%s',
            self::stripAlias($this->table),
            implode(', ', $sets),
            $this->compileWhere()
        );

        return DatabaseExecute($sql, $params, $this->connection)->rowCount();
    }

    /**
     * Delete matching rows. Refuses empty WHERE clauses to prevent accidental mass deletes.
     */
    public function delete(): int
    {
        if ($this->wheres === []) {
            throw new InvalidArgumentException('QueryBuilder delete() requires at least one WHERE condition.');
        }

        $sql = sprintf('DELETE FROM %s%s', self::stripAlias($this->table), $this->compileWhere());
        return DatabaseExecute($sql, $this->params, $this->connection)->rowCount();
    }

    private function addWhere(string $boolean, string $column, mixed $operatorOrValue, mixed $value, bool $twoArgs): self
    {
        $safeCol = self::assertQualifiedIdentifier($column);

        if ($twoArgs) {
            $operator = '=';
            $boundValue = $operatorOrValue;
        } else {
            $operator = strtoupper(trim((string) $operatorOrValue));
            $boundValue = $value;
            if (!in_array($operator, self::ALLOWED_OPERATORS, true)) {
                throw new InvalidArgumentException(
                    "Unsafe SQL operator '{$operator}'. Allowed: " . implode(', ', self::ALLOWED_OPERATORS)
                );
            }
        }

        $placeholder = $this->bind($boundValue);
        $this->wheres[] = [
            'bool' => $boolean,
            'sql' => "{$safeCol} {$operator} {$placeholder}",
        ];
        return $this;
    }

    private function bind(mixed $value): string
    {
        $placeholder = ':qb_' . (++$this->paramCounter);
        $this->params[$placeholder] = $value;
        return $placeholder;
    }

    private function compileJoins(): string
    {
        return $this->joins === [] ? '' : ' ' . implode(' ', $this->joins);
    }

    private function compileWhere(): string
    {
        if ($this->wheres === []) {
            return '';
        }

        $parts = [];
        foreach ($this->wheres as $i => $clause) {
            $parts[] = $i === 0 ? $clause['sql'] : $clause['bool'] . ' ' . $clause['sql'];
        }

        return ' WHERE ' . implode(' ', $parts);
    }

    private function compileGroupBy(): string
    {
        return $this->groups === [] ? '' : ' GROUP BY ' . implode(', ', $this->groups);
    }

    private function compileHaving(): string
    {
        if ($this->havings === []) {
            return '';
        }

        $parts = [];
        foreach ($this->havings as $i => $clause) {
            $parts[] = $i === 0 ? $clause['sql'] : $clause['bool'] . ' ' . $clause['sql'];
        }

        return ' HAVING ' . implode(' ', $parts);
    }

    private static function assertTableReference(string $table): string
    {
        $trimmed = trim($table);
        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*)(?:\s+(?:AS\s+)?([a-zA-Z_][a-zA-Z0-9_]*))?$/i', $trimmed, $m) !== 1) {
            throw new InvalidArgumentException("Unsafe SQL table reference: '{$table}'.");
        }

        $name = DatabaseAssertIdentifier($m[1]);
        if (isset($m[2]) && $m[2] !== '') {
            return $name . ' AS ' . DatabaseAssertIdentifier($m[2]);
        }

        return $name;
    }

    private static function stripAlias(string $tableRef): string
    {
        $parts = preg_split('/\s+AS\s+/i', $tableRef);
        return $parts !== false && isset($parts[0]) ? trim($parts[0]) : $tableRef;
    }

    private static function assertQualifiedIdentifier(string $identifier): string
    {
        $trimmed = trim($identifier);
        if (preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?$/', $trimmed) !== 1) {
            throw new InvalidArgumentException("Unsafe SQL identifier: '{$identifier}'.");
        }
        return $trimmed;
    }

    private static function assertSelectExpression(string $expression): string
    {
        $trimmed = trim($expression);
        if ($trimmed === '*' || preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*\.\*$/', $trimmed) === 1) {
            return $trimmed;
        }

        // Safe aggregate: COUNT(*), COUNT(posts.id) AS post_count, SUM(amount) AS total
        if (preg_match('/^(COUNT|SUM|AVG|MIN|MAX)\(\s*(\*|[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)\s*\)(?:\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*))?$/i', $trimmed, $m) === 1) {
            $fn = strtoupper($m[1]);
            if (!in_array($fn, self::ALLOWED_AGGREGATES, true)) {
                throw new InvalidArgumentException("Unsafe SQL aggregate: '{$expression}'.");
            }
            $arg = $m[2];
            $compiled = "{$fn}({$arg})";
            if (isset($m[3]) && $m[3] !== '') {
                $compiled .= ' AS ' . DatabaseAssertIdentifier($m[3]);
            }
            return $compiled;
        }

        // Column or qualified column with optional AS alias: posts.title AS post_title
        if (preg_match('/^([a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)(?:\s+AS\s+([a-zA-Z_][a-zA-Z0-9_]*))?$/i', $trimmed, $m) === 1) {
            $compiled = $m[1];
            if (isset($m[2]) && $m[2] !== '') {
                $compiled .= ' AS ' . DatabaseAssertIdentifier($m[2]);
            }
            return $compiled;
        }

        throw new InvalidArgumentException("Unsafe SQL select expression: '{$expression}'.");
    }

    private static function assertHavingExpression(string $expression): string
    {
        $trimmed = trim($expression);

        if (preg_match('/^(COUNT|SUM|AVG|MIN|MAX)\(\s*(\*|[a-zA-Z_][a-zA-Z0-9_]*(?:\.[a-zA-Z_][a-zA-Z0-9_]*)?)\s*\)$/i', $trimmed, $m) === 1) {
            $fn = strtoupper($m[1]);
            if (!in_array($fn, self::ALLOWED_AGGREGATES, true)) {
                throw new InvalidArgumentException("Unsafe SQL aggregate in HAVING: '{$expression}'.");
            }
            return "{$fn}({$m[2]})";
        }

        return self::assertQualifiedIdentifier($trimmed);
    }
}
