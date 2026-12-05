<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Files\Sink;

use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Files\FileStore;

/**
 * Writes through a file store, which stages the bytes and publishes them only when the export is
 * complete.
 */
final readonly class StoreSink implements ArtifactSink
{
    public function __construct(private FileStore $store, private string $key)
    {
    }

    /**
     * @return resource
     */
    public function open()
    {
        return $this->store->openStream($this->key);
    }

    public function finish(int $bytes, string $contentType): FileResult
    {
        return $this->store->commit($this->key, $bytes, $contentType);
    }

    public function publishStaged(string $stagedPath, string $contentType): FileResult
    {
        $result = $this->store->publish($this->key, $stagedPath);

        return new FileResult($result->uri, $result->bytes, $contentType, $result->checksum);
    }

    public function discard(): void
    {
        $this->store->discard($this->key);
    }
}
