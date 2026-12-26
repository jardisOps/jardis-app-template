### 7. Constructing `DomainResponse`

The payload of a response is **flat**: the data is the business object itself and names its type in the field `@type` — no handler-name level, no root-key level around it (the package's `TransformResponse` takes the data of the one root context as `data`; two contexts carrying data throw a `LogicException`, nothing is merged silently). A Process node body does **not** construct the response: it returns a `NodeResult` and the door builds the `DomainResponse` (`generated-code-workflow-api` §4/§6):

```php
public function __invoke(MyContext $ctx): NodeResult
{
    $found = $this->read(GetCounterListHandler::class, $this->handle(CounterListFilter::class, identifier: $ctx->input()->identifier, limit: 1))->first();

    return $found === null
        ? NodeResult::reject(ResponseStatus::NotFound, 'counter.notFound', ['identifier' => $ctx->input()->identifier])   // 4xx ends the run; the door forms the typed failure
        : NodeResult::ok($this->handle(CounterRef::class, counterIdentifier: $ctx->input()->identifier));           // object value the node gives (readonly)
}
```

The `$this->result()` helpers below belong to the generated handlers and the door, which build the response through them; a node body never calls them.

| Status | Means |
|---|---|
| `Success` (200) | read with data; every successful command except Create; every successful process (never 201) |
| `Created` (201) | the generated Create command of an aggregate, also at its own door `create{Agg}()` |
| `NoContent` (204) | write succeeded, empty body |
| `ValidationError` (400) | field / DTO validation failed, before any Rule |
| `Unauthorized` (401) | no session; raised by middleware, not here |
| `Forbidden` (403) | right missing (middleware) or level too low on a protected record (generated handler) |
| `NotFound` (404) | target absent, or no sight on it |
| `Conflict` (409) | the write lost its read basis, or a unique key was hit |
| `RuleViolation` (422) | a Rule or an own-BC dev body refused; a technical failure inside a Rule stays a 500 |
| `InternalError` (500) | technical failure; the cause is in the log, not in the answer |

What `data` carries per failure status, what a `reject(...)` hands over and how message keys travel: `generated-code-workflow-api/reference/answer-and-failure-forms.md`. The success answer of a process: `generated-code-recipes/reference/process-answer.md`.

**`expected` on the write facade.** The aggregate write facade `{Agg}` (family-internal, reached through the kernel seam) takes an optional `array $expected = []` after `string $version` on the root writers (`update{Root}`, `set{Root}Computed`): the value the calling node read, used as the CAS expectation. Use and limits: `generated-code-recipes/reference/invariant-uniqueness.md` (Recipe 11, Case B).

**Status staircase (Rules-Layer):** `400` (field validation) → Load → `404` (root not found) → access question (`404` no sight / `403` level too low, only a protected root and only for a session) → `422` (business, Rule chain) → `404` (child / apply miss, after the Guard; at `Update{Kind}` before it) → `409` (persist conflict) → `500` (technical) — a Command dispatch checks field validation first (cheap, local), then the Rule chain (potentially DB-bound), so a malformed request never pays for a existing-data check it can't pass anyway. How a Process node maps the answer of such a Command (`MapResponse`): `generated-code-workflow-api/reference/node-kinds.md`.

**Process gate (before the first node).** A Process rejects a faulty command input before any node runs and before its transaction opens: the orchestrator `{Process}Handler::__invoke` starts with `ValidateInput` over the registry of `{Process}Validator` (emitted only when the input carries a rule), which checks the scalar fields and object items of the input by the rules of their types and value lists, and each command input field (a field with `accepts:`: single value, list, union) with the validator of every accepted command, the one the aggregate's own handler runs (a Remove has no validator and is not checked); other flat input fields carry no command validator. A field error answers the 400 at every door (route, `process()` facade, sub-process), so not even a 422 Rule node or a writing predecessor node comes first.

**TOCTOU boundary (v1, known limitation).** A Rule's existing-data check and the Command's subsequent Apply/persist are two separate steps — nothing in the generated Guard or CommandHandler locks between them. A concurrent write between the Rule's read and the Command's write can pass a Rule that would have rejected the now-changed state (time-of-check-to-time-of-use). This is a deliberate v1 boundary, not a bug: close it in the model — as a hard invariant in the DB schema (`UNIQUE`, `CHECK`, FK) that fails the write outright rather than relying on the Rule alone (`generated-code-recipes` Recipe 12), or as state with a conditional write (Recipe 11). A recheck of your own is not a Jardis artefact and has no place in a Rule body. A general recheck/optimistic-locking mechanism is not yet part of the generated code — that is a gap to build in Jardis or to report (§10), not to emulate.

`$this->result()` helpers:

- `setData(array)` — replace the flat payload (last writer wins; carry `@type`)
- `addData(string $key, mixed $value)` — additive field of the flat payload
- `addError(string $message)` — accumulates under the context name → on the wire `errors` is an object `{<context>: [message, …]}` (`{}` when empty, never `[]`) — the cause of a typed 4xx belongs in the form's `data` fields, not in `errors`; a 500 carries no text at all
- `addEvent(object $event, EventScope $scope = EventScope::Internal)` — accumulates only; the handler does **not** dispatch. Generated aggregate life-cycle events are `EventScope::Internal`. Publication is the **caller's** job after commit: a custom Process node that holds the command's response hands its events to a transport, or an Event ◇ node announces a Domain event with `NodeResult::route(Route::OnTrue)->withEvents(...)` — the events travel with the result, the handler collects those of a successful run as `EventScope::Domain` on the process response (see `generated-code-recipes` §1). `getEvents(?EventScope $scope = null)` filters by scope; with no argument it returns all scopes. `EventScope` is a `jardissupport/contracts` enum.

`DomainResponse`/`ContextResponse` (the Response pair), `TransformResponse` (the envelope mapper) and `BuildResponseData` (how a Process answer becomes the envelope's `data`) are **package classes of `jardissupport/response`** (`JardisSupport\Response\Data\Response\`, `JardisSupport\Response\Handler\Response\`; skill `support-response`) — the generated `{Domain}Context` only reaches them through `result()` / `transformer()`. The clock of a run is PSR-20: `{Domain}Context::clock()` resolves `SystemClock` through the kernel seam, and it stamps the envelope and the columns marked `auto: created|modified` in `Schema.json` (read ONCE per write); a test or a deployment substitutes it through the container key `CLOSURE_STAND_INS` (`{Domain}Context::CLOSURE_STAND_INS`, a map `className => stand-in`, e.g. a `FixedClock` under `SystemClock`). The `DomainResponseInterface`/`ContextResponseInterface` contracts, the `ResponseStatus` enum, and `EventScope` live in `jardissupport/contracts` (no dedicated dev-skill).

