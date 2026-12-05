<?php

declare(strict_types=1);

namespace JOOservices\Reporter\Examples;

use Generator;
use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;
use PDO;
use PDOStatement;

/**
 * A row source that reads a database cursor one row at a time. This is consumer code on purpose:
 * Reporter stays free of any database.
 */
final class PdoCursorSource implements RowSourceFactory
{
    private const DEFAULT_SQL = <<<'SQL'
            SELECT d.name AS department,
                   p.code AS patient,
                   to_char(e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh', 'YYYY-MM-DD') AS started_on,
                   to_char(i.total, 'FM999999999.00') AS invoiced
            FROM hospital.encounter e
            JOIN hospital.department d ON d.id = e.department_id
            JOIN hospital.appointment a ON a.id = e.appointment_id
            JOIN hospital.patient p ON p.id = a.patient_id
            JOIN hospital.invoice i ON i.encounter_id = e.id
            WHERE (e.started_at AT TIME ZONE 'Asia/Ho_Chi_Minh')::date
                  BETWEEN DATE '2026-11-01' AND DATE '2026-11-30'
        ORDER BY e.id
        SQL;

    /**
     * @param string|null $sql the query to stream; the outpatient encounters of the period by default
     */
    public function __construct(private readonly PDO $connection, private readonly ?string $sql = null)
    {
    }

    public function create(): RowSource
    {
        return new PdoCursor($this->connection, $this->sql ?? self::DEFAULT_SQL);
    }
}

/**
 * The cursor itself: it yields rows as they arrive and closes on the way out.
 */
final class PdoCursor implements RowSource
{
    private ?PDOStatement $statement = null;

    public function __construct(private readonly PDO $connection, private readonly string $sql)
    {
    }

    /**
     * @return Generator<int, array<string, mixed>>
     */
    public function open(): Generator
    {
        $statement = $this->connection->prepare($this->sql);
        $statement->execute();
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
    }
}
