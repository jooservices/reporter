<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files\Sink;

use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Target\StreamTarget;

/**
 * Writes into a stream the caller opened. The caller keeps ownership: the sink neither closes it nor
 * deletes anything when an export fails, because the stream is not the package's to destroy.
 */
final readonly class StreamSink implements ArtifactSink
{
    public function __construct(private StreamTarget $target)
    {
    }

    /**
     * @return resource
     */
    public function open()
    {
        return $this->target->stream();
    }

    public function finish(int $bytes, string $contentType): FileResult
    {
        return new FileResult(null, $bytes, $contentType);
    }

    public function discard(): void
    {
    }
}
