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
