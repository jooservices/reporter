<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report\Source;

use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;

/**
 * Hands out a new in-memory row source per export over the same rows.
 */
final readonly class ArrayRowSourceFactory implements RowSourceFactory
{
    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(private array $rows)
    {
    }

    public function create(): RowSource
    {
        return new ArrayRowSource($this->rows);
    }
}
