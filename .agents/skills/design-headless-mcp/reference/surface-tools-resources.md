### 1. The surface: Tools act, Resources read

`jardis mcp` exposes two primitive kinds, both stateless per call (no server-side session):

- **Tools** perform an action (create, save, validate, build) and return a result or a
  structured error envelope (§6).
- **Resources** (plain or templated, e.g. `jardis://tree`, `jardis://schema/{domain}/{bc}`)
  are read-only projections of the current on-disk state — call them again after a write to
  see the effect, there is no push/subscribe.

Build-control surface of the board (studios = the project's undertakings under
`docs/vorhaben`), see §2 "Studio build control" (workflow-studio-build-control):

- `run_qa` (Tool) — runs one allow-listed QA command (`make qa`, `make phpunit`, `make phpstan`,
  `make phpcs`, `make integration-test`) in the project root; returns exit code, a bounded tail
  and a `logResourceUri` for the full output.
- `run_make_target` (Tool) — runs any target the project Makefile currently offers; read the
  `project-make-targets` Resource (`jardis://project/make-targets`) first for the live list and
  each target's kind.
- `post_studio_card` (Tool) — puts ONE decision card (question, recommendation, answers) into
  the current room of a studio; answering it is the human's gate, no tool.
- `jardis://studios/{name}` (Resource template) — one studio: its record, rooms, documents
  and the cards with their state; `jardis://studios` lists all open studios.
- `jardis://studios/{name}/changes` (Resource template) — what ONE studio changed in the model
  since the fork of its branch, compared as definitions, not as text lines:
  `{branch, baseBranch, mergeBase, unsaved, total{new, changed, removed}, groups[], changes[]}`,
  each change `{kind, name, location, parent?, key, change, counted, renamedFrom?, before?}` with
  `change` one of `new`, `changed`, `removed` (a renamed element is `changed` and carries
  `renamedFrom`; `before` stands on a removed element). `unsaved: true` means "now" is the work
  folder of the studio, uncommitted files included; `false` means the tip of its branch. `total`
  and `groups` count only the rows with `counted: true`: entities, columns, nodes and process
  edges never count, they are part of their element. Read-only — read it again after changing
  the model instead of remembering it. Errors: `NOT_FOUND` for an unknown studio; 409 with
  `STUDIO_CHANGE_NO_GIT`, `STUDIO_CHANGE_NO_BRANCH`, `STUDIO_CHANGE_NO_BASE` or
  `STUDIO_CHANGE_NO_ANCESTOR`. Same answer over HTTP: `GET /api/studios/{name}/changes`.
- `jardis://closed-studios` (Resource) — the closed and discarded studios, newest first;
  read-only.

The full catalogue (on the order of 80 tools plus 70+ resources/templates — do not hardcode them
from memory, they grow with every strategic-design increment) is a lived artefact, not something to memorise here — consult it before
guessing a name (see Reference).

