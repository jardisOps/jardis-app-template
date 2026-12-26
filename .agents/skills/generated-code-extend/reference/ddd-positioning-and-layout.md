### 0. DDD positioning

Contents: §0 DDD positioning (table) · §1 generated baseline — facade chain, notation, the one rule, directory tree. Routes and exposed commands (§1) are in `reference/route-convention.md`, the vocabulary glossary (§1) in `reference/vocabulary-glossary.md`.

Jardis uses DDD vocabulary (BC, Aggregate, Domain Event, Repository, VO, Ubiquitous Language) under its own axioms — Closure-Orchestrator (`foundation-architecture` §3) and model-driven generation. See `foundation-architecture` § Positioning for the Functional-DDD stance this skill operates under.

| Rule | Consequence |
|---|---|
| **V11** — no business methods on entities | Behaviour lives in Actions and Domain Services, not on entities. Aggregate invariants are protected by the generated **pipeline**; cross-aggregate behaviour is authored as a **Process** (`{BC}/Process/`). |
| **V12** — responses are `DomainResponse` envelopes with an array payload | One serialisation surface across HTTP / CLI / queue. Typing is the transport adapter's job, not the domain's. The `data` array is flat at the root; inside a read answer the children are typed `{Child}Response` objects (`->`), which `json_encode` serialises like arrays. The generated `{Agg}/Command/Response/{Command}Response.php` classes do **not** change this: they are contract types describing the payload, never a handler return type. |
| **Call chains** | Aggregate reads (public surface): `$bc->{agg}()->get{Agg}ById\|ByIds\|By{Key}\|By{PluralKey}\|{agg}List(...)` (an aggregate WITH a public unique key carries `By{Key}`/`By{PluralKey}` and NO `ById`/`ByIds` on `{Agg}Read` — those two stay family-internal via the kernel seam; one without a key carries `ById`/`ByIds`) — the `{Agg}Read` facade is the call surface, no aggregate-root hop; an aggregate with no read door at `domain` or wider (every read row of its block `closed` in `Doors.json`) has no `{agg}()`/`{Agg}Read` at all and is reached only family-internally. Aggregate writes are **not** on the BC facade — the write facade `{Agg}` is reachable only family-internally, via the kernel seam: `$this->handle({Agg}::class)->{command}($dto)` (typically from a Process node body). BC-level processes (the other half of the public surface): `$bc->process()->{process}($dto)`. A command door at stance `domain` or wider (row of `Doors.json`) is a third entry of the public surface: `$bc->{command}($dto)` (incl. `$bc->create{Agg}($dto)`; the Rules-Layer exception). A column declared `computed` in `Aggregate.json` is in no Create/Set/Add/Update command or request body; its one write path is the family-internal `$this->handle({Agg}::class)->set{Entity}Computed($dto)` (raises its own `{Agg}[{Fragment}]ComputedUpdated` event like every command, no outer door — `generated-code-recipes` Recipe 13). Taxonomy is discoverable; `handle()` / ClassVersion resolution anchors at each level. |

Upheld without compromise: aggregates are transaction boundaries with a single root; BCs are strict language boundaries (V6). The aggregate is **100 % generated** — you do not extend it in place. A Rich-Model instinct (custom validation, a VO, a domain service, coordinating two aggregates) is satisfied by **modelling a Process** in the Process Designer, never by editing the aggregate tree.

When Domain logic needs a Jardis runtime tool (cache, mail, queue, repository, HTTP client, …), look up the responsible package skill in §8 (Toolbox) before re-deriving the API.

### 1. Generated baseline — Platform-free hermetic layout

Facade chain: Domain → BC → **Aggregate Read facade** (`{Agg}Read`, reached via `$bc->{agg}()`) → query method — this is the BC facade's public surface, plus a parallel Domain → BC → Process facade → process chain (`$bc->process()`) and one direct method per command door at `domain` or wider (`$bc->{command}($dto)`, delegating into the command handler). The **Aggregate Write facade** (`{Agg}`, same directory) hosts the commands; it sits behind the kernel seam (`handle()`/`context()`) and is reachable only from inside the Context family (classes extending the Domain Context) — never from the BC facade. Example: aggregate `Counter` in BC `Counter` in domain `MeterDevice`.

**Notation:** aggregate code lives under `{BC}/Model/{Agg}/`; this skill abbreviates that directory as `{Agg}/`. Processes live one level up, under `{BC}/Process/` — a sibling of `{BC}/Model/`, **not** under any aggregate.

