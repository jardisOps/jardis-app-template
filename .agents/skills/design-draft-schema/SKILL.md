---
name: design-draft-schema
description: Drafts the content of a Jardis Schema.json (snake_case tables, typed columns, primary and foreign keys, indexes) from the decided domain cut, for import through MCP import_schema or the jardis ui schema import, never as a file placed by hand.
zone: pre
persona: A
profile: jardis
prerequisites: [design-domain-cut]
next: [generated-code-extend]
---

## Driving rules

1. Start from the decided cut (`design-domain-cut`): bounded context, aggregates, invariants. If it is missing, settle it first; tables are derived from aggregates, never the other way round. If a point stays vague: **one** sharp clarifying question, not an interrogation.
2. Tables = plural snake_case. Implicit collections → own tables. Column names: the name conventions that attach a validator without code match the lower-cased name `email` / `*_email`, `url` / `*_url` / `website`, `phone` / `phone_*` / `*_phone`, `uuid` / `*_uuid`, `iban` / `*_iban`; a camelCase name such as `contactEmail` attaches none (`design-model-capabilities`, `reference/schema.md`).
3. Every table: PK (`int` autoincrement default; UUID only if domain dictates). Business identifier → `unique` index. Lookup/filter column → non-unique `index`.
4. FKs: inside an aggregate, parent and child are linked by an FK. If a relation is not settled by the cut, leave `foreignKeys: {}` and let the Designer model it interactively. A reference to another aggregate of the same BC is by default a plain column with its business key, or its `id` (FK allowed) where `access.via` or an existing schema needs it. A reference to another BC is always a plain column with the business key, never an FK.
5. Output = one complete `Schema.json` block + explicit assumption list. This block is a **draft handed to an authoring door**, not a file you write into the workspace yourself — Jardis definition files are maintained exclusively by the app.

Handing the draft over — two doors, same result:

- **MCP** (`jardis mcp`): call `import_schema` with the drafted JSON in its `yaml` argument (wire-key kept for contract stability — it carries JSON content), plus `domain`/`subdomain`/`bc`. It writes `{domain}/{subdomain}/{bc}/Schema.json` for you. The import runs the same normalisation as `analyze_schema` and the UI (columns, indexes, foreign keys per table; a column-level `unique` becomes an index) and writes the analysis report, so you need not pre-normalise the draft.
- **Browser UI** (`jardis ui`): upload the draft as a `.json` schema source in the bounded context's schema-import surface, then pick the tables the BC governs.

Never place the block into the workspace as a hand-written file — that is not a supported input path.

### 1. Schema.json structure

The table name is the map key (no separate `name` field). `foreignKeys` is an empty map/array, or a list of entries with `column`/`referencedTable`/`referencedColumn` (see the populated form below).

```json
{
  "tables": {
    "<table_name_snake_case>": {
      "columns": [
        {
          "name": "<column_name>",
          "type": "<SQL type, see catalogue>",
          "length": 255,
          "enumValues": ["<only for type enum>"],
          "nullable": false,
          "primary": false,
          "autoincrement": false,
          "auto": "<optional: created | modified — only on datetime/timestamp>"
        }
      ],
      "indexes": [
        {
          "name": "<index_name | PRIMARY>",
          "columns": ["<col>", "<col>", "…"],
          "type": "<primary | unique | index>"
        }
      ],
      "foreignKeys": [
        {
          "column": "<local_column>",
          "referencedTable": "<other_table>",
          "referencedColumn": "<other_column>"
        }
      ]
    }
  }
}
```

**Value types:** `length` is a JSON integer (only for `varchar`/`char`), `nullable`, `primary` and `autoincrement` are JSON booleans — never strings; the numbers and booleans in the template are examples.
**Column required:** `name`, `type`, `nullable`. `length` required for `varchar`. `enumValues` (non-empty, no duplicates) for `type: enum`. `primary`/`autoincrement` only on PK. **Never write `phpType`** — the importer rejects a schema carrying it (hard load error, rule CUT3); the PHP type is derived from `type`.
**`auto` marker (rule S23, Blocker):** optional, value `created` or `modified`, only on a `datetime`/`timestamp` column, each value at most once per table, never on a primary key, a unique column or an FK. The generated persist then stamps the column server-side in UTC (`created` on insert; `modified` on insert and on every change, also a child change of the root) — the column is name-independent and absent from the Command DTO. Mark the creation and last-change columns instead of relying on a database default; a datetime column named `updated_at` without the marker draws a suggestion.
**`default` fits the column (rule S26, Blocker):** a whole number within the integer type (and `unsigned`), a number that fits `decimal(p,s)`, `true`/`false`/`0`/`1` on a bool, a real date/time, valid JSON, text within `length` (enum: one of `enumValues`; uuid: a valid UUID, not the nil UUID), written as the plain value without SQL quotes; `NULL` only on a nullable column; a database expression only `CURRENT_TIMESTAMP`, `CURRENT_DATE`, `CURRENT_TIME` or `NOW()` and only on a date/time column. `nextval(…)`, `0.5` on an int or text on a number column are refused.
**Numbers below 2^53 (rule V-MODEL-NUMBER, Blocker):** every number in the model (`default`, `length`, `precision`, `scale`, numeric `enumValues`) must stay below 9007199254740992; a larger value cannot be read exactly — write it as text instead.
**Index required:** `name`, `columns`, `type`. PK index = `PRIMARY`.
**FKs empty:** use `{}` (matches real DB exports) or `[]`.

