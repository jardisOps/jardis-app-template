#### 2.5 Process

What the process validator refuses, per node form. The settings, node kinds and edges themselves are in `design-model-capabilities/reference/process-settings.md`.

**What a node cannot do.** The block below is generated from the rule catalog of the Builder (the short sentence of every rule that bites at a node): per node form, and once for every node and for the end node, what the process validator refuses - model a node so that none of these lines applies to it. Do not edit it by hand.

<!-- generat:begin prozess-kann-nicht (internal/docgen/prozess_kann_nicht.go from the rule catalog of internal/definition/validation; regenerate: make prozess-kann-nicht; do not edit by hand) -->
##### Every node

- `SHAPE-1` (warning) — A node's `consumedCalls[].dtoShape` entry should not leave `type` empty or use a type outside the column type vocabulary of the schema.
- `SHAPE-2` (blocker) — A node's `consumedCalls[].dtoShape` entry must not leave `name` empty or repeat a name already used in the same `dtoShape` list.
- `V-18` (blocker) — A node cannot leave `name` empty: every node needs one, a sub-process node included.
- `V-CONSUMED-EXISTS` (blocker) — A node cannot list in `consumedCalls` a missing façade, nor a method its built façade lacks. Into another bounded context it calls only a door the owner's Doors.json sets to `domain` or wider: name one from the owner's door list instead.
- `V-EVT-CALL-UNIQUE` (blocker) — A node cannot list the same call twice in `consumedCalls` (same façade and same `dtoType`, else `method`, ignoring the case of the first letter).
- `V-NODE-REJECT-DEFAULT` (warning) — A node cannot leave 404 out of `rejects` when it meets an unknown record: a rule or command loading it, a sub-process reaching one, or a single-record read (`{agg}ById`, `{agg}By{Key}`; as a call `get{Agg}ById`, `get{Agg}By{Key}`). Add `{status: 404, messageKey}` to `rejects` instead.
- `V-NODE-REJECT-STATUS` (blocker) — A node cannot declare a `rejects[].status` other than 400, 401, 404, 405, 409 or 422. 403 is the door's answer, never a node's.
- `V-NODE-RULEMODE` (blocker) — A node cannot set `ruleMode` to any word but `guard` or `decision`; leave it out to mean `guard`.
- `V-PROC-ACCESS-5` (blocker) — A node cannot call `Share{Agg}` in `consumedCalls` unless the aggregate has protection of its own and its row `Share{Agg}` in the own Doors.json stands at `domain` or wider. Sharing into another bounded context is never possible.
- `V-PROC-ANSWER-2` (blocker) — A node on the way to an end node cannot call a door of another bounded context whose owner's door list cannot be loaded or lacks that door, nor a `subProcess` that resolves to no process here; a foreign `ref` needs a loadable owner list.
- `V-PROC-ANSWER-3` (blocker) — A `gives.fields[].ref` must stand at `kind: value`, be spelled `Agg` or `Subdomain.BC.Agg` in PascalCase, name an aggregate root of this domain, and the field `type` must fit that root's key. A `list` field cannot have `type: json`.
- `V-PROC-GIVES-1` (blocker) — A node cannot leave out `gives`, a known `kind` or its `name` (only `nothing` may omit it, never at an end node). A `rowsOf` field must be `type: json` and name a valid query on an aggregate of this bounded context.
- `V-PROC-GIVES-2` (blocker) — `gives.kind`: action aggregate (if it reads), value, nothing; command call identifier, nothing (list command: value, nothing); cross-BC, external call value, nothing; rule, event nothing; query aggregate, value; sub-process from its target. Read in one node and call the command in the next instead.
- `V-PROC-GIVES-3` (blocker) — A `gives.name` is one kind and one type; for another kind or type, choose another name instead. Unless the node gives `nothing`, it is not `input`, `@type`, `@outcome`, `context`, `handler` or `validator`; no `gives.fields[]` entry is `@type` or `@outcome`.
- `V-PROC-NAME-CASE` (warning) — A node `name` should be PascalCase, a capital letter followed by letters and digits only; otherwise the generated name differs from the model name.
- `V-QRY-1` (blocker) — A node's `reads[].query` cannot be empty or name a query its bounded context does not offer: a Queries.json entry, a query variant in Source.json, or the internal read base (by id, by ids, by key or by keys) of an aggregate of this bounded context.
- `V-QRY-1-NEEDS` (warning) — A node's `reads[].needs` should carry only the tags `statusFilter`, `dateInterval` and `identifierChain`.
- `V-QRY-2` (blocker) — A node's `reads[].binds` cannot name a parameter the referenced query does not declare.
- `V-QRY-3` (warning) — A node's `reads[]` entry with `needs: [statusFilter]` should reference a query whose filter mentions an enum-typed column of the schema.
- `V-XDOMAIN-TARGET` (blocker) — A node cannot name a target outside its own domain: the first segment of each `consumedCalls[].facade` and `gives.fields[].ref` must be a subdomain of this domain, unique in the workspace. Reach another system through an `externalCall` node, keep a foreign key as a field without `ref`.

