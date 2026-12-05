<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Target;

use JOOservices\Reporter\Exception\ConfigurationException;

/**
 * A path on a local filesystem the package owns until the artifact is published.
 */
final readonly class FileTarget implements Target
{
    public function __construct(public string $path)
    {
        if ($path === '') {
            throw new ConfigurationException('A file target needs a path.');
        }
    }

    public function isSeekable(): bool
    {
        return true;
    }

    public function describe(): string
    {
        return 'file:' . $this->path;
    }
}
