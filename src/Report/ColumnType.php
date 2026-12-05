<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;
use JOOservices\Reporter\Exception\MappingException;

/**
 * The declared meaning of a column's values. It decides how a raw value becomes an exportable one;
 * decimals stay strings so no rounding is introduced by the package.
 */
enum ColumnType: string
{
    case Text = 'text';
    case Integer = 'integer';
    case Decimal = 'decimal';
    case Boolean = 'boolean';
    case Date = 'date';
    case DateTime = 'datetime';

    /**
     * Converts a raw value into the representation exporters write, or fails with the column that
     * could not accept it. The chain of comparisons replaces a match expression on purpose: a match
     * leaves a merge block Xdebug counts but PHP can never execute, which would make the project's
     * 100 percent branch-coverage gate unreachable.
     */
    public function normalize(mixed $value, string $columnKey, DateTimeZone $timezone): string|int|bool|null
    {
        if ($value === null) {
            return null;
        }

        if ($this === self::Integer) {
            return $this->normalizeInteger($value, $columnKey);
        }

        if ($this === self::Decimal) {
            return $this->normalizeDecimal($value, $columnKey);
        }

        if ($this === self::Boolean) {
            return $this->normalizeBoolean($value, $columnKey);
        }

        if ($this === self::Date) {
            return $this->normalizeMoment($value, $columnKey, $timezone, 'Y-m-d');
        }

        if ($this === self::DateTime) {
            return $this->normalizeMoment($value, $columnKey, $timezone, 'Y-m-d H:i:sP');
        }

        return $this->normalizeText($value, $columnKey);
    }

    private function normalizeText(mixed $value, string $columnKey): string
    {
        if (is_string($value)) {
            return $value;
        }

        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }

        throw $this->rejected($value, $columnKey, 'a string, an integer or a float');
    }

    private function normalizeInteger(mixed $value, string $columnKey): int
    {
        if (is_int($value)) {
            return $value;
        }

        if (is_string($value)) {
            if (preg_match('/^-?\d+$/', $value) === 1) {
                return (int) $value;
            }
        }

        throw $this->rejected($value, $columnKey, 'an integer or a string of digits');
    }

    private function normalizeDecimal(mixed $value, string $columnKey): string
    {
        if (is_string($value)) {
            if (preg_match('/^-?\d+(\.\d+)?$/', $value) === 1) {
                return $value;
            }
        }

        if (is_int($value)) {
            return (string) $value;
        }

        throw $this->rejected($value, $columnKey, 'a decimal string or an integer, never a float');
    }

    private function normalizeBoolean(mixed $value, string $columnKey): bool
    {
        if (is_bool($value)) {
            return $value;
        }

        throw $this->rejected($value, $columnKey, 'a boolean');
    }

    private function normalizeMoment(
        mixed $value,
        string $columnKey,
        DateTimeZone $timezone,
        string $format,
    ): string {
        if (!$value instanceof DateTimeInterface) {
            throw $this->rejected($value, $columnKey, 'a DateTimeInterface instance');
        }

        return DateTimeImmutable::createFromInterface($value)->setTimezone($timezone)->format($format);
    }

    private function rejected(mixed $value, string $columnKey, string $expected): MappingException
    {
        return new MappingException(
            sprintf('Column "%s" of type %s expects %s.', $columnKey, $this->value, $expected),
            ['column' => $columnKey, 'type' => $this->value, 'given' => get_debug_type($value)],
        );
    }
}
