<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid;

/**
 * What a data source is asked for. Column names here always come from the
 * grid definition, never directly from the request.
 */
final readonly class Criteria
{
    /**
     * @param  list<string>  $searchColumns
     * @param  list<Filter>  $filters  a row has to match all of them
     * @param  array<string, Reference>  $references  columns to search and sort by the label of another table
     */
    public function __construct(
        public string $search = '',
        public array $searchColumns = [],
        public ?string $sort = null,
        public bool $descending = false,
        public int $limit = 25,
        public int $offset = 0,
        public array $filters = [],
        public array $references = [],
    ) {}

    public function slice(int $limit, int $offset): self
    {
        return new self($this->search, $this->searchColumns, $this->sort, $this->descending, $limit, $offset, $this->filters, $this->references);
    }
}
