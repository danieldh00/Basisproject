---
name: nieuwe-migratie
description: Make a database migration following the project rules (positional number, uuid, timestamptz, cents, backward compatible). Use for every schema change.
---

# New migration

One thread at a time owns migrations (`docs/WERKWIJZE.md`, Threads). If another open thread or PR has one, coordinate first.

1. Before you change a column, see who uses the table: `graphify callers <Model>` (empty: Grep).
2. The number is the one in `backend/database/laatste-migratie.txt` plus 1, four digits. Update that file.
3. Create `backend/database/migrations/NNNN_<description_in_snake_case>.php`. A migration on `master` never changes (guardrail
   `applied-migrations`).
4. Rules:
   - `$table->uuid('id')->primary();` and `use HasUuids;` in the model
   - times with `timestampTz(...)` and `timestampsTz()`; archive with `archived_at` instead of deleting, `softDeletesTz()` only
     when the domain asks for it
   - money: `bigInteger('<name>_cents')`, never float or decimal
   - `foreignUuid(...)->constrained()` with a deliberate `onDelete`
   - indexes on columns that are filtered or sorted on
   - a working `down()`
   - backward compatible with the previous image (expand/contract), because a failed update rolls back the image and not the
     database. A new column is nullable or has a default. Removing or renaming takes two PRs: first the code stops using it
     (and writes to both where needed), and a later release drops it. When `up()` removes, renames or changes something, the
     docblock has a line `Rollback: ...` that says why the previous image keeps working; `MigrationRollbackTest` checks this.
5. Run `cd backend && php artisan test --filter='MigrationNumberingTest|DatabaseConventionsTest|MigrationRollbackTest'`, then
   the full backend tests.
6. Finish with `/pr-afronden`.
