# Business requirements

The sixteen statements the package is built to satisfy. Each one is mapped to the tests that prove it
in [05-maintenance/01-traceability.md](../05-maintenance/01-traceability.md); `tools/check-traceability`
fails when a test named there stops existing, so this list cannot drift from the suite.

| # | What it requires | Where it is met |
|---|---|---|
| BR-01 | A Composer package under `JOOservices\Reporter\` works as an ordinary PHP service, in any framework or none | `ReportService`, and the plain, Phalcon and Laravel consumers in [03-examples](../03-examples/02-frameworks.md) |
| BR-02 | Independent report types share one pipeline | `ReportRegistry`, resolved by id |
| BR-03 | Input accepts arrays and objects, and a mapping failure is explicit | `ReportInput`, `MappingException` |
| BR-04 | Rows may arrive lazily from a cursor or a generator, including sources far larger than memory | `RowSourceFactory`, `RowSource`, measured in [03-examples/03](../03-examples/03-database-streaming.md) |
| BR-05 | Every format has a documented output contract and a verified artifact | [02-user-guide/02-formats.md](../02-user-guide/02-formats.md) |
| BR-06 | A designed template keeps its styles, logo and layout while its variables and rows are filled | [02-user-guide/03-templates-and-engines.md](../02-user-guide/03-templates-and-engines.md) |
| BR-07 | A long report paginates: the heading repeats, no row is lost, a long value wraps | the PDF table layout |
| BR-08 | Engines are selectable, a consumer can add one, and an incompatible choice is refused | `PdfEngineRegistry`, `SpreadsheetEngine` |
| BR-09 | A spreadsheet has a low-memory path with documented limits | [02-user-guide/06-spreadsheet-limits.md](../02-user-guide/06-spreadsheet-limits.md) |
| BR-10 | Results are written to a path, a caller-owned stream or a developer-provided store, and a failed export publishes nothing | `Target`, `FileStore`, atomic publication |
| BR-11 | Duration, rows, bytes and stages are measurable, progress is exact, and nothing carries report data | `ExportDiagnostics`, `ExportObserver` |
| BR-12 | The package targets patched PHP 8.5 and newer supported branches | the runtime matrix, PHP 8.5.13 and 8.6.0 |
| BR-13 | A new report, format, formatter, source, engine or store registers without editing the service | every registry, proved by a consumer-supplied implementation of each port |
| BR-14 | Untrusted values cannot become spreadsheet formulas, and a value that is not UTF-8 is refused | `CellPolicy`, [02-user-guide/07-security.md](../02-user-guide/07-security.md) |
| BR-15 | Every criterion has executable cases; new and changed source is fully covered | 100 percent line coverage per file and 100 percent mutation score |
| BR-16 | The reference reports are measured against independently reviewed totals | the two fixture databases and their SQL oracles |

## What is deliberately out of scope

- Rebuilding what a framework already offers: HTTP, queues, authentication, scheduling.
- Owning the application's SQL, its data retention or its access control.
- Scheduled delivery, a hosted report API, and S3 or FTP as built-in stores. A consumer writes a
  `FileStore` for those in a few lines, and the contract suite proves it behaves.
- A constant-memory promise for PDF or for a designed workbook: both are laid out whole by design.
