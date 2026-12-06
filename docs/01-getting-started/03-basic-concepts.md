# Basic concepts

Five objects carry an export. Each has one job, and each can be replaced without touching the others.

```text
ExportRequest ──► ReportService ──► Planner ──► ReportPlan ──► Exporter ──► Target ──► ExportResult
                        │                          │              │
                        │                          │              └── Engine, Template, CellPolicy
                        │                          └── Column, RowSourceFactory, ValueFormatter
                        └── ExportControl ──► Limits, Cancellation, ExportObserver
```

## 1. The report definition

A `ReportDefinition` answers two questions: what is this report called, and what is its plan for this
input. The plan carries the columns, the row source factory, the timezone and free metadata the
format may read (which template to draw, which engine to use, a title, a period).

A report knows nothing about formats. The same definition is exported to CSV, to a workbook and to a
PDF without changing a line. It need not name a timezone either: one that does not is rendered in
the timezone the service was built with, and one that does keeps its own.

## 2. The row source

A `RowSourceFactory` opens a `RowSource`. The source is read **once** — it is a generator, so a
cursor is streamed rather than collected — and it is closed in a `finally`, on the successful path
and on every failure path.

```php
use JOOservices\Reporter\Report\RowSource;
use JOOservices\Reporter\Report\RowSourceFactory;

final class EncounterSource implements RowSourceFactory
{
    public function __construct(private readonly PDO $connection)
    {
    }

    public function create(): RowSource
    {
        // A fresh cursor every time, so two exports of the same report never share one.
        return new EncounterCursor($this->connection);
    }
}
```

The package never opens a database. This is consumer code on purpose.

## 3. The exporter

An `Exporter` writes one format. It declares its `formatId()` and its capabilities — does it need a
seekable target, does it support templates, assets, pagination, a remote engine — and the planner
refuses an impossible combination **before** the row source is opened.

## 4. The target

Where the artifact goes:

| Target | Use |
|---|---|
| `FileTarget` | a path on this machine; written beside the destination and moved into place |
| `StreamTarget` | a stream the caller owns and closes, such as `php://output` |
| `StoreTarget` | a `FileStore` the consumer wrote: object storage, a CDN, a test double |
| `MemoryTarget` | the bytes, in this process: a download, an attachment, a test |

A failed export publishes nothing, whichever target it was given.

## 5. The export control

What the export may consume, and how it learns it should stop.

```php
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;

$control = new ExportControl(
    new Limits(maxRows: 1_000_000, maxBytes: 512 * 1024 * 1024, maxSeconds: 120.0),
    checkEvery: 500,
);
```

The checks run every `checkEvery` rows, so watching a long export costs nothing noticeable. The same
call reports progress to an `ExportObserver`, with exact counts and no report data.

## What comes back

`ExportResult` carries the published `FileResult` (uri, bytes, content type, checksum), the
`RowCounts` (read, accepted, written) and `ExportDiagnostics` (the engine, whether it was remote, the
stage timings and the total duration). None of it contains a value from a row, so it is safe to log.
