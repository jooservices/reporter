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

## Development

```bash
composer install
make precheck      # composer validate, syntax, PHPStan, PHPCS, unit tests
make verify        # the same plus coverage with branch coverage
```

Branch coverage requires Xdebug; the coverage targets enable it per run through `XDEBUG_MODE=coverage`.
