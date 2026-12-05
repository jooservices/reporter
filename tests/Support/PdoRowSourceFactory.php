<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;
use PDO;

/**
 * Opens a new cursor for every export, so no two exports share one stream.
 */
final class PdoRowSourceFactory implements RowSourceFactory
{
    public ?PdoRowSource $last = null;

    /**
     * @param array<string, scalar> $parameters
     */
    public function __construct(
        private readonly PDO $connection,
        private readonly string $sql,
        private readonly array $parameters = [],
    ) {
    }

    public function create(): RowSource
    {
        $this->last = new PdoRowSource($this->connection, $this->sql, $this->parameters);

        return $this->last;
    }
}
