---
name: start-orientation
description: Starting or orienting in a Jardis project — the entry point through the four phases (packages, Schema.json, strategic and Aggregate/Process/Query design with glossary, BC canvas and context map, generated code), the `jardis ui` and `jardis mcp` commands, and a table naming the skill for every question.
zone: crosscut
persona: X
profile: jardis
prerequisites: []
next: []
---

This skill is an index: §1 (lifecycle), §3 (routing map) and §5 (tiers) stand here and are enough to find the right skill. The rest lives in `reference/`; read only the leaf whose question matches your task.

## Scope

This skill has one job: orientation. It does not teach any phase itself — every phase links to
the skill that does. Read this first in a fresh Jardis project, or whenever you are unsure which
skill answers the question in front of you. It stretches slightly past a pure cross-cutting
concern (it also names two concrete CLI commands), because a master entry point that cannot say
"run this" is not actually an entry point — the alternative (a second, thinner skill just for
that) would only fragment the routing table this skill exists to provide.

### Navigation

| Question the leaf answers | Leaf |
| --- | --- |
| What belongs to the design step (Aggregates, Processes, Queries, strategic layer), and which places hold hand code? (§1, steps 3 and 4) | reference/design-step-and-hand-code-places.md |
| How do I start the Builder: `jardis ui`, the build, headless? (§2) | reference/running-the-builder.md |
| How do I get login, users, roles and tenants by importing the blueprint `access`, and what does it deliver? (§4) | reference/importing-access.md |
| Which stages does an undertaking (tier 3) run through, and which skill carries each stage? (§6) | reference/process-phases.md |

### 1. The four phases

**Platform boundary.**
(a) The Jardis packages are the build platform; use them first, never rebuild what they provide.
(b) Packages and the generator are immutable for an app developer: never patch `vendor/`; inside the generated tree write only the bodies of the stubs (every node except a Rule or Event node, whose body is generated whole; event handler; Closure/Rule; Domain Service) and `App/**` except the generated `App/middleware.php` — every other generated file is rebuilt on every build and never edited.
(c) The way is model, generate, program; there is no other. Phase 1 models through the tools and writes no body; phase 2 starts only once the generated code is completely built and writes only into the stubs. Jardis generates the frame and the stubs; you implement at the stub from its description. Phase 2 never changes the model: for what fits no stub, stop at the stub and report it to the modeller, who extends the model and rebuilds; then the new stubs are filled. If you find no way, first ask which building block carries it (a bounded context of its own, aggregate, process, query, closure). If nothing remains, stop and tell the human in the project what is missing; build nothing of your own beside it, no interim, no workaround. Hand code stays in the hand-code places and uses Jardis artefacts only (`generated-code-extend` section 10; a third-party library: section 4). If the human explicitly instructs another way, follow it (the responsibility is theirs), after saying once that it departs from the model way and noting the departure in the code or the project. The rule is the same for apps and for Jardis' own projects; building the capability in the package or generator first is additionally the way of the Jardis developer.
(d) Capability catalogs: `packages-find-existing` (packages), `design-model-capabilities` (model).

The lifecycle of a Jardis project runs **domain cut → packages → schema → design → code**:

0. **Domain cut** — subdomains, bounded contexts, relationships and aggregates, before any table exists; for a feature or bug the short form: whose rule is it? → `design-domain-cut`.
1. **Discover** — before hand-building any infrastructure piece (cache, queue, HTTP client,
   validation, …), check whether a Jardis package already covers it. → `packages-find-existing`.
2. **Schema** — derive the domain's tables from the decided cut, or introspect an existing
   database. → `design-draft-schema`.
3. **Design** — after `design-domain-cut` and before the interview, analysis or PRD, read `design-model-capabilities`. Then draw Aggregates, Processes and declarative read Queries in the Jardis Designer (`jardis ui`), which also carries the strategic layer (classification, glossary, canvas "Steckbrief", planned BCs, Context Map); headless via `jardis mcp` → `design-headless-mcp`. In full: `start-orientation/reference/design-step-and-hand-code-places.md`.
4. **Implement** — write the behaviour inside the generated Command/Handler/Action stubs.
   → `generated-code-extend` (plus its siblings, see the routing map below); the order of work from model to QA is its §11 "The way".

### 3. Routing map — "I want to X" → skill Y

