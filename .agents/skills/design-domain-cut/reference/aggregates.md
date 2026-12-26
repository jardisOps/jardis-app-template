# Cutting aggregates

An aggregate follows from rules and commands, not from "has a", foreign keys or screens [V].

## Steps: from rules to the aggregate

1. **Fix the BC.** If it is open, settle it first (`boundaries.md`).
2. **Collect commands and events** in business language: "release order", not "update order".
3. **Write the rules per command** as checkable sentences with source: "X only if Y", "A is always the sum of B".
4. **Sort the rules:** (a) field rule (format, mandatory), (b) true invariant, may be false after no commit, (c) rule that may follow later, (d) mere information. **Only (b) draws a boundary.**
5. **Bundle:** note the fields each invariant needs. Two invariants that share *changing* fields probably belong together. Merely looking something up does not connect.
6. **Choose root and name:** what the commands address and whose state changes.
7. **Sort the parts:** value, child or own aggregate (below). Refer to other aggregates by their business key (where the access protection inherits from an owner, by its `id`: `design-draft-schema`).
8. **Counter-check:** does each command change exactly one aggregate? Two users at once? Quantity after five years? Put one other cut beside it and reject it with a reason.
9. **Only then** derive tables (`design-draft-schema`).

**Result per aggregate:** name, purpose · states · invariants · commands · events · children with expected quantity · references · rejected alternative. **Per invariant one line:** rule · aggregate · *all* commands that can break it · carried by setting, closure or database constraint.

## Criteria

| Question | Consequence |
|---|---|
| Is it the job of the person giving the command to make the data consistent? | yes: at once, same aggregate. Job of someone else or of the system: later, by event |
| What remains when the whole is deleted? | ends with it: child. Survives it: own aggregate |
| Has the part a flow of its own, addressed from outside? | own aggregate |
| Must this part stay recognisable over changes, or is replacing enough? | recognisable: entity. Replaceable (amount, period, address): value; in Jardis columns of the entity, several of them a child table |
| Do I change the other thing or only need to know which one it is? | only which: reference by key. A fixed state (address at order time) is copied |
| How many people change the same record at once? | many, for independent reasons: cut smaller |
| Is there a business upper limit for the children? | no: own aggregate, or cut by period |

In conflict (house rule): invariant before size, size before convenience.

Example: "The total of an order must not exceed its limit" ties order and lines together. "A customer has orders" is only a relationship: the order keeps the customer number.

## Rules across several aggregates

Check in this order (house rule): Is it only information? Does it reveal a missing concept that is an aggregate itself ("reservation")? May it follow later: event and follow-up command, with a plan for failure? Must it hold at once and the cut stays right: one process, with the reason stated.

Lists and searches need no invariant and may cross aggregates as queries. Nothing enters an aggregate only to be displayed.

## Signs of a wrong cut

| Sign | Finding |
|---|---|
| Independent commands collide; loading gets slower; children without a common rule | too large |
| One command regularly changes several aggregates at once | too small, or a concept is missing |
| One aggregate per table; the tree follows foreign keys; fields only for display | cut by data or screen |
| Only create, change, delete, and nobody can name a rule | look for real commands and transitions. If there are none, call it data maintenance and invent nothing; fine for a supporting subdomain |

## Maintenance

(house rule) First list the invariants of the aggregate concerned; if no list exists, reconstruct it from rules and tests and mark it as reconstructed.

- **New field:** which rule uses it, which command changes it, who owns it? It goes to the aggregate whose rule needs it. Derivable: compute it. Only for display: query. Owned by another BC: fetch through its door, or copy a state deliberately.
- **New child:** only with an invariant towards the root **and** a small foreseeable quantity **and** no flow of its own. Otherwise an own aggregate.
- **New rule:** all fields in one aggregate: there. Only one flow concerned: in the process.
- **New aggregate:** own life cycle, own commands that never touch the old invariants, or own growth.

## What Jardis does differently

- **Entities hold data only.** Handlers and rules guard the invariant, not methods on the root. Evans allows this [EV], Fowler (https://martinfowler.com/bliki/AnemicDomainModel.html) asks for the opposite; either way no write path may bypass the rule.
- **A rule holds only at the commands it is bound to.** Bind it to every command that can break it, child commands included. A rule that lives only in a process does not protect the direct command.
- **The whole tree is loaded** for every write except create; only changed rows are saved. A list that grows without limit therefore weighs heavier than in the textbook: own aggregate.
- **Two simultaneous additions can break a limit together,** each having seen the old state. A hard limit needs a database constraint or a computed total on the root, so that the second one gets a 409 (`generated-code-recipes/reference/invariant-uniqueness.md`, `generated-code-recipes/reference/computed-field-and-transactions.md`).
- **A process brackets all its steps in one transaction,** beyond one aggregate. So *cut* as if each transaction changed one aggregate, and *run* as the business needs it.

## Sources

- [V] Vernon, Effective Aggregate Design: https://www.dddcommunity.org/wp-content/uploads/files/pdf_articles/Vernon_2011_1.pdf (parts 2, 3: `…_2.pdf`, `…_3.pdf`)
- [EV] Evans, DDD Reference: https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf
