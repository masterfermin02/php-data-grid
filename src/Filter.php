<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid;

/**
 * One condition on a column. Rows without a value never match.
 */
final readonly class Filter
{
    /**
     * @param  string|int|float  $value  a number for numeric comparisons; dates are Y-m-d text
     */
    public function __construct(
        public string $column,
        public FilterOperator $operator,
        public string|int|float $value,
    ) {}
}
