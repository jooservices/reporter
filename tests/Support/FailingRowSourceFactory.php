<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Exception\RowSourceException;
use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;

/**
 * A row source that fails in the middle of a stream, so cleanup can be observed.
 */
final class FailingRowSourceFactory implements RowSourceFactory
{
    public ?FailingRowSource $last = null;

    public function __construct(private readonly int $rowsBeforeFailure = 1)
    {
    }

    public function create(): RowSource
    {
        $this->last = new FailingRowSource($this->rowsBeforeFailure);

        return $this->last;
    }
}
