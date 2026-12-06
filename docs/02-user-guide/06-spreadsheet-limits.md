# Spreadsheet limits and policies

Measured on this machine with PHP 8.5.13, OpenSpout 5.15.4 and PhpSpreadsheet 5.12.0. Every number
here comes from a command in this repository, not from a vendor's documentation.

## Streaming path (OpenSpout, `SpreadsheetExporter`)

| Limit | Value | How it was measured |
|---|---|---|
| Rows per sheet | 1,048,576 | `tools/verify-sheet-boundary` wrote 1,048,577 rows and the export continued on a second sheet named `Boundary 2`: `rows=1048577 sheets=Boundary, Boundary 2 bytes=8010001 seconds=13.3 peak_memory=8.0 MB` |
| Characters per cell | 32,767 | declared by the engine; a longer value raises a mapping failure naming the column, its length and what is allowed |
| Sheet name | 31 characters, cut by character | `SpreadsheetExporterTest::testNamesTheOdsContentTypeAndShortensALongSheetName` keeps a Vietnamese name readable |
| Memory | does not grow with the row count | 8.0 MB peak while writing 1,048,577 rows and an 8 MB workbook |

On overflow the default is to continue on the next sheet with the header repeated
(`SpreadsheetOptions::ON_OVERFLOW_SPLIT`); `ON_OVERFLOW_REJECT` refuses the export instead. Neither
truncates: a row is never dropped silently.

## Template path (PhpSpreadsheet, `TemplateWorkbookExporter`)

| Limit | Value | Why |
|---|---|---|
| Rows per export | 50,000 | the whole workbook is loaded to keep the design, so the path is bounded by design; a larger report is refused and belongs on the streaming path |
| Capabilities | `Templates`, `Assets`, `SeekableTargetRequired` | it does not declare `Streaming`, so a caller cannot mistake it for the low-memory path |

## Cell safety, both paths

A value whose first character is `=`, `+`, `-`, `@`, a tab or a carriage return is written with a
leading apostrophe so a spreadsheet reads it as text, and the number of values changed is reported in
the export diagnostics. The report's own headers are never altered. The policy is one class shared
with the CSV exporter, so the same report cannot differ between formats.

The approved output of every format, cell by cell and with the data type an independent reader sees,
is recorded in `tests/Fixtures/golden/spreadsheets.json`; `tools/build-golden-fixtures check` fails
when a change would alter it.
