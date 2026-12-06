# JOOservices Reporter documentation

Reporter turns a report definition and its rows into an artifact — CSV, JSON Lines, XLSX, ODS or PDF —
through replaceable exporters, engines, templates and file stores, without knowing which framework the
application around it uses.

Every `php` block in this documentation is parsed by `php tools/check-docs.php`, and the blocks marked
`// runnable` are executed against the package, so an example that stops matching the API fails the
build instead of a reader's project.

## Where to start

| If you want to | Read |
|---|---|
| know what the package is for and what it refuses to do | [Architecture — project overview](00-architecture/01-project-overview.md) |
| install it and export something today | [Getting started](01-getting-started/01-installation.md) |
| look up a class, a method or an id | [User guide — API reference](02-user-guide/00-api-reference.md) |
| copy a working consumer | [Examples](03-examples/01-plain-php.md) |
| work on the package itself | [Development — setup](04-development/01-setup.md) |

## Contents

### 00 Architecture

- [01 Project overview](00-architecture/01-project-overview.md) — the problem, the scope, the decisions
- [02 Business requirements](00-architecture/02-business-requirements.md) — BR-01 to BR-16, in one page
- [03 The export pipeline](00-architecture/03-export-pipeline.md) — what happens between a request and an artifact
- [04 Ports and registries](00-architecture/04-ports-and-registries.md) — every seam a consumer can replace
- [05 Dependency rules](00-architecture/05-dependency-rules.md) — what the core may and may not know

### 01 Getting started

- [01 Installation](01-getting-started/01-installation.md) — Composer, runtimes, optional engines
- [02 Quick start](01-getting-started/02-quick-start.md) — a first export in one file
- [03 Basic concepts](01-getting-started/03-basic-concepts.md) — report, plan, exporter, target, control

### 02 User guide

- [00 API reference](02-user-guide/00-api-reference.md) — every public type and what it promises
- [01 Reports and row sources](02-user-guide/01-reports-and-row-sources.md) — arrays, objects, cursors
- [02 Formats](02-user-guide/02-formats.md) — the output contract of each format
- [03 Templates and engines](02-user-guide/03-templates-and-engines.md) — designed workbooks and PDFs
- [04 Targets and file stores](02-user-guide/04-targets-and-stores.md) — where an artifact is published
- [05 Limits, cancellation and progress](02-user-guide/05-control-and-diagnostics.md) — what an export may consume
- [06 Spreadsheet limits](02-user-guide/06-spreadsheet-limits.md) — measured sheet and cell limits
- [07 Security](02-user-guide/07-security.md) — formulas, encodings, assets and secrets
- [08 Troubleshooting](02-user-guide/08-troubleshooting.md) — what each failure means and what to do

### 03 Examples

- [01 Plain PHP](03-examples/01-plain-php.md)
- [02 Phalcon and Laravel](03-examples/02-frameworks.md)
- [03 Streaming from a database](03-examples/03-database-streaming.md)
- [04 The finished reports](03-examples/04-finished-reports.md)

### 04 Development

- [01 Setup](04-development/01-setup.md) — the machine, the services, the first green run
- [02 Testing](04-development/02-testing.md) — the suites, the gates and what each proves
- [03 CI and CD](04-development/03-ci-cd.md) — what runs on GitHub and what it means
- [04 Release checklist](04-development/04-release-checklist.md) — everything a release must show
- [05 Contributing](04-development/05-contributing.md) — the bar, the conventions, the review

### 05 Maintenance

- [01 Traceability](05-maintenance/01-traceability.md) — business requirement to proving test
- [02 Brand assets](05-maintenance/02-brand-assets.md) — the reference institutions' artwork
- [03 Languages](05-maintenance/03-languages.md) — the scripts every format is proved against
- [04 Risks and gaps](05-maintenance/04-risks-and-gaps.md) — what is known not to be covered
