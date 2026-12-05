# JOOservices Reporter

A framework-neutral PHP report service. A caller supplies a report definition, array, DTO or lazy row
source, chooses a format, an optional template and engine, and a destination; the package returns an
artifact result with diagnostics.

- Namespace: `JOOservices\Reporter\`
- PHP: patched 8.5.13 and newer supported branches
- License: MIT

## Status

Phase P1 of four is in progress (Jira project `JRPT`). Formats, engines and templates land phase by
phase; each phase ends in a runnable example that produces a real artifact.

## Documentation

Requirements, architecture, code standard, test strategy and the phase plan live in Confluence space
JOOS under `Project — Reporter`. The public API contract is published alongside them.

## Try it

```bash
composer install
mkdir -p build/examples/plain build/examples/phalcon
php examples/plain-php/export.php build/examples/plain
php examples/phalcon/export.php build/examples/phalcon
diff build/examples/plain/department-headcount.csv build/examples/phalcon/department-headcount.csv
```

Both consumers export the same report and publish the same bytes; `examples/README.md` explains what
each command prints.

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
