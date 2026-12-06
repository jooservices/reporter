# Project overview

## The problem

Every application that serves people eventually has to hand them a file: a finance team wants the
month in a spreadsheet, a clinic wants an operations report to print, an auditor wants the raw rows.
The work is always the same — read rows, present values, write a format, publish the file somewhere,
and say what it cost — and it is always rewritten, because it arrives inside a framework, inside a
controller, inside a deadline.

Rewritten code of this shape fails in the same places each time. A number loses its precision because
a float went through a spreadsheet. A value beginning with `=` turns into a formula in the reader's
application. A million-row export is read into memory first and takes the process down. A failure
halfway leaves a half-written file where a reader can see it. Nobody can say how long an export took
or how many rows it really wrote.

## What Reporter is

One framework-neutral PHP package that owns that pipeline:

- A **report** says which columns exist and where the rows come from. The rows may be an array, an
  object, or a cursor that is read once and closed on every path.
- An **exporter** writes one format. CSV and JSON Lines stream; XLSX and ODS stream through OpenSpout;
  a designed workbook is filled through PhpSpreadsheet; a PDF is drawn by a template and rendered by
  an engine.
- A **target** says where the artifact goes: a path, a stream the caller owns, or a store the consumer
  wrote.
- An **export control** says what the export may consume and how it learns it should stop; the
  **diagnostics** say what it cost, with no report data in them.

Everything in that list is registered by an id and resolved at run time, so adding a report, a format,
a formatter, an engine, a template or a store never edits the service.

## What it refuses to do

- It does not own your SQL, your authentication or your retention policy. A row source is consumer
  code; the package never opens a database.
- It does not require an engine. The package itself needs only `ext-json` and `ext-mbstring`. An
  engine that is not installed is refused with a typed failure, not a fatal error.
- It does not import a framework class anywhere in `src/`, and a test proves it: loading the service
  pulls in neither Phalcon nor Illuminate.
- It does not promise constant memory for formats that have no streaming form. A PDF is laid out
  whole, and the documentation says so where it matters.

## The decisions that shaped it

| Decision | Why |
|---|---|
| Registries by id, never a `switch` | a consumer adds a format or an engine without touching the service |
| One pass over a row source, closed in `finally` | a cursor is a resource; an export that fails must still release it |
| Decimals as strings, never floats | money that passes through a float is money that changes |
| Capability validation before the source opens | a report that cannot be written must not read a million rows first |
| Publication is atomic | a reader never sees a half-written artifact; a failed export publishes nothing |
| Diagnostics carry counts, never values | a progress line must be safe to log |
| 100 percent line coverage and 100 percent mutation score | a test that cannot fail is not a test |

## Where it is proved

Two reference databases — a clinic and a school — carry deliberately awkward data: a visit at local
midnight, a refund, a withdrawn enrolment, a superseded mark. Every number the finished reports show
is compared with an independently reviewed SQL oracle, and the finished PDFs are compared with an
approved record of what a reader perceives. See
[05-maintenance/01-traceability.md](../05-maintenance/01-traceability.md).
