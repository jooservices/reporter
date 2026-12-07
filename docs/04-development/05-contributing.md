# Contributing

## The bar

Everything merged here meets the same gates, with no exception and no suppression:

- `make verify` green: package metadata, syntax, PHPStan at level max, PHPCS PSR-12, requirement
  traceability, the approved artifacts, every suite, 100 percent line coverage per file and a
  100 percent mutation score.
- `tools/matrix php85` and `tools/matrix php86` green: the same chain in a container on both
  promised runtimes, with the reference database and the PDF renderer running.
- `tools/scan` green: gitleaks, Semgrep, actionlint, shellcheck and hadolint.

`@phpstan-ignore`, `phpcs:ignore`, `// NOSONAR`, an Infection ignore entry and `--no-verify` are
refused. A gate that cannot run is fixed or replaced by one that can, and the replacement is
recorded with its evidence.

## Working on a change

```bash
composer install
make hooks                  # lint, docs, suites and the commit message rule, locally
tools/fixtures-db reset     # the two reference databases
tools/gotenberg up          # the PDF renderer
make verify
```

A new requirement, format, engine or port needs its line in `docs/05-maintenance/01-traceability.md` naming the tests
that prove it; `tools/check-traceability` fails when a named test disappears.

A change to a finished report, a cover or a spreadsheet changes an approved artifact. Re-approve it
deliberately with `tools/build-golden-fixtures`, `tools/build-golden-pdf` or
`tools/build-cover-snapshots`, and say in the pull request what changed and why.

## How a change reaches develop

`develop` takes no direct push: open a pull request from a branch, let CI run, and merge it once it
is green and approved. The branch is protected against force pushes, deletion and a non-linear
history, and every CI check is required.

## Commits and pull requests

A commit message is `type(scope): Subject (JRPT-123)`: a conventional type, a scope, a subject that
starts with a capital letter and ends with the ticket it closes. The pull request title follows the
same rule. CI checks both.
