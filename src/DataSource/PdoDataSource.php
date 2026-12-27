<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\DataSource;

use Closure;
use InvalidArgumentException;
use Masterfermin02\DataGrid\Criteria;
use Masterfermin02\DataGrid\Filter;
use Masterfermin02\DataGrid\FilterOperator;
use Masterfermin02\DataGrid\Reference;
use PDO;
use PDOStatement;
use RuntimeException;
use Throwable;

/**
 * Reads and writes one table or view on MySQL/MariaDB, PostgreSQL or SQLite.
 *
 * Every value is bound; every identifier is validated and quoted.
 */
final readonly class PdoDataSource implements ResolvesReferences, Transactional, WritableDataSource
{
    private string $driver;

    /**
     * @param  array<string, scalar|null>  $scope  Fixed conditions (column => value) applied to
     *                                             every read and write, e.g. ['account_id' => 7].
     */
    public function __construct(
        private PDO $pdo,
        private string $table,
        private string $keyName = 'id',
        private array $scope = [],
    ) {
        $driver = $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);

        if (! is_string($driver) || ! in_array($driver, ['mysql', 'pgsql', 'sqlite'], true)) {
            throw new InvalidArgumentException('Supported PDO drivers: mysql, pgsql, sqlite.');
        }

        $this->driver = $driver;
    }

    public function keyName(): string
    {
        return $this->keyName;
    }

    public function count(Criteria $criteria): int
    {
        [$where, $bindings] = $this->where($criteria);
        $count = $this->run("SELECT COUNT(*) FROM {$this->tableName()}{$where}", $bindings)->fetchColumn();

        return is_numeric($count) ? (int) $count : 0;
    }

    public function fetch(Criteria $criteria): array
    {
        [$where, $bindings] = $this->where($criteria);
        $order = [];

        if ($criteria->sort !== null) {
            [$sort, $sortBindings] = $this->sortExpression($criteria->sort, $criteria->references[$criteria->sort] ?? null);
            $order[] = $sort.($criteria->descending ? ' DESC' : ' ASC');
            array_push($bindings, ...$sortBindings);
        }

        // The key breaks ties, so rows never repeat or go missing between pages.
        if ($criteria->sort !== $this->keyName) {
            $order[] = $this->quote($this->keyName).' ASC';
        }

        $sql = "SELECT * FROM {$this->tableName()}{$where} ORDER BY ".implode(', ', $order)
            .sprintf(' LIMIT %d OFFSET %d', $criteria->limit, $criteria->offset);

        /** @var list<array<string, mixed>> */
        return $this->run($sql, $bindings)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function find(string $key): ?array
    {
        [$where, $bindings] = $this->whereKey($key);
        $row = $this->run("SELECT * FROM {$this->tableName()}{$where}", $bindings)->fetch(PDO::FETCH_ASSOC);

        /** @var array<string, mixed>|false $row */
        return $row === false ? null : $row;
    }

    public function referenceLabels(Reference $reference, ?array $keys = null): array
    {
        if ($keys === []) {
            return [];
        }

        [$from, $conditions, $bindings] = $this->referenced($reference);
        $key = 'dg_ref.'.$this->quote($reference->key);
        $label = 'dg_ref.'.$this->quote($reference->label);

        if ($keys !== null) {
            $conditions[] = "{$key} IN (".implode(', ', array_fill(0, count($keys), '?')).')';
            array_push($bindings, ...$keys);
        }

        $where = $conditions === [] ? '' : ' WHERE '.implode(' AND ', $conditions);
        $labels = [];

        /** @var array{scalar, scalar|null} $row */
        foreach ($this->run("SELECT {$key}, {$label} FROM {$from}{$where} ORDER BY {$label}, {$key}", $bindings)->fetchAll(PDO::FETCH_NUM) as $row) {
            $labels[(string) $row[0]] = (string) ($row[1] ?? $row[0]);
        }

        return $labels;
    }

    public function insert(array $values): void
    {
        $values = [...$values, ...$this->scope];

        if ($values === []) {
            throw new InvalidArgumentException('There is nothing to insert.');
        }

        $columns = implode(', ', array_map($this->quote(...), array_keys($values)));
        $marks = implode(', ', array_fill(0, count($values), '?'));

        $this->run("INSERT INTO {$this->tableName()} ({$columns}) VALUES ({$marks})", array_values($values));
    }

    public function update(string $key, array $values): void
    {
        // A row can never be moved out of its scope.
        $values = array_diff_key($values, $this->scope);

        if ($values === []) {
            return;
        }

        $set = implode(', ', array_map(fn (string $column): string => $this->quote($column).' = ?', array_keys($values)));
        [$where, $bindings] = $this->whereKey($key);

        $this->run("UPDATE {$this->tableName()} SET {$set}{$where}", [...array_values($values), ...$bindings]);
    }

    public function delete(string $key): void
    {
        [$where, $bindings] = $this->whereKey($key);

        $this->run("DELETE FROM {$this->tableName()}{$where}", $bindings);
    }

    public function transaction(Closure $writes): void
    {
        // The application already opened one: committing it is up to them.
        if ($this->pdo->inTransaction()) {
            $writes();

            return;
        }

        $this->pdo->beginTransaction();

        try {
            $writes();
            $this->pdo->commit();
        } catch (Throwable $error) {
            $this->pdo->rollBack();

            throw $error;
        }
    }

    /**
     * @return array{string, list<scalar|null>}
     */
    private function where(Criteria $criteria): array
    {
        [$conditions, $bindings] = $this->scopeConditions();

        if ($criteria->search !== '' && $criteria->searchColumns !== []) {
            $matches = [];

            foreach ($criteria->searchColumns as $column) {
                [$matches[], $values] = $this->search($column, $criteria->search, $criteria->references[$column] ?? null);
                array_push($bindings, ...$values);
            }

            $conditions[] = '('.implode(' OR ', $matches).')';
        }

        foreach ($criteria->filters as $filter) {
            $conditions[] = $this->condition($filter);
            $bindings[] = $filter->operator === FilterOperator::Contains ? self::pattern((string) $filter->value) : (string) $filter->value;
        }

        return [$conditions === [] ? '' : ' WHERE '.implode(' AND ', $conditions), $bindings];
    }

    private function condition(Filter $filter): string
    {
        if ($filter->operator === FilterOperator::Contains) {
            return $this->contains($this->quote($filter->column));
        }

        // Without the cast, PostgreSQL rejects 10.5 on an integer column.
        $value = is_string($filter->value) ? '?' : 'CAST(? AS '.($this->driver === 'mysql' ? 'DECIMAL(65, 30)' : 'NUMERIC').')';

        return $this->quote($filter->column).match ($filter->operator) {
            FilterOperator::Equals => ' = ',
            FilterOperator::AtLeast => ' >= ',
            FilterOperator::AtMost => ' <= ',
            FilterOperator::Before => ' < ',
        }.$value;
    }

    /**
     * @return array{string, list<scalar|null>}
     */
    private function search(string $column, string $text, ?Reference $reference): array
    {
        if ($reference === null) {
            return [$this->contains($this->quote($column)), [self::pattern($text)]];
        }

        [$from, $conditions, $bindings] = $this->referenced($reference);
        $conditions[] = $this->contains('dg_ref.'.$this->quote($reference->label));

        return [
            "{$this->quote($column)} IN (SELECT dg_ref.{$this->quote($reference->key)} FROM {$from} WHERE ".implode(' AND ', $conditions).')',
            [...$bindings, self::pattern($text)],
        ];
    }

    /**
     * @return array{string, list<scalar|null>}
     */
    private function sortExpression(string $column, ?Reference $reference): array
    {
        if ($reference === null) {
            return [$this->quote($column), []];
        }

        [$from, $conditions, $bindings] = $this->referenced($reference);
        // The full name of the column: the other table may have one called the same.
        $conditions[] = "dg_ref.{$this->quote($reference->key)} = {$this->tableName()}.{$this->quote($column)}";

        return ["(SELECT dg_ref.{$this->quote($reference->label)} FROM {$from} WHERE ".implode(' AND ', $conditions).')', $bindings];
    }

    /**
     * The other table, as dg_ref, and the conditions of its scope.
     *
     * @return array{string, list<string>, list<scalar|null>}
     */
    private function referenced(Reference $reference): array
    {
        return [$this->tableName($reference->table).' dg_ref', ...$this->conditions($reference->scope, 'dg_ref.')];
    }

    /**
     * @param  string  $column  already quoted
     */
    private function contains(string $column): string
    {
        $cast = $this->driver === 'mysql' ? 'CHAR' : 'TEXT';
        $like = $this->driver === 'pgsql' ? 'ILIKE' : 'LIKE';

        return "CAST({$column} AS {$cast}) {$like} ? ESCAPE '!'";
    }

    private static function pattern(string $text): string
    {
        return '%'.strtr($text, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
    }

    /**
     * @return array{string, list<scalar|null>}
     */
    private function whereKey(string $key): array
    {
        [$conditions, $bindings] = $this->scopeConditions();

        return [
            ' WHERE '.implode(' AND ', [$this->quote($this->keyName).' = ?', ...$conditions]),
            [$key, ...$bindings],
        ];
    }

    /**
     * @return array{list<string>, list<scalar|null>}
     */
    private function scopeConditions(): array
    {
        return $this->conditions($this->scope);
    }

    /**
     * @param  array<string, scalar|null>  $scope
     * @return array{list<string>, list<scalar|null>}
     */
    private function conditions(array $scope, string $prefix = ''): array
    {
        $conditions = $bindings = [];

        foreach ($scope as $column => $value) {
            if ($value === null) {
                $conditions[] = $prefix.$this->quote($column).' IS NULL';

                continue;
            }

            $conditions[] = $prefix.$this->quote($column).' = ?';
            $bindings[] = $value;
        }

        return [$conditions, $bindings];
    }

    /**
     * @param  list<scalar|null>  $bindings
     */
    private function run(string $sql, array $bindings): PDOStatement
    {
        $statement = $this->pdo->prepare($sql);

        if ($statement === false) {
            throw new RuntimeException('The query could not be prepared.');
        }

        foreach ($bindings as $index => $value) {
            $statement->bindValue($index + 1, $value, match (true) {
                is_int($value) => PDO::PARAM_INT,
                is_bool($value) => PDO::PARAM_BOOL,
                $value === null => PDO::PARAM_NULL,
                default => PDO::PARAM_STR,
            });
        }

        if (! $statement->execute()) {
            throw new RuntimeException('The query could not be executed.');
        }

        return $statement;
    }

    private function tableName(?string $table = null): string
    {
        return implode('.', array_map($this->quote(...), explode('.', $table ?? $this->table)));
    }

    private function quote(string $identifier): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $identifier) !== 1) {
            throw new InvalidArgumentException("Invalid identifier: \"{$identifier}\".");
        }

        return $this->driver === 'mysql' ? "`{$identifier}`" : "\"{$identifier}\"";
    }
}
