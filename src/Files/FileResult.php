<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files;

/**
 * Where a finished artifact is and what it contains. `uri` is null when the caller owned the stream
 * the export wrote into.
 */
final readonly class FileResult
{
    public function __construct(
        public ?string $uri,
        public int $bytes,
        public string $contentType,
        public ?string $checksum = null,
    ) {
    }
}
