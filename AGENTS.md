# Working in this project

When Jardis starts (`jardis ui` or `jardis mcp`), it places its skills, reviewers and rules in
this project: skills in `.claude/skills/` and `.agents/skills/`, reviewers in
`.claude/agents/jardis/`, rules in `.claude/rules/jardis/`. In a fresh clone they are there only
after the first start of Jardis. Agents that do not load `.claude/rules/` on their own (Codex,
Gemini) first read `.claude/rules/jardis/*.md` and the skill `start-orientation`
(`.agents/skills/start-orientation/SKILL.md`). Its routing map names the skill for every question
about the generated code: versions, failure answers, computed fields, transactions, hand code.

Why something was decided in this project stands in `docs/knowledge/`: read `docs/knowledge/INDEX.md`
before a decision, and record there each lasting one with its reason.

## Code style

`phpcs.xml` is authoritative for the style; it checks `src/` and `public/`.

- PSR-12; lines at most 120 characters.
- PascalCase for classes.
- `declare(strict_types=1);` in every PHP file.
- Every class carries a class docblock (a description, no tags); a `@todo` belongs in the method docblock.
- Decimal values are `numeric-string` in the docblock; the native type stays `string`. Calculate with
  them through `ext-bcmath` (`bcadd`, `bccomp`), never as `float`.
- Run `make phpcbf` before committing. After `make install-hooks` a pre-commit hook checks every commit:
  the branch name (`feature/`, `fix/` or `hotfix/`, digits, `_`, name), and, if PHP files are staged,
  `phpcs` on those files and `phpstan` on the whole project.
