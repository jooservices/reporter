<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files\Sink;

use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Target\MemoryTarget;
use RuntimeException;
use SplFileObject;

/**
 * Keeps the artifact in this process. The buffer is written during the export and handed to the
 * target only when the export is complete, so the same rule holds as for a file: a reader never
 * sees a partial artifact, and a failed export leaves nothing to read.
 */
final readonly class MemorySink implements ArtifactSink
{
    public function __construct(private MemoryTarget $target)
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
        $stream = $this->target->stream();
        rewind($stream);
        $artifact = '';

        // fgets is read in a loop rather than stream_get_contents because it ends the read by
        // saying so, with no value to cast away from false.
        while (($line = fgets($stream)) !== false) {
            $artifact .= $line;
        }

        $this->target->keep($artifact);

        return new FileResult(null, $bytes, $contentType, hash('sha256', $artifact));
    }

    public function publishStaged(string $stagedPath, string $contentType): FileResult
    {
        try {
            $staged = new SplFileObject($stagedPath, 'rb');
        } catch (RuntimeException $failure) {
            throw new StoreException('The rendered artifact could not be read.', [
                'staged' => $stagedPath,
            ], $failure);
        }

        $artifact = '';

        while (!$staged->eof()) {
            $artifact .= $staged->fgets();
        }

        unset($staged);
        unlink($stagedPath);
        $this->target->keep($artifact);

        return new FileResult(null, strlen($artifact), $contentType, hash('sha256', $artifact));
    }

    public function discard(): void
    {
    }
}
