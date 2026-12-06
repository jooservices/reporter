# JOOservices Reporter

A framework-neutral PHP report service. A caller supplies a report definition and its rows — an
array, an object or a cursor read once — chooses a format, an optional template and engine, and a
destination. The package returns the artifact with diagnostics, and refuses, by name, anything it
cannot do correctly.

- Namespace: `JOOservices\Reporter\`
- PHP: patched 8.5 and newer supported branches (proved on 8.5.13 and 8.6.0)
- Formats: CSV, JSON Lines, XLSX, ODS, PDF
- License: MIT
- Documentation: [docs/README.md](docs/README.md)

## Install

```bash
composer require jooservices/reporter
```

The package itself requires no engine: only `ext-json` and `ext-mbstring`. Install what the formats
you use need — `openspout/openspout` for streaming spreadsheets, `phpoffice/phpspreadsheet` for a
designed workbook, `dompdf/dompdf` for an in-process PDF, any PSR-18 client for the Chromium
renderer. An engine that is not installed is refused with a typed failure, never a fatal error.

## In one file

```php
// runnable
use JOOservices\Reporter\Exporter\ExporterRegistry;
use JOOservices\Reporter\Exporter\Format\Csv\CsvExporter;
use JOOservices\Reporter\ExportRequest;
use JOOservices\Reporter\Format;
use JOOservices\Reporter\Formatter\FormatterRegistry;
use JOOservices\Reporter\Planner;
use JOOservices\Reporter\Report\Column;
use JOOservices\Reporter\Report\ColumnType;
use JOOservices\Reporter\Report\ReportDefinition;
use JOOservices\Reporter\Report\ReportInput;
use JOOservices\Reporter\Report\ReportPlan;
use JOOservices\Reporter\Report\ReportRegistry;
use JOOservices\Reporter\Report\Source\ArrayRowSourceFactory;
use JOOservices\Reporter\ReportService;
use JOOservices\Reporter\Target\FileTarget;

final class Headcount implements ReportDefinition
{
    public function id(): string
    {
        return 'headcount';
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
            new DateTimeZone('Asia/Ho_Chi_Minh'),
        );
    }
}

$formatters = new FormatterRegistry();
$service = new ReportService(
    new Planner(
        new ReportRegistry([new Headcount()]),
        new ExporterRegistry([new CsvExporter()]),
        $formatters,
        new DateTimeZone('Asia/Ho_Chi_Minh'),
    ),
    $formatters,
);

$path = sys_get_temp_dir() . '/headcount.csv';
$result = $service->export(
    new ExportRequest('headcount', ReportInput::ofRows([
        ['department' => 'Cardiology', 'people' => 18, 'payroll' => '184500.00'],
        ['department' => 'Paediatrics, outpatient', 'people' => 11, 'payroll' => '96250.50'],
    ]), Format::CSV),
    new FileTarget($path),
);

printf("%d rows, %d bytes\n", $result->rows->written, $result->file->bytes);
unlink($path);
```

## What it guarantees

| | |
|---|---|
| **Decimals survive** | a decimal column takes a string or an integer and refuses a float, because a float cannot carry money |
| **A cursor is read once** | the row source is a generator, consumed once and closed in a `finally`, on every path |
| **Constant memory where it is possible** | CSV, JSON Lines, XLSX and ODS stream; one million rows export with no measurable memory growth |
| **Nothing half-written** | the artifact is staged beside its destination and published atomically; a failed export publishes nothing |
| **Refusal before work** | an impossible combination is refused before the row source opens, not after a million rows |
| **No formula injection** | a value a spreadsheet would evaluate is written as text, and the count is reported; headers are never altered |
| **Diagnostics without data** | duration, rows, bytes, stages and the engine, with no value from a row — safe to log |
| **Replaceable everywhere** | report, row source, formatter, exporter, engine, template, target and store are ports resolved by id |

## Try the real thing

```bash
composer install
mkdir -p build/examples/plain build/examples/phalcon build/examples/laravel
php examples/plain-php/export.php build/examples/plain
php examples/phalcon/export.php build/examples/phalcon
php examples/laravel/export.php build/examples/laravel
diff build/examples/plain/department-headcount.csv build/examples/laravel/department-headcount.csv
```

Three consumers that share nothing but the package publish the same bytes. With the reference
database and the renderer running, `php examples/pdf/export.php build/examples` writes the two
finished reports — a clinic's monthly outpatient report and a school's end-of-term report — whose
every figure is checked against an independently reviewed SQL oracle.

## Documentation

| | |
|---|---|
| [Architecture](docs/00-architecture/01-project-overview.md) | the problem, the scope, the decisions, the dependency rules |
| [Getting started](docs/01-getting-started/01-installation.md) | install, first export, the five objects |
| [User guide](docs/02-user-guide/00-api-reference.md) | API reference, formats, templates, stores, control, security, troubleshooting |
| [Examples](docs/03-examples/01-plain-php.md) | plain PHP, Phalcon, Laravel, database streaming, the finished reports |
| [Development](docs/04-development/01-setup.md) | setup, testing, CI, release, contributing |
| [Maintenance](docs/05-maintenance/01-traceability.md) | requirement traceability, brand assets, languages, risks and gaps |

Every `php` block in the documentation is parsed on every build, and the ones marked `// runnable`
are executed against the package.

## Development

```bash
composer install
tools/fixtures-db reset   # the reference databases
tools/gotenberg up        # the pinned Chromium renderer
make verify               # gates, suites, 100% line coverage per file, 100% mutation score
tools/matrix php85        # the same chain in a container on PHP 8.5.13
tools/matrix php86        # and on PHP 8.6.0
tools/scan                # gitleaks, Semgrep, OSV, actionlint, shellcheck, hadolint
```

`make verify` gates 100 percent line coverage **per file** and a 100 percent mutation score. Xdebug's
branch percentage is not a gate: it counts an uncoverable exception edge for every function call, so
no suite can reach 100 percent — the detail is in
[docs/04-development/02-testing.md](docs/04-development/02-testing.md).

## Status

All four delivery phases are complete and every ticket in the `JRPT` project is closed. Release 1.0.0
is prepared through [the release checklist](docs/04-development/04-release-checklist.md) and is not
tagged yet.

## License

MIT. See [LICENSE](LICENSE).
