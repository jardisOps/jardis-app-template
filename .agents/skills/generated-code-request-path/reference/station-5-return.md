# Station 5 — Return to the handler: projection, failure form, envelope, events

Navigation: back to the index [`SKILL.md`](../SKILL.md) · the other stations are listed there.

The node, query or capsule has produced its result. Station 5 turns it into the answer of the request. Everything that shapes or formats the answer is done by the packages `workflow` and `response` and by the generated door and facade; your code hands over a result and nothing else.

## Guarantees

**Process answer**

- On success `AnswerOutcome` builds `@type` (the process name), `@outcome` (the `gives.name` of the end node that ran) and the `gives` of that end node; on a rejection it builds the failure form. The handler places the events of a successful run on the result with `EventScope::Domain`.
- Nothing is passed through: what an earlier node delivered reaches the answer only if the end node names it in its `gives`; an earlier step stays readable through the getter `{P}Context::{node}()`.
- The facade `{BC}Process::{name}()` cuts the answer to the form of the outcome, the route cuts once more: outside, a `ref` field whose aggregate has no read door in the reader's world is dropped, so the facade may deliver a field that the route does not. Inside (handler, `{P}Context`, nodes) every field is available. Forms, outcome names and the cut per world: `generated-code-recipes/reference/process-answer.md`.

**Query answer**

- A list passes its rows through `ProjectWire` into a `ReadResult` (the sum is lazy: the list counts only when `total()` is read, `ofCountedList` / `ofCappedCountedList` of `jardissupport/response` >= 4.5); time leaves as an ISO string in UTC (`date` as `Y-m-d`, `date-time` as ATOM with `+00:00`), a decimal as a string, a bound value list as a closed enum. A point read maps through the FieldMap `fromAggregate`. The route builds `items`, `total`, `limit` and `offset`; a list filtered by the groups of the session adds `capped: true` when `total` reaches the cap (read `total` then as "at least"). A tenant-marker column stands in no read output.

**Command answer**

- A write answers with reference values, never with objects: the public key of the root plus the references of created children. Inside the BC the answer carries the root `id` in addition when the root has a public key; outside, `ProjectAnswer` (for a process `ProjectOutcome`) drops the `id` as long as a key exists. A token answer is no exception.

**Failure form and envelope**

- The failure forms for 400, 403, 404, 409 and 422 come from one table, identical for aggregate command, route and process; a node only names status, message key and context in its `reject(...)`. The forms and what each context key becomes: `generated-code-workflow-api/reference/answer-and-failure-forms.md`.
- A 5xx becomes a 500 only at the owner of the transaction; a nested run rethrows.
- The envelope is `{status, data, errors, meta}`. `data` is flat and names itself with `@type`; the cause of a node's 4xx stands in `data`, a 500 carries no cause at all (log only): `generated-code-wire-transport/reference/envelope-and-examples.md`. Events never stand in the envelope.
- The caller lays the Domain events of a successful answer into the queue after the commit (`PublishDomainEvents`; the HTTP door through `jardiscore/app`, a console command and the worker by hand). There is no internal event system: nobody reacts inside the run; the own domain reacts only over the queue — the worker hands the event to `<Domain>::events()`, the generated router calls the event handler `{BC}/Process/{P}/Event/Handler/<Event>Handler.php`, whose body is the reaction (`generated-code-recipes` §1). Life-cycle events (`Internal`) never go to the queue. An application without messaging lays nothing, and that is as intended.

## Never

You hand back what your node gives per its `gives`; form, outer cut, time format, failure form and envelope are Jardis's. So you never:

- convert a row, a foreign-BC result or a command answer by hand into the `gives` type, or copy a field of the answer into a second field. Give the value the node declares; the projection does the rest.
- reformat time or decimal values for the wire; `ProjectWire` does it.
- build the envelope, an HTTP status, a `DomainResponse` or a transport response in a node. A node returns a `NodeResult`.
- build a 4xx payload outside the closed table, give a field error a `reason` or `messageKey` of your own, or put a status, an error or an event into `data`.
- read `getData()['<handler>']`, `data.request.fields` or any handler or root level inside `data`; the payload is flat. Do not read a list from the kernel path as an array; it is a `ReadResult`.
- return an object where a reference belongs, or pass the `id` through where the public key stands.
- decide the exits by the presence of a field; the exit is `@outcome`.
- dispatch, publish or listen to an event in a node, and never build an internal event system. An event is attached to the result (`NodeResult::…->withEvents(...)`); publishing it after the commit is delivery code in `App/**`.

## Variants

All paths are relative to the generated tree; `{P}` is a process, `{Agg}` an aggregate, `{Cmd}` a command, `{Name}` a declared name, `{Key}` a public key.

| Form | Where | Differs |
|---|---|---|
| Process with one outcome | `{BC}/Process/{BC}Process.php` | one `OutcomeForm` |
| Process with several outcomes | `{BC}/Process/{BC}Process.php` | one `OutcomeForm` per outcome; OpenAPI `oneOf` with `discriminator` on `@outcome` |
| Second cut at the route | `Api/{Domain}/routes.php` | the outer world has fewer fields than the facade, `ref` fields without a read door are dropped |
| Query list | `{BC}/Model/{Agg}/Query/Handler/Get{Name}Handler.php`, route in `Api/{Domain}/routes.php` | `ReadResult` inside, envelope with `items`, `total`, `limit`, `offset` outside (plus `capped` only on a group-filtered list at the cap) |
| Point read | `{BC}/Model/{Agg}/Query/Handler/Get{Agg}By{Key}Handler.php` | maps through `fromAggregate` |
| Command reference | `{BC}/Model/{Agg}/Command/Handler/{Cmd}.php` | reference values, root `id` only inside |
| Failure form from a node | the node body `Action/{Node}.php` returns `reject(status, messageKey, context)` | the package forms it through the failure table |
