# jardis-app-template

A Docker-based project template for Jardis domains. Clone it, point the Jardis
Builder at `src/`, and the generated code has a runtime around it: nginx plus
php-fpm, a CLI container for workers and tooling, and opt-in services for
database (MariaDB or PostgreSQL), cache, message broker, event stream, mail
and a supervised worker.

It builds no images. The PHP runtimes come from
[`php-image-builder`](https://github.com/jardisOps/php-image-builder) via Docker Hub — this template is
their first consumer on the fpm side.

## Requirements

Docker with compose. The PHP runtimes are pulled from Docker Hub
(`headgent/phpcli` / `headgent/phpfpm`, published since 2026-07-26); no local
image build is needed. The floating `:8.3` tag moves with the monthly
republish — real projects pin the immutable `:8.3-<date>` twin in `.env`.
A project with a `frontend/` also needs Node on the machine, for `make qa`.

## Getting started

```sh
make install     # composer install in the phpcli container
make start       # web, app, PostgreSQL, Mailpit, event worker — http://localhost:8080
make db-migrate  # creates the tables; needs the running stack
make console ARGS=kernel   # which services the kernel resolved
make stop
```

The first `make` call creates `.env` from the versioned `.env.example` — the
Makefile remakes the missing include and restarts itself, so there is no
bootstrap step to forget. The copy gets one value of its own: a fresh random
`AUTH_TOKEN_KEY` (needs `openssl` on the host), the key that signs the access
tokens. `.env` is yours from then on; it is gitignored. In production, set
`AUTH_TOKEN_KEY` to a fixed value; several instances need the same one.

If port 8080 is taken, change `HTTP_PORT` in `.env`. There is no second file
to look in: **one file, no overlays** — no `.env.local`, no `.env.{APP_ENV}`.
The kernel's DotEnv would load such a file on top of `.env`, `make` and
`docker compose` would not; the guardrail (pre-commit hook and CI) therefore
rejects it.
In PHPStorm, point the run configuration's EnvFile at `<root>/.env`.

The delivered state runs without configuration on three containers beside web and
app: PostgreSQL, which also carries the queue and the cache (no Redis, no
RabbitMQ), Mailpit, which catches every mail (UI on `MAILPIT_UI_PORT`,
http://localhost:8025), and the event worker, which waits until the domain has
an event and the tables exist (see "Event worker").

Booting is lazy (kernel 2.7, dbconnection 1.4): the kernel opens no connection
while it is built, so the app starts before the tables exist. Until
`make db-migrate` has run, the cache table misses without an error; publishing
an event or reading a table fails.

Without a container: empty `COMPOSE_PROFILES`, activate the SQLite pair of the
`database` block instead of the PostgreSQL lines (the file `var/app.sqlite` is
created by the first database access) and comment out the `mail` block. The Jardis
kernel treats every adapter as optional: an unset ENV means the kernel carries
`null` for that service instead of failing.

## Opt-in services

Every service beyond web + app is a compose profile, selected through **one
line** in the root `.env` — no YAML editing, and the line is machine-writable
for tools that configure the stack:

```sh
COMPOSE_PROFILES=db-mariadb,cache,mail
```

| Profile | Service | Reachable inside the network |
|---|---|---|
| `db-mariadb` | MariaDB | `db:3306` — alias, pick one engine |
| `db-postgres` | PostgreSQL | `db:5432` — alias, pick one engine |
| `cache` | Redis | `cache:6379` |
| `rabbitmq` | RabbitMQ + management UI | `rabbitmq:5672`, UI on `:15672` |
| `kafka` | Kafka (single-node KRaft) | `kafka:9092` |
| `mail` | Mailpit (SMTP catcher) | `mail:1025`, UI on `:8025` |
| `worker` | supervised `bin/console` | no port; runs `WORKER_COMMAND` (`events:consume`: see "Event worker") |

`make start` picks the profiles up automatically. After taking a profile out,
use `make restart`: `make start` leaves the container of that profile running.
A `WORKER_COMMAND` of your own has to keep running: one that ends is started
again and again, and `make start` may report the worker as unhealthy.

The application side is
switched on separately, in the same `.env` — one block per kernel adapter
(`database`, `redis`, `cache`, `logger`, `http`, `mail`, `messaging`), each
carrying commented, ready-to-uncomment values that point at the service names
above. The `messaging` block picks exactly one transport (`kafka`,
`rabbitmq`, `redis` or `database`) for the kernel's `messaging()` accessor —
its `redis` transport reuses the `redis` block's connection values (one
stack, one Redis). `database` is the simplest queue there is: it reuses the
project's own DB_* connection, no container and no compose profile — see
"Database queue schema" below. Queue and cache together on PostgreSQL, with no
Redis: "PostgreSQL without Redis" below.

The classic shortcut still works:

```sh
make start-full  # db (PostgreSQL), cache (Redis) and mail (Mailpit)
```

Before a release of the template itself, `make profiles-check` probes every
opt-in profile once — start, wait until healthy, remove — sequentially,
because the two db profiles share the network alias `db`. The worker probe
starts the real `WORKER_COMMAND` and therefore needs a prior `make install`;
`make worker-check` fails when the worker does not run or was restarted.

### Schema einspielen

Table creation is not done by the kernel (Säule 1) — one command brings the
database up to date over the project's own DB connection (`DB_*` from `.env`, no
DB client binary needed). The database itself must exist already, a server
database must be running (`make start`):

