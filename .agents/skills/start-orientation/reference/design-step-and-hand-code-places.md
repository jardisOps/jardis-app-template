### 1. The four phases — step 3 Design in full, and the hand-code places of step 4

3. **Design** — before the interview, analysis or PRD, read `design-model-capabilities`: it names what every Jardis tool delivers without hand code and the capability table every analysis and PRD carries. Then draw Aggregates, Processes, and declarative read Queries in the Jardis Designer
   (`jardis ui`). Queries (`Queries.json`) are the fourth designer,
   sibling of Aggregates/Processes: a BC-level artefact for read-only queries against an
   aggregate's data (condition tree, joins, parameters) without hand-written PHP — the Builder
   still renders the code, never SQL. The same tool also carries the strategic layer:
   Domain/Subdomain structure with Core/Supporting/Generic
   classification, a per-BC Ubiquitous-Language glossary and canvas ("Steckbrief"), planned
   (not-yet-built) BCs, and a per-Domain Context Map with the eight canonical DDD relationship
   patterns — including an on-demand reconcile lens (UI label "Abgleich-Sicht") that checks the declared
   boundaries against the real coupling of the built system. This is click-work in the browser; there is deliberately no
   dedicated AI skill for this step. Drive the same step headless
   instead via `jardis mcp` → `design-headless-mcp`.

Hand code has exactly these places; the full table with allowed dependencies is `generated-code-extend/reference/ablage.md` (§10):

```
{BC}/
├── Model/{Agg}/                                 generated, never edited
├── Process/{Name}/Command/Handler/Action/{Node}.php   node body (hand; a Rule or Event node is generated whole)
├── Process/{Name}/Event/Handler/{Event}Handler.php    event-handler body (hand)
├── Closure/{Name}.php                           rule / closure body (hand)
└── Service/{Name}.php                           Domain Service body (hand)
App/                                             delivery only, no domain logic (App/middleware.php is regenerated)
```

A `v{N}/` directory beside a stub class holds its version variant (body by hand).
