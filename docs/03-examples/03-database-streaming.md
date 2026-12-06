# Streaming from a database

The case the package exists for: a report whose rows live in a database and are far larger than
memory.

```bash
tools/fixtures-db reset            # the two reference databases, in a disposable container
mkdir -p build/examples/streaming
php examples/streaming/export.php build/examples/streaming
```

The example opens one cursor and writes **both** streaming formats from it, then prints what each
cost. The source is [`examples/streaming/export.php`](../../examples/streaming/export.php) and the
cursor is [`examples/shared/PdoCursorSource.php`](../../examples/shared/PdoCursorSource.php).

## Measured on this machine

PHP 8.5.13, 200,000 synthetic rows, `tools/benchmark-streaming 200000`:

| Format | Rows | Bytes | Seconds | Rows per second | Peak memory growth |
|---|---|---|---|---|---|
| CSV | 200,000 | 7,266,714 | 1.398 | 143,104 | 0.0 MB |
| JSON Lines | 200,000 | 14,066,685 | 1.210 | 165,270 | 0.0 MB |

The last column is the one that matters, and it is the one the suite asserts: memory does not grow
with the row count. The throughput numbers are printed, never asserted — a threshold without a
measurement behind it is a guess, and a number measured on a build machine is not a promise about
yours.

`Tests\Database\LazySourceExportTest::testConsumesASourceFarLargerThanMemoryWithoutGrowing` holds the
bound on a source of one million rows.

## What makes it stream

```php
final class PdoCursor implements RowSource
{
    private ?PDOStatement $statement = null;

    /** @return Generator<int, array<string, mixed>> */
    public function open(): Generator
    {
        $statement = $this->connection->prepare($this->sql);
        $statement->execute();
        $this->statement = $statement;

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            yield $row;   // a row at a time; nothing is collected
        }
    }

    public function close(): void
    {
        $this->statement?->closeCursor();
        $this->statement = null;
    }
}
```

Three things to get right, and all three are tested:

1. `fetch()` in a loop, not `fetchAll()`.
2. `yield`, so the exporter pulls rows as it writes them.
3. `close()` releases the cursor, and the exporter calls it in a `finally` — including when a limit
   stopped the export or the destination refused the artifact.

## Stopping a long export safely

```php
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;

$result = $service->export(
    $request,
    $target,
    new ExportControl(new Limits(maxRows: 500_000, maxSeconds: 60.0), checkEvery: 1_000),
);
```

When a limit is reached the cursor is closed, nothing is published, and the caller gets a
`LimitExceededException` saying which limit, what was allowed and what was reached.

## Against an oracle

The reference databases are not decoration. Each carries deliberately awkward data — a visit at local
midnight, a refund, a withdrawn enrolment, a superseded mark — and each has an independently reviewed
SQL oracle. `Tests\Database\SpreadsheetOracleTest` and
`Tests\Database\CrossFormatAgreementTest` compare what the export wrote with what the oracle
computed, so a report that is subtly wrong fails instead of looking plausible.
