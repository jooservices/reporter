# Testing

## The suites

| Suite | What it runs on | What it proves |
|---|---|---|
| `Unit` | nothing external | each class alone: refusals, boundaries, failure paths |
| `Contract` | nothing external | every implementation of a port behaves the same way |
| `Integration` | nothing external | an artifact read back by an independent library |
| `Database` | the reference PostgreSQL | the reports against reviewed SQL oracles |
| `Render` | the Chromium renderer and poppler | finished PDFs: pages, fonts, images, pixels |
| `Smoke` | a PHP subprocess | the published examples, as a developer runs them |

```bash
vendor/bin/phpunit                      # everything
vendor/bin/phpunit --testsuite Unit     # one suite
vendor/bin/phpunit --filter CsvExporter # one class
```

## The gates, and what each is for

| Gate | Command | Why it exists |
|---|---|---|
| Line coverage, 100 percent **per file** | `make test-coverage coverage-check` | a project average hides a file nobody tests |
| Mutation score, 100 percent MSI and covered MSI | `make mutation` | a line that runs is not a line that is checked |
| Requirement traceability | `tools/check-traceability` | every business requirement names the tests that prove it, and a renamed test fails the build |
| Executable documentation | `php tools/check-docs.php` | an example that stops matching the API fails here, not in a reader's project |
| Complexity and dead code | `composer lint:phpmd` | the engineering standard's hard gates that PHPStan and PHPCS do not measure: cyclomatic complexity 10, NPath, method length, parameter count, dead code, `exit`, `eval`, `goto` |
| The memory promise | `vendor/bin/phpunit --filter StreamingMemoryTest` | a streaming export is measured at a thousand and at twenty thousand rows; one that starts collecting them fails |
| Approved artifacts | `tools/build-golden-fixtures check`, `tools/build-golden-pdf check`, `tools/build-cover-snapshots check` | what a reader sees cannot change unnoticed |

## Why mutation testing, and not only coverage

Coverage says a line ran. Mutation testing changes the line and asks whether any test noticed. On
this package it has repeatedly been the thing that found the real gap — about eighty weak assertions
and ten source simplifications over the four phases, and, on the CI runner, one escaped mutant that
the development machine had not shown: nothing asserted that the PDF path reports zero bytes written
while it is still reading rows.

When Infection reports an escaped mutant, the fix is a test that fails on the mutant, and the test is
proved to fail by making the change by hand before the fix. "It is covered" is not an answer.

## Why branch coverage is not a gate

Xdebug counts an uncoverable exception edge for **every function call**, so no suite can reach 100
percent branch coverage: a three-method probe with every path exercised measured 81.8 percent, and
the package measured 95.88 percent with every path tested. A gate nobody can pass is a gate that gets
disabled. Line coverage per file plus a 100 percent mutation score is the honest replacement, and
`src/` avoids `match` expressions, which leave an uncoverable merge block.

## Fixtures that fight back

The two reference databases are shaped to break a careless report:

| Fixture | The trap |
|---|---|
| hospital | a visit at local midnight and one thirty minutes before it, so a report that groups in the wrong timezone gets a different answer |
| hospital | a refund, so "paid" and "net" differ |
| hospital | a cancelled appointment that never became an encounter |
| school | a cross-term enrolment, so a term filter that is missing shows up |
| school | a withdrawal mid-term, so "enrolled" and "active" differ |
| school | a superseded grade, so an average that forgets to exclude it is wrong |

Every total is checked against a reviewed SQL oracle committed beside the seed.

## Tests that prove themselves

Several checks in this repository measure something that could be measured wrongly. Each one is
proved to work by being run against a deliberately broken input:

- the cover comparison is shown to fail on a softened copy of the same page,
- the sharpness measure is shown to fall on a blurred page,
- the artwork text check is shown to fail on artwork with a label drawn back in,
- the complexity gate is shown to fail on a method with a cyclomatic complexity of 13,
- the memory test is shown to fail when the CSV exporter is made to collect its rows instead of
  streaming them: it reports eighteen megabytes more at twenty times the rows.

A check that has never failed is a claim, not a test.

## What the memory test measures

```bash
vendor/bin/phpunit --filter StreamingMemoryTest
```

Each streaming format exports a thousand rows and then twenty thousand, and the peak memory of the
second must not exceed the first by more than four megabytes. Measured here: no growth at all for
either format. The tolerance clears PHP's allocator, which hands memory out in chunks of a couple of
megabytes and shifts by one of them under an instrumented run. Times are deliberately not asserted
anywhere — a time threshold on a shared runner measures the runner, not the package.

Proved to work by making the CSV exporter collect its rows with `iterator_to_array` instead of
streaming them: the test then reports **18 MB** more at twenty times the rows and fails. The gap
between noise and signal is the point.