**The one rule:** The **entire** `{Agg}/` tree (`{BC}/Model/{Agg}/…`) is regenerated on every build (ForceOverwrite per file) — never edit anything inside it. (The collector segment is named `Model/`, not `Aggregate/`: a BC-wide build cleans up a left-over `{BC}/Aggregate/` tree and rewrites dev-code imports of `…\Aggregate\{Agg}\…` to `…\Model\{Agg}\…`.) There is **no `Platform/` segment**, in neither path nor namespace; the directory `{Agg}/` *is* the hermetic generator output. The directory hosts **two** facades, write and read (note below the tree); the seam to the write facade is explained in `reference/vocabulary-glossary.md` (row Kernel seam). Hand code stands only at the places of the one table in §10 — never in the aggregate tree. The Generator emits the command-path segment: `Command/{Name}.php` DTO (`ForceOverwrite`), `Command/Handler/{Name}Handler.php` orchestrator (`ForceOverwrite`), `Command/Handler/Action/<NodeClass>.php` node stubs (`CreateIfNotExists` + `@node-id` body-preserve for custom and sub-process nodes), and event-data classes under `Event/` (`ForceOverwrite`, hermetic). Custom-node stubs are `CreateIfNotExists` with `@node-id` body-preserve, where your process logic lives. A versioned variant (`v{N}/` subdir) exists only for a stub class, never for a hermetic one (§2, `reference/customization-and-places.md`).

