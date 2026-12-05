<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

/**
 * Builds a fresh row source for every export, so no export consumes a stream another one started.
 */
interface RowSourceFactory
{
    public function create(): RowSource;
}
