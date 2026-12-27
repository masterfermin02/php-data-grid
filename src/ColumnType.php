<?php

declare(strict_types=1);

namespace Masterfermin02\DataGrid;

use DateTimeImmutable;

enum ColumnType: string
{
    case Text = 'text';
    case LongText = 'longtext';
    case Number = 'number';
    case Email = 'email';
    case Date = 'date';
    case DateTime = 'datetime';
    case Boolean = 'boolean';
    case Select = 'select';

    /**
     * Whether a non-empty submitted value is acceptable for this type.
     */
    public function accepts(string $value): bool
    {
        return match ($this) {
            self::Number => is_numeric($value) && is_finite((float) $value),
            self::Email => filter_var($value, FILTER_VALIDATE_EMAIL) !== false,
            self::Date => self::matchesFormat($value, 'Y-m-d'),
            self::DateTime => self::matchesFormat($value, 'Y-m-d\TH:i') || self::matchesFormat($value, 'Y-m-d\TH:i:s'),
            self::Boolean => in_array($value, ['0', '1'], true),
            default => true,
        };
    }

    /**
     * Convert a validated value to what gets stored.
     */
    public function toStorage(string $value): string|int|null
    {
        if ($this === self::Boolean) {
            return $value === '1' ? 1 : 0;
        }

        if ($value === '') {
            return null;
        }

        return $this === self::DateTime ? str_replace('T', ' ', $value) : $value;
    }

    /**
     * Whether it is filtered with a minimum and a maximum.
     */
    public function isRange(): bool
    {
        return in_array($this, [self::Number, self::Date, self::DateTime], true);
    }

    private static function matchesFormat(string $value, string $format): bool
    {
        $date = DateTimeImmutable::createFromFormat('!'.$format, $value);

        return $date !== false && $date->format($format) === $value;
    }
}
