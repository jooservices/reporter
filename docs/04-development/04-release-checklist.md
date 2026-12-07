# Release checklist

Everything a release of `jooservices/reporter` must be able to show, with the command that shows it.
No line is ticked from a report: each one is ticked from the output of its own command.

## 1. The gates

| # | What | Command | Passes when |
|---|---|---|---|
| 1 | Package metadata | `composer validate --strict` | no warning |
| 2 | Syntax, static analysis, style | `composer lint` | PHPStan level max clean, PHPCS PSR-12 clean |
| 3 | Traceability | `tools/check-traceability` | every test named in `docs/05-maintenance/01-traceability.md` exists |
| 4 | Approved spreadsheets | `tools/build-golden-fixtures check` | the record matches cell for cell |
| 5 | Approved PDF reports | `tools/build-golden-pdf check` | pages, paper, fonts, images and page text match |
| 6 | Approved covers | `tools/build-cover-snapshots check` | each cover differs from its approved snapshot by less than 0.75 of a level |
| 7 | Suites | `vendor/bin/phpunit` | every suite green, no warning, no deprecation |
| 8 | Line coverage | `make test-coverage coverage-check` | 100 percent per file |
| 9 | Mutation score | `make mutation` | MSI and covered MSI 100 percent |
| 10 | Dependency advisories | `composer audit` | nothing reported |
| 11 | Secrets | `scripts/tools/gitleaks` of the workspace | nothing found in the tree or its history |
| 12 | Runtime matrix | `tools/matrix` | the gate chain green on both promised runtimes |
| 13 | Clean consumer | `tools/clean-consumer-smoke` | the package installs and exports on a scratch project |
| 14 | The documented install | `tools/clean-consumer-smoke vcs <version>` | a scratch project resolves that version from the public repository, installs it and exports |

`make verify` runs 1 to 9 in one command. 10 to 14 are run separately because each needs the network,
Docker or a scratch directory. 14 can only pass once the version is pushed, so the release workflow
runs it on the tag.

## 2. The runtimes the release promises

| Runtime | How it is proved | Measured |
|---|---|---|
| PHP 8.5, patched | native on the build machine | 8.5.13 |
| PHP 8.6 | `docker compose -f docker/compose.yaml run --rm php86` | 8.6.0 |

`composer.json` pins `config.platform.php` to the declared floor, `8.3.0`, so the lockfile can never
resolve a dependency that needs a newer runtime than the package claims to support.

## 3. The services the fixtures and the PDF path need

| Service | Pinned as | Version in use |
|---|---|---|
| PostgreSQL (reference databases) | `postgres:18-alpine@sha256:0115267ab5a509022df9319c77be365cef335adb71556c75f60f5360ee247e71` | 18 alpine |
| Gotenberg (Chromium renderer) | `gotenberg/gotenberg:8@sha256:53073e798c8ef39ea2187e44cb67bab77894ea2509100b94c4fe3b461f7b2996` plus the declared fonts | Gotenberg 8.40.0, Chromium 156.0.8078.79 |

Both are pinned by digest because a golden artifact depends on the exact build. Changing either digest
changes the approved record, and the difference must be reviewed as a change to the report.

## 4. The engines and libraries the formats run on

| Format | Engine | Version |
|---|---|---|
| CSV, JSONL | the package itself, no dependency | — |
| XLSX, ODS (streaming) | `openspout/openspout` | 5.15.4 |
| XLSX (designed template) | `phpoffice/phpspreadsheet` | 5.12.0 |
| PDF (in-process) | `dompdf/dompdf` | 3.1.6 |
| PDF (high fidelity) | Gotenberg, driving Chromium | 8.40.0 / 156.0.8078.79 |

Every engine is optional: the package requires none of them, and an engine that is not installed is
refused with a typed failure instead of a fatal error.

## 5. The approved artifacts

| Artifact | Approved record | Rebuilt by |
|---|---|---|
| Spreadsheet cells, both formats | `tests/Fixtures/golden/spreadsheets.json` | `tools/build-golden-fixtures` |
| The two finished PDF reports | `tests/Fixtures/golden/pdfs.json` | `tools/build-golden-pdf` |
| The cover of each report, as printed | `tests/Fixtures/golden/covers/*.png` | `tools/build-cover-snapshots` |
| The institutions' logos and cover art | `tests/Fixtures/brand/*.png` | `tools/build-brand-assets` |
| The designed workbook template | `tests/Fixtures/templates/outpatient.xlsx` | `tools/build-template-fixture` |
| The two reference databases | `tests/Fixtures/{hospital,school}/{schema,seed,oracle,expected}` | `tools/fixtures-db reset` |

The reference reports are the clinic's monthly outpatient report and the school's end-of-term report,
written by `examples/pdf/export.php` from the reference databases. Their figures are compared with the
reviewed SQL oracle of each database, not with a value typed into a test.

## 6. Before tagging

- [ ] `make verify` green on the release commit
- [ ] `composer audit` and the secret scan clean
- [ ] `tools/matrix` green on both runtimes
- [ ] `tools/clean-consumer-smoke` green
- [ ] `docs/05-maintenance/01-traceability.md` covers every business requirement
- [ ] `CHANGELOG.md` names the version, the date and what changed
- [ ] the version in the tag matches the one the documentation installs, proved by check 14 on the tag

## 7. What CI runs, and where

| Workflow | When | What it proves |
|---|---|---|
| `ci.yml` | every push and pull request on `develop` and `main` | package metadata, static analysis, traceability; the whole gate chain in a container on both promised runtimes; secrets and SAST; dependency advisories; a clean consumer install |
| `workflow-audit.yml` | changes to the automation, weekly | actionlint, shellcheck, hadolint and zizmor on the automation itself |
| `codeql.yml` | every push and pull request, weekly | CodeQL on the GitHub Actions this repository runs |
| `scorecard.yml` | pushes to `develop`, weekly | the OpenSSF supply-chain checks |
| `commitlint.yml`, `semantic-pr.yml` | every pull request | each commit and the title carry a type, a scope and the ticket |
| `link-check.yml` | documentation changes, weekly | every link in the documentation resolves |
| `release.yml` | a pushed `v*.*.*` tag | the tag is on a release branch, both runtimes pass, the clean consumer installs, the changelog names the version |
| `pr-labeler.yml`, `stale.yml` | pull requests, daily | the review list stays readable |

The gate chain in CI is the repository's own tooling (`tools/matrix`, `tools/scan`,
`tools/clean-consumer-smoke`), so a green run means exactly what a green `make verify` means on a
developer's machine.
