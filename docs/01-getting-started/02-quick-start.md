# Quick start

One file, no framework, no database: a report definition, a service, an export.

```php
// runnable
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use JOOservices\Reporter\Reporter;
use JOOservices\Reporter\Target\FileTarget;

// 1. A report says which columns exist and where its rows come from.
final class DepartmentHeadcount implements ReportDefinition
{
    public function id(): string
    {
        return 'department-headcount';
    }

    public function plan(ReportInput $input): ReportPlan
    {
        return new ReportPlan(
            $this->id(),
            [
                new Column('department', 'Department'),
                new Column('people', 'People', ColumnType::Integer),
                new Column('payroll', 'Monthly payroll', ColumnType::Decimal),
            ],
            new ArrayRowSourceFactory($input->rows()),
        );
    }
}

// 2. The service is built once.
$service = Reporter::create()
    ->withReport(new DepartmentHeadcount())
    ->withExporter(new CsvExporter())
    ->inTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))
    ->build();

// 3. An export names the report, its input, the format and where the artifact goes.
$path = sys_get_temp_dir() . '/department-headcount.csv';
$result = $service->export(
    new ExportRequest('department-headcount', ReportInput::ofRows([
        ['department' => 'Cardiology', 'people' => 18, 'payroll' => '184500.00'],
        ['department' => 'Paediatrics, outpatient', 'people' => 11, 'payroll' => '96250.50'],
    ]), Format::CSV),
    new FileTarget($path),
);

printf(
    "%s: %d rows, %d bytes, %.3f s\n",
    (string) $result->file->uri,
    $result->rows->written,
    $result->file->bytes,
    $result->diagnostics->totalSeconds(),
);

echo file_get_contents($path);
unlink($path);
```

It prints the artifact, then its content:

```text
/tmp/department-headcount.csv: 2 rows, 99 bytes, 0.002 s
Department,People,Monthly payroll
Cardiology,18,184500.00
"Paediatrics, outpatient",11,96250.50
```

Three things are already true of that file, and they are the point of the package: the comma inside
`Paediatrics, outpatient` is quoted per RFC 4180 and nothing else is; `184500.00` kept every digit
because a decimal column carries a string, never a float; and the file appeared complete or not at
all, because it was written beside the destination and moved into place only when the export
finished.

The report named no timezone, so it is rendered in the one the service was built with. A report
that must always be read in a particular timezone names it in its own plan, and nothing overrides
it.

## Building the service by hand

The builder composes the registries; an application with its own container can build them itself and
reach exactly the same service.

```php
use DateTimeZone;
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\ReportService;

$formatters = new FormatterRegistry();
$service = new ReportService(
    new Planner(
        new ReportRegistry([new DepartmentHeadcount()]),
        new ExporterRegistry([new CsvExporter()]),
        $formatters,
        new DateTimeZone('Asia/Ho_Chi_Minh'),
    ),
    $formatters,
);
```

## The same export, other formats

Register the exporter you need and change the format in the request. Nothing else moves.

```php
use JOOservices\Reporter\Exporter\Engine\Spreadsheet\OpenSpoutEngine;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\Exporter\Format\Jsonl\JsonlExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetExporter;
use JOOservices\Reporter\Exporter\Format\Spreadsheet\SpreadsheetOptions;
use JOOservices\Reporter\Format;

$exporters = new ExporterRegistry([
    new CsvExporter(),
    new JsonlExporter(),
    new SpreadsheetExporter(Format::XLSX, new OpenSpoutEngine(), new SpreadsheetOptions(sheetName: 'November')),
    new SpreadsheetExporter(Format::ODS, new OpenSpoutEngine()),
]);
```

## Next

- [Basic concepts](03-basic-concepts.md) — the five objects and how they fit together
- [Formats](../02-user-guide/02-formats.md) — what each format guarantees
- [Reports and row sources](../02-user-guide/01-reports-and-row-sources.md) — rows from a cursor
