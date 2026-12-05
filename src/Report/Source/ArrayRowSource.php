<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report\Source;

use JOOservices\Reporter\Report\RowSource;

/**
 * Rows the caller already holds in memory.
 */
final class ArrayRowSource implements RowSource
{
    private bool $closed = false;

    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(private readonly array $rows)
    {
    }

    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function open(): iterable
    {
        return $this->rows;
    }

    public function close(): void
    {
        $this->closed = true;
    }

    public function isClosed(): bool
    {
        return $this->closed;
    }
}
