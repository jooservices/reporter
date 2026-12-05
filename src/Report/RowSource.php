<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Report;

/**
 * A single-pass stream of raw rows. `open()` is called once per export and `close()` always runs,
 * on success and on failure, so cursors and handles are released.
 */
interface RowSource
{
    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function open(): iterable;

    public function close(): void;
}
