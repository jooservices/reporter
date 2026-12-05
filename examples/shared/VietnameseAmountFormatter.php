<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Examples;

use JOOservices\Reporter\Formatter\ValueFormatter;

/**
 * Presents a decimal amount the way a Vietnamese reader expects it: thousands separated by a dot and
 * no decimal part, because the currency has no subunit in use. This is consumer code: the package
 * holds no locale rules, it only resolves the formatter a column names.
 */
final readonly class VietnameseAmountFormatter implements ValueFormatter
{
    public function format(string|int|bool|null $value): string
    {
        if ($value === null) {
            return '—';
        }

        if (is_bool($value)) {
            return $value ? 'có' : 'không';
        }

        return number_format((float) $value, 0, ',', '.');
    }
}
