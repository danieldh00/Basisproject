# ADR 0014: Projectmodel (P1)

- Status: geaccepteerd (gekozen door Claude bij afwezigheid Daniël, herzienbaar)
- Datum: 2026-12-06

## Context

P1 vraagt om projecten met een code (PRJ-), status, prioriteit, voortgang en archiveren. Het bord van P3
(ADR 0007) toont één kolom per status. Er is één gebruiker.

## Besluit

- Tabel `projects` met uuid als sleutel. Daarnaast een `number`-identitykolom (`GENERATED ALWAYS`) die de
  leesbare code `PRJ-0001` levert. De database vult het nummer in, de app kan het niet zetten en een nummer
  wordt nooit hergebruikt.
- Status: `planned`, `active`, `on_hold`, `done` (in de SPA: Gepland, Actief, Wacht, Afgerond).
  Prioriteit: `low`, `normal`, `high`. Voortgang: geheel getal van 0 tot 100, los van de status.
  Codewaarden zijn Engels, de labels Nederlands. PHP-enums zijn de bron, CHECK-constraints in de database houden
  ook ruwe SQL eerlijk.
- Archiveren via `archived_at`, nooit verwijderen. `POST /api/projects/{id}/archive` archiveert,
  `DELETE` op hetzelfde pad zet terug. Beide zijn idempotent.
- API: `GET/POST /api/projects`, `GET/PATCH /api/projects/{id}`. De lijst toont standaard de actieve projecten
  (`?archived=1` toont het archief, `?status=` filtert), hoog eerst en daarna het laatst gewijzigd, met een vaste
  bovengrens van 500. Een id moet een uuid zijn, anders volgt een 404 vóór de database.
- Geen eigenaarskolom: er is één gebruiker en geen multitenancy (afwijking 3). De 403 komt van de verplichte 2FA.

## Gevolgen

- Een nieuwe status vraagt een migratie (constraint) plus een enumwaarde: expand/contract, eerst de constraint
  verruimen.
- Volgorde binnen een bordkolom (slepen) komt in P3 als nullable kolom erbij.
- Zoeken en paginering komen met P4.
