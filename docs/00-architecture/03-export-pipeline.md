# The export pipeline

What happens between `export()` and an artifact, in order, and what is guaranteed at each step.

```text
 1  observer: export started
 2  stage "plan"
      resolve the report          ReportRegistry        ──► CapabilityException if unknown
      build the plan              ReportDefinition::plan
      resolve the exporter        ExporterRegistry      ──► CapabilityException if unknown
      check the capabilities      Exporter + Target     ──► CapabilityException if impossible
      select template and engine  metadata + request    ──► CapabilityException if incompatible
 3  stage "export"
      open the row source                               ──► one source, read once
      for each row
          guard: limits, cancellation, progress         ──► every checkEvery rows
          present the row         ColumnType + formatter──► MappingException if it does not fit
          write it                exporter + engine
      close the row source                              ──► in finally, on every path
 4  stage "publish"
      commit the artifact         Target + FileStore    ──► atomic; nothing visible before this
 5  observer: export finished (or failed)
```

## Why the order is this order

**Everything that can be known before a row is read is checked before a row is read.** An unknown
format, a template no engine can draw, a format that must seek given a pipe — each is a refusal
during planning. The alternative is to run a million-row query and fail afterwards.

**The row source is opened once and closed in a `finally`.** A cursor is an operating-system
resource, and the paths that leave the loop early — a limit, a cancellation, a mapping failure, a
store that refuses — are exactly the paths where a forgotten `close()` leaks it.

**The guard runs on a fixed interval, not every row.** Checking three limits, a cancellation and an
observer on every row of a million-row export costs more than the export. Every 500 rows is
unnoticeable and still exact in what it reports.

**Publication is the last step and is atomic.** Up to that point the artifact is staged next to its
destination. A failure anywhere before it leaves nothing; a failure during it leaves nothing visible.

## What each stage may know

| Stage | May know | May not know |
|---|---|---|
| plan | the request, the registries, the target's capabilities | the rows |
| export | the plan, the formatters, the control | where the artifact will finally live |
| publish | the staged bytes and the key | the rows, the report, the format's internals |

That separation is what lets a consumer replace a store without touching a format, and a format
without touching a report.

## Failure paths

| Where it fails | What the caller gets | What is left behind |
|---|---|---|
| planning | `CapabilityException` | nothing; no source was opened |
| reading a row | `RowSourceException` | nothing; the source is closed |
| presenting a row | `MappingException` naming the column | nothing; the source is closed |
| a limit or a cancellation | `LimitExceededException`, `ExportCancelledException` | nothing |
| rendering | `RenderException` with the engine's reason | nothing; the staged file is removed |
| publishing | `StoreException` | nothing visible; `discard()` was called |

In every one of those rows the observer is told `exportFailed` with the same typed exception, and the
context is already redacted.
