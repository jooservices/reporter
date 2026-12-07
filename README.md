# jooservices/reporter

[![CI](https://github.com/jooservices/reporter/actions/workflows/ci.yml/badge.svg?branch=develop)](https://github.com/jooservices/reporter/actions/workflows/ci.yml)
[![CodeQL](https://github.com/jooservices/reporter/actions/workflows/codeql.yml/badge.svg?branch=develop)](https://github.com/jooservices/reporter/actions/workflows/codeql.yml)
[![OpenSSF Scorecard](https://api.securityscorecards.dev/projects/github.com/jooservices/reporter/badge)](https://securityscorecards.dev/viewer/?uri=github.com/jooservices/reporter)
[![Coverage](https://codecov.io/gh/jooservices/reporter/branch/develop/graph/badge.svg)](https://codecov.io/gh/jooservices/reporter/branch/develop)
[![Quality Gate](https://sonarcloud.io/api/project_badges/measure?project=jooservices_reporter&metric=alert_status)](https://sonarcloud.io/summary/new_code?id=jooservices_reporter)
[![Line coverage](https://img.shields.io/badge/line%20coverage-100%25%20per%20file-brightgreen.svg)](docs/04-development/02-testing.md)
[![Mutation score](https://img.shields.io/badge/mutation%20score-100%25-brightgreen.svg)](docs/04-development/02-testing.md)
[![PHP Version](https://img.shields.io/badge/PHP-8.5%20%7C%208.6-blue.svg)](https://www.php.net/)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](LICENSE)

A framework-neutral PHP report service. A caller supplies a report definition and its rows — an
array, an object or a cursor read once — chooses a format, an optional template and engine, and a
destination. The package returns the artifact with diagnostics, and refuses, by name, anything it
cannot do correctly.

## Features

- **Five formats, one report**: CSV, JSON Lines, XLSX, ODS and PDF from the same definition, each
  with a [written output contract](docs/02-user-guide/02-formats.md) and an artifact verified by an
  independent reader.
- **Rows that never fit in memory**: a row source is a generator read once and closed on every path;
  one million rows export with no measurable memory growth.
- **Decimals that stay decimals**: a decimal column takes a string or an integer and refuses a
  float, because a float cannot carry money.
- **Nothing half-written**: every artifact is staged beside its destination and published
  atomically; a failed export publishes nothing.
- **Refusal before work**: an impossible combination — an unknown format, a template no engine can
  draw, a format that must seek given a pipe — is refused before the row source opens.
- **Designed documents**: a designer's XLSX keeps its styles and logo; a PDF template paginates with
  a repeating heading, through Chromium or in process.
- **Safe by default**: a value a spreadsheet would evaluate is written as text and counted; a value
  that is not UTF-8 is refused; a template cannot read outside the directories you allowed.
- **Diagnostics without data**: duration, rows, bytes, stages, engine and a redacted failure
  context — safe to log, with no value from a row, including through the PSR-3
  [`LoggerObserver`](docs/02-user-guide/05-control-and-diagnostics.md).
- **Replaceable everywhere**: report, row source, formatter, exporter, engine, template, target and
  store are ports resolved by id, proved by a contract suite that drives a consumer's own
  implementation of each.
- **No framework, ever**: `src/` imports no framework class, and three tests measure it.

## Requirements

| | |
|---|---|
| PHP | `>=8.5.13 <9.0`, proved on 8.5.13 and 8.6.0 |
| Extensions | `ext-json`, `ext-mbstring` |
| Optional | `openspout/openspout` (XLSX, ODS), `phpoffice/phpspreadsheet` (designed workbooks), `dompdf/dompdf` (in-process PDF), any PSR-18 client plus a Gotenberg service (high-fidelity PDF), `psr/log` (the PSR-3 observer) |

- Namespace: `JOOservices\Reporter\`
- License: MIT
- Documentation: [docs/README.md](docs/README.md)

## Install

The package is not on Packagist yet, so Composer takes it from this repository:

```bash
composer config repositories.reporter vcs https://github.com/jooservices/reporter.git
composer require jooservices/reporter:^1.0
```

Once it is published, the first line goes away and `composer require jooservices/reporter` is enough.

The package itself requires no engine: only `ext-json` and `ext-mbstring`. Install what the formats
you use need — `openspout/openspout` for streaming spreadsheets, `phpoffice/phpspreadsheet` for a
designed workbook, `dompdf/dompdf` for an in-process PDF, any PSR-18 client for the Chromium
renderer. An engine that is not installed is refused with a typed failure, never a fatal error.

## In one file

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
        );
    }
}

$service = Reporter::create()
    ->withReport(new Headcount())
    ->withExporter(new CsvExporter())
    ->inTimezone(new DateTimeZone('Asia/Ho_Chi_Minh'))
    ->build();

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
| **Short to wire, and no magic** | `Reporter::create()->withReport(...)->withExporter(...)->build()`, or build the registries yourself and reach the same service |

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
tools/scan                # gitleaks, Semgrep, OSV, actionlint, zizmor, shellcheck, hadolint
make hooks                # the same gates before every commit and push
```

`make verify` gates 100 percent line coverage **per file** and a 100 percent mutation score. Xdebug's
branch percentage is not a gate: it counts an uncoverable exception edge for every function call, so
no suite can reach 100 percent — the detail is in
[docs/04-development/02-testing.md](docs/04-development/02-testing.md).

## Design notes

- A registry maps an id to an implementation, so an `ExportRequest` stays a value: it can be put on a
  queue, replayed and logged, and its options accept scalars only.
- Capabilities are checked while planning, not while writing, so a report that cannot be written
  never reads a row.
- A PDF and a designed workbook are laid out whole, by design; only CSV, JSON Lines, XLSX and ODS
  stream. The documentation says which is which instead of implying constant memory everywhere.
- The suite reads every artifact back with a library other than the one that wrote it, because a
  writer that reads its own output can agree with itself about a format that is wrong.
- Branch coverage is not a gate: Xdebug counts an uncoverable exception edge per function call. The
  gates are 100 percent line coverage per file and a 100 percent mutation score.

## Support

- Questions and defects: [GitHub issues](https://github.com/jooservices/reporter/issues)
- Security: [the security policy](.github/SECURITY.md) — report privately, never in an issue
- Contributing: [docs/04-development/05-contributing.md](docs/04-development/05-contributing.md)
- Changes: [CHANGELOG.md](CHANGELOG.md)

## Status

All four delivery phases are complete and every ticket in the `JRPT` project is closed.
**Release 1.0.0** is tagged and published:
[v1.0.0](https://github.com/jooservices/reporter/releases/tag/v1.0.0), verified by
[the release checklist](docs/04-development/04-release-checklist.md). It is not on Packagist yet, so
install it from this repository as shown above.

## License

MIT. See [LICENSE](LICENSE).
