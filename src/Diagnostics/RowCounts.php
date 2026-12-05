<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Diagnostics;

/**
 * How many rows an export read, accepted, wrote and skipped. These are counted while the rows pass;
 * the package never runs a count query to report them.
 */
final readonly class RowCounts
{
    public function __construct(
        public int $read = 0,
        public int $accepted = 0,
        public int $written = 0,
        public int $skipped = 0,
    ) {
    }
}