```sh
make db-migrate
```

It runs every migration that has not run yet, each exactly once, and keeps the
rows. A second run does nothing. `jardissupport/migration` does the work, in this
order:

1. the SQL of every installed Jardis package, read from `vendor`
   (`resources/sql/<driver>.sql`, then `resources/migrations/<driver>/`), e.g.
   `auth_tokens` of `jardissupport/auth` and `acl_entries` (the per-record access
   entries) of `jardissupport/acl`;
2. the migrations of the application, `.jardis/.migrations/<dialect>/`, which the
   Builder's `build` writes (`mysql` also serves MariaDB, `postgres`, `sqlite`).

What has run stands in the table `jardis_migration`. An existing database that has
all tables of `0001_schema.sql` is adopted without running it. Any failure exits
with code 1 and a `db:migrate: …` message.

| Command | What it does |
|---|---|
| `make db-migrate` | run what has not run yet, the data stays; creates the tables a draft gained, and the empty tables of a changed draft again |
| `make db-import` | the same, under the name deployments call |
| `make db-import SCHEMA=<file>` | run one SQL file, without recording it |
| `make db-reset` | delete ALL DATA, then `db-migrate` |

**While the schema is a draft**, every change of the model rewrites
`0001_schema.sql`. If a database already ran it and the draft only gained tables,
`db-migrate` and `db-import` create these and the data stays. After any other change they
drop the tables and create them again when no table has a row. Any row stops them then,
also an event in the queue (processed ones count too) or a row in a table the new draft no
longer has; the message names these tables and `make db-reset`. Only the version table and
`cache` do not count. Once the schema is fixed in the Builder, each change becomes a new file and the
data stays.

**In production:**

- Ship `.jardis/.migrations` with the application (image or server). It lies outside
  `src/`; without it the command stops.
- With `APP_ENV=prod` a draft schema and `db-reset` are refused. The process environment
  counts first, then `.env`, whose default is `dev`. A deployment without jardis-ops has
  to set `APP_ENV=prod` itself.
- MySQL and MariaDB commit every schema change at once, there is no rollback: a failed
  file stays half done, the next run continues at the failed statement. PostgreSQL and
  SQLite undo the whole file. Details: README of `jardissupport/migration`.

`SCHEMA` is relative to the project root and must stay inside it. The first failing
statement stops the import; the script itself must be safe to repeat
(`CREATE … IF NOT EXISTS`). A `Schema.<dialect>.sql` that does not match the
connection's driver is refused. The Builder's `Schema.mysql.sql` and
`Schema.mariadb.sql` create the database they name and switch to it
(`CREATE DATABASE IF NOT EXISTS` + `USE`).

Via MCP: `run_make_target {target: "db-migrate"}` (10-minute limit). Underneath are
`bin/console db:migrate` and `bin/console db:import [file]`.

### Datenbank zurücksetzen

```sh
make db-reset
```

**Deletes ALL DATA, without a confirmation prompt — the caller decides.** With
`APP_ENV=prod` it refuses. It drops every table and view of the project's own database
(SQLite: the database file, MySQL/MariaDB: `DB_DATABASE`, PostgreSQL: the current schema;
nothing outside it) and then runs `db-migrate`, so the result is the empty schema state.
Foreign keys do not get in the way: SQLite `PRAGMA foreign_keys` and MySQL
`FOREIGN_KEY_CHECKS` are switched off around the drops and restored to their previous
value; PostgreSQL drops without `CASCADE` in one transaction (views first, then all tables
in one statement) and rolls back if an object outside the current schema depends on them.
Before the first drop every migration file is read and checked; if one is missing or
broken, nothing is dropped. The line `dropped <n> table(s), <m> view(s)` precedes the
migration lines; the first failure exits with code 1 and a `db:reset: …` (or
`db:migrate: …`) message. Underneath it is `bin/console db:reset` (no argument); via MCP:
`run_make_target {target: "db-reset"}`.

#### Database queue schema

`MESSAGING_TRANSPORT=database` needs the event tables in place first — the
kernel wires publisher and consumer, it does not create schema. With
`jardisadapter/messaging` installed, `make db-migrate` creates them: the package
ships `resources/sql/{mysql,pgsql,sqlite}.sql` (tables `domain_events` and
`domain_event_subscriptions`, same columns and indexes in all three), and
`db:migrate` runs the file named after `DB_DRIVER` from `vendor` like the SQL of
every other Jardis package (see "Schema einspielen"). The template keeps no copy
of it.

`domain_event_subscriptions` (fan-out / consumer groups) is only used once you
pass a `group` option to `messaging()->consume()`; it is created with the rest.

## PostgreSQL without Redis

Queue and cache run on one PostgreSQL, no Redis container. This is the delivered
state; a project that was set up otherwise gets there in three steps:

1. Profile: `COMPOSE_PROFILES=db-postgres` (host `db`, port 5432).
2. `.env`: activate the PostgreSQL lines of the `database` block instead of the
   active ones and the two other switch points:

   ```sh
   DB_DRIVER=pgsql
   DB_HOST=db
   DB_PORT=5432
   CACHE_LAYERS=memory,db        # or apcu,db
   MESSAGING_TRANSPORT=database
   ```

