<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid;

use DateTimeImmutable;

/**
 * The filters of a request, once checked against the columns. Anything that is
 * not valid is dropped, both from the query and from the controls.
 *
 * @internal
 */
final readonly class FilterSet
{
    /**
     * @param  list<Filter>  $filters
     * @param  array<string, array<string, string>>  $values  column => submitted text, under "is", "from" or "to"
     */
    private function __construct(public array $filters = [], public array $values = []) {}

    /**
     * @param  iterable<Column>  $columns
     */
    public static function fromInput(iterable $columns, mixed $input): self
    {
        if (! is_array($input)) {
            return new self;
        }

        $filters = $values = [];

        foreach ($columns as $column) {
            $submitted = $input[$column->name] ?? null;

            if (! $column->filterable || ! is_array($submitted)) {
                continue;
            }

            foreach ($column->type->isRange() ? ['from', 'to'] : ['is'] as $part) {
                $text = is_string($submitted[$part] ?? null) ? trim($submitted[$part]) : '';
                $filter = $text === '' ? null : self::filter($column, $part, $text);

                if ($filter !== null) {
                    $filters[] = $filter;
                    $values[$column->name][$part] = $text;
                }
            }
        }

        return new self($filters, $values);
    }

    private static function filter(Column $column, string $part, string $text): ?Filter
    {
        $isFrom = $part === 'from';

        return match ($column->type) {
            ColumnType::Select => array_key_exists($text, $column->options)
                ? new Filter($column->name, FilterOperator::Equals, $text)
                : null,
            ColumnType::Boolean => $column->type->accepts($text)
                ? new Filter($column->name, FilterOperator::Equals, $text)
                : null,
            ColumnType::Number => is_numeric($text) && is_finite((float) $text)
                ? new Filter($column->name, $isFrom ? FilterOperator::AtLeast : FilterOperator::AtMost, $text + 0)
                : null,
            ColumnType::Date, ColumnType::DateTime => self::dateFilter($column->name, $isFrom, $text),
            default => new Filter($column->name, FilterOperator::Contains, $text),
        };
    }

    private static function dateFilter(string $column, bool $isFrom, string $text): ?Filter
    {
        // Databases disagree about year 0, and the day after 9999-12-31 has five digits.
        if (! ColumnType::Date->accepts($text) || $text < '0001-01-01' || $text >= '9999-12-31') {
            return null;
        }

        return $isFrom
            ? new Filter($column, FilterOperator::AtLeast, $text)
            // The last day counts in full, also when the column stores the time.
            : new Filter($column, FilterOperator::Before, (new DateTimeImmutable($text))->modify('+1 day')->format('Y-m-d'));
    }
}
