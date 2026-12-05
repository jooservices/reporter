.PHONY: precheck verify validate lint test test-coverage coverage-check

precheck: validate lint test

verify: validate lint test-coverage coverage-check

validate:
	composer validate --strict

lint:
	composer lint

test:
	vendor/bin/phpunit --no-coverage

test-coverage:
	XDEBUG_MODE=coverage php -d memory_limit=2G vendor/bin/phpunit --coverage-cobertura build/cobertura.xml

coverage-check:
	php tools/check-coverage.php build/cobertura.xml 100
