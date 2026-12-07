<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use Generator;
use JOOservices\Reporter\Report\RowSource;

final class GeneratedRowSource implements RowSource
{
    public function __construct(private readonly int $rows)
    {
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function open(): Generator
    {
        for ($index = 0; $index < $this->rows; ++$index) {
            yield [
                'department' => 'Khoa Nội tổng hợp ' . ($index % 7),
                'patient' => sprintf('BN-%06d', $index),
                'visits' => $index % 23,
                'invoiced' => sprintf('%d.%02d', $index % 1_000, $index % 100),
            ];
        }
    }

    public function close(): void
    {
    }
}
