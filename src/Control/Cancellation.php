<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Control;

/**
 * Lets a caller stop an export that is already running. The package asks, it never decides.
 */
interface Cancellation
{
    public function isCancelled(): bool;
}
