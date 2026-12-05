<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Exception\RowSourceException;
use JOOservices\Reporter\Report\RowSource;

/**
 * Yields a few rows and then raises a row-source failure.
 */
final class FailingRowSource implements RowSource
{
    public bool $closed = false;

    public function __construct(private readonly int $rowsBeforeFailure)
    {
    }

    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function open(): iterable
    {
        for ($index = 0; $index < $this->rowsBeforeFailure; ++$index) {
            yield ['department' => 'Khoa ' . $index, 'note' => 'ok', 'people' => $index];
        }

        throw new RowSourceException('the cursor died mid-stream', ['rows' => $this->rowsBeforeFailure]);
    }

    public function close(): void
    {
        $this->closed = true;
    }
}
