<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;

/**
 * Opens a fresh generator every time, as any real source must.
 */
final readonly class GeneratedRowSourceFactory implements RowSourceFactory
{
    public function __construct(private int $rows)
    {
    }

    public function create(): RowSource
    {
        return new GeneratedRowSource($this->rows);
    }
}
