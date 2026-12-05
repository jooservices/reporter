<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Target;

/**
 * Where one export writes. Each implementation states whether a seekable destination is available,
 * because ZIP and document formats cannot write into a forward-only stream.
 */
interface Target
{
    public function isSeekable(): bool;

    public function describe(): string;
}
