# backend/CLAUDE.md

Laravel 13 as a pure JSON API. No Blade, no web routes. Everything under `/api`, plus `/sanctum/csrf-cookie`, `/up` and the MCP connection (`/mcp`, `/oauth/*`, `/.well-known/oauth-*`, ADR 0019).

## Structure

- `app/Domains/<Topic>/` per domain:
  - `<topic>-routes.php` with the routes (loaded automatically by `routes/api.php`)
  - `routes/root.php` only for routes outside `/api` (currently only `Mcp`), loaded by `bootstrap/app.php`
  - controllers, FormRequests, models, services and policies of that domain, each in a small file
- `app/Support/` only for domain-less building blocks without models or tables (see `docs/ARCHITECTUUR.md`).
- `app/Models/User.php` stays in the default place (Laravel auth expects it there).
- A domain uses another domain only through an explicit service, not through its models.

## Rules

- Every route: `auth:sanctum` (unless deliberately public), a `throttle` limit, and a FormRequest for input.
- Responses contain only explicitly chosen fields (API Resources or arrays), never a whole model.
- Data model: `$table->uuid('id')->primary()` with `HasUuids`, `timestampTz`/`timestampsTz`, money as `<name>_cents`.
- `Model::shouldBeStrict` is on outside production: lazy loading and missing attributes throw.
- Migrations: new file `NNNN_<description>.php` and update `database/laatste-migratie.txt` (skill `/nieuwe-migratie`).
  `tests/Unit/MigrationNumberingTest.php` guards this.
- `tests/Feature/Fundament/DatabaseConventionsTest.php` guards PostgreSQL, uuid and timestamptz.
- Tests run on PostgreSQL (`app_test`); set `DB_*` or `DB_URL` via the environment.
- Text served over MCP (tool descriptions, server instructions, skills in `resources/mcp-skills/`, tool output, `lang/en/`) is English; `/mcp` runs under locale `en` (`UseEnglishLocale`).
