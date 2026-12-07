# Risks and gaps

What is known **not** to be covered, so nobody has to discover it in production. Every line here is a
measured limit or an explicit decision, not a worry.

## Measured limits

| Limit | Value | Where it is measured |
|---|---|---|
| Rows per spreadsheet sheet | 1,048,576, then a new sheet or a refusal | [spreadsheet limits](../02-user-guide/06-spreadsheet-limits.md) |
| Characters per spreadsheet cell | 32,767; a longer value is refused by name | the same |
| Rows in a designed workbook | 50,000; the workbook is laid out whole | the same |
| Rows in a PDF | 50,000 through Chromium, 5,000 in process | each engine declares it |
| Memory for streaming formats | does not grow with the row count | `tools/benchmark-streaming`, and a one-million-row test |
| Memory for PDF and designed workbooks | grows with the document; no streaming form exists | stated, not promised away |

## Gaps that are deliberate

| Gap | Why | What to do instead |
|---|---|---|
| No S3 or FTP store | credentials and retries are the application's policy | write a `FileStore`; the contract suite proves it behaves |
| No scheduling or delivery | that is a queue's job, not an exporter's | an `ExportRequest` is a value: put it on your queue |
| No SQL, no connection pool | the package must not own your data access | a `RowSourceFactory` is a dozen lines |
| No branch-coverage gate | Xdebug counts an uncoverable edge per function call | line coverage per file plus a 100 percent mutation score |
| Not on Packagist | 1.0.0 is tagged and released on GitHub; publishing is the owner's call | add the repository as a `vcs` source, which the release verifies |

## Risks that are watched

| Risk | How it is held |
|---|---|
| A Chromium update changes the rendering | the renderer image is pinned by digest, and a changed cover fails the approved snapshot |
| A dependency gains a vulnerability | `composer audit` on both runtimes, OSV on the lockfile, Dependabot weekly |
| A GitHub Action is hijacked | every action pinned to a release commit, zizmor and CodeQL over the workflows |
| The approved artifacts drift from reality | they are regenerated only by an explicit command, and the difference is reviewed |
| A test exists that cannot fail | mutation testing at 100 percent, and the measuring checks are each proved against a broken input |

## Known environment constraints

- pcov 1.0.12 does not build on PHP 8.6, so the coverage and mutation gates run on PHP 8.5.13 and
  8.6 runs the suites and the audit. Both are proved in containers on every push.
- The render suites need poppler. Where it is missing they skip and say so, rather than passing
  quietly.
- The reference databases and the renderer are disposable containers on fixed local ports; nothing in
  the test suite touches a production service.