```
src/                                              ← namespace root = <Domain>
├── <Domain>.php                                  ← Domain facade — Generated, ForceOverwrite
│                                                    (carries the classVersion() override → LoadClassFromSubDirectory)
├── <Domain>Context.php                           ← generated hermetic Context base (implements GeneratedContextInterface, no package base class) — Generated, ForceOverwrite
├── <Domain>EventRouter.php                       ← router of the domain events (only with an Event ◇ node in the domain; reached via
│                                                    <Domain>::events(), topic `{domain}.events`) — Generated, ForceOverwrite
└── <BC>/
    ├── <BC>.php                                  ← BC facade — Generated, ForceOverwrite
    │                                                (exposes ->{agg}() and ->process(), plus one
    │                                                 direct method per command door at `domain` or wider
    │                                                 — the Rules-Layer exception)
    ├── Closure/                                   ← ★ HAND-CODE PLACE — BC-level Closure catalog (sibling of Process/)
    │   ├── <RuleName>.php                        ← Closure stub, DeveloperOwned (tag RuleClass)
    │   │                                            __invoke(...) — 0..n typed parameters per the
    │   │                                            catalog's declared `input[]`, returns the judgement
    │   │                                            `RuleResult` or a plain scalar per `output` (own BC
    │   │                                            only via the kernel seam, M9) ← your logic
    │   ├── Guard/Guard<Command>.php               ← hermetic AND-chain closure per bound endpoint
    │   │                                            — Generated, ForceOverwrite
    │   └── v{N}/<RuleName>.php                   ← versioned Closure override, ClassVersion-resolved
    ├── Service/                                  ← ★ HAND-CODE PLACE — Domain Services (sibling of Closure/ and Process/), the one location
    │   ├── <ServiceName>.php                     ← Domain Service stub, body yours (own BC read-only; a foreign BC only through its doors, §10)
    │   └── v{N}/<ServiceName>.php                ← versioned Service override, ClassVersion-resolved
    ├── Process/                                  ← BC-level Processes (siblings of Model/); hand code only in the ★ Action/ node bodies and the ★ Event/Handler/ bodies
    │   ├── <BC>Process.php                       ← Process facade — Generated, ForceOverwrite, HERMETIC
    │   │                                            (thin dispatch, one method per process, no body merge)
    │   └── <Name>/                               ← one process
    │       ├── Command/                          ← Generator-owned (ForceOverwrite, hermetic)
    │       │   ├── <Name>.php                    ← Input DTO
    │       │   └── Handler/
    │       │       ├── <Name>Handler.php         ← the door; the graph is its definition()
    │       │       │                                (regenerated, not edited)
    │       │       ├── <Name>Context.php         ← typed run view, one getter per node
    │       │       ├── <Name>Validator.php       ← input gate (only when the input carries a rule)
    │       │       ├── <Name><Value>.php         ← object value of a `gives` with fields
    │       │       └── Action/<NodeClass>.php    ← Node stubs, one file per node
    │       │                                        (custom: CreateIfNotExists + @node-id body-preserve;
    │       │                                         sub-process: CreateIfNotExists + @node-id body-preserve,
    │       │                                         typed Dev-Stub — see generated-code-recipes §2 Recipe 8) ← your logic
    │       └── Event/<EventClass>.php            ← Event-data classes (Generator, ForceOverwrite)
    │           └── Handler/<EventClass>Handler.php  ← ★ event-handler stub, one per Event ◇ node (header-aware merge,
    │                                                    @node-id; the reaction to the event from the queue) ← your logic
    ├── FieldMap.php                              ← ★ BC-LEVEL FieldMap — Generated, ForceOverwrite
    │                                                (ONE per BC, namespace <Domain>\<BC>; one {table}Columns() method per BC table, all BC tables)
    ├── Data/<ValueListName>.php                  ← value-list enum, one per entry of the BC's ValueLists.json — Generated, ForceOverwrite
    ├── Entity/                                   ← ★ BC-LEVEL schema layer — Generated, ForceOverwrite
    │   ├── <Entity>.php                          ←   persistence entity (#[Table]/#[Column]), one per BC table
    │   └── Validation/<Entity>Validator.php      ←   field-level validator, one per BC table
    └── Model/<Agg>/                              ← ★ GENERATED, NEVER EDIT (whole tree ForceOverwrite)
        ├── <Agg>.php                             ← WRITE facade (extends <Domain>Context), hosts inline
        │                                           Command methods; family-internal only       
        │                                           ($this->handle(<Agg>::class) — no BC-facade accessor)
        ├── <Agg>Read.php                         ← READ facade (extends <Domain>Context), hosts inline
        │                                           Query/list methods; reached via $bc->{agg}() (the public surface)
        ├── Aggregate/{<Agg>.php, Entity/<Entity>.php, Action/{Set,Add,Remove}<Entity>.php}   ← DOMAIN aggregate entity (#[Aggregate]/#[Relation]) — distinct from the BC-root persistence Entity above
        ├── Command/{<DTO>.php}  +  Handler/{Create<Agg>,{Set,Add,Remove}<Entity>}.php  +  Handler/Action/{Build*Data,HydrateCreate<Agg>Entities}.php  +  Validation/{<DTO>Validator,Validate<Action>}.php
        ├── Query/{<Agg>ById,<Agg>ByIds,<Agg>By<Key>,<Agg>By<PluralKey>,<Agg>By<Custom>…,<Agg>ListFilter}.php  +  Handler/Get<Agg>{ById,ByIds,By<Key>,By<PluralKey>,By<Custom>…,List}Handler.php  (`By<PluralKey>` only with a unique key)
        ├── Event/{<Agg>{Created,Removed,Updated,…}.php, <Agg>Events.php}
        └── Repository/{<Agg>Repository,Query<Agg>{ById,ByIds,By<Key>,By<PluralKey>,…},Transform<Agg>,Validate<Agg>,Persist<Agg>,Query<Agg>Additions,Query<Agg>List}.php
```

> **Note:** there is no `{Agg}/Api/` directory and no `Platform/` directory. The aggregate use-case API surface is split across two sibling facades in the same directory: the **write** facade `{Agg}/{Agg}.php` (FQN `<Domain>\<BC>\Model\<Agg>\<Agg>`, Commands, family-internal via the kernel seam) and the **read** facade `{Agg}/{Agg}Read.php` (FQN `…\<Agg>\<Agg>Read`, Queries/lists, reached directly via `$bc->{agg}()` — the public surface). When BC and aggregate share a name, the BC facade imports the read facade under an alias `{Agg}AggregateRead` (e.g. `CounterAggregateRead`) to avoid a class-name collision with the BC's own class name; the accessor itself stays `{agg}()` either way (same pattern the write facade already used: `{Agg}Aggregate`). The Events registry lives under `{Agg}/Event/{Agg}Events.php`. **Processes** are BC-level (`{BC}/Process/{Name}/`, sibling of `{BC}/Model/`), reached via `$bc->process()->{process}()` through the hermetic `{BC}Process` facade. The process follows the same segment convention as the aggregate: Generator emits `Command/` (DTO + `Handler/` + `Handler/Action/`) and `Event/`; hand code stands only in the node bodies of `Handler/Action/` and the event-handler bodies of `Event/Handler/` (§10).
