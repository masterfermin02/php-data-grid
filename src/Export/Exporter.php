<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid\Export;

use Masterfermin02\DataGrid\Column;
use RuntimeException;

/**
 * Writes rows to a stream one at a time, so large exports stay cheap in memory.
 */
final class Exporter
{
    /**
     * @param  resource  $stream
     * @param  list<Column>  $columns
     * @param  iterable<array<string, mixed>>  $rows
     */
    public function write($stream, ExportFormat $format, array $columns, iterable $rows): void
    {
        match ($format) {
            ExportFormat::Csv => $this->csv($stream, $columns, $rows),
            ExportFormat::Json => $this->json($stream, $columns, $rows),
        };
    }

    /**
     * @param  resource  $stream
     * @param  list<Column>  $columns
     * @param  iterable<array<string, mixed>>  $rows
     */
    private function csv($stream, array $columns, iterable $rows): void
    {
        fwrite($stream, "\u{FEFF}"); // lets Excel recognise UTF-8
        fputcsv($stream, array_map(static fn (Column $c): string => self::safeCell($c->label), $columns), escape: '');

        foreach ($rows as $row) {
            fputcsv($stream, array_map(static fn (Column $c): string => self::safeCell($row[$c->name] ?? null), $columns), escape: '');
        }
    }

    /**
     * @param  resource  $stream
     * @param  list<Column>  $columns
     * @param  iterable<array<string, mixed>>  $rows
     */
    private function json($stream, array $columns, iterable $rows): void
    {
        fwrite($stream, '[');
        $separator = '';

        foreach ($rows as $row) {
            $item = [];

            foreach ($columns as $column) {
                $item[$column->name] = $row[$column->name] ?? null;
            }

            fwrite($stream, $separator.json_encode($item, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE));
            $separator = ',';
        }

        fwrite($stream, ']');
    }

    /**
     * Spreadsheets run cells that start with these characters as formulas.
     */
    private static function safeCell(mixed $value): string
    {
        if ($value !== null && ! is_scalar($value)) {
            throw new RuntimeException('Only scalar values can be exported to CSV.');
        }

        $text = (string) $value;

        return ! is_numeric($text) && preg_match('/^[=+\-@\t\r]/', $text) === 1 ? "'".$text : $text;
    }
}