### 2. Types

The `type` vocabulary is closed (the table below is the whole list); a token outside it is a warning (S22) and would render as PHP `mixed`:

| Family | Allowed `type` tokens | Notes |
|---|---|---|
| integer / numeric | `int`, `integer`, `tinyint`, `smallint`, `mediumint`, `bigint`, `decimal`, `numeric`, `float`, `double`, `real` | `autoincrement: true` on PKs; `bigint` for row count > 2^31; `float`/`double`/`real` imprecise, avoid for currency; `decimal`/`numeric` take `precision: <int>` (total digits) + `scale: <int>`, **not** `length` |
| string | `varchar`, `char`, `text`, `tinytext`, `mediumtext`, `longtext` | `varchar` needs `length` (common 36/50/100/255); `text` family no `length` |
| bool | `bool`, `boolean` | every yes/no flag (`active`, `locked`, `isDefault` …) — never `tinyint`/`int` holding 0/1: Jardis creates the right column per database (PostgreSQL `BOOLEAN`, MySQL/MariaDB `TINYINT(1)`, SQLite `INTEGER`) and a PHP `bool`; an int flag stays a number in PHP |
| date / time | `date`, `time`, `datetime`, `timestamp` | `date` = calendar date without time/TZ; `time` = time of day without date/TZ; `datetime` = point in time without TZ binding; `timestamp` = TZ-bound instant |
| json | `json` | semi-structured payloads, use sparingly |
| binary | `blob`, `binary`, `varbinary` | |
| other | `uuid`, `enum` | `enum` requires non-empty `enumValues`; a ValueList bound to a column requires that column to be `type: enum` (V-VL-6, Blocker) |

### 3. Modelling heuristics

- **Identifier columns:** every business object typically has an internal `int` PK (`id`) **and** a public business identifier (`identifier`, often `varchar(36)` UUID7). Unique index on the business identifier. Child tables (`erm: many`) get their own `identifier` column with a single-column unique index too — the Aggregate declares it as `identifier {stage: column}`; without it finding ID-2 appears.
- **Active period:** "active period" in the idea → `activeFrom` (`date` or `datetime`, per whether a time of day matters; not nullable) + `activeUntil` (same type, nullable = open period).
- **Lookup tables:** categories/types/statuses get their own table even when described as enums.
- **Single PK only:** exactly **one** PK column per table. A composite (multi-column) PK is a hard build error (S7). Junction/N:M tables therefore get a surrogate PK, never a composite PK; which of their columns are FKs says the next point.
- **Junctions:** many-to-many inside one aggregate → junction table with surrogate PK + two FK columns. Between two aggregates → a child table of the aggregate that owns the assignment, or an aggregate of its own if the assignment has its own life cycle.
- **Only settled relations in Schema.json:** parent and child inside an aggregate (rule 4). Leave out everything the cut has not decided; it is modelled later in the Designer.

### 4. Example

Idea: *"Track meter readings. A counter has a number and an active period, lives at a meter location, can link to multiple registers via a gateway."*

```json
{
  "tables": {
    "counters": {
      "columns": [
        { "name": "id", "type": "int", "nullable": false, "primary": true, "autoincrement": true },
        { "name": "identifier", "type": "varchar", "length": 36, "nullable": false },
        { "name": "meterLocationIdentifier", "type": "varchar", "length": 50, "nullable": false },
        { "name": "counterNumber", "type": "varchar", "length": 50, "nullable": false },
        { "name": "activeFrom", "type": "date", "nullable": false },
        { "name": "activeUntil", "type": "date", "nullable": true }
      ],
      "indexes": [
        { "name": "PRIMARY", "columns": ["id"], "type": "primary" },
        { "name": "identifier", "columns": ["identifier"], "type": "unique" },
        { "name": "meterLocationIdentifier", "columns": ["meterLocationIdentifier"], "type": "index" }
      ],
      "foreignKeys": {}
    },
    "registers": {
      "columns": [
        { "name": "id", "type": "int", "nullable": false, "primary": true, "autoincrement": true },
        { "name": "identifier", "type": "varchar", "length": 36, "nullable": false }
      ],
      "indexes": [
        { "name": "PRIMARY", "columns": ["id"], "type": "primary" },
        { "name": "identifier", "columns": ["identifier"], "type": "unique" }
      ],
      "foreignKeys": {}
    }
  }
}
```

Assumptions to state:

- Business identifier = `identifier` (UUID). If actual key is `counterNumber`, move unique index there.
- FKs empty — counter ↔ register link goes into the Designer via `relates`/`depend`.

### 5. Reference

- Full working example with FKs at `examples/Schema.json` (alongside this skill — MeterDevice domain: counters, registers, gateways, meter locations).
