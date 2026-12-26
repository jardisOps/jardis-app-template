# Relationships between bounded contexts

Upstream is the side whose decisions affect the success of the other, hardly the reverse [EV]. That is about influence, not about who calls whom. The map shows the actual state first.

## Which pattern

| Pattern | When | Caution |
|---|---|---|
| **Customer/Supplier** | upstream could live alone but plans for the needs of downstream | needs a real say for downstream |
| **Open Host Service** (up) | several consumers, one common protocol | serve special wishes separately |
| **Published Language** (up) | documented exchange language, mostly with Open Host Service | never publish the internal model, it freezes |
| **Anticorruption Layer** (down) | the foreign model does not fit or is legacy: translate into your own | no business rule inside; needless without a difference in meaning |
| **Conformist** (down) | upstream does not respond to you and its model is good enough | foreign language enters your model; not in the core |
| **Partnership** | both succeed or fail together | as a lasting state or a circle: suspect the boundary |
| **Shared Kernel** | a small shared part of the model | tightest coupling; avoid (house rule) |
| **Separate Ways** | integration costs more than it brings | the duplicate is deliberate |

**Default for Jardis (house rule):** the provider is Open Host Service with a Published Language, its doors. A core consumer translates (Anticorruption Layer), another one may conform. The power relation is Customer/Supplier. A deviation needs one sentence of reason.

## Call or event

| Need | Form |
|---|---|
| I need a current answer now | query through the door |
| I expect a certain action from the other | command through the door; never dress it up as an event |
| Something has happened, others may react, I need no answer | event |
| The reader must go on when the owner is away, or reads the data constantly | event plus own copy: data double and delayed, the owner stays the owner |

An event named like an order ("SendInvoice"), or whose effect the announcer needs, is a command. Announce few, deliberately shaped events. Chains of events hide the overall flow [FE]: a flow someone is responsible for becomes a process.

What each side may rely on:

- **Neighbour BC in the same domain:** reached only through its doors at `domain` or wider. A call from a process writes within the caller's transaction, and a rejected run takes it back too. So a rule across two BCs *can* hold at once; if that is needed regularly, examine the boundary.
- **Event:** delivered after the commit. What it triggers may fail on its own. There is no saga: say in the concept who notices a failed follow-up and who corrects it.
- **Another domain** is an external system.

Mechanics: `generated-code-recipes/reference/subprocess-and-cross-bc.md`, `generated-code-recipes/reference/event-transport.md`.

## External systems

- Every external system is a node of its own on the map, with purpose, direction and pattern.
- They are mostly upstream. Translate; conform only to a good, stable model or an industry standard (house rule).
- Exactly one BC owns the connection. The others ask this BC, not the system.
- It is reached by an HTTP call, or it receives an event after the commit. It never joins a transaction: name what happens when it is slow, absent or answers twice.
- Which side is the master of each datum? Write it down per datum, not per system.

## The API of a BC

1. **Questions** it answers, **orders** it accepts, **events** it announces, in the language of the BC.
2. **For whom**: only inside, for neighbour BCs, for signed-in users outside, for everyone. Think from closed. Jardis presets read ways and processes to `outside`, so set every stance deliberately (`design-headless-mcp`). Whether a door is open to the outside is a decision of the human.
3. **Contract changes are additive.** A break concerns every consumer: name them and ask the human (`generated-code-versioning`).

An API with no known consumer stays closed.

## Signs of a wrong relationship

- Two BCs call each other in a circle, or one user action crosses the same boundary several times.
- A consumer needs a new field with every feature: the data or the rule lies with the wrong owner.

## Sources

- [EV] Evans, DDD Reference: https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf
- [FE] Fowler, event-driven: https://martinfowler.com/articles/201701-event-driven.html
- Patterns: https://github.com/ddd-crew/context-mapping
