.PHONY: precheck verify validate lint test test-coverage coverage-check mutation traceability smoke

precheck: validate lint test

verify: validate lint traceability test-coverage coverage-check mutation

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

smoke:
	tools/clean-consumer-smoke
