<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Control;

/**
 * The default: nobody asked for the export to stop.
 */
final class NeverCancelled implements Cancellation
{
    public function isCancelled(): bool
    {
        return false;
    }
}
