SHELL := /bin/bash

.PHONY: cs stan cstan test qa

# PHP-CS-Fixer warns when the PHP version is newer than the minimum version in composer.json.
# It has no option to turn off this warning, thus this filter removes it from stderr.
CS_WARNING_FILTER := sed -e '/You are running PHP CS Fixer on PHP/d' -e '/If you need help while solving warnings/{N;d;}'

# Fix the coding standards
cs:
	@vendor/bin/php-cs-fixer fix $$([ -t 1 ] && echo --ansi) 2> >($(CS_WARNING_FILTER) >&2)

# Run the static analysis
stan:
	vendor/bin/phpstan analyse --no-progress

# Fix the coding standards, then run the static analysis
cstan: cs stan

# Run the tests
test:
	vendor/bin/phpunit

# Run all checks
qa: cstan test
