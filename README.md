# JOOservices Reporter

A framework-neutral PHP report service. A caller supplies a report definition, array, DTO or lazy row
source, chooses a format, an optional template and engine, and a destination; the package returns an
artifact result with diagnostics.

- Namespace: `JOOservices\Reporter\`
- PHP: patched 8.5.13 and newer supported branches
- License: MIT

## Status

All four phases are complete (Jira project `JRPT`): CSV, JSONL, XLSX, ODS and PDF, with streaming row
sources, designed workbook templates, selectable PDF engines and the two finished reference reports.
Release 1.0.0 is prepared through [docs/release-checklist.md](docs/release-checklist.md).

## Install

```bash
composer require jooservices/reporter
```

The package itself requires no engine. Install only what the formats you use need: `openspout/openspout`
for streaming XLSX and ODS, `phpoffice/phpspreadsheet` for a designed workbook, `dompdf/dompdf` for an
in-process PDF, and any PSR-18 client for the Gotenberg renderer. An engine that is not installed is
refused with a typed failure, never a fatal error.

## Documentation

Requirements, architecture, code standard, test strategy and the phase plan live in Confluence space
JOOS under `Project — Reporter`. The public API contract is published alongside them.

## Try it

```bash
composer install
mkdir -p build/examples/plain build/examples/phalcon build/examples/laravel
php examples/plain-php/export.php build/examples/plain
php examples/phalcon/export.php build/examples/phalcon
php examples/laravel/export.php build/examples/laravel
diff build/examples/plain/department-headcount.csv build/examples/laravel/department-headcount.csv
```

The plain, Phalcon and Laravel consumers export the same report and publish the same bytes;
`examples/README.md` explains what each command prints. The finished PDF reports are
`php examples/pdf/export.php build/examples`, with the reference database and the renderer running.

## Development

```bash
composer install
make precheck      # composer validate, syntax, PHPStan, PHPCS, unit tests
make verify        # the same plus coverage with branch coverage
```

`make verify` gates 100 percent line coverage per file and 100 percent mutation score; Xdebug's branch
percentage is not a gate, because it counts an exception edge for every function call that no test can
reach.

Both promised runtimes are proved in containers:

```bash
tools/matrix php85   # suites, coverage gate, mutation testing, audit on PHP 8.5.13
tools/matrix php86   # suites and audit on PHP 8.6 (pcov 1.0.12 does not build there yet)
```

The security and workflow scanners run from the same pinned images locally and in CI:

```bash
tools/scan            # gitleaks, semgrep, actionlint, shellcheck, hadolint
```
