<---database---->: ## -----------------------------------------------------------------------
# One-off `run`, not `exec` — but a server database (delivered: PostgreSQL) must
# run, see `make start`; only SQLite works without the stack.
# Runs the package SQL from vendor, then .jardis/.migrations of the connection's
# dialect, each file exactly once. A changed draft schema is set up again if no table has a row.
db-migrate: ## Run every migration that has not run yet (package SQL, then .jardis/.migrations); the data stays, safe to run again
	$(DOCKER_COMPOSE) run --rm --no-deps phpcli php /app/bin/console db:migrate
.PHONY: db-migrate

# SCHEMA is a command-line variable, so make exports it to the recipe shell;
# the recipe only ever reads it as "$${SCHEMA:-}" (double-quoted; the default keeps `bash -u` quiet when SCHEMA is unset), never splices
# the make expansion into the command line.
db-import: ## The same as db-migrate; SCHEMA=<path relative to the project root> runs one SQL file only
	$(DOCKER_COMPOSE) run --rm --no-deps -e SCHEMA phpcli php /app/bin/console db:import "$${SCHEMA:-}"
.PHONY: db-import

# Reset = drop every table and view of the project's own database, then exactly
# `db-migrate`. Deletes ALL DATA, no confirmation here: the caller decides.
db-reset: ## Delete ALL DATA (drop every table and view), then set the database up again like db-migrate; refused with APP_ENV=prod
	$(DOCKER_COMPOSE) run --rm --no-deps phpcli php /app/bin/console db:reset
.PHONY: db-reset

# Gives every record of a protected table that holds no access entry yet its
# entry (the generated src/Api/*/backfill.php). Same one-off `run` form as
# db-import. Safe to repeat: a second pass writes nothing.
access-backfill: ## Give every record without an access entry its entry (generated backfill.php); safe to run again
	$(DOCKER_COMPOSE) run --rm --no-deps phpcli php /app/bin/console access:backfill
.PHONY: access-backfill
