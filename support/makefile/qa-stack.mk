# Otherwise identical to the module in devops/provisioning and
# devops/orchestration. Deviations:
# - the integration-test help text named tests/fixtures/<provider>/, which does
#   not exist here — and a template passes every wrong line on to the projects
#   derived from it. It names `make start`, which brings up the services this
#   project selects in COMPOSE_PROFILES; start-full always adds PostgreSQL and Redis.
# - `make qa` runs all checks in one go, with a frontend/ its checks too.
# - phpunit and integration-test take FILTER=, and a run without a single test
#   fails (--fail-on-empty-test-suite covers a filter without a match, too).
# - phpcs keeps its results in var/phpcs.cache and runs without Xdebug.
#
# FILTER is a command-line variable, so make exports it to the recipe shell; the
# recipe only ever reads it as a quoted shell variable, never splices the make
# expansion into the command line.
<---qa tools----->: ## -----------------------------------------------------------------------
# Every step is its own recipe line, so make stops at the first failure. FILTER
# is emptied on purpose: a filtered run must never pass as the whole QA. The
# stack counts as up when every service of the active profiles runs. The shell
# block checks its exit codes itself: GNU make 3.81 (macOS) ignores .SHELLFLAGS.
qa: ## Run all checks (phpcs, phpstan, phpunit, frontend-check, and integration-test if there are any, which needs make start)
	@$(MAKE) --no-print-directory phpcs
	@$(MAKE) --no-print-directory phpstan
	@$(MAKE) --no-print-directory phpunit FILTER=
	@$(MAKE) --no-print-directory frontend-check
	@if [ -z "$$(find tests/Integration -name '*Test.php')" ]; then \
		echo "No integration tests in tests/Integration, integration-test skipped."; \
		exit 0; \
	fi; \
	needed="$$($(DOCKER_COMPOSE) config --services)" || exit 1; \
	running="$$($(DOCKER_COMPOSE) ps --services --status running)" || exit 1; \
	for service in $$needed; do \
		if ! grep -qx "$$service" <<< "$$running"; then \
			echo "The integration tests need the running stack, but the service $$service is down. Start it with: make start" >&2; \
			exit 1; \
		fi; \
	done; \
	$(MAKE) --no-print-directory integration-test FILTER=
.PHONY: qa

# Runs on the host, not in a container: the PHP images carry no Node. What the
# script `check` has to cover is in FRONTEND.md section 5. An empty script
# counts as missing, because npm runs it as a success.
frontend-check: ## Run the script check of frontend/package.json (types, tests, build; needs Node on this machine; skipped without the file)
	@if [ ! -f frontend/package.json ]; then \
		echo "No frontend/package.json, frontend-check skipped."; \
		exit 0; \
	fi; \
	if ! command -v npm >/dev/null; then \
		echo "The frontend check needs npm, but it is not in the PATH. Install Node.js on this machine: https://nodejs.org" >&2; \
		exit 1; \
	fi; \
	cd frontend || exit 1; \
	script="$$(npm pkg get scripts.check)" || exit 1; \
	if [ -z "$$script" ] || [ "$$script" = '{}' ]; then \
		echo "frontend/package.json has no script \"check\". Add one that runs types, tests and build, see FRONTEND.md section 5." >&2; \
		exit 1; \
	fi; \
	if [ ! -d node_modules ]; then \
		npm ci || exit 1; \
	fi; \
	npm run check
.PHONY: frontend-check

phpunit: ## Run unit tests (FILTER=<pattern> runs only the matching ones)
	$(DOCKER_COMPOSE) run --rm phpcli vendor/bin/phpunit --bootstrap ./tests/bootstrap.php /app/tests/Unit --fail-on-empty-test-suite $${FILTER:+--filter="$$FILTER"}
.PHONY: phpunit

phpunit-reports: ## Run unit tests with reports
	$(DOCKER_COMPOSE) run --rm -e PCOV_ENABLED=1 phpcli vendor/bin/phpunit --bootstrap ./tests/bootstrap.php /app/tests/Unit --coverage-clover tests/reports/clover.xml --coverage-xml tests/reports/coverage-xml
.PHONY: phpunit-reports

phpunit-coverage: ## Run unit tests with coverage text
	$(DOCKER_COMPOSE) run --rm -e PCOV_ENABLED=1 phpcli vendor/bin/phpunit --bootstrap ./tests/bootstrap.php /app/tests/Unit --coverage-text
.PHONY: phpunit-coverage

phpunit-coverage-html: ## Run unit tests with HTML coverage
	$(DOCKER_COMPOSE) run --rm -e PCOV_ENABLED=1 phpcli vendor/bin/phpunit --bootstrap ./tests/bootstrap.php /app/tests/Unit --coverage-html tests/reports/coverage-html
.PHONY: phpunit-coverage-html

integration-test: ## Run integration tests (requires a running stack, see make start; FILTER=<pattern> runs only the matching ones)
	$(DOCKER_COMPOSE) run --rm phpcli vendor/bin/phpunit --bootstrap ./tests/bootstrap.php /app/tests/Integration --fail-on-empty-test-suite $${FILTER:+--filter="$$FILTER"}
.PHONY: integration-test

# No path argument here — it would override the paths from phpstan.neon,
# which is where they are maintained.
phpstan: ## Run PHPStan analysis
	$(DOCKER_COMPOSE) run --rm --no-deps phpcli vendor/bin/phpstan analyse -c phpstan.neon
.PHONY: phpstan

# public/ as well as src/: the front controller is shipped code. bin/console
# stays out — phpcs filters by file extension and silently skips a file
# without one. PHPStan does cover it.
# The cache lies in the project because the container is thrown away; a changed
# file or phpcs.xml invalidates it. Xdebug off nearly halves a run without it
# (PHPStan switches Xdebug off by itself).
phpcs: ## Run coding standards
	$(DOCKER_COMPOSE) run --rm --no-deps -e XDEBUG_MODE=off phpcli vendor/bin/phpcs --cache=/app/var/phpcs.cache /app/src /app/public
.PHONY: phpcs

# Same paths as phpcs. Fixes what phpcs reports and can repair automatically;
# run it before committing, then re-run phpcs for the rest.
phpcbf: ## Fix coding standards automatically
	$(DOCKER_COMPOSE) run --rm --no-deps phpcli vendor/bin/phpcbf /app/src /app/public
.PHONY: phpcbf
