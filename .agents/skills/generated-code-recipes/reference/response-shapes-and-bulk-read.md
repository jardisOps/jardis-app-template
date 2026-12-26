#### Continuation §2 — Recipes 6–7: response shapes, bulk read


**Recipe 6 — Response shapes per operation**

The Generator emits a fixed, minimal `setData(...)` payload per use-case kind — never the full aggregate (CQRS: Command mutates with a reference-value echo, Query reads with the projected graph). **`data` is flat:** the payload IS the business object and names its own type in the field `@type` — there is no handler-name level and no aggregate-root level around it, so `getData()['identifier']`, never `getData()['GetCounterByIdHandler']['counter']['identifier']`. Layout below for `Counter` (root business key named `counterIdentifier` in the generated code of the example domain; the key names follow the aggregate's business key).

| Use-case kind | Generated `setData(...)` shape (`@type`) |
|---|---|
| **Query ById (aggregate without a unique key) / By{UniqueKey}** (and hand-modelled single variants) | `['@type' => 'counter'] + get_object_vars(<CounterResponse>)` — the **root fields lie flat** in the array (`getData()['counterNumber']`), but **children stay typed `{Child}Response` objects** (a list of them for `many`, one object for `one`): read them with `->`, e.g. `getData()['registerRelation'][0]->register->obis`; `getData()['registerRelation'][0]['register']` throws at runtime (see Query projection below); nothing found → `[]` (empty payload, no `@type`) |
| **Query ByIds** (aggregate without a unique key) / **By{PluralKey}** (aggregate with a public unique key) | `['@type' => 'counterList', 'items' => <list<CounterResponse>>]` — every item is a typed `{Agg}Response` **object** (`$item->counterNumber`, children via `->` as well; `$item['counterNumber']` throws), **no `[0]` collapse**, no `total`/`limit`/`offset`; missing ids/keys → partial result, empty input → empty `items` |
| **List** (`{agg}List`, via the read facade) | a `ReadResult` (`->items()` plain-array rows, `->total()` - the sum is lazy: one count query at the first `total()`, at most once, none when it is never read -, `->first()`, `->isEmpty()`; not a `DomainResponse`); the generated route wraps it as `['@type' => 'counterList', 'items' => $result->items(), 'total' => $result->total(), 'limit' => $filter->limit, 'offset' => $filter->offset]`. A list over a root with `access` that counts under a group filter reads a capped total: from the cap of `jardissupport/acl` (`AclFilter::COUNT_CAP`) upward `total` equals the cap and the envelope carries the extra boolean `capped: true` (`ReadResult::ofCappedCountedList`); below the cap, without a group filter (`groups` = `null`) and at a list without sight the envelope keeps exactly `@type, items, total, limit, offset`. Read `capped` as "at least this many", never as an exact count |
| **Create** | `['@type' => 'counter', 'id' => …, 'counterIdentifier' => …]` — root `id` and business key; the command door of the BC facade drops `id` while a key exists (`ProjectAnswer`) |
| **Set{Child}** / **Add{Child}** | `['@type' => 'counter', 'id' => …, 'counterIdentifier' => …, '<childIdentifier>' => …]` — `id` as at Create, root key from the cmd-DTO + affected child key resolved via the aggregate walk |
| **Update** / **Remove** / **Remove{Child}** | as Create — root identity only (Remove{Child} skips the child key) |
| **Process** | `@type` (lcfirst process name), `@outcome` and the `gives` of the end node that ran; status **200**, never 201: `reference/process-answer.md` |
| **400 / 403 / 404 / 409 / 422** | the failure form of the status, `@type` `validation` / `forbidden` / `notFound` / `concurrencyConflict` / `ruleViolation`: `generated-code-workflow-api/reference/answer-and-failure-forms.md` |

**`Remove{Child}` does not exist for every child.** A `Remove{Child}` command is only emitted when the child may actually be detached — a DEPEND leaf whose depend-FK is NOT NULL, and a `required` containment child, both get **no** remove mutation at all (rule and rationale: `generated-code-extend` §1). If the row above has no counterpart in your generated aggregate, that is the rule, not a gap.

Substitute the actual root identifier name (e.g. `counterId`, `meterNumber`) where the aggregate uses a different business key. Child responses use the child's business identifier (`<childIdentifier>`, e.g. `counterGatewayId`).

**Business-key resolution.** The Generator picks the root identifier by walking the entity for a Single-Column-Unique-Index on a NOT-NULL `string` column. If exactly one such column exists, that is the business key and surfaces in the response. If none exists, the response falls back to the internal `int` PK property (e.g. `counterGatewayId: int` for a keyless `counterGateway` child — not a defect, the only available identity). If multiple ambiguous candidates exist (two NOT-NULL-unique-string columns), the Build aborts — model an explicit single business key in the Schema instead of letting the response shape become non-deterministic.

**Query projection.** The Generator emits per BC a `{BC}/FieldMap.php` (ForceOverwrite — a pure naming container with one `{table}Columns()` method per BC table, the write-path DTO→column map; there is no `Fields()` method). The **read** projection (internal-PK strip where a business key exists; root-id normalization; FK-column strip; pure-join collapse) is aggregate-structural and runs at the **aggregate read edge (the query handler)**, not in FieldMap. The projected aggregate is the typed, recursive `{Agg}Response` class (`{BC}/Model/{Agg}/Query/Response/{Agg}Response.php`, children as `{Child}Response` properties — `public array $orderItem` is a list of `OrderItemResponse` objects); `getData()` spreads only the **root** level into the array, so child access is always `->`. The root `id` is carried by the projected record **only for an aggregate WITHOUT a public unique key** (normalized as `public int $id` on the `{Agg}Response`) — with a public unique key the key replaces it and the `{Agg}Response` has no `id` property (it starts with the key fields). A child entity without a business key of its own keeps its internal `id` (`public int $id` on its `{Child}Response`, the same fallback as the reference value above); a keyed child does not. This concerns the projected aggregate record only — the auto-**list** SELECT is not uniform: on an aggregate WITH a public unique key it leads with that key column `AS {keyField}` instead of `id` (the outward, key-first bulk-read recipe, Recipe 7 below); an aggregate WITHOUT one leads its list with `id`. `DateTimeImmutable` blade values stay inert — JSON/CLI serialization is the caller's job.

**Command response** never carries domain state — only the reference value(s) the caller needs to address what just changed (event-sourcing / correlation). For the full state after a write, the caller issues the matching read-base query — `get{Agg}By{UniqueKey}` with the echoed business key, or `get{Agg}ById` (CQRS).

**Recipe 7 — Bulk read: list → keys/ids → full aggregate records**

Every aggregate has a uniform read base (catalog: `generated-code-extend` §1), whose ways are doors with their own stance in `Doors.json`: WITHOUT a public unique key `get{Agg}ById` / `get{Agg}ByIds`, WITH one `get{Agg}By{UniqueKey}` / `get{Agg}By{PluralKey}` (e.g. `getOrderByOrderNumbers`) and NO ById/ByIds on the read facade (they stay internal, over the kernel seam, and have no row). With a key the auto-list items lead with that key column instead of `id` — so the recipe forks:

An aggregate **WITH** a unique key — list → keys → `get{Agg}By{PluralKey}`:

```php
$list  = $bc->order()->orderList($filter);                                             // filtered flat list: ReadResult (items(), total())
$keys  = array_values(array_unique(array_column($list->items(), 'orderNumber')));
$records = $bc->order()->getOrderByOrderNumbers(new OrderByOrderNumbers(orderNumbers: $keys))->getData()['items']; // list<OrderResponse> — objects: $records[0]->orderNumber, children ->; data = {@type: orderList, items}
```

An aggregate **WITHOUT** a unique key — list → ids → `get{Agg}ByIds`:

```php
$list  = $bc->heartbeatSignal()->heartbeatSignalList($filter);                               // filtered flat list
$ids   = array_values(array_unique(array_column($list->items(), 'id')));
$records = $bc->heartbeatSignal()->getHeartbeatSignalByIds(new HeartbeatSignalByIds(ids: $ids))->getData()['items'];  // list<HeartbeatSignalResponse> — objects: $records[0]->serviceName, children ->; data = {@type: heartbeatSignalList, items}
```

Edge behaviour is plain IN semantics either way: empty input → `[]` · duplicates → one aggregate record · missing keys/ids → partial result without error · no order guarantee — match per key (or `id`), which every aggregate record carries. `get{Agg}ByIds` keeps being emitted family-internally regardless of a unique key — only the outward (public surface/OpenAPI) bulk-read surface and the list-item handle switch to the key when one exists.
