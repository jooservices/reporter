# Templates and engines

A template decides what a page looks like. An engine turns that page into a document. They are
separate so a consumer can keep one and replace the other.

## PDF: template, renderer, engine

```php
use JOOservices\Reporter\Exporter\Engine\Pdf\DompdfPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\GotenbergPdfEngine;
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngineRegistry;
use JOOservices\Reporter\Exporter\Format\Pdf\PdfExporter;
use JOOservices\Reporter\Template\AssetResolver;
use JOOservices\Reporter\Template\PhpTemplateRenderer;
use JOOservices\Reporter\Template\TemplateDefinition;
use JOOservices\Reporter\Template\TemplateLayout;
use JOOservices\Reporter\Template\TemplateRegistry;

$exporter = new PdfExporter(
    new TemplateRegistry([
        new TemplateDefinition(
            'outpatient',                       // the id a request names
            'php',                              // which renderer draws it
            TemplateLayout::Document,           // Document or Table
            __DIR__ . '/templates/outpatient.php',
            ['gotenberg'],                      // the engines that may render it
            ['title', 'period'],                // the variables it requires
            ['hospital-logo.png'],              // the assets it references
        ),
    ]),
    new PdfEngineRegistry([
        new GotenbergPdfEngine($httpClient, $requestFactory, $streamFactory, 'http://renderer:3000'),
        new DompdfPdfEngine(),
    ]),
    new PhpTemplateRenderer(),
    new AssetResolver([__DIR__ . '/brand']),    // the only directories an asset may come from
);
```

A request names the template and, optionally, the engine:

```php
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\ReportInput;

$request = new ExportRequest('encounters', ReportInput::ofRows([]), Format::PDF, 'outpatient', 'gotenberg');
```

What is refused, and when:

| Situation | Result |
|---|---|
| the template is not registered | `CapabilityException` listing the templates that are |
| the engine cannot render that template | `CapabilityException` naming the engines that can |
| the renderer is not the one the template declares | `CapabilityException` naming the one it needs |
| the report has more rows than the engine accepts | `CapabilityException` before a single row is read |
| a required variable was not filled | `MappingException` naming the variable |
| an asset sits outside every allowed directory | the asset resolver refuses it |

All of these happen **before** the row source opens, except the row-count refusal, which happens on
the row that exceeds the limit.

## The two PDF engines

| | `GotenbergPdfEngine` | `DompdfPdfEngine` |
|---|---|---|
| Renders with | Chromium, through a Gotenberg service | Dompdf, in this process |
| Fidelity | what a browser shows | CSS 2.1, good enough for a table |
| Rows accepted | 50,000 by default | 5,000 by default |
| Needs | a PSR-18 client and a reachable service | nothing but the library |
| `isRemote()` | `true` | `false` |
| Network | the service you point it at | none unless you allow it explicitly |

The remote engine reports an unreachable service, a refused document and an answer that is not a PDF
as `RenderException` with the reason, never as a corrupt file.

## Writing a template

A template is plain PHP. It receives one context object and asks it for everything; the context
escapes every value, so a report value cannot inject markup.

```php
// $context is a JOOservices\Reporter\Template\TemplateContext
$title = $context->variable('title');     // escaped, or MappingException if it was not filled
$logo = $context->asset('hospital-logo.png'); // the file name the renderer was given
$headers = $context->headers;             // list<string>
$rows = $context->rows;                   // list<list<string|int|bool|null>>
$count = $context->rowCount();
$cell = $context->cell($rows[0][0] ?? null);  // escaped
```

Two rules that matter in print:

- Repeat the heading on every page with `thead { display: table-header-group }`, and keep a row
  whole with `tr { page-break-inside: avoid }`.
- Declare the paper in CSS — `@page { size: A4; margin: 16mm 14mm }` — and, for a full-bleed cover, a
  named page with no margin. The high-fidelity engine is told to prefer the page size the CSS
  declares, so the service default never overrides the template.

## Presenting a sheet

A workbook a person opens needs more than the right values: twenty columns at the default width are
unreadable, a header that scrolls away makes the tenth screen meaningless, and a finance report is
usually read from its total upwards.

```php
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SheetPresentation;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetOptions;
use JOOservices\Reporter\Format;

$exporter = new SpreadsheetExporter(
    Format::XLSX,
    new OpenSpoutEngine(),
    new SpreadsheetOptions(
        sheetName: 'Khám ngoại trú',
        presentation: new SheetPresentation(
            columnWidths: [1 => 36.0, 2 => 12.0],   // one-based column number to width
            defaultColumnWidth: 18.0,                // every column that was not named
            freezeHeader: true,                      // the header row stays in view
        ),
        totalsLabel: 'Tổng',                         // null, the default, writes no totals row
    ),
);
```

| Option | What it does |
|---|---|
| `columnWidths` | sets the width of the columns you name, one-based, in character units |
| `defaultColumnWidth` | the width every other column gets |
| `freezeHeader` | keeps the header row in view on **every** sheet, including the ones a long report continues on |
| `totalsLabel` | writes one last row: the label in the first column and the sum under every integer and decimal column |

Two rules worth knowing:

- **A total is not a row of the report.** `RowCounts::written` counts the records, not the total, so
  a caller comparing the artifact with its source still gets the same number.
- **A total never passes through a float.** Each numeric column is summed as a whole number of the
  smallest unit it has used, so a column of `0.1` and `0.2` totals `0.3`, and a column of money adds
  up to the amount the database holds.

Freezing is a format capability, not a wish: ODS has no sheet view in this engine, so asking to
freeze a header there is a `CapabilityException` naming the format and the engine, raised before a
row is read — never a sheet that quietly scrolls away.

## Designed workbooks

The same split applies to spreadsheets: `TemplateWorkbookExporter` fills a designer's `.xlsx` through
`PhpSpreadsheetTemplateEngine`. The template declares its variables and carries a row marker; what
the engine must not do is lose the design, and
[01-traceability.md](../05-maintenance/01-traceability.md) names the test that proves it does not.

## Adding your own engine

Implement the port and register it. Nothing else changes.

```php
use JOOservices\Reporter\Exporter\Engine\Pdf\PdfEngine;

final readonly class MyPdfEngine implements PdfEngine
{
    public function id(): string
    {
        return 'my-engine';
    }

    public function isRemote(): bool
    {
        return true;
    }

    public function maxRows(): int
    {
        return 20_000;
    }

    /** @param array<string, string> $assets */
    public function render(string $html, array $assets): string
    {
        return $this->renderSomehow($html, $assets); // must return the PDF bytes
    }
}
```

A contract test in this repository drives a consumer-supplied report, row source, formatter, engine
and store through the unchanged service, so this really is all that is required.
