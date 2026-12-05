<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Files\FileResult;
use JOOservices\Reporter\Files\FileStore;

/**
 * A file store that keeps artifacts in memory, so a test can exercise the store contract without a
 * filesystem or a remote service.
 */
final class InMemoryFileStore implements FileStore
{
    /** @var array<string, resource> */
    private array $streams = [];

    /** @var list<string> */
    public array $discarded = [];

    /** @var list<string> */
    public array $committed = [];

    /**
     * @return resource
     */
    public function openStream(string $key)
    {
        $stream = fopen('php://memory', 'w+b');

        if ($stream === false) {
            throw new ConfigurationException('This store could not open a stream.', ['key' => $key]);
        }

        $this->streams[$key] = $stream;

        return $stream;
    }

    public function commit(string $key, int $bytes, string $contentType): FileResult
    {
        if (!isset($this->streams[$key])) {
            throw new ConfigurationException('Nothing was staged under this key.', ['key' => $key]);
        }

        $this->committed[] = $key;

        return new FileResult('memory:' . $key, $bytes, $contentType, hash('sha256', $this->contents($key)));
    }

    public function publish(string $key, string $stagedPath): FileResult
    {
        $bytes = is_file($stagedPath) ? file_get_contents($stagedPath) : false;

        if ($bytes === false) {
            throw new ConfigurationException('This store could not read the staged artifact.', [
                'key' => $key,
                'staged' => $stagedPath,
            ]);
        }

        return new FileResult('memory:' . $key, strlen($bytes), 'application/octet-stream');
    }

    public function discard(string $key): void
    {
        $this->discarded[] = $key;
    }

    /**
     * What a caller wrote into the stream this store opened under that key.
     */
    public function contents(string $key): string
    {
        $stream = $this->streams[$key]
            ?? throw new ConfigurationException('Nothing was ever opened under this key.', ['key' => $key]);

        rewind($stream);
        $bytes = stream_get_contents($stream);

        return $bytes === false ? '' : $bytes;
    }
}