##### Action node

Recognized by: none of `mode: async`, `subProcess`, `crossBcCall`, `externalCall`, `rule` is set, no `consumedCalls` entry leads into another bounded context, `nodeKind` is not `query` and no `consumedCalls` entry carries a command (`dtoType`).

- `V-40` (suggestion) — A node other than a sub-process or Event node must not leave `description` empty: it is the context for writing the node body.
- `V-41` (suggestion) — A node's `description` must not start with the marker `@todo iteration-pending`.
- `V-EVT-SYNC-NODE` (blocker) — A `mode: sync` node cannot carry `eventFields`; they belong only on an Event node (`mode: async`).
- `V-NODE-KIND` (warning) — A node cannot set `nodeKind` to a value other than `decision`, `action` or `query`; leave it out instead if none fits.
- `V-PROC-DUPCHECK` (warning) — An action, command call or query node must not declare a `rejects` entry with status 400; input fields are checked at the process door and in the command. State a business condition as a rule node (422) instead.

##### Command call node

Recognized by: none of `mode: async`, `subProcess`, `crossBcCall`, `externalCall`, `rule` is set, no `consumedCalls` entry leads into another bounded context, `nodeKind` is not `query` and a `consumedCalls` entry carries a command (`dtoType`).

- `V-40` (suggestion) — A node other than a sub-process or Event node must not leave `description` empty: it is the context for writing the node body.
- `V-41` (suggestion) — A node's `description` must not start with the marker `@todo iteration-pending`.
- `V-CALC-5` (warning) — A node cannot set the computed values of an aggregate written before it without reading it: the write answers only with reference values. Add the single-record read base of that aggregate to its `reads` instead.
- `V-EVT-SYNC-NODE` (blocker) — A `mode: sync` node cannot carry `eventFields`; they belong only on an Event node (`mode: async`).
- `V-NODE-KIND` (warning) — A node cannot set `nodeKind` to a value other than `decision`, `action` or `query`; leave it out instead if none fits.
- `V-PROC-DUPCHECK` (warning) — An action, command call or query node must not declare a `rejects` entry with status 400; input fields are checked at the process door and in the command. State a business condition as a rule node (422) instead.

##### Sub-process node

Recognized by: `subProcess` is set (and `mode` is not `async`).

- `V-5` (warning) — A sub-process node cannot also carry a `description`; `subProcess` and `description` exclude each other.
- `V-7'` (blocker) — A sub-process node cannot name in `subProcess` a process that does not exist in the own bounded context.
- `V-9` (blocker) — A sub-process node cannot name its own process in `subProcess`.
- `V-EVT-SYNC-NODE` (blocker) — A `mode: sync` node cannot carry `eventFields`; they belong only on an Event node (`mode: async`).
- `V-NODE-KIND` (warning) — A node cannot set `nodeKind` to a value other than `decision`, `action` or `query`; leave it out instead if none fits.
- `V-NODE-SPEC-XOR` (blocker) — A node cannot set more than one of `subProcess`, `crossBcCall`, `externalCall` and `rule`, and an Event node (`mode: async`) cannot set any of them.
- `V-PROC-GIVES-4` (blocker) — A sub-process node cannot start a chain of sub-processes that leads back into a process already on it (A calls B, B calls A).
- `V-SUBPROC-400-BOUNDARY` (suggestion) — A sub-process node cannot map the inner process's validation errors onto the outer input: they reach the caller unchanged, with the field paths of the sub-process input. A standing hint, nothing to fix.

##### Cross-BC call node

Recognized by: `crossBcCall` is set, or a `consumedCalls` entry leads into another bounded context while none of `mode: async`, `subProcess`, `externalCall`, `rule` is set.

