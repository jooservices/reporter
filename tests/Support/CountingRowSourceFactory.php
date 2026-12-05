<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use Generator;
use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;

/**
 * A source that generates as many rows as asked without ever holding them: if the package collected
 * the rows, the memory of the export would grow with the row count and the test would see it.
 */
final class CountingRowSourceFactory implements RowSourceFactory
{
    public int $opened = 0;

    public function __construct(private readonly int $rows)
    {
    }

    public function create(): RowSource
    {
        ++$this->opened;

        return new class ($this->rows) implements RowSource {
            public function __construct(private readonly int $rows)
            {
            }

            /**
             * @return Generator<int, array<string, mixed>>
             */
            public function open(): Generator
            {
                for ($index = 1; $index <= $this->rows; ++$index) {
                    yield [
                        'department' => 'Khoa ' . $index,
                        'note' => 'dòng số ' . $index,
                        'people' => $index,
                    ];
                }
            }

            public function close(): void
            {
            }
        };
    }
}
