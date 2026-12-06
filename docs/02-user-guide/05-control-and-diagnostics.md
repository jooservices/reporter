# Limits, cancellation, progress and diagnostics

## What an export may consume

```php
// runnable
use JOOservices\Reporter\Control\ExportControl;
use JOOservices\Reporter\Control\Limits;

$control = new ExportControl(
    new Limits(maxRows: 1_000_000, maxBytes: 512 * 1024 * 1024, maxSeconds: 120.0),
    checkEvery: 500,
);

printf("checked every %d rows\n", $control->checkEvery);
```

Every limit is optional and a limit that is set must be positive: a limit of zero would refuse every
export and is always a mistake, so it is a `ConfigurationException` at construction rather than a
puzzle at run time.

When a limit is reached the export stops with a `LimitExceededException` carrying which limit, what
was allowed, what was reached, and the rows and bytes at that moment. Nothing is published.

## Cancellation

```php
use JOOservices\Reporter\Control\Cancellation;

final readonly class Deadline implements Cancellation
{
    public function __construct(private float $until)
    {
    }

    public function isCancelled(): bool
    {
        return microtime(true) > $this->until;
    }
}
```

A cancelled export raises `ExportCancelledException` and publishes nothing. The row source is closed
on the way out, exactly as on the successful path.

## Progress

The limit check and the progress report are the same call, so watching costs nothing extra. It runs
every `checkEvery` rows — 500 by default.

```php
use JOOservices\Reporter\Diagnostics\ExportObserver;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\ExportResult;
use JOOservices\Reporter\Exception\ReporterException;

final class LogProgress implements ExportObserver
{
    public function exportStarted(ExportRequest $request): void
    {
        $this->log->info('export started', ['report' => $request->reportId]);
    }

    public function exportProgress(string $reportId, int $rowsRead, int $bytesWritten): void
    {
        $this->log->info('export progress', ['report' => $reportId, 'rows' => $rowsRead, 'bytes' => $bytesWritten]);
    }

    public function exportFinished(ExportResult $result): void
    {
        $this->log->info('export finished', ['report' => $result->reportId, 'rows' => $result->rows->written]);
    }

    public function exportFailed(ExportRequest $request, ReporterException $failure): void
    {
        $this->log->error('export failed', ['report' => $request->reportId] + $failure->context());
    }
}
```

### The observer the package ships

Writing the same logging observer in every project is work nobody should repeat, so the package
carries one for any PSR-3 logger:

```php
use JOOservices\Reporter\Diagnostics\LoggerObserver;
use JOOservices\Reporter\ReportService;
use Psr\Log\LogLevel;

$service = new ReportService($planner, $formatters, new LoggerObserver($logger));

// Or choose the levels: everything but a failure at the first, a failure at the second.
$service = new ReportService($planner, $formatters, new LoggerObserver($logger, LogLevel::DEBUG, LogLevel::CRITICAL));
```

It logs four records — started, progress, finished, failed — each with ids, counts, durations and,
for a failure, the already redacted context. It needs `psr/log`, which the package suggests and does
not require.

Two properties this relies on:

- The counts are **exact**: `rowsRead` is the row the export is on, not an estimate.
- Nothing in a progress call carries a value from a row, so the line is safe to log anywhere.

A format that lays the whole document out before writing a byte — PDF, and a designed workbook —
reports `bytesWritten` as `0` while it is reading rows, because nothing has been written yet. A test
holds that: a number a caller cannot use would be worse than none.

## What a finished export reports

```php
$result->reportId;                       // the report that ran
$result->file->uri;                      // where the artifact is
$result->file->bytes;                    // how large it is
$result->file->contentType;              // what it is
$result->file->checksum;                 // sha256, where the store computed one
$result->rows->read;                     // rows taken from the source
$result->rows->accepted;                 // rows that passed the plan
$result->rows->written;                  // rows in the artifact
$result->diagnostics->engineId;          // which engine drew it, where one was used
$result->diagnostics->engineIsRemote;    // whether that engine ran in this process
$result->diagnostics->totalSeconds();    // the whole export
```

The diagnostics also carry per-stage timings — planning, exporting, publishing — so a slow export can
be explained instead of guessed about.

## Failure contexts are safe to log

Every exception carries a context array that has been through `Context`: anything whose key looks
like a secret is masked, and a structure is reduced to its type. A context tells you which column,
which limit, which engine; it never tells you what the row said.
