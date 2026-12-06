# Troubleshooting

Every failure the package raises says what went wrong, where, and what was expected. This page maps
the message you will see to the thing to change.

## "No exporter is registered for this format"

`CapabilityException`, raised while planning. The request named a format id that is not in the
`ExporterRegistry`. The context lists the formats that are registered.

Usually: the exporter needs a library that is not installed, so it was never added to the registry.
See [installation](../01-getting-started/01-installation.md).

## "This format needs a target it can seek"

`CapabilityException`. A spreadsheet or a PDF was asked to write into a pipe or `php://output`. Give
it a `FileTarget` or a `StoreTarget`, or export CSV or JSON Lines, which stream.

## "A PDF export needs the template it should draw"

`CapabilityException`. The request did not name a template, or named one that is not registered. The
context lists the registered templates.

## "This template cannot be rendered by that engine"

`CapabilityException`. The template declares which engines may draw it; the request asked for another
one. The context names the engines that can.

## "This report is larger than the PDF engine accepts"

`CapabilityException`, raised on the row that exceeds the limit. A PDF is laid out whole, so each
engine declares how many rows it accepts: 50,000 for the Chromium engine, 5,000 in process.

Export the long version as a spreadsheet, or raise the engine's limit when you construct it, knowing
what it will cost in memory.

## "Column X of type decimal expects a decimal string or an integer, never a float"

`MappingException`. A float cannot carry money: `0.1 + 0.2` is not `0.3`, and a report that rounds
silently is a report that lies. Select the value as a string — in PostgreSQL,
`to_char(amount, 'FM999999999.00')` — or cast it where you know the scale.

## "The template asked for a variable that was not filled"

`MappingException` naming the variable. The template declares what it needs; the report's plan
metadata must carry it. A blank cell in a reader's document would be worse than a failure here.

## "The PDF renderer could not be reached"

`RenderException` with the URL and the reason. The Gotenberg service is not running or not reachable
from this process. `tools/gotenberg up` starts the pinned one for development; in production, check
the URL you passed to the engine.

## "The PDF renderer answered with something that is not a PDF"

`RenderException` with the byte count. Usually a proxy or an error page in front of the service.

## "This export reached the limit it was given"

`LimitExceededException` naming the limit, what was allowed and what was reached. Either the report
is genuinely larger than you expected, or the limit is too tight for it.

## "The caller cancelled this export"

`ExportCancelledException`. Your `Cancellation` returned true. Nothing was published.

## "The destination directory does not exist" / "Nothing was staged under this key"

`StoreException`. The first means the parent directory of a `FileTarget` is missing — the package
does not create directories, because creating one silently is how artifacts end up where nobody looks
for them. The second means `commit()` was called for a key that was never opened.

## A spreadsheet shows my value with a leading apostrophe

That is the cell policy, and it is deliberate: the value began with a character a spreadsheet would
evaluate. See [security](07-security.md).

## My workbook has two sheets and I expected one

The report was longer than a sheet holds — 1,048,576 rows. The default is to continue on the next
sheet with the header repeated. `SpreadsheetOptions` can refuse the export instead; neither option
drops a row.

## The export is slow and I cannot see where

Give the service an `ExportObserver` and read `ExportDiagnostics`: it carries per-stage timings
(planning, exporting, publishing) and the total. If the remote PDF engine is in use,
`engineIsRemote` tells you the time is a service call, not PHP.

## Memory grows during a large export

Check that your `RowSourceFactory::create()` returns a **fresh** source and that `open()` is a
generator. A source that builds an array first defeats the streaming path. For the measured
behaviour, see [streaming from a database](../03-examples/03-database-streaming.md).
