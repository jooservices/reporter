.PHONY: precheck verify validate lint test test-coverage coverage-check mutation traceability smoke fixtures golden golden-pdf covers renderer scan docs bench hooks

precheck: validate lint docs fixtures test

verify: validate lint docs traceability golden fixtures renderer golden-pdf covers test-coverage coverage-check mutation

validate:
	composer validate --strict

lint:
	composer lint

test:
	vendor/bin/phpunit --no-coverage

test-coverage:
	php -d pcov.enabled=1 vendor/bin/phpunit --coverage-cobertura build/cobertura.xml

coverage-check:
	php tools/check-coverage.php build/cobertura.xml 100

# Mutation testing replaces a branch-coverage gate: Xdebug counts an exception edge for every
# function call, so no suite can reach 100 percent branch coverage. See collab/claude/plan-reporter.md.
mutation:
	php -d memory_limit=2G vendor/bin/infection --threads=max --no-progress --no-interaction --initial-tests-php-options="-d pcov.enabled=1"

traceability:
	tools/check-traceability

# Every PHP block in the documentation must parse, and a block marked "// runnable" must run.
docs:
	php tools/check-docs.php

# Fails when an export would change what an independent reader sees.
golden:
	tools/build-golden-fixtures check

smoke:
	tools/clean-consumer-smoke

# Fails when the finished PDF reports no longer look the way they were approved. It renders through
# Chromium, so it runs after the renderer is up and the databases are seeded.
golden-pdf:
	tools/build-golden-pdf check

# Fails when a cover no longer looks the way it was approved, measured on the rasterized page.
covers:
	tools/build-cover-snapshots check

# Rebuilds the two reference databases from the repository before the suites that measure them.
fixtures:
	tools/fixtures-db reset

# Starts the PDF renderer the high-fidelity path uses, with the fonts the templates declare.
renderer:
	tools/gotenberg up

# The streaming path, measured. The times are printed; what is asserted is that memory does not
# grow with the row count, at two sizes an order of magnitude apart.
bench:
	vendor/bin/phpbench run bench --progress=none --report=aggregate

# Installs the git hooks: lint and the documentation check before a commit, the requirement map and
# the suites before a push, and the project's commit message rule.
hooks:
	vendor/bin/captainhook install --only-enabled --force --skip-existing

# The security and workflow scanners, each in its own pinned container: the same run locally and in
# CI. Needs the network the first time, to pull the images and the Semgrep ruleset.
scan:
	tools/scan
