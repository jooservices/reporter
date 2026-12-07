# Formats

Five formats, each with a written contract and a verified artifact. "Verified" means an independent
reader — not the writer — read the artifact back in a test, and the values matched.

| Format | Id | Streams | Needs | Target |
|---|---|---|---|---|
| CSV | `Format::CSV` | yes, constant memory | nothing | any |
| JSON Lines | `Format::JSONL` | yes, constant memory | nothing | any |
| XLSX | `Format::XLSX` | yes, through OpenSpout | `openspout/openspout` | seekable |
| ODS | `Format::ODS` | yes, through OpenSpout | `openspout/openspout` | seekable |
| XLSX from a template | `Format::XLSX` with a `templateId` | no, laid out whole | `phpoffice/phpspreadsheet` | seekable |
| PDF | `Format::PDF` | no, laid out whole | an engine | seekable |

A format that needs a seekable target and is given a non-seekable stream is refused **before** the
row source opens, so a million-row query is never run for an export that cannot be written.

## CSV

- RFC 4180. A field is quoted only when it contains the delimiter, a quote, a carriage return or a
  line feed; a quote inside a field is doubled.
- The line ending is `\r\n`, the delimiter `,` and the enclosure `"` by default, each configurable
  through `CsvOptions`.
- The header row carries the column headers exactly as the report declared them; the cell policy is
  applied to values and never to headers.
- An empty report writes the header row and nothing else, so a reader always finds the columns.
- A byte-order mark is not written unless `CsvOptions` asks for one.

## JSON Lines

- One JSON object per line, keyed by column key, in the order the report declared.
- Values keep their type: an integer stays a number, a decimal stays a **string**, a boolean stays a
  boolean, null stays null.
- Unicode is written unescaped (`JSON_UNESCAPED_UNICODE`), so `北京门诊部` stays itself.
- An empty report writes nothing at all — there is no header in this format to write.
- A value that is not valid UTF-8 is refused with a `MappingException` instead of writing broken
  JSON.

## XLSX and ODS, streaming

- Written by OpenSpout, with the limits measured in
  [06-spreadsheet-limits.md](06-spreadsheet-limits.md): 1,048,576 rows per sheet, 32,767 characters
  per cell, sheet names cut to 31 characters by character and not by byte.
- A report longer than one sheet continues on the next sheet with the header repeated, or is refused,
  depending on `SpreadsheetOptions`. Nothing is truncated silently.
- Types survive the round trip: an integer column is read back as a number, a decimal as a string, a
  date as a date.
- The sheet can be presented for a reader: column widths, a header row that stays in view while they
  scroll, and a totals row. See [03-templates-and-engines.md](03-templates-and-engines.md#presenting-a-sheet).

## XLSX from a designed workbook

- A designer's `.xlsx` keeps its styles, column widths, logo and layout. Reporter fills the declared
  variables and expands the row marker.
- The template declares the variables it needs; a missing one is a `MappingException` naming it,
  never a blank cell shipped to a reader.
- An empty report leaves the row marker cleared rather than leaving `{{rows}}` in the file.

## PDF

- A template draws the page and an engine renders it. `TemplateLayout::Document` is a report with a
  cover and prose; `TemplateLayout::Table` is a long table.
- A long table paginates: the heading repeats on every page, no row is lost at a page break, and a
  value too wide for its column wraps instead of running off the paper.
- The template owns the page size through CSS `@page`; the high-fidelity engine tells Chromium to use
  it, so A4 means A4.
- A template may reference assets, and an asset is readable only from a directory the consumer
  allowed. A path that climbs out is refused.
- Everything a template prints is escaped by the context object, so a report value cannot inject
  markup into the page.

## Choosing

| If you need | Use |
|---|---|
| the largest possible export, or a machine-readable feed | CSV or JSON Lines |
| a spreadsheet a person will open and sort | XLSX, streaming |
| a spreadsheet that must keep a designed look | XLSX from a template |
| a document a person will read or print | PDF |
| an exact page, fonts and images | PDF through the Chromium engine |
| a PDF where no service may be reached | PDF through the in-process engine |
