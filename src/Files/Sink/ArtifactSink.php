<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files\Sink;

use JOOservices\Reporter\Files\FileResult;

/**
 * Where an exporter's bytes go. A sink hides whether the destination is a path, a store or a stream
 * the caller owns, and it is the only place that decides what happens when an export fails.
 */
interface ArtifactSink
{
    /**
     * @return resource
     */
    public function open();

    public function finish(int $bytes, string $contentType): FileResult;

    public function discard(): void;
}