- `V-40` (suggestion) — A node other than a sub-process or Event node must not leave `description` empty: it is the context for writing the node body.
- `V-41` (suggestion) — A node's `description` must not start with the marker `@todo iteration-pending`.
- `V-EVT-SYNC-NODE` (blocker) — A `mode: sync` node cannot carry `eventFields`; they belong only on an Event node (`mode: async`).
- `V-NODE-KIND` (warning) — A node cannot set `nodeKind` to a value other than `decision`, `action` or `query`; leave it out instead if none fits.
- `V-NODE-SPEC-XOR` (blocker) — A node cannot set more than one of `subProcess`, `crossBcCall`, `externalCall` and `rule`, and an Event node (`mode: async`) cannot set any of them.
- `V-SVC-NAME` (blocker) — A cross-BC call or external call node cannot use a service name that is no valid identifier or that matches an aggregate, command or query of its bounded context, a `service` closure, or the service of a node of the other of these two forms.
- `V-SVC-NAME-CASE` (warning) — A cross-BC call or external call node should not carry an authored service name (`crossBcCall`, `externalCall.service`) that is not PascalCase; a name derived from the target is exempt.
- `V-SVC-TARGET-CONSISTENT` (blocker) — A cross-BC call node cannot share its service name with a cross-BC call node of the bounded context that has a different target (facade and call). Give it its own name in `crossBcCall` instead.
- `V-XBC-404-BOUNDARY` (suggestion) — A cross-BC call node cannot hand the foreign bounded context's answer (data, not found, other rejections) to the caller by itself; it arrives only if the hand-written service passes it through. A standing hint, nothing to fix.
- `V-XBC-NO-TARGET` (blocker) — A cross-BC call node cannot be declared while the domain has only one bounded context: there is no other bounded context to call.
- `V-XBC-SAME-BC` (blocker) — A cross-BC call node cannot target its own bounded context: the facade of its first `consumedCalls` entry must lie in another bounded context.

##### External call node

Recognized by: `externalCall` is set (and none of `mode: async`, `subProcess`, `crossBcCall`).

- `V-40` (suggestion) — A node other than a sub-process or Event node must not leave `description` empty: it is the context for writing the node body.
- `V-41` (suggestion) — A node's `description` must not start with the marker `@todo iteration-pending`.
- `V-EVT-SYNC-NODE` (blocker) — A `mode: sync` node cannot carry `eventFields`; they belong only on an Event node (`mode: async`).
- `V-NODE-KIND` (warning) — A node cannot set `nodeKind` to a value other than `decision`, `action` or `query`; leave it out instead if none fits.
- `V-NODE-SPEC-XOR` (blocker) — A node cannot set more than one of `subProcess`, `crossBcCall`, `externalCall` and `rule`, and an Event node (`mode: async`) cannot set any of them.
- `V-SVC-NAME` (blocker) — A cross-BC call or external call node cannot use a service name that is no valid identifier or that matches an aggregate, command or query of its bounded context, a `service` closure, or the service of a node of the other of these two forms.
- `V-SVC-NAME-CASE` (warning) — A cross-BC call or external call node should not carry an authored service name (`crossBcCall`, `externalCall.service`) that is not PascalCase; a name derived from the target is exempt.

##### Rule node

Recognized by: `rule` is set (and none of `mode: async`, `subProcess`, `crossBcCall`, `externalCall`).

- `V-40` (suggestion) — A node other than a sub-process or Event node must not leave `description` empty: it is the context for writing the node body.
- `V-41` (suggestion) — A node's `description` must not start with the marker `@todo iteration-pending`.
- `V-EVT-SYNC-NODE` (blocker) — A `mode: sync` node cannot carry `eventFields`; they belong only on an Event node (`mode: async`).
- `V-NODE-GUARD-ONFALSE` (blocker) — A rule node in guard mode (`ruleMode` `guard` or absent) cannot have an `onFalse` edge: a failed guard answers 422 and ends the run. Set `ruleMode: decision` instead if the rule should route.
- `V-NODE-KIND` (warning) — A node cannot set `nodeKind` to a value other than `decision`, `action` or `query`; leave it out instead if none fits.
- `V-PROC-RULE-ARGS` (blocker) — A rule node's `ruleArgs` must bind each closure input exactly once by name, from a fitting process-input field or a result field of an earlier node every path passes (never an event, sub-process or rule node; a command only from the input). Rule set members match the set's input kinds in order.
- `V-PROC-RULE-ARGS-XOR` (blocker) — A rule node cannot carry both `ruleSubject` and `ruleArgs`: use `ruleSubject` for the one command or aggregate input, or `ruleArgs` for every input.
- `V-PROC-RULE-SUBJECT` (blocker) — A rule node needs `ruleSubject.payloadField` or `ruleArgs` and a closure with `verdict` and an input; a patch command cannot come from a union or list field. `payloadField` must name a process-input field accepting the closure's single command input, or one scalar for its single aggregate input.
- `V-RULE-25` (blocker) — A `service` closure cannot stand where a check belongs: not as the `rule` of a rule node, not in the chain of a command binding, not among the `uses` of a set; hand code calls it.
- `V-RULE-NODE-DOUBLE-BIND` (warning) — A rule node should not use a closure that is already bound to the chain of a command endpoint: the check would run twice.
- `V-RULE-NODE-EXISTS` (blocker) — A rule node cannot name in `rule` a closure that is not declared in the Closures.json catalog of its own bounded context.

