<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\DataSource;

use InvalidArgumentException;
use Masterfermin02\DataGrid\Criteria;
use PDO;
use PDOStatement;
use RuntimeException;

/**
 * Reads and writes one table or view on MySQL/MariaDB, PostgreSQL or SQLite.
 *
 * Every value is bound; every identifier is validated and quoted.
 */
final readonly class PdoDataSource implements WritableDataSource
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
            $order[] = $this->quote($criteria->sort).($criteria->descending ? ' DESC' : ' ASC');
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

    /**
     * @return array{string, list<scalar|null>}
     */
    private function where(Criteria $criteria): array
    {
        [$conditions, $bindings] = $this->scopeConditions();

        if ($criteria->search !== '' && $criteria->searchColumns !== []) {
            $term = '%'.strtr($criteria->search, ['!' => '!!', '%' => '!%', '_' => '!_']).'%';
            $cast = $this->driver === 'mysql' ? 'CHAR' : 'TEXT';
            $like = $this->driver === 'pgsql' ? 'ILIKE' : 'LIKE';
            $matches = [];

            foreach ($criteria->searchColumns as $column) {
                $matches[] = "CAST({$this->quote($column)} AS {$cast}) {$like} ? ESCAPE '!'";
                $bindings[] = $term;
            }

            $conditions[] = '('.implode(' OR ', $matches).')';
        }

        return [$conditions === [] ? '' : ' WHERE '.implode(' AND ', $conditions), $bindings];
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
        $conditions = $bindings = [];

        foreach ($this->scope as $column => $value) {
            if ($value === null) {
                $conditions[] = $this->quote($column).' IS NULL';

                continue;
            }

            $conditions[] = $this->quote($column).' = ?';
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

    private function tableName(): string
    {
        return implode('.', array_map($this->quote(...), explode('.', $this->table)));
    }

    private function quote(string $identifier): string
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $identifier) !== 1) {
            throw new InvalidArgumentException("Invalid identifier: \"{$identifier}\".");
        }

        return $this->driver === 'mysql' ? "`{$identifier}`" : "\"{$identifier}\"";
    }
}
