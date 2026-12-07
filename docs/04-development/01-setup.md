# Development setup

## What you need

| Tool | Why | Checked by |
|---|---|---|
| PHP 8.5.13 or newer, with `mbstring` and `gd` | the package and the measurements | `composer validate --strict` |
| pcov | line coverage and mutation testing | `make test-coverage` |
| Composer 2 | dependencies | |
| Docker | the reference databases, the PDF renderer, the runtime matrix and every scanner | `tools/fixtures-db`, `tools/gotenberg`, `tools/matrix`, `tools/scan` |
| poppler-utils | reading finished PDFs back (`pdfinfo`, `pdftotext`, `pdfimages`, `pdffonts`, `pdftoppm`) | the render suites skip without it and say so |

## First green run

```bash
composer install
tools/fixtures-db reset        # a disposable PostgreSQL on 127.0.0.1:15437, built from this repo
tools/gotenberg up             # the pinned Chromium renderer on 127.0.0.1:13000
make verify
```

`make verify` is the whole local gate chain:

```text
validate  composer.json is strict-valid
lint      syntax, PHPStan at level max, PHPCS PSR-12, PHPMD complexity and dead code
docs      every php block in the documentation parses; the runnable ones run
traceability  every test named in the requirement map exists
golden    the approved spreadsheet cells
fixtures  the reference databases are rebuilt from schema and seed
renderer  the PDF renderer is up
golden-pdf  the approved record of both finished documents
covers    the approved cover snapshots, measured at 300 dpi
test-coverage + coverage-check   100 percent line coverage per file
mutation  100 percent mutation score, and 100 percent covered MSI
```

`make precheck` is the fast subset for an edit-run loop: validate, lint, docs, fixtures, tests.

## The services

| Service | Address | Started by | Pinned |
|---|---|---|---|
| Reference PostgreSQL | `127.0.0.1:15437` | `tools/fixtures-db up` | by digest |
| Gotenberg renderer | `127.0.0.1:13000` | `tools/gotenberg up` | by digest, with the fonts the templates declare |

Both live in the compose project `jooservices-reporter`, so they cannot collide with anything else on
the machine. Neither keeps a volume: every run starts from an empty server and the fixtures build it.

## The runtime matrix

```bash
tools/matrix php85    # suites, artifacts, coverage gate, mutation gate, audit
tools/matrix php86    # suites, artifacts, audit (pcov 1.0.12 does not build on 8.6)
```

Each builds its image when the definition changed, attaches the database and the renderer by service
name, and runs `tools/matrix-run` inside. This is the same chain CI runs, so a green matrix here
means a green matrix there.

## The git hooks

```bash
make hooks
```

It installs three: `composer lint` and the documentation check before a commit, the requirement map
and the suites before a push, and the project's commit message rule — `type(scope): Subject
(JRPT-123)`, the same one CI enforces, so a message is rejected on this machine instead of after the
push.

## The scanners

```bash
tools/scan            # all of them
tools/scan secrets    # gitleaks, tree and history
tools/scan sast       # Semgrep, the PHP ruleset
tools/scan osv        # OSV, against composer.lock
tools/scan actions    # actionlint and zizmor
tools/scan shell      # shellcheck
tools/scan docker     # hadolint
```

Every scanner runs from an image pinned by digest or tag, as the invoking user, with a writable
`HOME`. The same commands run in CI, so a finding is reproducible locally.

## Regenerating what is approved

```bash
tools/build-brand-assets       # the institutions' artwork
tools/build-template-fixture   # the designed workbook
tools/build-golden-fixtures    # the approved spreadsheet cells
tools/build-golden-pdf         # the approved record of both finished documents
tools/build-cover-snapshots    # the approved cover images
```

Each takes `check` as an argument to compare instead of replace. A regenerated artifact is a change a
reader would see: review it like code.