3. `make db-migrate` creates the tables from the package files
   `vendor/jardisadapter/cache/resources/sql/pgsql.sql` and
   `vendor/jardisadapter/messaging/resources/sql/pgsql.sql`: `cache`,
   `domain_events`, `domain_event_subscriptions`. A second run is harmless.

What to know when you run it:

- **PostgreSQL 17 or newer** is the version this template supports for the
  queue and cache on PostgreSQL (`POSTGRES_VERSION` in `.env.example` is 18).
- **Waking.** On PostgreSQL the publisher notifies the consumers of the topic
  (`NOTIFY`) when it stores an event, so a waiting worker starts at once;
  `MESSAGING_DB_POLLING_INTERVAL_MS` stays the upper bound.
- **One transaction per event.** The kernel builds the database consumer with
  `handlerInTransaction: true` (no ENV key): each event runs in one worker
  transaction, the handler in a savepoint, its writes and the marking of the
  event commit together. Inside the handler a transaction is therefore open: a
  handler that calls `beginTransaction()` itself fails ("There is already an
  active transaction"). Use `RunInTransaction` (`jardissupport/repository`),
  which takes a savepoint when a transaction is open.
- **`idle_in_transaction_session_timeout`.** The worker transaction stays open
  while the handler runs. For a handler that may hang outside the database
  (a remote call, say), set `idle_in_transaction_session_timeout` (PostgreSQL)
  on the connection of the worker.
- **The `cache` table is `UNLOGGED`:** no write-ahead log, so after a server
  crash it is empty (a cache can be rebuilt) and it is not replicated to
  standby servers.
- **Expired cache rows are not removed by themselves** — `get()`/`has()` only
  remove the row they hit, and `jardisadapter/cache` schedules nothing.
  `bin/console cache:clean` calls `cleanExpired()` on every database layer of
  the kernel cache; run it from cron, e.g.

  ```sh
  */15 * * * *  cd /path/to/project && make console ARGS=cache:clean
  ```

  Exit code `0`: every database layer cleaned. `1`: a layer reported a
  failure (table missing or statement refused). `2`: setup error — no cache,
  or `CACHE_LAYERS` without a `db` layer. Other layers (memory, apcu, redis)
  expire by themselves and are not touched.

## Where things live

| Path | What |
|---|---|
| `public/index.php` | front controller — hand-written, never generated; owns the HTTP boundary only |
| `src/App/BuildHttpApp.php` | builds the application once (kernel, versions, middleware, route mount, session revocation) — shared by `public/index.php` and `bin/console system` |
| `bin/console` | CLI entry point for workers, cron, one-off commands; `system` runs one door call as the system user, `events:consume` is the event worker |
| `src/` | the Builder's OutputDir. `src/App/bootstrap.php` and one folder per domain |
| `frontend/` | the frontend, if the project has one — not shipped; its script `check` is part of `make qa`, see [`FRONTEND.md`](FRONTEND.md) |
| `docs/knowledge/` | why something was decided in this project: `INDEX.md`, then one page per bounded context; every topic adds its decision and reason |
| `support/` | build tooling: compose file, Makefile modules, nginx template |
| `.env.example` | the delivered original — versioned, trivial defaults |
| `.env` | **the** configuration: stack, nginx and application, one block each. Yours, gitignored, created from `.env.example` by `make` |

The rule behind it: every configuration value of this project lives exactly
once, in the project root, in one file — the place every tool already looks
(`docker compose`, `make`, the kernel's DotEnv, your IDE). There is no
separate runtime configuration directory any more, and no overlay file.

### Which values reach a container

The kernel reads `.env` itself, from the mounted project. Only the keys listed
under `environment:` in `support/docker-compose.yml` arrive as process
environment; for the PHP containers (`app`, `phpcli`, `worker`) these are
`APP_ENV`, `PHP_*`, `APCU_SHM_SIZE`, `OPCACHE_*`, `XDEBUG_*` and `PCOV_ENABLED`.

The process environment wins over the file, but only for a key that arrives in
the container **and** has an active line in `.env` (an empty one is enough).
To inject any other value from the host or a CI (`DB_PASSWORD`,
`AUTH_TOKEN_KEY`, `MAIL_PASSWORD`, ...), add it to `environment:` of the PHP
containers that need it. `APP_SECRET_KEY` needs that line too, but never stands
in `.env`.

A deployed image has no `.env`: there the process environment is the whole
configuration, and every service whose keys are set is available.

`APP_ENV` picks a profile of the images, but `.env` sets `PHP_DISPLAY_ERRORS`,
`PHP_ERROR_REPORTING`, `OPCACHE_*` and `XDEBUG_MODE` one by one, and these win.
Change them too for production-like behaviour.

### Name of the stack and its data

`COMPOSE_PROJECT_NAME` names containers, network and volumes; Jardis gives every
project it sets up its own. Do not change it once there is data: the services
would start with new, empty volumes. Two folders with the same value share one
stack.

| Command | What is deleted |
|---|---|
| `make stop` | containers, with them the contents of Redis and Mailpit |
| `make clean` | containers and volumes: MariaDB, PostgreSQL, RabbitMQ, Kafka |
| `make remove` | the same and the images |
| `make db-reset` | every table and view, see "Datenbank zurücksetzen" |

None of them asks. `make clean` and `make remove` stop only the containers of
the current profiles; run `make stop` before. The SQLite file `var/app.sqlite`
survives both, so do not empty `var/` as a whole.

## Where the ENV keys come from

**The reader names the key, the template mirrors it.** No key name is
invented here — each one belongs to the code that reads it, and renaming it
locally would only detach the two:

| Block | Named by |
|---|---|
| `stack` | this template — `support/docker-compose.yml` and the `Makefile` |
| `nginx` | `devops/php-image-builder`, `src/shared/nginx/nginx-defaults.env` |
| `app`, `database`, `redis`, `cache`, `logger`, `http`, `mail`, `messaging` | `jardis/core/kernel`, `docs/.env.example` — the keys its Bootstrap handlers read |

The `PHP_*`/`OPCACHE_*`/`XDEBUG_*`/`APCU_SHM_SIZE`/`PCOV_ENABLED`/`APP_ENV`
keys in the `stack` and `app` blocks are named by the image entrypoint
(`php-image-builder`, `src/shared/entrypoint/lib-phpini.sh`).

`.env.example` is a copy of those key sets with this template's own delivery
state (PostgreSQL, queue and cache on it, Mailpit; everything else commented
out) and its own default
values — never a second, independently maintained list.

`bin/sync-env-from-kernel.sh --check` compares, **block by block**, against
`$JARDIS_KERNEL_DIR/docs/.env.example` (default: the sibling
`jardis/core/kernel` checkout) and exits `0` on parity, `1` if a Kernel key
is missing here or sits in the wrong block, `2` if the Kernel checkout isn't
found. The template's own `stack` and `nginx` blocks are skipped.

A key this template adds to a kernel block on purpose (e.g.
`DB_ROOT_PASSWORD`, which only docker compose reads) carries a **marker**: a
comment line starting with `# Template:` directly above the key — further
comment lines may sit between, a blank line ends the run. Marked extras are
known and stay silent; an unmarked extra is reported as
`ENV-PARITY.extra` (exit stays 0), so a key that arrived by accident still
shows up. `--print-missing` prints any gap as
ready-to-paste commented lines. `make env-parity-check` runs `--check`.

There is no write mode: which block a missing key belongs to is semantic
(a service is switched on as a unit), and only a human — or the Builder's own
generator — can place it correctly.

## Secrets

Credentials never go into the versioned `.env.example` in plaintext. Run
`make generate-key-file` once (creates `support/secret.key`, gitignored),
then `make encrypt VALUE="..."` and put the printed ciphertext into `.env`,
e.g. `MAIL_PASSWORD=secret(...)`. The key file is the only real secret: in
production it is mounted (volume or K8s secret) at the same path, or the key
comes from `APP_SECRET_KEY` in the process environment of the container (see
"Which values reach a container"). The kernel resolves
`secret(...)` values during bootstrap — application code only ever sees
plaintext.

**One limit:** only keys the *kernel* reads may
carry `secret(...)`. A key that `docker compose` consumes (every `${KEY}` in
`support/docker-compose.yml` — `DB_USER`, `DB_PASSWORD`, `RABBITMQ_*`, the
`NGINX_*` set, …) must stay plaintext: compose has no decryption step and
would hand the ciphertext to the container verbatim. The guardrail checks this in
`.env.example` only, never in `.env`. Keep the trivial dev default in
`.env.example` and put the real value into `.env`. A `DB_PASSWORD` set only in
the process environment reaches the database container, but not PHP, which goes
on reading `.env`: add it to `environment:` of the PHP containers as well.

## Ownership

The project-root/`.env`/`src` layout is a Jardis-wide convention — this
template's part of it is which paths Jardis writes once and which stay
yours from the start:

| Path | Owned by |
|---|---|
| `.env` | you, from the first `make` on; the Jardis tools write it too (services, settings, `AUTH_TOKEN_KEY`) |
| `.env.example` | here the template: the base that fits the PHP images. When Jardis sets up a project, it writes its own, with the project's `COMPOSE_PROJECT_NAME`; from then on it is yours. When Jardis starts, it adds keys missing in `.env` and leaves every existing line as it is |
| `src/{Domain}/{BC}/Model/` | the Builder, hermetic — overwritten on every build |
| `src/App/bootstrap.php` | the Builder writes it **once** (`ForceOverwrite:false`); yours from that point on |
| `public/index.php`, `bin/console`, `src/App/BuildHttpApp.php` | you — never generated |

Where hand code goes inside the generated tree: skill `generated-code-extend`,
section 10. Template tag and commit of the project: `.jardis/template.json`.

## Wiring in a generated domain

1. Set the Builder's OutputDir to this project's `src/`.
2. Build. The Builder writes `src/App/bootstrap.php` **once** and never
   overwrites it — from then on the file is yours.
3. That file calls `BuildDomainKernelFromEnv` with the project root, the
   same way `public/index.php`/`bin/console` do — the packer reads the one
   `.env` there, so no path needs adjusting relative to where the generated
   file lives.
4. Routes need no wiring: every build also writes
   `src/Api/{Domain}/{openapi.yaml,routes.php}`, and `src/App/BuildHttpApp.php`
   mounts each `routes.php` automatically with the matching facade from the
   `bootstrap.php` array (positional call `($routes, $facade, '', $revoke, $kernel)`:
   `$revoke` is the session revocation of the kernel's `auth()`, `null` without
   it; a `routes.php` whose routes end a session refuses to mount without it). Hand-written routes still go next to that loop.
   The same loop-style mount collects `src/Api/*/versions.php` for the
   [versioned front door](#versioned-front-door).
5. For typed frontend access to the emitted `openapi.yaml` contract, follow
   the recipe in [`FRONTEND.md`](FRONTEND.md).

The runtime packages generated code imports (`jardissupport/data`, `dbquery`,
`repository`, `validation`, `workflow`, `response`, `scheduling`,
`classversion`, `factory`) ship preinstalled as direct requirements (none
relies on another package pulling it in) — a fresh build runs without any
`composer require`. So do the packages of the
[session door](#sessions) (`jardiscore/app` with `RequireSession`,
`jardissupport/contracts`, `jardissupport/auth`) and the three adapters it
and the generated front door lean on: `jardisadapter/dbconnection` (the
`DbConnectionInterface` that `DbTokenStore` needs), `jardisadapter/http` and
`jardisadapter/filesystem`. They stay inert until configured — the kernel
still degrades an unconfigured adapter to `null`.

`jardissupport/acl` (the per-record access entries that a Builder-generated
record protection reads and writes; table `acl_entries`, created by
`make db-migrate` from the package SQL) is preinstalled the same way and comes
from Packagist like every other package. An existing `acl_entries` does not switch to
the index of a newer `acl` by itself (the package SQL only creates what is
missing); how to replace the old index is described under "The Table" in the
README of `jardissupport/acl`.

`jardissupport/audit` (the audit log that a Builder-generated aggregate with the
audit switch writes and reads; table `audit_entries`, created by `make db-migrate`
from the package SQL) is preinstalled the same way. Without an audited aggregate
the table stays empty.

`jardisadapter/messaging` (the queue behind `messaging()`, and the loop of the
event worker) and `jardisadapter/cache` (the layers behind `cache()`) are
preinstalled too, and so is `jardisadapter/mailer`, which sends to Mailpit in the
delivered state. The other `jardisadapter/*` packages (`eventdispatcher`,
`logger`) are optional and NOT preinstalled, matching
"every adapter degrades to `null` when unconfigured" above. When a stack selection
needs one, install it in the phpcli container — works even with the stack
stopped:

```sh
make composer-require PACKAGE=jardisadapter/logger
make composer-require PACKAGE=jardisadapter/eventdispatcher VERSION=^1.0
```

`PACKAGE` is required (the target fails fast without it); `VERSION` is an
optional Composer constraint. This is the same target the Jardis Builder
uses when a stack selection references an adapter not yet in
`composer.json`.

Autoloading needs no maintenance: generated domains carry top-level namespaces
(`namespace Sales;`), and `composer.json` maps `""` to `src/`. One project is one
domain; a second domain is a project of its own.

Composer warns that an empty PSR-4 prefix costs performance, and that is
correct. It is accepted here on purpose: a template cannot know the domain
names in advance, and a freshly generated class has to load without anyone
remembering to dump the autoloader. For deployment, `composer install
--optimize-autoloader` turns it into a classmap and the cost disappears.

## Versioned front door

A domain can serve more than one class version at its front door. Which
versions exist is declared where the domain is modelled — the `versions` list
in the domain manifest — never in this project.

- **Header:** a client selects a version with `X-Jardis-Version: v2`. Without
  the header the request is served by the baseline (the generated classes
  themselves).
- **`src/Api/{Domain}/versions.php`:** the Builder writes it on every build
  next to `routes.php` and returns the declared list, e.g. `return ['v2'];`
  (an empty list is valid). It is generated — do not edit it.
- **Wiring:** `src/App/BuildHttpApp.php` collects every `src/Api/*/versions.php`, unites
  the lists (unique, stable order) and passes them to `jardiscore/app` as
  `AppConfig(knownVersions: …)`. The package reads and checks the header and
  exposes the result to handlers as the request attribute `jardisVersion`
  (`''` = baseline). Before the first build no file exists: the list is empty
  and the app runs unchanged.
- **Unknown version:** a value that is not in the list, an empty value or a
  repeated header is answered with `400` (validation form, field
  `X-Jardis-Version`, `messageKey` `request.versionUnknown`) before any
  middleware or handler runs. 404/405 are unaffected.
- **Broken file:** a `versions.php` that does not return a list of strings is a
  startup error — the bootstrap boundary answers `500` without details and
  logs the file name.

## Sessions

The token session is a project setting, not code you write: the Builder
generates the middleware pipeline and `src/App/BuildHttpApp.php` mounts it. The parts,
all from Jardis packages (nothing is built here):

| Part | Package |
|---|---|
| `RequireSession` PSR-15 middleware (401 envelope, request attributes) | `jardiscore/app` |
| `SignedTokenAuthenticator`, `SessionManager`, `DbTokenStore`, `Credential` | `jardissupport/auth` |
| `DbConnectionInterface` for the store | `jardisadapter/dbconnection` |
| `RequestAttribute::SUBJECT` / `::SUBJECT_ID` / `::TENANT` / `::SESSION` | `jardissupport/contracts` |

**1. Create the token table** (package SQL, runs with every other migration):

```sh
make db-migrate
```

The DDL is `CREATE … IF NOT EXISTS` (default tables `auth_tokens` and `auth_attempts`), so a second
run changes nothing. Only the SHA-256 hash of a token is stored.

**2. Switch the pipeline on in the project setting `middleware`** (MCP
`update_project_settings`, or the project page of the Builder UI). The default is
`["session"]`: every build writes `src/App/middleware.php` from that list and
`src/App/bootstrap.php` returns it as the `middleware` entry, which
`src/App/BuildHttpApp.php` registers in list order. Nothing to wire by hand; `health()`
is anonymous on its own. A route is public through the model door
`door: anonymous` (MCP `save_process` / `save_queries`), which the generated
`routes.php` emits as `$routes->anonymous()`.

The middleware runs only on a matched route: unknown paths stay 404, wrong
methods 405. A missing, malformed, unknown, expired or revoked token is answered
identically with `401` (`WWW-Authenticate: Bearer`); the handler is not called.
With `"middleware": []` the app starts without a session: a non-anonymous route
then fails the start check (`requireSessionGuard`) with the `500` startup
envelope, so switching the session off means every route is anonymous.

Project middleware goes into the same list as a fully qualified class name. The
class implements `Psr\Http\Server\MiddlewareInterface` and has either no
constructor or `__construct(DomainKernelInterface $kernel)`. Order is pipeline
order: put `session` **before** every middleware that reads the session
attributes (documentation, not a rule the Builder enforces).

**3. Read the session** in a handler from the request attributes
`RequestAttribute::SUBJECT` (`jardisSubject`, e.g. `user:42`) and
`RequestAttribute::TENANT` (`jardisTenant`). The tenant attribute is absent —
never `null` — when the token carries none; the token's `tenant` claim is set at
login: `$sessionManager->create(Subject::from('42'), ['tenant' => 'acme'])`
(`SessionManager` over the same `DbTokenStore`; reach it with `$kernel->auth()?->sessions()`; login and the other session doors come from the Builder blueprint "Access").
The access token is signed (`SignedTokenAuthenticator`, key `AUTH_TOKEN_KEY` in
`.env.example`): `RequireSession` verifies it without any database access per
request. Only refreshing a session goes through `DbTokenStore`.
Two more attributes come with the session: `RequestAttribute::SUBJECT_ID`
(`jardisSubjectId`, the bare id `42` - no `user:` prefix to split) and
`RequestAttribute::SESSION` (`jardisSession`, the reference of exactly this
session). Log the caller out without parsing the token:
`$kernel->auth()?->sessions()->invalidateByReference($request->getAttribute(RequestAttribute::SESSION))`
(`invalidateAll('user:42')` still revokes every session of the subject).

**Hand route, anonymous.** A route you register yourself in `src/App/BuildHttpApp.php`
(next to the mount loop) is not anonymous by default. A public one is:

```php
$routes->anonymous()->get('/ping', static fn (ServerRequestInterface $request): ResponseInterface
    => (new Psr17Factory())->createResponse(204));
```

`tests/Unit/FrontController/PublicIndexMiddlewareTest.php` runs the real
`public/index.php` in a subprocess and holds the mount, the pipeline order, the
500 startup path and the session switch.

## System run (cron, jobs)

One door call as a system user, without a browser:

```bash
make console ARGS='system acme GET /some/door'
make console ARGS='system acme POST /api/v1/some/door {"a":1}'
```

`bin/console system <tenant> <METHOD> <path> [body]` loads the generated
`src/Api/{Domain}/system.php` (the Builder writes it for a domain with a
sign-in and a switch-tenant door; exactly one such file must exist) and runs it
through the SAME application the front controller serves (`App\BuildHttpApp`):
sign in, switch to the tenant, call the door with the session token — the target
passes the session and right checks like any browser request. The credentials of
the system user are the ENV value `SYSTEM_SIGN_IN_SECRET` (the raw JSON body of
the sign-in door, see `.env.example`). Output: the status on the first line, the
body after it. Exit code `0` for a status below 400, `1` for a refused run
(`SystemRunRefused`: no tenant, a session door that did not answer 2xx or whose
answer carries no `data.access_token`, RFC 6749 section 5.1) or a
status of 400 and above, `2` for a usage or setup error. The path is the full
target path; the session is not signed out afterwards, it runs out at its expiry.

## Event worker (domain events → handlers)

A domain that declares a domain event hands the events of a successful door
answer to the queue (`App\BuildHttpApp` passes the topic to `AppConfig`). The
worker is the other half: it picks them up and gives each one to the generated
event router of the domain, which runs the handler of the event name.

```bash
# delivered in .env: WORKER_COMMAND=events:consume and the profile worker in COMPOSE_PROFILES
make start                           # the supervised `worker` service runs it
make console ARGS='events:consume'   # or in the foreground
```

- **A project that is not ready.** Without a domain event, or while the event table
  is missing, the worker says so once in its log and waits. It goes on by itself
  after the build that brings the first domain event and after `make db-migrate`.
- **New code.** The worker checks once per second whether a file it has loaded, the
  `.env` or `src/App/bootstrap.php` changed. If so it finishes the current message,
  ends with exit `0`, and the container starts it again with the new code: no
  `make restart` after a build, a code change or `make update`. An event that
  arrives within that second still meets the old code. With `APP_ENV=prod` it does
  not check; restart it after a deployment. A changed value of the `stack` block
  needs `make restart` as before.

- **Topic.** There is nothing to configure: the topic is the constant `TOPIC` of
  the router that `{Domain}::events()` returns (`App\FindEventRouter`, the one place
  the front door and the worker read it from). A domain without a domain event has
  no `events()`; a project is one domain, a second router is a startup error.
- **Per message,** `App\Console\ConsumeEvents` does three things: read the
  envelope (`ReadDomainEventEnvelope`), call the router, hand the events of the
  router's answer to the queue under the same topic with the tenant of the
  envelope (`PublishDomainEvents`) — events chain. Its result is `isSuccess()` of
  the answer; no mapping, no retry logic and no SQL of its own.
- **Transport.** Only a transport that can be consumed: `database`, `redis` or
  `rabbitmq` (`MESSAGING_TRANSPORT`, see `.env.example`). The `database` tables
  per driver come with `make db-migrate` (see "Database queue schema"). On
  PostgreSQL each event runs in one transaction, see "PostgreSQL without Redis".
- **A failed attempt** is an answer that is not a success (`false`), a message that is
  not an envelope, or an exception of the handler. What it does depends on the
  transport (adapter code in `jardisadapter/messaging`):

  | Transport | `false` from the handler | Exception (not an envelope, handler) | Exit |
  |---|---|---|---|
  | `database` | counted (`attempts`, `last_error`), the loop goes on with the next event; retried while `attempts` < `MESSAGING_DB_MAX_ATTEMPTS` (default 3), then the row stays (`processed_at` NULL, `last_error` set) and is no longer fetched; no wait between attempts | counted the same way | `0` only after a stop signal |
  | `rabbitmq` | message is requeued (`nack`) and the loop **ends** at once; the worker prints `events: stopped`, exits `0`, restarts, and gets the same message again — no attempt limit, so a message that always fails keeps the worker restarting | requeued (`nack`), the loop ends with the exception: exit `1` | `0` after a stop signal **or** after a `false` |
  | `redis` | the loop **ends** at once (`events: stopped`, exit `0`); nothing is acknowledged and the stream position lives in memory only, so the restarted worker reads the stream again **from the start** (no consumer group, the stream is not trimmed) — already processed events run again | the loop ends with the exception: exit `1`, same re-read on restart | `0` after a stop signal **or** after a `false` |

  `rabbitmq` and `redis` have no failure counter and no dead-letter; use `database`
  when a failing event must not stop the worker.
- **One instance.** Run exactly one worker: there is no lock between several
  consumers of the same topic.
- **No user.** The worker does not sign in. The tenant comes from the envelope, and
  the handler runs without a session: the domain checks no right there. It needs no
  `SYSTEM_SIGN_IN_SECRET`; the owner membership of the system user per tenant
  applies to `bin/console system` only (see "System run").
  A record the handler creates at a protected root gets no access entry as long as the
  handler body passes none (`accessEntries: []`): only roles with full view see it (an owner
  does, a member without full view gets 404, even if that member's request started the chain).
- **Stop.** SIGTERM and SIGINT end the wait at once and the loop after the current message; the command
  prints `events: stopped` and exits `0` (so `docker compose stop worker` returns
  without a kill).
- **Exit codes.** `0` after a stop signal or changed code (with `rabbitmq` and `redis` also when
  an event answer is not a success, see "A failed attempt"); `1` when the loop
  itself fails (e.g. database down, or with `rabbitmq`/`redis` an exception of the
  handler); `2` for a setup error written to STDERR —
  no `messaging()` (transport not set) or more than one event router. The `worker`
  service has `restart: unless-stopped`, so with exit `1` or `2` it restarts and
  fails again until the setup is fixed (`make logs`). `make start` then reports the
  worker as unhealthy and fails; the other containers run. The same happens when
  `make install` has not run yet.

## Access backfill (records without an access entry)

A domain with protected tables (Sichtschutz) lets every new record carry an
access entry. Records that existed before the protection was switched on hold
none and stay invisible. One command gives them their entry:

```bash
make access-backfill
# or: make console ARGS='access:backfill'
```

`bin/console access:backfill` (no argument) loads the generated
`src/Api/{Domain}/backfill.php` (exactly one such file must exist) and calls it
with the kernel of the console. The file does the work in ONE transaction; the
command only prints. Each record gets the group of its creator, else the
fallback group of its tenant. Records that already hold an entry are never
touched, so a second run writes nothing.

Output: while the pass runs, one line per page
`<table>: <written> written, <toFallback> to fallback, <skipped> skipped`
(running totals of that table); at the end one line per table with five
numbers
`<table>: <written> written, <toFallback> to fallback, <skipped> skipped, <withCreator> with creator, <resolved> resolved`.

| Exit | Meaning |
|---|---|
| `0` | the pass finished (the result lines are printed) |
| `1` | the prelude process of the project setting answered 400 or above (status on the first line, body after it), or the pass threw (`<Class>: <message>` on the error output, e.g. `BackfillUnresolved`, `RepeatAborted`); the transaction of the pass is rolled back |
| `2` | usage or setup error: argument given, no `src/Api/*/backfill.php`, several of them, or a file that returns no closure |

After a refused pass (prelude answer of 400 or above, `BackfillUnresolved`) the
error output ends with `Next step: check the prelude in the project settings or
set a fallback group, then run access:backfill again.`

A leftover record whose creator cannot be resolved to a group, in a tenant
without a fallback group, stays without an entry. A later run then sees only
such records (the others already hold an entry), no creator resolves, and the
run is refused with `BackfillUnresolved` again until the fallback group is set.

## Upload limits

`upload_max_filesize` and `post_max_size` are `12M` in every PHP container of
the stack (fpm, cli, worker). The php-image-builder images expose no ENV key
for them, so `support/php/60-upload.ini` is mounted into `conf.d` by
`support/docker-compose.yml`. Change both values there (keep `post_max_size`
>= `upload_max_filesize`); `NGINX_CLIENT_MAX_BODY_SIZE` in the root `.env`
is a separate, larger door limit and PHP stays the binding one.

## What the generated domain does at the door

Five behaviours of generated code that a client or a hand-written route has to
know. They come from the Builder, not from this project — nothing to configure.

- **Transaction bracket:** every generated process runs in **one** transaction.
  A run that ends with a 4xx status (validation, not found, conflict, rule
  violation) is rolled back as a whole and still answers that 4xx — the answer
  then carries no domain event. Domain events enter the answer only after the
  commit; the caller publishes them. A process that opts out with
  `runInTransaction: false` in its definition has no bracket (the Builder warns).
- **409 `duplicate` names the hit fields:** the answer's `data.violated` lists the outer
  field names of the unique columns that collided (a child field as
  `<kindProperty>.<field>`); it is `[]` when they are unknown and on every
  `stale_write` / `stale_delete`.
- **Concurrent losers answer 409, also on a transient database conflict:** a snapshot or
  serialization conflict or a deadlock is a `409` `stale_write` / `stale_delete` with
  `violated: []`, not a `500`; the client repeats the request (a new transaction).
- **Computed fields:** a column marked `computed` in the aggregate is not part of
  any create/update request. A request body that names it is answered with `400`
  (`fields[]` reason `unknown`); reads, lists and the aggregate record still
  carry it. It is written only from inside the domain: by the Closure bound to
  the column, or by a process node through the family-internal
  `Set{Entity}Computed` command.
- **Strict date forms:** `date` is `Y-m-d` and must be a real calendar day,
  `datetime` is RFC 3339 (offsets and `Z` are accepted and normalised to UTC),
  `time` is `H:i:s`. Anything else, also a calendar-invalid value, is answered
  with `400` (`fields[]` reason `type`) before the handler runs. The same gate
  applies to process inputs.

## Skills for AI assistance

Jardis brings the skills, reviewers and rules for AI agents. Every start of
`jardis ui` or `jardis mcp` places them in the project, together with the skills
of the installed Jardis packages: `.claude/skills/`, `.agents/skills/`,
`.claude/agents/jardis/` and `.claude/rules/jardis/`.

They do not belong in Git; each delivered folder ignores itself. A clone has
none of them until Jardis has been started in it once.

## Quality

```sh
make qa          # all checks: phpcs, phpstan, phpunit, frontend-check, integration-test
make phpunit     # unit tests
make phpunit FILTER=DbResetTest   # only the matching tests
make integration-test             # needs `make start`; takes FILTER= too
make phpstan     # level 8
make phpcs       # PSR-12 + strict types
make phpcbf      # fix what phpcs can repair automatically
make frontend-check               # npm run check in frontend/
```

`make qa` stops at the first failure. It runs the integration tests only if
`tests/Integration` contains a `*Test.php`, and then needs the running stack
(`make start`). `make phpunit` and `make integration-test` fail when no test
ran, also when `FILTER` matches nothing.

`make frontend-check` runs the script `check` of `frontend/package.json` with
the Node of your machine and installs `node_modules/` first if it is missing.
Without `frontend/package.json` it says that it skips; without `npm` or the
script it fails. What `check` has to cover: [`FRONTEND.md`](FRONTEND.md) section 5.

`phpcs` and `phpstan` keep their results in `var/phpcs.cache` and `var/phpstan/`,
so a repeated run checks only what changed. Both are not in Git and can be
deleted at any time.

`make install-hooks` writes a pre-commit and a pre-push hook. The pre-commit
hook refuses a branch that is not `feature/`, `fix/` or `hotfix/` plus 1 to 7
digits, `_` and a name (`feature/261230_invoice`), so also a commit on `main`,
and a Git user name with one of `. , : ! @ # $ % ^ & * ( ) _ +`. It runs `phpcs` on the staged `*.php` files and `phpstan` over
the whole `phpstan.neon` scope; either failing blocks the commit. Run
`make phpcbf` before committing. The pre-push hook runs `phpcs`, `phpstan` and
`phpunit`. The style rules a generated project is held to
are summarised in `AGENTS.md`; `phpcs.xml` is authoritative. `ext-bcmath` is
installed for code that calculates with decimal values.

`phpcs`, `phpstan`, `phpunit` and `frontend-check` also run as GitHub Actions on every PR
(`.github/workflows/ci.yml`, house-line copy of the package repos' CI).
No secret is required: the Docker Hub login step only runs when a
`DOCKER_PAT` secret is configured. A further, template-specific `smoke` job
guards the delivery-state promise: `make start` with no configuration,
then `/health` must answer 200.

Because `.env.example` is versioned, a secret guardrail
(`support/check-env-secrets.sh`) blocks commits that put real credentials
into it — known token formats and non-trivial plaintext values for
`*_PASSWORD`/`*_SECRET`/`*_TOKEN`/`*_KEY` keys. It also blocks `secret(...)`
on a compose-consumed key (compose cannot decrypt) and any overlay file next
to `.env`. Real values belong in `.env`, kernel-only ones as `secret(...)`. The pre-commit hook runs it on staged
lines, CI on the whole tree.
