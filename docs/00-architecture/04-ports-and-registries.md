# Ports and registries

Everything a consumer can replace, what its contract is, and how it is resolved.

| Port | Contract | Resolved by | Shipped implementations |
|---|---|---|---|
| `ReportDefinition` | `id()`, `plan(ReportInput)` | `ReportRegistry`, by report id | none; a report is always the consumer's |
| `RowSourceFactory` → `RowSource` | `create()`; `open(): Generator`, `close()` | named by the plan | `ArrayRowSourceFactory` |
| `ValueFormatter` | `format(string\|int\|bool\|null): string` | `FormatterRegistry`, by id a column names | none; a locale is the consumer's |
| `Exporter` | `formatId()`, `capabilities()`, `export(...)` | `ExporterRegistry`, by format id | CSV, JSON Lines, spreadsheet, designed workbook, PDF |
| `SpreadsheetEngine` | `id()`, limits, the write calls | given to `SpreadsheetExporter` | `OpenSpoutEngine` |
| `WorkbookTemplateEngine` | `id()`, declared variables, fill | given to `TemplateWorkbookExporter` | `PhpSpreadsheetTemplateEngine` |
| `PdfEngine` | `id()`, `isRemote()`, `maxRows()`, `render(string $html, array $assets)` | `PdfEngineRegistry`, by engine id | `GotenbergPdfEngine`, `DompdfPdfEngine` |
| `TemplateRenderer` | `id()`, `render(...)` | given to `PdfExporter` | `PhpTemplateRenderer` |
| `Target` | which sink it needs | `SinkFactory` | `FileTarget`, `StreamTarget`, `StoreTarget` |
| `FileStore` | `openStream`, `commit`, `publish`, `discard` | named by `StoreTarget` | `LocalFileStore` |
| `Cancellation` | `isCancelled()` | given to `ExportControl` | `NeverCancelled` |
| `ExportObserver` | the four lifecycle calls | given to `ReportService` | `NullObserver` |

## Why id, and never a closure

A registry maps an id to an implementation, and a plan or a request names the id. That is what makes
an `ExportRequest` a value: it can be stored in a queue, replayed, logged and compared, because
nothing inside it is a closure or an open cursor. `ExportRequest` enforces it — options accept
scalars only, and anything else is a `ConfigurationException`.

## Why registries refuse duplicates

Registering two exporters for `csv`, or two formatters under `amount`, is a `ConfigurationException`
at construction. The alternative — last one wins — makes the behaviour of an export depend on the
order in which a container happened to build the registry.

## Adding something

Four lines in a service provider, and no change to the package:

```php
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Report\ReportRegistry;

$reports = new ReportRegistry([new MonthlyStatement($cursorFactory), new DepartmentHeadcount()]);
$formatters = new FormatterRegistry(['amount' => new VietnameseAmount()]);
$exporters = new ExporterRegistry([new CsvExporter(), new MyFormatExporter()]);
```

`Tests\Contract\ConsumerExtensionTest` proves this is sufficient: it drives a consumer's own report,
row source, formatter, PDF engine and file store through the unchanged `ReportService` and checks
the artifact the consumer's store published.

## The contract suites

Three suites hold the ports to their promises, for every implementation at once:

| Suite | What it drives through every implementation |
|---|---|
| `Tests\Contract\RowSourceContractTest` | each factory opens a fresh, single-pass stream and closes it |
| `Tests\Contract\FileStoreContractTest` | each store accepts a sequential write, publishes atomically and discards cleanly |
| `Tests\Contract\ConsumerExtensionTest` | a consumer-supplied implementation of every port works unchanged |

A new implementation is added to the provider of the suite, not to a new test file. That is what
keeps "replaceable" from being a claim.
