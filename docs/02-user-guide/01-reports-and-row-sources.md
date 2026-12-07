# Reports and row sources

## A report is a plan, not a query

`ReportDefinition::plan()` is called once per export. It decides the columns, the timezone, the
metadata a format may read, and which row source to open. It does not read a row itself.

```php
use DateTimeZone;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\RowSourceFactory;

final readonly class EncounterReport implements ReportDefinition
{
    public function __construct(private RowSourceFactory $sources)
    {
    }

    public function id(): string
    {
        return 'encounters';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Khoa'),
                new Column('patient', 'Mã bệnh nhân'),
                new Column('started_on', 'Ngày khám', ColumnType::Date),
                new Column('invoiced', 'Hóa đơn', ColumnType::Decimal, 'amount'),
            ],
            $this->sources,
            new DateTimeZone('Asia/Ho_Chi_Minh'),
            ['period' => $input->parameters['period'] ?? 'unknown'],
        );
    }
}
```

## Three ways to supply rows

### Rows the caller already has

```php
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;

$input = ReportInput::ofRows([
    ['department' => 'Nội tổng hợp', 'patient' => 'BN-0001'],
]);

$factory = new ArrayRowSourceFactory($input->rows());
```

### An object the report maps itself

```php
use JOOservices\Reporter\Report\ReportInput;

$input = ReportInput::ofObject($monthlyStatement, ['period' => '2026-11']);
```

Asking that input for `rows()` is a `MappingException`. A report that accepts an object maps it in
`plan()` and builds whatever source it needs.

### Only the parameters, and the report fetches its own rows

```php
use JOOservices\Reporter\Report\ReportInput;

$input = ReportInput::ofParameters(['period' => '2026-11', 'department' => 7]);
```

This is the input a **queued** export carries: it holds no rows and no object, so the request it
belongs to can be written down, put on a queue and read back. The report opens its own source from
the parameters when it plans. Asking such an input for rows or for an object is a `MappingException`
saying it carries parameters only.

### A cursor, read once

This is the case the package exists for: a source far larger than memory.

```php
use Generator;
use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;

final class PdoCursorSource implements RowSourceFactory
{
    public function __construct(private readonly PDO $connection, private readonly string $sql)
    {
    }

    public function create(): RowSource
    {
        return new PdoCursor($this->connection, $this->sql);
    }
}

final class PdoCursor implements RowSource
{
    private ?PDOStatement $statement = null;

    public function __construct(private readonly PDO $connection, private readonly string $sql)
    {
    }

    /** @return Generator<int, array<string, mixed>> */
    public function open(): Generator
    {
        $statement = $this->connection->prepare($this->sql);
        $statement->execute();
        $this->statement = $statement;

        while (($row = $statement->fetch(PDO::FETCH_ASSOC)) !== false) {
            yield $row;
        }
    }

    public function close(): void
    {
        $this->statement?->closeCursor();
        $this->statement = null;
    }
}
```

Three rules the package relies on, and tests for:

1. `create()` returns a **fresh** source every time, so two exports never share a cursor.
2. `open()` is a generator: rows arrive as they are read, not as a collected array.
3. `close()` runs on every path. The exporter calls it in a `finally`, including when a limit stopped
   the export, the caller cancelled it or the destination refused the artifact.

Measured on the reference database: a source of 1,000,000 rows exports with **no** measurable memory
growth over the run, at 130,000 to 158,000 rows per second for the streaming formats.

## Column types and what they refuse

| Type | Accepts | Refuses |
|---|---|---|
| `Text` | any scalar or null | — |
| `Integer` | an int, or a string of digits | `12.0`, `"12abc"` |
| `Decimal` | a decimal string or an int | **a float** |
| `Boolean` | a bool | `0`, `"true"` |
| `Date`, `DateTime` | a `DateTimeInterface` | a formatted string |

A refusal is a `MappingException` naming the column, the type and what it was given. The report is
the place that knows how to produce the right shape; guessing on its behalf is how a report starts
lying.

## Formatters

A column names a formatter id; the registry resolves it. The plan therefore stays serializable and no
closure travels with it.

```php
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Formatter\ValueFormatter;

final readonly class VietnameseAmount implements ValueFormatter
{
    public function format(string|int|bool|null $value): string
    {
        return $value === null ? '—' : number_format((float) $value, 0, ',', '.');
    }
}

$formatters = new FormatterRegistry(['amount' => new VietnameseAmount()]);
```

The formatter sees the value **after** the column type normalised it, so it never has to guess what
it was given.

## Putting an export on a queue

An `ExportRequest` whose input is its parameters is a value: it can be written down, carried by any
queue and read back.

```php
// runnable
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;

$request = new ExportRequest(
    'clinic-outpatient',
    ReportInput::ofParameters(['period' => '2026-11']),
    Format::PDF,
    'outpatient',
);

// JSON_PRESERVE_ZERO_FRACTION matters: without it json_encode writes 1.0 as 1, and the parameter
// a report reads back is an int where it queued a float.
$payload = json_encode($request->toArray(), JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION);

/** @var array<string, mixed> $carried */
$carried = json_decode($payload, true, 512, JSON_THROW_ON_ERROR);   // off the queue
$again = ExportRequest::fromArray($carried);

echo $again->reportId, ' ', $again->input->parameters['period'], PHP_EOL;
```

Two refusals keep that honest:

- A request carrying **rows or an object** refuses to be written down. A payload with a million rows
  in it is a worse queue message than the query that produced them, and an object cannot be trusted
  to come back the same.
- A payload read back is **checked, not trusted**: a missing report or format, a field of the wrong
  type, an entry that is numbered rather than named, or anything that is not a scalar is a
  `ConfigurationException` naming the field. What comes out of a queue was written by a process
  nobody can see any more.
