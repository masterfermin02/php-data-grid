<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\DataSource;

interface WritableDataSource extends DataSource
{
    /**
     * @param  array<string, scalar|null>  $values
     */
    public function insert(array $values): void;

    /**
     * @param  array<string, scalar|null>  $values
     */
    public function update(string $key, array $values): void;

    public function delete(string $key): void;
}