##### Event node

Recognized by: `mode: async` - it wins over every other field.

- `V-EVENT-TYPE` (blocker) — An Event node (`mode: async`) cannot set `subProcess`.
- `V-EVT-ARITY` (blocker) — An `eventFields` binding cannot use a command field whose `accepts` commands have identity chains of different depth.
- `V-EVT-LABEL` (blocker) — An `eventFields` label must be a valid identifier, and the event properties it expands to must not collide with another binding or with `eventId` or `occurredAt`.
- `V-EVT-LIST-SINGLETYPE` (blocker) — An `eventFields` binding cannot use a `list: true` command field whose `accepts` names commands of more than one aggregate.
- `V-EVT-MANDATORY-STATION` (warning) — An `eventFields` binding with source kind `latest` cannot take a source node that some path to the Event node can bypass.
- `V-EVT-MIN-ONE` (blocker) — An Event node (`mode: async`) cannot have empty `eventFields`; it needs at least one binding.
- `V-EVT-MULTI-RUN` (warning) — An `eventFields` binding with source kind `latest` cannot take a source node on a cycle, since only its last run binds. Use source kind `all` instead if every result is meant.
- `V-EVT-NODE-CALL-EXISTS` (blocker) — An `eventFields` binding with source kind `latest` or `all` cannot name a `source.facade` and `source.method` that its source node no longer lists in `consumedCalls`.
- `V-EVT-NODE-ELIGIBLE` (blocker) — An `eventFields` binding with source kind `latest` or `all` must point to an aggregate command with identity in the own bounded context. A query, process call, sub-process or Event node, or a call into another bounded context cannot serve.
- `V-EVT-NODE-EXISTS` (blocker) — An `eventFields` binding with source kind `latest` or `all` cannot name a `source.node` that is not a node of the same process.
- `V-EVT-SOURCE-EXISTS` (blocker) — An `eventFields` binding cannot take its `source` from a process input field that no longer exists.
- `V-EVT-SOURCE-IDENTITY` (blocker) — An `eventFields` binding cannot take a scalar input field as `source`, nor a command field accepting a Create whose key is missing or generated by the model. Bind to the creating node with source kind `latest` instead.
- `V-NODE-KIND` (warning) — A node cannot set `nodeKind` to a value other than `decision`, `action` or `query`; leave it out instead if none fits.
- `V-NODE-SPEC-XOR` (blocker) — A node cannot set more than one of `subProcess`, `crossBcCall`, `externalCall` and `rule`, and an Event node (`mode: async`) cannot set any of them.

##### Query node

Recognized by: `nodeKind: query` while none of `mode: async`, `subProcess`, `crossBcCall`, `externalCall`, `rule` is set and no `consumedCalls` entry leads into another bounded context.

- `V-40` (suggestion) — A node other than a sub-process or Event node must not leave `description` empty: it is the context for writing the node body.
- `V-41` (suggestion) — A node's `description` must not start with the marker `@todo iteration-pending`.
- `V-EVT-SYNC-NODE` (blocker) — A `mode: sync` node cannot carry `eventFields`; they belong only on an Event node (`mode: async`).
- `V-PROC-DUPCHECK` (warning) — An action, command call or query node must not declare a `rejects` entry with status 400; input fields are checked at the process door and in the command. State a business condition as a rule node (422) instead.

##### End node (position)

- `V-PROC-ANSWER-1` (blocker) — An end node carries a `ref` field per aggregate written before it (a `list` unless provably one record), none for one only read. Instead of a hand-filled field, each writer gives `identifier` (one call) or a `ref` field (a list if it writes several); a call-free end node gets it bound.
- `V-PROC-ANSWER-5` (blocker) — An end node cannot give `kind: aggregate` or a scalar `value` (a `type` without `fields`). Give `value` with `fields`, `identifier` or `nothing` instead.
- `V-PROC-OUTCOME-1` (blocker) — Two end nodes cannot share a `gives.name` unless their answers have the same form: the same `kind` and, per field, the same `name`, `type`, `nullable`, `list`, `ref` and `rowsOf`.
- `V-PROC-OUTCOME-2` (blocker) — An end node's `gives.name` must start with a lowercase letter, hold only letters and digits, and be at most 64 characters long.
<!-- generat:end prozess-kann-nicht -->
