<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;
use JOOservices\Reporter\Report\Source\ArrayRowSource;

/**
 * Hands out in-memory sources and keeps the last one, so a test can prove an export closed it.
 */
final class RecordingRowSourceFactory implements RowSourceFactory
{
    public ?ArrayRowSource $last = null;

    /**
     * @param list<array<string, mixed>> $rows
     */
    public function __construct(private readonly array $rows)
    {
    }

    public function create(): RowSource
    {
        $this->last = new ArrayRowSource($this->rows);

        return $this->last;
    }
}
