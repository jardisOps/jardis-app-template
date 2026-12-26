#### Continuation §2 — step 3: format markers of `save_aggregate` (`tenant`/`user`, `access`, `writeOnly`)

This leaf is the input form. What a marker does: `design-model-capabilities/reference/aggregate-settings.md`, for `access` `design-model-capabilities/reference/aggregate-access.md`.

Every marker is a key of a node in `graph.nodes`. Blockers come back in `valid` / `errors` of the save answer; check them (the aggregate is written regardless).

| Node key | Where | Value | Omit | Delete |
|---|---|---|---|---|
| `tenant` | any entity, root AND child | `"<column>"`, ONE column | keep | `""` |
| `user` | any entity, root AND child | `{"<column>": "onCreate" \| "onWrite"}` | keep | `{}` |
| `access` | aggregate ROOT only | `"everyone"` or `{"owner": "<Aggregate>", "via": "<column>"}` | keep | `""` |
| `writeOnly` | any entity | `["<column>", …]` | keep | `[]` |

Example (table `orders`, key `order_no` unique per region):

```json
{"id": "n1", "table": "orders", "entityKey": "order",
 "identifier": {"stage": "uniqueColumn", "column": "order_no"},
 "tenant": "region_code", "user": {"created_by": "onCreate"},
 "writeOnly": ["api_token_hash"]}
```

A released aggregate: `{"id": "n1", "table": "countries", "entityKey": "country", "access": "everyone"}`.

**`tenant` / `user`**

- The column is a varchar/char/uuid/integer data column, not PK, key, adopt or computed, and carries only one of the two markers (`V-TENANT-2`).
- With login (`middleware` carries `session`) every aggregate root needs `tenant` (`V-TENANT-1`; exempt: a BC with `loginIdentity: true`); without login every marker is refused (`V-TENANT-4`).
- A child that takes over the tenant column of an ancestor via `adopt` gets no marker on that column (refused); it is tenant-filtered by derivation.
- The load echoes `tenantBlocked` / `userBlocked` (column to reason), ignored on save.
- In a query the signed-in user is the value `{user: true}` (without login the blocker `V-TENANT-3`); a tenant filter is never written.
- A process input field takes no request attribute: `requestAttribute` and the former `session` marker are refused when the process loads (`Z-M2`), nothing is migrated on open. Do not declare `tenant` or `user` as input, and no scope-source field at a Rule node.

**`access`**

- A root without the key is protected as soon as the world protects; write the key only for the exception.
- `V-ACCESS-1`: a form other than the two, or a marker below the root.
- `V-ACCESS-2`: a statement in a world without login or in the login bounded context.
- `V-ACCESS-3`: an owner of another bounded context, an owner that is released or itself inherits, a `via` that is no root column, or different statements on one root table (the same statement on several aggregates is allowed).
- `V-ACCESS-4`: a protected root table without exactly one living number in the access-type list. The number is assigned by the save, never written by you; read it in `jardis://domain/{domain}/manifest` under `access.types`.
- `V-ACCESS-6` (warning): a read door of an aggregate on a protected root table at the stance `open`.
- `V-ACCESS-7`: a delivered query on a protected root table whose `limit` exceeds the count cap of `jardissupport/acl` (10000).
- `V-ACCESS-3` and `-4` judge only where the world protects. There is no rule `V-ACCESS-5`.
- The old form `"access": "own"` is retired: every load door and `save_aggregate` refuse it (`Z-M9`; remove the statement), no migration on open.
- A save with another root table for an existing aggregate ends as a draft (`Draft.json`), the answer names the reason and "create a new aggregate"; the first save of an empty aggregate sets the table.

**`writeOnly`**

- Not the PK, public identifier, FK, adopt, computed or a `tenant`/`user`-marked column (`WO-1`).
- A query at the stance `outside` or wider may not filter or order on it (`WO-2`).

**`graph.visibility` is retired** (also `rename_aggregate` `visibility`): the call is refused with `V-DOOR-0` and a hint naming `save_doors`. An aggregate without any outer door is the gesture `closeReads` of `save_doors` (`reference/workflow-doors-and-project-settings.md`); a `consumedCalls` entry or sub-process node of another BC onto such a door is the blocker `V-CONSUMED-EXISTS`.
