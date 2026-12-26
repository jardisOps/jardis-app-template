### 7. Answer and failure forms

The failure forms below are the same at every door: route, aggregate command and process. The success answer in full (`gives`, `ref`, `@outcome`, the example with two outcomes, the OpenAPI): `generated-code-recipes/reference/process-answer.md`.

**Which way out of a run answers what**

| Way out | Status | Answer |
|---|---|---|
| run ends on a routed node | 200 | `@type`, `@outcome` and the `gives` of the end node that ran |
| input invalid (door, before the first node) | 400 | form `validation` |
| no session (app with a login; `RequireSession` of `core/app` answers before the domain code) | 401 | `data` empty |
| right or required request attribute missing (route middleware `RequireRight` / `RequireRequestAttribute`, fail closed, before the door) | 403 | `data` empty; `errors.messageKey` `access.rightMissing` (`context.right`; also for a missing or unparsable claim) or `request.attributeMissing` (`context.attribute`) |
| the process carries the statement `access` and the access question of the door refuses (once before the first node, before the transaction; only with groups, `null` asks nothing) | 404 / 403 | no sight: the same 404 `notFound` as an unknown key (`context` = `{<keyFrom>: value}`); level too low: form `forbidden`. No node ran, nothing is written |
| a generated `Share{Agg}` node is refused | 404 / 422 | target not resolvable: 404 with the key of the record (no body-field hint); the last entry with `all` would go: 422 from `acl` (the call from inside asks no sight question, so no 403). The bracket rolls back |
| `reject(400/404/409/422)` | same | the form of the status |
| other `reject(4xx)` | same | the context of the reject, flat and without `@type`, plus `messageKey` |
| `TransientConflictException` in the owning run | 409 | form `concurrencyConflict`, `reason` `stale_write`, `aggregate` = process name, `context` empty |
| thrown exception, unrouted route, loop limit (door: `MapThrowable`) | 500 | `data` and `errors` empty; the cause is logged once by the owner |

A reject is never routed by the engine; only a Dev decision inside a node (for example a sub-process node with a `Route`) may map a 4xx to a route.

**The failure forms** (`BuildFailureForm` and `BuildResponseData` of `jardissupport/response`; `context` is always an object, `{}` when empty)

| Status | `data` | Facts |
|---|---|---|
| 400 | `{"@type":"validation","fields":[{field,reason,message,messageKey}]}` | see "The 400 in detail" |
| 403 | `{"@type":"forbidden","context"}` | only the generated access question of a protected record: the session sees the record, its level is too low (no sight is the 404). `context` = the identifiers the 404 of that door carries, no level; `errors` empty. Never built by hand, a node never answers it |
| 404 | `{"@type":"notFound","context"}` | `context` = the route parameter or the identifiers that failed to load. A single read that found nothing, or a write that missed its root or the child it looks up; never a Create, never a bulk read (200 with `items: []`) |
| 409 | `{"@type":"concurrencyConflict","reason","aggregate","context","violated"}` | `reason` = `stale_write`, `stale_delete` or `duplicate` (unique key hit; an FK violation stays 500). `context` = the outer-door identifier of the root under its FieldMap name (`id` only without a unique key). `violated` = the outer fields of a `duplicate`, `[]` for the stale ones (`generated-code-recipes` Recipe 12). A transient database conflict is a stale 409 too; repeat = the client retries the whole request in a new transaction (Recipe 11, Case B) |
| 422 | `{"@type":"ruleViolation","rule","messageKey","context"}` | a Rule rejected (built by the generated Guard-calling code, never thrown), a dev body of the own BC refused, or `Share{Agg}` / `Unshare{Agg}` would remove the last entry with `all` (`rule` and `messageKey` from `acl`). Stable across Rule versions. A unique key hit is a 409, a technical failure inside a Rule is a 500, never a 422 |
| 500 | `{}` | `errors` is `{}` too: nothing of the cause reaches the answer |

**The 400 in detail.** One finding per field.

- `field` is the outer name per FieldMap as a dot path with the list index: `customer.customerName` (where the column is called `name`), `orderItem[0].qty`. At an aggregate door the path starts at the command (`orderNumber`), at a process door with the property of the process input (`registration.serviceName`, `items[1].qty`), also with exactly one property and also for the findings of the command validator.
- `reason`: `missing` only from a validator marked `MissingValueValidatorInterface` (absent enum, date, number, boolean, value-list field or child), otherwise `invalid`; the route guard adds `type` (wrong type) and `unknown` (`Unknown field`: a body key the contract does not name, with its path, listed after the findings of the known fields; every request schema with body fields carries `additionalProperties: false`). A custom `message` never changes the `reason`.
- `messageKey` is `validation.<reason>`, added by the package; a text the validator delivered stays.
- A NOT-NULL string column without a value list answers `""`, blanks only and `null` with `invalid`, not `missing`; its request schema carries `minLength: 1` and a `pattern`.
- At an Update / `Update{Kind}` door (patch form) `missing` applies only to the address fields: a field the body does not name is `Absent`, is skipped by the validator and stays unchanged; an explicit `null` on a non-nullable field is a 400.

**What a dev body hands over.** `NodeResult::reject(status, messageKey, context, errors)`, 4xx only. The package builds the form from the context keys it knows: 400 `fields`; 409 `reason`, `aggregate`, `violated`; 422 `rule`. At 404, 409 and 422 every other context key travels as the `context` of the form. A form field you do not name stays empty; only a 400 without `fields` turns each text of `errors` into a finding without a field name. So answer a 404 or 422 with that status and the form's keys, not with free-form business keys.

**Message keys.** The key a node declares with `rejects(status, key)`, else the one it names in `reject(...)` (with several keys declared for one status the reject's own key stands when it is among them, otherwise the first declared one), joins `data['messageKey']` of every 4xx of a node, also where the form has no such field and also without a form. The door's own keys (`process.inputInvalid`, `process.transientConflict`) stay out of `data`. The 422 of a Rule carries the catalog key when the entry declares one, not the body's `RuleResult::reject()` argument. `->input('customer')` on a node prefixes the `fields[].field` of that node's 400 reject with `customer.`.

**The 422 in the OpenAPI.** A process door declares it whenever a Rule or a dev body of the own BC is reachable, also through sub-processes; a cross-BC or external call alone declares none unless its node lists the status in `rejects[]` (at run time it passes through either way). When its `messageKey` is a closed enum and when an open string: `generated-code-extend/reference/vocabulary-glossary.md` (row RuleViolation).

**5xx cause.** The door logs it as its own step: `LogFailure` (owner and 5xx decide) calls `LogCause`, which writes the cause once to the kernel logger (`error`, context `exception` and `process`, owning run and 5xx only; no logger = nothing; a cause marked `ReportedFailureExceptionInterface`, e.g. from `MapResponse`, is skipped). A node does not log a failure and does not catch an exception just to log it — it lets it fly.
