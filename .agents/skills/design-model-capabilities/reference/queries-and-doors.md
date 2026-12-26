#### 2.4 Queries

Door: MCP `save_queries`, `validate_queries`, `preview_queries`, `probe_query`, `save_query_layout`, `rename/delete/duplicate_query`; resources `queries`, `queries/catalog`; UI queries surface. BC-wide `Queries.json`. Every query is a paginated list; the answer is always `{items, total, limit, offset}`.

| Setting | Allowed values | Effect |
|---|---|---|
| Base list `{agg}List` | seeded once per aggregate on first save, editable afterwards | the list every aggregate has; rules and process nodes read counts and keys through it |
| `root` | an entity of the own BC; only a query rooted on the aggregate root has a door row (a query on a child entity is always `closed`) | owning aggregate |
| `name` | PascalCase stem | its class stem must not equal `{Agg}{ById\|ByIds\|By<Key>\|By<Key>s}` of the emitting aggregate (a derived read way): blocker V-QDEF-26 instead of a silent first-wins |
| stance (no key in `Queries.json`: the row of the query in the block of its root entity in `Doors.json`) | `closed` (default) / `domain` / `outside` | `domain` becomes a read method on `{Agg}Read` for the BCs of the domain; `outside` also an API route and a right (needs `limit`). A query that reads inward (`closed`/`domain`) is the only read that projects `writeOnly` columns. A `visibility` key in `Queries.json` is retired (V-DOOR-0) |
| `limit` | int, mandatory | cap on the page size (above 500 warns); paging continues |
| `joins[]` | `entity` (own BC, also across aggregates), `as`, `type` (`inner` `left` `right` `full` `cross`, no default), `on` (optional inside the root aggregate, mandatory beyond; `on.and` adds further field pairs, AND-connected, for a composite key) | joined fields usable in `where` as `alias.field`; list order matters; `full` fails on MySQL and SQLite |
| `parameters[]` | `name`, `type` (`string` `int` `float` `decimal` `bool` `date` `list`; `decimal` and `date` travel as `string` in the signature), `optional`, `default` | bound filter arguments; optional → nullable argument; names `limit`/`offset` are reserved |
| `where` | tree of `all:` (AND) / `any:` (OR); leaf `field` + `op` + `value` | fields, never columns (the field map translates). The query key `chain` (`{via, from, to, start, maxDepth}`, optional `where`, `key`, `depthParam`) restricts the root rows to those a bounded recursive walk reaches (a tree in one table, or an edge table); a pure filter, the answer stays the paginated list; `maxDepth` 1..999 measures the shortest path; needs `jardissupport/dbquery` >= 1.3.1; blockers `V-QDEF-33`, `V-QDEF-34`; form: `design-headless-mcp` |
| `op` | `equals` `notEquals` `greater` `greaterEquals` `lower` `lowerEquals` `like` `notLike` `between` `notBetween` `in` `notIn` `isNull` `isNotNull` | `contains`, `length`, `exists`, `notExists` are rejected (V-QDEF-7); text search is `like`. `like`/`notLike` take an optional `match`: `pattern` (default, same as no `match` — the caller supplies the finished pattern) · `contains` · `startsWith` · `endsWith` · `literal` — the four literal modes read the value as a search term (`string` parameter or string constant) and the generator emits `LikePattern::<mode>($term)` from `jardissupport/dbquery`, so `%`, `_` and `\` in the term (e.g. `50%`) count literally. `match` on any other operator is a blocker (V-QDEF-27) |
| `value` | `{param}`, `{const}`, `{user: true}`, `{from,to}`; none for `isNull`/`isNotNull` | a leaf bound to an optional parameter is skipped when the argument is absent. `{user: true}` is the id of the signed-in user, bound from the request context (never from the client, no parameter at the outer door); single value or range side, never in `in`/`notIn`; exactly one of the three value kinds per leaf; in a world without login the blocker `V-TENANT-3`. See "My records" below |
| `orderBy[]` | `field`, `direction` | the root PK is appended as tie-breaker automatically |
| `total` | count of matching rows ignoring paging | counts JOIN rows: a join to a `many` child can count one root several times — check with `probe_query` before relying on it. On a root with `access` and a filter in force the count stops at a cap (the constant `AclFilter::COUNT_CAP` of `jardissupport/acl`): above it `total` carries the cap and the envelope has `capped: true` (absent otherwise); a declared `limit` above the cap is the blocker `V-ACCESS-7` |
| "My records" (a plain query, no feature) | an ordinary query whose condition compares a column of the root, chosen by the modeller, with the value `{user: true}`: `{"queries": {"DocumentsCreatedByMe": {"root": "document", "limit": 50, "where": {"all": [{"field": "document.createdBy", "op": "equals", "value": {"user": true}}]}, "orderBy": [{"field": "document.createdAt", "direction": "desc"}]}}}` | Jardis does not define what "mine" means (created by, assigned to, owner: the column is the modeller's choice) and generates no such list itself. Delivered like any query (a stance `outside` row in `Doors.json` gives route and right; the door has no user parameter, the value comes from the session). On a protected aggregate (protection is the rule, see `access`) the sight acts in addition, as on every other delivered query: the list shows the records that match the condition AND that an entry of the caller's groups makes visible |

**Example — text search (`like` + `match: contains`, term from a parameter).** The leaf takes the parameter through `{"param": "term"}`; the `string` parameter is the search term, `%`, `_` and `\` in it count literally:

```json
{"version": 1, "queries": {"ProductsBySearchTerm": {"root": "product", "limit": 50, "parameters": [{"name": "term", "type": "string"}], "where": {"all": [{"field": "product.label", "op": "like", "match": "contains", "value": {"param": "term"}}]}}}}
```

**2.4a Door stances (`Doors.json`).** Who may reach a door is ONE switch per door, the **stance**, a row in the BC-wide `Doors.json`. The builder adds missing rows and never deletes one; the human or the AI changes them: MCP tool `save_doors` (input: `design-headless-mcp/reference/workflow-doors-and-project-settings.md`), UI door table in the API row of the BC page.

| Stance | Who reaches the door |
|---|---|
| `closed` | only the own BC |
| `domain` | also the facades of the other BCs of the domain; no route, no right |
| `outside` | also route, OpenAPI path and right (session + right) |
| `open` | no login, no right; **process rows only**, anything else is V-DOOR-0. The route is registered `$routes->anonymous()->{verb}(…)`, without `security` in the OpenAPI. An open process reaches no tenant-marked aggregate (`V-ROUTE-OPEN-TENANT`). In an app without login `open` and `outside` coincide; a stored `open` row reads as `outside` with the hint `V-DOOR-3` |

| Block | Row, named like the facade method | Default without a row |
|---|---|---|
| one per aggregate | read ways `{agg}ById`/`{agg}ByIds`, with a public unique key only `{agg}By{Key}`/`{agg}By{Key}s` | `outside` |
| | base list `{agg}List` | `outside` |
| | declared query of the root entity (a query on a child entity has no row and is always `closed`) | `closed` |
| | command by class name: `Create{Agg}`, `Update{Agg}`, child commands | `closed` |
| | access rows, only on a protected root table (below) | `outside` |
| `process` | the process | `outside` |

A command at `domain` or wider is the facade door `{BC}::{command}({Cmd}DTO)` (`create{Agg}()` for the Create row); `Create{Agg}` at `outside` also gets `POST /{bc}/{agg-plural}`. A command below two `erm: many` crossings has no derivable route and cannot stand at `outside` (V-DOOR-2). Guards (`bindings.{cmd}.chain`) apply in every stance. A row that names no door is the warning V-DOOR-1.

**2.4b Access rows: sharing a record.** The aggregate that holds the living access number of a protected root table (not an inheriting, released or unprotected one; `design-model-capabilities/reference/aggregate-access.md`) has exactly three more rows: `Share{Agg}`, `Unshare{Agg}` and the information door `{agg}Shares`.

- From `domain` the BC facade has `share{Agg}()`, `unshare{Agg}()` and `{agg}Shares()`; a process node of the own BC calls `Share{Agg}`. `closed` = no door at all.
- From `outside` also the routes `POST /{bc}/{root}/{key}/share{Agg}` and `…/unshare{Agg}` (body `groups` ints and/or `person`, `level` one of `view|edit|all` at share only) and `GET …/{key}/{agg}Shares` (items `[{group, level}]`), each with its own right (`{bc}.{agg}:share{Agg}`, …).
- The caller needs level `all` on the record: 403 `forbidden` below it, 404 without sight. The last entry with `all` cannot be taken away or lowered (422 `RuleViolation`, table unchanged).
- Responsibility ("assign") is modelled as a process that calls `Share{Agg}`; there is no assign door.
