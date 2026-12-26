### 2. Running the Builder

This skill assumes the `jardis` binary is already available in your environment — it does not
cover how to obtain it (no Packagist/binary distribution exists for the Builder yet).

- **Browser UI:** `jardis ui` — opens the Schema-Import / Aggregate-Designer / Process-Designer /
  Query-Designer / Build modules described in steps 2–3 of `start-orientation` §1, plus the strategic-design surface
  (glossary "Glossar", BC canvas "Steckbrief", Context Map with the reconcile lens).
- **Build:** triggered from the Build module inside `jardis ui` (or headless via the `jardis mcp`
  build tool) — generates the Aggregate/Process code tree from the saved design artefacts onto
  disk (the handoff to step 4). There is no standalone `jardis build` command; the CLI build entry
  is `jardis build:domain <domain>` (with `--version vN` for a versioned build); `jardis build:code <set>`
  is the legacy Definition-based path.
- **Headless (no browser):** drive the same Workspace→Schema→Design→Build sequence
  programmatically → `design-headless-mcp`, which names the concrete calls and their ordering.
