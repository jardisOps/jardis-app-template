---
name: design-domain-cut
description: Use before the analysis or concept of any feature, bug fix or new application in a Jardis project — decide which subdomain and bounded context owns the change, where boundaries run, how contexts talk, and how aggregates are cut before a schema exists.
zone: pre
persona: A
profile: jardis
prerequisites: [foundation-working-principles]
next: [design-draft-schema, design-model-capabilities, design-headless-mcp]
---

This skill guides the thinking. Which tool setting carries a decision is in `design-model-capabilities`, how to store it in `design-headless-mcp`.

## Scope

Every Jardis solution is Domain-Driven Design, from the smallest bug fix to a new application. The questions are answered in this order, and none is skipped:

**subdomain → bounded context (BC) → relationships → aggregate → only then schema, process, code.**

- A BC is the boundary in which one model and one language hold. It owns its data. BCs are hard-decoupled: they talk only through the API each one offers (in Jardis its doors) or through announced events, never through foreign tables or aggregates.
- An aggregate is the smallest set of data that must be correct together after every command. It follows from rules, not from tables or screens.
- **The project concept fixes** the boundaries, the data and aggregates of each BC, the APIs and the relationships, and they are binding. Without one, the context map, canvases and glossary hold them.
- **A topic fixes only the inside of its one BC.** It moves no boundary. If one does not fit, the topic stops at that point and the question goes back to the project concept and to the human.

Statements marked **(house rule)** here and in `reference/` are Jardis' own derivation, not taken from the literature.

### 1. Maintenance: feature or bug

Read glossary, canvas, context map and the aggregates of the BC first. Then answer; for a small task the short form of §3 is enough.

**Every change**

1. Whose rule or data is this? Name the BC by the rule that changes, not by the screen that shows it.
2. Do the words mean the same in the glossary of that BC?
3. Which aggregate protects the rule, and which commands can break it?
4. Does the answer need a neighbour? Then through its door or event, never past it.

**Feature, in addition**

5. Extend what exists only if the responsibility and the invariant belong there. Otherwise: a new aggregate, or a question about the boundary (`reference/boundaries.md`).
6. Several BCs concerned? One part per owner, one topic each, joined by the contract between them.

**Bug, in addition**

5. Should the faulty place have this job at all? If another BC, aggregate or the database already owns it, the code goes away instead of being repaired.
6. Is the rule wrong, or missing at one of the commands that can break it? Fix it for all of them.
7. Do bugs keep hitting the same two BCs together? Report it as a sign of a wrong boundary; do not fix it inside the bug.

A one-line change is answered in one sentence: *"Billing owns the due date; aggregate Invoice, rule 'due 14 days after issue', commands Create and Update; no boundary touched."*

### 2. New application or new BC

Iterate. Everything inferred from a document is an assumption and is marked as one.

1. **Purpose** — business model, users, benefit, what it is not, in a few sentences.
2. **Events** — what happens in the business, in past tense and in order, each with trigger, actor, rule and source.
3. **Glossary** — every term with its meaning. Words with two meanings and things with two names are marked, not smoothed over: they show boundaries.
4. **Subdomains** — group by business capability; classify as core, supporting or generic, with the reason.
5. **BC candidates in at least two variants**, a coarser and a finer one → `reference/boundaries.md`.
6. **Relationships**, external systems included: direction, pattern, call or event → `reference/relationships.md`.
7. **Aggregates per BC**: names, invariants, data they own → `reference/aggregates.md`. In the project concept only as deep as needed to prove the boundary; the inside follows in the topics.
8. **Stress test** — play three to five end-to-end flows, one with a failure, through each variant as messages between BCs. Much back and forth, a circle, or a rule that needs two BCs at once: back to step 5.
9. **Present** — recommendation, rejected variant with reason, assumptions, and the questions whose answer would change the cut. The human decides; schema work starts only then.

### 3. Result (mandatory)

**Maintenance** — in the analysis, or in the commit or report when there is no document:

```markdown
- **Owner:** <subdomain> / <BC>, because <rule or data it owns>
- **Aggregate and rule:** <aggregate>: <rule>; commands that can break it: <list>
- **Neighbours:** none | <BC or system>: <call or event, through which door>
- **Boundary:** unchanged | does not fit: <question for the human>
```

**New application** — section of the project concept:

```markdown
## Domain cut
### Subdomains
| Subdomain | core / supporting / generic | Reason |
### Bounded contexts
#### <BC> (<subdomain>)
- **Purpose:** <two sentences, no technology>
- **Owns:** <data only this BC changes>
- **Aggregates:** <name: invariant that holds it together>
- **API:** <what others may ask or order; events it announces; who may call it>
- **Relationships:** <neighbour: direction, pattern, call or event>
### External systems
| System | Used for | Direction, pattern | Call or event |
### Assumptions
| Assumption | What changes if it is wrong |
### Rejected variant
<the other cut and why it lost>
```

Data and aggregates of a planned BC live in this section: its canvas has no field for them.

### 4. What only the human decides

These are never settled by the AI, also when the human has given a general permission to go on alone:

- drawing, moving or removing a boundary;
- which BC owns a datum;
- opening a door to the outside;
- whether a rule holds at once or may follow later, and how much later;
- expected quantities, when the cut depends on them.

Read the project first; a recorded decision is an answer. If nobody can be reached, write down the question with a recommendation, continue only with work that does not depend on it, and stop there. Never build on the recommendation.

### 5. Navigation

| Question | Leaf |
|---|---|
| Where does a subdomain or BC begin and end? Is this cut wrong? Extend, new BC or move the boundary? | reference/boundaries.md |
| How do two BCs or an external system relate? Call or event? | reference/relationships.md |
| What belongs into one aggregate? Where does a new field, child or rule go? | reference/aggregates.md |

Next: `design-draft-schema` derives the tables from the aggregates; interview and sheet are in `process-concept`.
