# Cutting domain, subdomains and bounded contexts

The **domain** is the whole business field. A **subdomain** is a part of it and is found in the business. A **bounded context** is designed [EV, FB]. A subdomain holds one or several BCs; several are common, for example when variants change independently [VE]. There is no target number: the criteria below decide, within a subdomain as well. In Jardis every BC lies in exactly one subdomain.

## Classify the subdomain

| Kind | Question | Consequence |
|---|---|---|
| core | Does it set the client apart, and is the logic hard? | build it, deepest model, keep it small |
| supporting | Needed, not distinguishing, nothing to buy? | build it, keep it simple |
| generic | Does every company solve it the same way? | buy or take over, connect as an external system or ready-made BC |

The kind steers effort and order, not the boundary.

## Criteria

No method delivers the cut mechanically [MS]. A boundary needs several criteria that point the same way (house rule).

| Criterion | Test question |
|---|---|
| **Language** (strongest) | Does the same word mean something else here and there? Does one thing have two names? |
| **Capability** | Can the purpose be told in two sentences without technology and without "and"? |
| **Rules** | Which rule must hold at once across both data? Then together. Is "shortly after" enough? Then separable. |
| **Data ownership** | Who alone may change the value, who only reads it? |
| **Reason to change** | Do both change for the same cause and at the same pace? |
| **Life cycle** | Does the responsible person, the document or the rule change at this phase? A phase alone is not enough. |
| **Pivotal event** | Which few events separate phases, and does the language change there? |

When criteria conflict (house rule): rule that holds at once > language > reason to change and life cycle. Before the first one wins, ask whether the rule really must hold at once. Load, technology and org charts never cut a BC.

Example: "customer" is a prospect with interests in Sales, a debtor with a payment term in Billing, an address in Shipping. Three meanings, three BCs, each with its own data and a shared key.

If the cut stays unclear, size does not decide (house rule): present both variants to the human with the one question whose answer settles it.

**Jardis limits.** All BCs of one domain share one database connection. A part that needs a database of its own is a domain of its own, and to this one an external system. Key figures across several aggregates become a BC of their own that keeps them as state (`design-model-capabilities` §3).

## Signs of a wrong cut

| Sign | Finding | Remedy |
|---|---|---|
| Chatty calls between two BCs; a BC without a rule of its own | too fine | merge |
| Terms need prefixes ("sales customer"); purpose only with "and" | too coarse | split at language or life cycle |
| BC "Customer" or "Product" with only create, change, delete; nearly every function needs several BCs | cut by entity | cut by capability and life phase |
| BC "Data access", "API" | cut by layer | align with capabilities |
| Two BCs always change or ship together | distributed monolith | coarser boundary, stable contract |
| Two BCs write the same table | shared data | one owner; the others use its door or keep a copy |

Chapters, menus, departments and nouns are hints, never boundaries. An aggregate is a building block inside a BC, never a reason for a BC of its own.

## Maintenance: extend, new BC or move

(house rule)

| Finding | Decision |
|---|---|
| Terms, rules and data fit | extend this BC |
| Only information of a neighbour is missing | extend the contract, additively |
| Own language **and** life cycle **and** reason to change **and** data | propose a new BC |
| New function on top of a muddled legacy model | propose a new BC with a translating layer |
| Two BCs change together again and again, a rule needs both at once, or the data lies with the wrong one | propose to examine the boundary |

One case moves no boundary. It takes a recurring pattern (guide value: three proven changes) or a rule that cannot be kept otherwise. Moving it is an undertaking of its own, with data migration and transition of the contracts, never part of a ticket.

## Sources

- [EV] Evans, DDD Reference: https://www.domainlanguage.com/wp-content/uploads/2016/05/DDD_Reference_2015-03.pdf
- [FB] Fowler: https://martinfowler.com/bliki/BoundedContext.html
- [VE] Verraes: https://verraes.net/2021/06/split-domain-across-bounded-contexts/
- Subdomain kinds: https://vladikk.com/2018/01/26/revisiting-the-basics-of-ddd/
- [MS] Microsoft: https://learn.microsoft.com/en-us/azure/architecture/microservices/model/domain-analysis
- Process: https://github.com/ddd-crew/ddd-starter-modelling-process
