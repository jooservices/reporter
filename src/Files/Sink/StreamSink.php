<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files\Sink;

use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Target\StreamTarget;
use RuntimeException;
use SplFileObject;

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

    /**
     * Copies a whole rendered artifact into the caller's stream and removes the temporary copy. The
     * stream stays the caller's to close.
     */
    public function publishStaged(string $stagedPath, string $contentType): FileResult
    {
        try {
            $staged = new SplFileObject($stagedPath, 'rb');
        } catch (RuntimeException $failure) {
            throw new StoreException('The rendered artifact could not be read.', [
                'staged' => $stagedPath,
            ], $failure);
        }

        $stream = $this->target->stream();
        $copied = 0;

        // fgets is used rather than fread because it is declared to return a string: the artifact is
        // copied byte for byte and no value needs casting away from false.
        while (!$staged->eof()) {
            $chunk = $staged->fgets();
            $copied += strlen($chunk);
            fwrite($stream, $chunk);
        }

        unset($staged);
        unlink($stagedPath);

        return new FileResult(null, $copied, $contentType, null);
    }

    public function discard(): void
    {
    }
}
