<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid;

use Closure;
use InvalidArgumentException;

/**
 * Immutable column definition: every fluent method returns a new instance.
 */
final class Column
{
    /**
     * @param  array<int|string, string>  $options
     * @param  (Closure(mixed, array<string, mixed>): string)|null  $formatter
     */
    private function __construct(
        public readonly string $name,
        public readonly string $label,
        public readonly ColumnType $type = ColumnType::Text,
        public readonly bool $sortable = false,
        public readonly bool $searchable = false,
        public readonly bool $editable = false,
        public readonly bool $required = false,
        public readonly bool $hidden = false,
        public readonly array $options = [],
        public readonly ?Closure $formatter = null,
        public readonly bool $rawHtml = false,
        public readonly bool $filterable = false,
        public readonly ?Reference $reference = null,
    ) {}

    public static function make(string $name, ?string $label = null): self
    {
        if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/D', $name) !== 1) {
            throw new InvalidArgumentException("Invalid column name: \"{$name}\".");
        }

        return new self($name, $label ?? ucfirst(str_replace('_', ' ', $name)));
    }

    public function type(ColumnType $type): self
    {
        return $this->with(['type' => $type]);
    }

    public function sortable(bool $sortable = true): self
    {
        return $this->with(['sortable' => $sortable]);
    }

    public function searchable(bool $searchable = true): self
    {
        return $this->with(['searchable' => $searchable]);
    }

    /**
     * Offer a filter that suits the type: a list, a range or a text to look for.
     */
    public function filterable(bool $filterable = true): self
    {
        return $this->with(['filterable' => $filterable]);
    }

    public function editable(bool $editable = true): self
    {
        return $this->with(['editable' => $editable]);
    }

    public function required(bool $required = true): self
    {
        return $this->with(['required' => $required]);
    }

    /**
     * Leave the column out of the table and exports. It can still be edited in the form.
     */
    public function hidden(bool $hidden = true): self
    {
        return $this->with(['hidden' => $hidden]);
    }

    /**
     * Turn the column into a select. Only these values are accepted on save.
     *
     * @param  array<int|string, string>  $options  stored value => label
     */
    public function options(array $options): self
    {
        return $this->with(['type' => ColumnType::Select, 'options' => $options, 'reference' => null]);
    }

    /**
     * The column stores the key of a row in another table: show, search, sort,
     * export and choose that row by its label. Only rows in the scope are offered or accepted.
     *
     * @param  array<string, scalar|null>  $scope  fixed conditions (column => value) on the other table
     */
    public function references(string $table, string $label, string $key = 'id', array $scope = []): self
    {
        return $this->with(['type' => ColumnType::Select, 'options' => [], 'reference' => new Reference($table, $label, $key, $scope)]);
    }

    /**
     * Customise how the cell is displayed. The result is escaped.
     *
     * @param  Closure(mixed, array<string, mixed>): string  $formatter
     */
    public function format(Closure $formatter): self
    {
        return $this->with(['formatter' => $formatter, 'rawHtml' => false]);
    }

    /**
     * Like format(), but the result is printed as-is: escape any user data yourself.
     *
     * @param  Closure(mixed, array<string, mixed>): string  $formatter
     */
    public function html(Closure $formatter): self
    {
        return $this->with(['formatter' => $formatter, 'rawHtml' => true]);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function with(array $changes): self
    {
        /** @phpstan-ignore argument.type */
        return new self(...[...get_object_vars($this), ...$changes]);
    }
}
