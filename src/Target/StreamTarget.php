<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Target;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * A stream the caller opened and still owns: the package writes into it and never closes it.
 */
final class StreamTarget implements Target
{
    /** @var resource */
    private $stream;

    public function __construct(mixed $stream)
    {
        if (!is_resource($stream)) {
            throw new ConfigurationException('A stream target needs an open resource.', [
                'given' => get_debug_type($stream),
            ]);
        }

        $this->stream = $stream;
    }

    /**
     * @return resource
     */
    public function stream()
    {
        return $this->stream;
    }

    public function isSeekable(): bool
    {
        $meta = stream_get_meta_data($this->stream);

        return $meta['seekable'];
    }

    public function describe(): string
    {
        return 'stream';
    }
}
