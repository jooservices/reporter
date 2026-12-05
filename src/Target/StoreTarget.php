<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Target;

use JOOservices\Reporter\Exception\ConfigurationException;
use JOOservices\Reporter\Files\FileStore;

/**
 * A key inside a file store the caller provided.
 */
final readonly class StoreTarget implements Target
{
    public function __construct(public FileStore $store, public string $key)
    {
        if ($key === '') {
            throw new ConfigurationException('A store target needs a key.');
        }
    }

    public function isSeekable(): bool
    {
        return true;
    }

    public function describe(): string
    {
        return 'store:' . $this->key;
    }
}
