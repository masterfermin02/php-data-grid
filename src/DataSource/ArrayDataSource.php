<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\DataSource;

use Masterfermin02\DataGrid\Criteria;

/**
 * Read-only source over rows already in memory.
 */
final readonly class ArrayDataSource implements DataSource
{
    /**
     * @param  list<array<string, mixed>>  $rows
     */
    public function __construct(private array $rows, private string $keyName = 'id') {}

    public function keyName(): string
    {
        return $this->keyName;
    }

    public function count(Criteria $criteria): int
    {
        return count($this->filter($criteria));
    }

    public function fetch(Criteria $criteria): array
    {
        $rows = $this->filter($criteria);
        $sort = $criteria->sort;

        if ($sort !== null) {
            $sign = $criteria->descending ? -1 : 1;
            usort($rows, static fn (array $a, array $b): int => $sign * self::compare($a[$sort] ?? null, $b[$sort] ?? null));
        }

        return array_slice($rows, $criteria->offset, $criteria->limit);
    }

    public function find(string $key): ?array
    {
        foreach ($this->rows as $row) {
            $value = $row[$this->keyName] ?? null;

            if (is_scalar($value) && (string) $value === $key) {
                return $row;
            }
        }

        return null;
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function filter(Criteria $criteria): array
    {
        if ($criteria->search === '' || $criteria->searchColumns === []) {
            return $this->rows;
        }

        $needle = mb_strtolower($criteria->search);

        return array_values(array_filter($this->rows, static function (array $row) use ($criteria, $needle): bool {
            foreach ($criteria->searchColumns as $column) {
                $value = $row[$column] ?? null;

                if (is_scalar($value) && str_contains(mb_strtolower((string) $value), $needle)) {
                    return true;
                }
            }

            return false;
        }));
    }

    private static function compare(mixed $a, mixed $b): int
    {
        return is_string($a) && is_string($b) ? strnatcasecmp($a, $b) : $a <=> $b;
    }
}
