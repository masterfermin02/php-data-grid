<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Rendering;

use Closure;
use Masterfermin02\DataGrid\Column;
use Masterfermin02\DataGrid\Criteria;
use Masterfermin02\DataGrid\Export\ExportFormat;

/**
 * Everything a renderer needs to draw the grid.
 */
final readonly class GridView
{
    /**
     * @param  list<Column>  $columns
     * @param  list<array<string, mixed>>  $rows
     * @param  array<string, array<string, string>>  $filters  active filters: column => value under "is", "from" or "to"
     * @param  list<ExportFormat>  $exports
     * @param  array<array-key, mixed>  $foreignQuery  query parameters that belong to the rest of the page
     * @param  Closure(array<string, scalar|array<string, mixed>|null>): string  $url  builds a link, given changes to the grid state
     * @param  Closure(array<string, mixed>): bool  $canEdit
     * @param  Closure(array<string, mixed>): bool  $canDelete
     * @param  string|null  $csrfField  extra top-level field where the framework expects the token
     */
    public function __construct(
        public string $id,
        public string $keyName,
        public string $path,
        public array $columns,
        public array $rows,
        public Criteria $criteria,
        public array $filters,
        public int $page,
        public int $pages,
        public int $total,
        public array $exports,
        public array $foreignQuery,
        public Closure $url,
        public bool $canCreate,
        public bool $hasActions,
        public Closure $canEdit,
        public Closure $canDelete,
        public ?FormState $form,
        public ?string $notice,
        public ?string $error,
        public string $csrfToken,
        public Labels $labels,
        public bool $selectable = false,
        public bool $hasDelete = false,
        public ?string $csrfField = null,
    ) {}
}
