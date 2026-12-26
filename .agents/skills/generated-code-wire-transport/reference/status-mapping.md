### 3. DomainResponse → transport

| Status | HTTP | CLI exit | Meaning |
|---|---|---|---|
| 200 | 200 OK | 0 | every successful read, every successful command except Create, every successful process (never 201, even when its Create node ran) |
| 201 | 201 Created | 0 | only the Create door of an aggregate, `POST /{bc}/{aggs}` (row `Create{Agg}` at the stance `outside`) |
| 204 | 204 No Content | 0 | success, no body |
| 400 | 400 Bad Request | 2 | field / DTO validation failed, before any Rule and before the first node of a process |
| 401 | 401 Unauthorized | 2 | auth missing: `RequireSession` of `core/app`, before the domain code (header `WWW-Authenticate: Bearer`); the process door checks nothing of its own |
| 403 | 403 Forbidden | 2 | right or request attribute missing (route middleware, cause in `errors`), or level too low on a protected record (generated handler, cause in `data`) |
| 404 | 404 Not Found | 2 | a single read or a loading write missed its target, or no sight on it. The router's own 404/405 is the contract's `BoundaryEnvelope` |
| 409 | 409 Conflict | 2 | stale write or unique-key duplicate; the client retries a stale one in a new transaction |
| 422 | 422 Unprocessable Entity | 2 | a business Rule or an own-BC dev body refused; map `messageKey` to a localized message in this transport layer, never in the domain |
| 500 | 500 Internal | 1 | technical failure; `data` and `errors` are `{}`, the cause is in the log |

What `data` carries per failure status (fields, `reason`, `violated`, message keys, the 422 in the OpenAPI): `generated-code-workflow-api/reference/answer-and-failure-forms.md`. What a successful process answers (`@outcome`, `oneOf` in the OpenAPI): `generated-code-recipes/reference/process-answer.md`. The envelope around it: `generated-code-wire-transport/reference/envelope-and-examples.md`.

> **Root update carries no child lists.** The root update (`PUT /…/{key}`) writes the delivered root fields only (patch form: a field not in the body stays unchanged, an explicit `null` clears a nullable one; the door builds `Update{Agg}Patch`); children are maintained through `Update{Child}` / `Add{Child}` / `Remove{Child}` (or as a block on the create path). A child field in a PUT body is a 400 with `reason: unknown`. The root PUT route exists only when the row `Update{Agg}` stands at `outside` in `Doors.json`.

