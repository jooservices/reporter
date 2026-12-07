# API reference

Everything a consumer touches, and what each type promises. Signatures are the ones in `src/`; a
change to any of them is a change to this page, and the suite is the proof that the behaviour
described here is the behaviour shipped.

## Building the service

| Type | What it is |
|---|---|
| `Reporter::create()` | a builder: `withReport(...)`, `withExporter(...)`, `withFormatter(string $id, ValueFormatter)`, `inTimezone(DateTimeZone)`, `watchedBy(ExportObserver)`, `build(): ReportService` |

It composes the registries and the planner and nothing else, so an application with its own
container can build them itself and reach the same service.

## The service

```text
ReportService::export(
    ExportRequest $request,
    Target $target,
    ?ExportControl $control = null,   // defaults to no limit and no cancellation
): ExportResult
```

`ReportService::__construct(Planner $planner, FormatterRegistry $formatters, ExportObserver $observer = new NullObserver())`.
The observer is optional: give one and every export reports its start, its progress, its end and its
failures.

## Asking for an export

| Type | What it is |
|---|---|
| `ExportRequest(string $reportId, ReportInput $input, string $formatId, ?string $templateId = null, ?string $engineId = null, array $options = [])` | one asked-for export. Options accept **scalars only**, so a request survives a queue payload with no closure or cursor attached |
| `ReportInput::ofRows(array $rows, array $parameters = [])` | rows the caller already has |
| `ReportInput::ofObject(object $input, array $parameters = [])` | a DTO the report maps itself |
| `ReportInput::ofParameters(array $parameters = [])` | neither: the report opens its own source. This is what a queued request carries |
| `ExportRequest::toArray()` / `ExportRequest::fromArray(array $payload)` | the request as a value a queue can carry, and the checked way back. A request carrying rows or an object refuses to be written down |
| `Format::CSV`, `Format::JSONL`, `Format::XLSX`, `Format::ODS`, `Format::PDF` | the format ids the package ships |

Asking an input for the wrong shape — `rows()` on an object input, or the reverse — is a
`MappingException`, not a silent empty export.

## Defining a report

| Type | Contract |
|---|---|
| `ReportDefinition` | `id(): string` and `plan(ReportInput $input): ReportPlan` |
| `ReportPlan(string $reportId, array $columns, RowSourceFactory $rowSource, ?DateTimeZone $timezone = null, array $metadata = [])` | the columns, where the rows come from, the timezone every moment is rendered in, and free metadata a format may read. A plan that names no timezone is placed in the application's by the planner; `timezone()` returns it, and says so instead of guessing if the plan was never placed in one |
| `Column(string $key, string $header, ColumnType $type = ColumnType::Text, ?string $formatterId = null)` | one column; the formatter is named, never a closure |
| `ColumnType` | `Text`, `Integer`, `Decimal`, `Boolean`, `Date`, `DateTime` |

`ColumnType::Decimal` accepts a decimal **string** or an integer, and refuses a float. A float cannot
carry money; refusing it is the only honest behaviour.

## Rows

| Type | Contract |
|---|---|
| `RowSourceFactory` | `create(): RowSource` — a fresh source for every export |
| `RowSource` | `open(): Generator` yielding `array<string, mixed>`, and `close(): void` |
| `ArrayRowSourceFactory(array $rows)` | the rows a caller already has |

The source is opened once, consumed once, and closed in a `finally`.

## Formats and engines

| Type | Contract |
|---|---|
| `Exporter` | `formatId(): string`, `capabilities(): list<Capability>`, `export(ReportPlan, Target, FormatterRegistry, ExportControl): ExportOutcome` |
| `ExporterRegistry` | resolves an exporter by format id |
| `Capability` | `Templates`, `Assets`, `Pagination`, `RemoteEngine`, `SeekableTargetRequired` |
| `SpreadsheetEngine`, `WorkbookTemplateEngine`, `PdfEngine` | the engine ports; each declares its id, its limits and whether it is remote |
| `PdfEngineRegistry`, `TemplateRegistry`, `AssetResolver`, `TemplateRenderer` | the PDF seams |

## Where the artifact goes

| Type | What it does |
|---|---|
| `FileTarget(string $path)` | writes beside the path and moves it into place when the export is complete |
| `StreamTarget($stream)` | writes into a stream the caller owns and closes |
| `StoreTarget(FileStore $store, string $key)` | hands publication to a consumer's store |
| `MemoryTarget()` | keeps the artifact in this process: `artifact(): string`, `hasArtifact(): bool` |
| `FileStore` | `openStream(string $key)`, `commit(string $key, int $bytes, string $contentType): FileResult`, `publish(string $key, string $stagedPath): FileResult`, `discard(string $key): void` |

## Control and diagnostics

| Type | What it does |
|---|---|
| `ExportControl(Limits $limits = new Limits(), Cancellation $cancellation = new NeverCancelled(), int $checkEvery = 500)` | stops an export that exceeds a limit or that the caller cancelled |
| `Limits(?int $maxRows = null, ?int $maxBytes = null, ?float $maxSeconds = null)` | every limit optional; a limit that is set must be positive |
| `Cancellation` | `isCancelled(): bool` — a deadline, a signal, a flag in Redis |
| `ExportObserver` | `exportStarted`, `exportProgress`, `exportFinished`, `exportFailed` |
| `ExportResult` | `reportId`, `file`, `rows`, `diagnostics` |
| `FileResult` | `uri`, `bytes`, `contentType`, `checksum` |
| `RowCounts` | `read`, `accepted`, `written` |
| `ExportDiagnostics` | `engineId`, `engineIsRemote`, the stage timings, `totalSeconds()` |

## Failures

Every failure is a typed exception carrying a redacted context, and every one of them is a subclass
of `ReporterException`:

| Exception | Raised when |
|---|---|
| `ConfigurationException` | the service was assembled wrongly: an empty id, a duplicate registration, a non-positive limit |
| `CapabilityException` | the asked-for combination cannot work: an unknown format, a template an engine cannot draw, a report larger than an engine accepts |
| `MappingException` | the data does not match the plan: a missing column, a float in a decimal column, a template variable that was not filled |
| `RowSourceException` | the source failed while it was being read |
| `RenderException` | an engine refused, was unreachable, or answered with something that is not a document |
| `StoreException` | the destination refused: no directory, no permission, an incomplete publication |
| `LimitExceededException` | a limit in `Limits` was reached |
| `ExportCancelledException` | the caller cancelled |

`Context` masks anything that looks like a secret and reduces a structure to its type, so an
exception can be logged without leaking a row.
