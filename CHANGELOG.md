# Changelog

Every notable change to `jooservices/reporter`. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/), and the project follows
[semantic versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

Nothing yet.

## [1.0.0] - 2026-12-07

### Added

- Replaceable ports for reports, row sources, formatters, engines, templates and file stores, all
  registered by id, so a consumer extends the service without editing it.
- CSV and JSON Lines exporters with a documented output contract, verified against independent
  readers.
- Streaming XLSX and ODS through OpenSpout, with documented and measured sheet limits, and a
  designed workbook filled through PhpSpreadsheet that keeps its styles, logo and layout.
- PDF output: plain PHP templates, selectable engines (Gotenberg driving Chromium, Dompdf in
  process), assets restricted to allowed directories, and tables that paginate with a repeated
  heading.
- Lazy row sources: an export reads a database cursor or a generator once, closes it on every path,
  and keeps constant memory for the streaming formats.
- Export control: row limits, cancellation and exact progress, with diagnostics that carry duration,
  rows, bytes and stages and never carry report data.
- `Reporter::create()`, a builder that reaches a working service in one expression, with the
  registries still available for an application that builds its own.
- `MemoryTarget`, a destination that keeps the artifact in this process for a download, an
  attachment or a test, with the same publication rule as a file.
- `LoggerObserver`, which writes the life of an export to any PSR-3 logger and never a value from a
  row.
- A report may leave its timezone unstated: the planner places it in the application's, and a report
  that names one keeps it.
- A workbook can be presented for the person who opens it: column widths, a header row that stays in
  view while they scroll, and a totals row whose sums never pass through a float.
- An export can be put on a queue: `ReportInput::ofParameters()` carries no rows and no object, and
  `ExportRequest::toArray()` / `fromArray()` write a request down and read it back, checking every
  field rather than trusting it.
- The memory promise is now a test: a streaming export is measured at a thousand and at ten thousand
  rows, and an export that starts collecting rows fails the build. Git hooks run the same gates
  before a commit and a push.
- The two reference reports, built from isolated PostgreSQL fixtures whose totals are checked against
  reviewed SQL oracles.

[Unreleased]: https://github.com/jooservices/reporter/compare/v1.0.0...develop
[1.0.0]: https://github.com/jooservices/reporter/releases/tag/v1.0.0
