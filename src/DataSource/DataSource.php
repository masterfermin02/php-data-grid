<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\DataSource;

use Masterfermin02\DataGrid\Criteria;

interface DataSource
{
    /**
     * Name of the column that identifies a row.
     */
    public function keyName(): string;

    public function count(Criteria $criteria): int;

    /**
     * @return list<array<string, mixed>>
     */
    public function fetch(Criteria $criteria): array;

    /**
     * @return array<string, mixed>|null
     */
    public function find(string $key): ?array;
}
