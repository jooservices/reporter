<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Exception\StoreException;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Files\FileStore;

/**
 * A store that accepts every byte and then refuses to publish, which is how a destination fails in
 * practice: the write looked fine and the final step did not.
 */
final class FailingPublishStore implements FileStore
{
    public bool $discarded = false;

    /** @var resource|null */
    private $stream = null;

    /**
     * @return resource
     */
    public function openStream(string $key)
    {
        $stream = fopen('php://memory', 'w+b');

        if ($stream === false) {
            throw new StoreException('no memory stream', ['key' => $key]);
        }

        $this->stream = $stream;

        return $stream;
    }

    public function commit(string $key, int $bytes, string $contentType): FileResult
    {
        throw new StoreException('publication failed', ['key' => $key, 'bytes' => $bytes]);
    }

    public function publish(string $key, string $stagedPath): FileResult
    {
        throw new StoreException('publication failed', ['key' => $key]);
    }

    public function discard(string $key): void
    {
        $this->discarded = true;
    }

    public function wrote(): string
    {
        if ($this->stream === null) {
            return '';
        }

        rewind($this->stream);
        $bytes = stream_get_contents($this->stream);

        return $bytes === false ? '' : $bytes;
    }
}
