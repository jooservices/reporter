# Security

What the package guards against, how, and what remains the application's job.

## A value must not become a formula

A spreadsheet treats a cell beginning with `=`, `+`, `-`, `@`, a tab or a carriage return as a
formula. A report that writes an untrusted value into such a cell hands the reader's application an
instruction.

`CellPolicy` prefixes those values with an apostrophe, so the reader sees the text and the
application evaluates nothing. Two details matter:

- The report's **own headers** are never altered. A header is written by the developer, not by the
  data, and silently changing it would corrupt the contract with the reader.
- The number of values changed is reported, so an export can be audited.

The same policy is applied by the CSV exporter, because a CSV is opened in a spreadsheet more often
than it is parsed by a program.

## A value must be valid UTF-8

A value that is not valid UTF-8 is refused with a `MappingException` instead of being written. Broken
bytes in a JSON Lines file break the consumer that reads it, usually long after the export.

Lengths and cuts are counted in **characters**, never in bytes: a sheet name of 31 characters is cut
at a character boundary, so a Vietnamese or Chinese name stays readable rather than ending in a
mangled byte.

## A template must not be a way in

- Every value a template prints goes through the context object, which escapes it for HTML. A report
  value cannot inject markup into a page.
- A template may only reference assets the consumer allowed, by directory. A path that climbs out
  with `..` is refused by `AssetResolver`.
- The in-process PDF engine does not fetch anything from the network unless the consumer explicitly
  enables it, and reads assets only from the directory the exporter staged.

## A failure must not leak the data

Every exception context goes through `Context`, which masks anything whose key looks like a secret
and reduces a structure to its type. The diagnostics and the progress reports carry counts and
durations only. The result: an export failure can be logged in full, with no row in the log.

## An artifact must not appear half-written

Publication is atomic on every target the package ships, and required of a consumer's store. A reader
either sees the complete artifact or no artifact; a failed export leaves nothing behind.

## What stays with the application

| Concern | Why it is not the package's |
|---|---|
| Who may run which report | only the application knows its roles |
| What the SQL selects | the row source is consumer code; the package never opens a database |
| Where an artifact may be published | the store is consumer code, and so is its access control |
| How long an artifact is kept | retention is a policy, not an export |
| Whether a reader may see a column | a report that must not show a column does not declare it |

## The supply chain

- The package itself requires no engine and no framework; every optional engine is the consumer's
  decision.
- `composer audit` runs on both runtimes in CI, OSV scans the lockfile, Semgrep scans the source,
  gitleaks scans the tree and its history, and CodeQL scans the automation.
- Every GitHub Action is pinned to the commit of a release, and the two container images the tests
  need are pinned by digest.
