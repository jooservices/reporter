<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Tests\Support;

use JOOservices\Reporter\Report\RowSource;
use PDO;
use PDOStatement;

/**
 * What a consumer writes: rows read straight from a database cursor, one at a time. The package
 * never sees the database; it only sees a row source that yields and closes.
 */
final class PdoRowSource implements RowSource
{
    private ?PDOStatement $statement = null;

    public bool $closed = false;

    /**
     * @param array<string, scalar> $parameters
     */
    public function __construct(
        private readonly PDO $connection,
        private readonly string $sql,
        private readonly array $parameters = [],
    ) {
    }

    /**
     * @return iterable<int, array<string, mixed>>
     */
    public function open(): iterable
    {
        $statement = $this->connection->prepare($this->sql);
        $statement->execute($this->parameters);
        $this->statement = $statement;

        while (true) {
            $row = $statement->fetch(PDO::FETCH_ASSOC);

            if (!is_array($row)) {
                break;
            }

            /** @var array<string, mixed> $row */
            yield $row;
        }
    }

    public function close(): void
    {
        $this->statement?->closeCursor();
        $this->statement = null;
        $this->closed = true;
    }
}
