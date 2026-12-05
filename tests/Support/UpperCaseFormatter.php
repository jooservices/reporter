<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Formatter\ValueFormatter;

/**
 * A registered formatter used to prove that a column reaches its formatter by id.
 */
final class UpperCaseFormatter implements ValueFormatter
{
    public function format(string|int|bool|null $value): string
    {
        if (is_bool($value)) {
            return $value ? 'YES' : 'NO';
        }

        return mb_strtoupper((string) $value);
    }
}
