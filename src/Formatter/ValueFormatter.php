<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Formatter;

/**
 * Presents one already normalized value. Formatters are registered under an id and referenced by a
 * column, so a plan stays serializable and no closure travels with it.
 */
interface ValueFormatter
{
    public function format(string|int|bool|null $value): string;
}
