<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid;

/**
 * Where a column that stores the key of another table finds the text to show.
 */
final readonly class Reference
{
    /**
     * @param  array<string, scalar|null>  $scope  Fixed conditions (column => value) on the other table
     */
    public function __construct(
        public string $table,
        public string $label,
        public string $key = 'id',
        public array $scope = [],
    ) {}
}