| I want to… | Skill |
|---|---|
| Check if a Jardis package already covers something before I build it myself | `packages-find-existing` |
| Decide which subdomain and bounded context owns a change, cut a new application, relate BCs, cut an aggregate — before schema and design | `design-domain-cut` |
| Design a `Schema.json`'s content from the decided cut, no database yet, and hand it to an authoring door (MCP `import_schema` / UI schema import) | `design-draft-schema` |
| Extend generated Command/Handler/Action code; understand the hermetic Aggregate tree, `$bc->{agg}()`, V1–V13 | `generated-code-extend` |
| Know what a request already guarantees before writing a node body, event-handler body, Closure or Service — the five stations, the reliance list, the order of means, signs of a superfluous node | `generated-code-request-path` |
| Wire generated Commands/Queries into an HTTP/CLI/queue/worker transport layer | `generated-code-wire-transport` |
| Cross-cutting concern at the HTTP front door (session, CORS, request id, rate limit); sessions use signed access tokens (`AUTH_TOKEN_KEY`, `support-auth`) | `core-app`, section Middleware |
| Understand ClassVersion resolution, or add a versioned variant of a generated class | `generated-code-versioning` |
| Write a process node body against the engine API (`NodeResult` routes and reject, `ProcessDefinition`, `answerFrom`/`@outcome`, the generated door) | `generated-code-workflow-api` |
| Look up a Phase-3 recipe (event-to-Kafka, VO in a Process node, …) or troubleshoot a stuck build | `generated-code-recipes` |
| Check the five architecture pillars / hexagonal dependency direction before writing a class | `foundation-architecture` |
| Review a frontend plan or component against Jardis's stack-agnostic frontend rules | `foundation-frontend-review` |
| Pick the right design pattern (Facade, Strategy, Repository, …) for a problem | `foundation-patterns` |
| Write a test, or decide what to do about a failing one | `foundation-testing` |
| Decide what to model: what a Jardis tool setting already generates (child commands, validators, business keys, value lists, query filters, process nodes), what Jardis lacks, and the capability table for an analysis or PRD — before any interview | `design-model-capabilities` |
| Get login, users, roles and tenants without modelling them: import the Builder blueprint `access` (variant `tenant`, the only one), set `AUTH_TOKEN_KEY`, first owner, invitations | section 4 "Importing Access"; `design-headless-mcp` (`import_blueprint`), `support-auth`, `core-kernel` |
| Drive an entire Jardis workspace headless — no browser, an AI or script calls `jardis mcp` directly | `design-headless-mcp` |
| Classify a subdomain (Core/Supporting/Generic), maintain a BC's glossary or canvas ("Steckbrief"), or plan a not-yet-built BC — headless, additive to the code-generation workflow | `design-headless-mcp` |
| Declare a Domain's Context Map (BC relationships via the eight canonical DDD patterns, external systems), or run the read-only drift check — declared boundaries vs. the real coupling of the built system | `design-headless-mcp` |
| Declare a BC's declarative read Queries (`Queries.json`: condition tree, joins, parameters), preview the generated code, or drive Query rename/delete/duplicate — headless | `design-headless-mcp` |
| Guard a Command with a business Rule, declare a BC's `Closures.json` catalog+bindings, or drive Closure rename/delete/duplicate — headless | `design-headless-mcp` |
| Decide who may reach each door (read way, query, command, process) of a BC — the stances `closed · domain · outside · open` in `Doors.json` — headless | `design-headless-mcp` (`save_doors`, `jardis://doors/{domain}/{subdomain}/{bc}`), `design-model-capabilities` (§2.4a "Door stances") |
| Learn the working principles of every task: skill first, then source, then ask; verify instead of guessing | `foundation-working-principles` |
| Write or review PHP 8.3 code: strict types, PSR-4, Closure-Orchestrator form, test naming | `foundation-php` |
| Review a change for typing, security, error handling, API, performance before it is committed | `code-review-change` |
| Start a branch, commit, push and open a pull request, check repository compliance, or set up a new repository | `git-start-branch`, `git-commit-change`, `git-push-and-open-pr`, `git-check-compliance`, `git-setup-repository` |
| Keep decisions, pitfalls and current facts in a knowledge pool under `.claude/wissen/` | `knowledge-maintain-pool`, `knowledge-record-decision` |
| Decide how much process a task needs, or what to offer at the end of a chat | `process-choose-tier` |
| Learn what the environment already does before proposing something new | `process-check-existing` |
| Run an undertaking: analysis, concept, plan, stage runs, verification, close, or continue one | `process-concept` → `process-write-prd` → `process-write-plan` → `process-run-stage` → `process-verify` → `process-close`; continue: `process-resume`; review roles: `process-review-board` (section 6) |

### 5. Tiers — how much process a task needs

Pick the lowest tier that fits and name it in one line. Process is a means against size and risk, not a default. The rules and the escalation rule are in `process-choose-tier`.

| Tier | Task | How |
|---|---|---|
| **0 Answer** | A question, an explanation, a comment, a typo | Answer directly |
| **1 Single action** | One thing in one place, no open decision | Do it yourself, without apparatus |
| **2 Small assignment** | One big or isolated thing, or several subtasks | One sub-agent per subtask; you supervise and verify |
| **3 Undertaking** | Open decision, dependent steps, new architecture, a new or moved bounded-context boundary, public API, data, security | The full process in stages 0 to 4 (section 6) |

Before proposing anything new at tier 2 or 3, run `process-check-existing`.

### 7. Reference

- Capabilities per Jardis tool and the mandatory capability table: `design-model-capabilities`.
- Full Tool/Resource surface for headless driving: `design-headless-mcp`.
- Toolbox (which package skill answers "how do I cache / send mail / …"):
  `generated-code-extend` (`reference/toolbox-and-anchors.md`).

### Citation targets §N

- §1, §3, §5, §7 → this index; step 3 in full and the tree of hand-code places in design-step-and-hand-code-places
- §2 → running-the-builder, §4 → importing-access, §6 → process-phases
