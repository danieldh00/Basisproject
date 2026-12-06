# ADR 0001: Laravel-vertaling van de projectstandaard

- Status: geaccepteerd
- Datum: 2026-12-05

## Context

De projectstandaard is geschreven voor een JavaScript-backend (Zod, tsc, ESLint, `<onderwerp>.js`).
Daniël kiest Laravel als backend. Een aantal regels heeft daarom een Laravel-equivalent nodig.

## Besluit

| Standaard (JS) | Laravel-backend | Frontend (Vue) |
|---|---|---|
| Zod op alle invoer | FormRequest-validatie (body, query, params); env via `config()` met typed getters | Zod voor API-antwoorden zodra er echte data is |
| tsc strict in CI | PHPStan + Larastan op level max | `vue-tsc --build` met `strict` |
| ESLint + PostToolUse | Laravel Pint (`--test` in CI) | ESLint `strictTypeChecked` |
| `<onderwerp>.js` + `<onderwerp>-routes.js` | `app/Domains/<Onderwerp>/` met klassen + `<onderwerp>-routes.php` | `src/api/<onderwerp>.ts` + views |
| Positionele migraties | `NNNN_<naam>.php` + `database/laatste-migratie.txt` (test bewaakt het) | n.v.t. |
| `npm ci` in SessionStart | `composer install` + `npm ci` | idem |
| Tests op PostgreSQL | PHPUnit tegen PostgreSQL (`app_test`), nooit SQLite | Vitest |

## Gevolgen

- Dit is een **afwijking van de standaard** in vorm, niet in doel. Elke regel blijft gelden.
- Laravel-frameworktabellen (`cache`, `jobs`, `sessions`, ...) houden hun eigen sleuteltypen;
  de conventietest sluit ze expliciet uit. Hun tijdstippen zijn wel `timestamptz` waar het tijdstippen zijn.
