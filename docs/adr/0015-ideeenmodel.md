# ADR 0015: Ideeënmodel en omzetten naar project (P2)

- Status: geaccepteerd (gekozen door Claude bij afwezigheid Daniël, herzienbaar)
- Datum: 2026-12-06

## Context

P2 vraagt om ideeën met een code (IDE-), een status en de mogelijkheid om een idee om te zetten naar een
project. Het moet passen bij het projectmodel (ADR 0014) en P3 (startscherm met recente ideeën) en P4 (labels,
notities, zoeken) moeten erop kunnen bouwen.

## Besluit

- Tabel `ideas` met uuid als sleutel en een identitykolom `number` (`GENERATED ALWAYS`) voor de code `IDE-0001`,
  net als bij projecten. Velden: `title` (max 200), `description` (max 10.000), `status`, `project_id`,
  `converted_at`, `archived_at`.
- Status: `new`, `exploring`, `parked`, `converted` (in de SPA: Nieuw, Uitwerken, Geparkeerd, Omgezet). Geen
  prioriteit of voortgang: dat hoort bij projecten. Weggooien is archiveren.
- Omzetten: `POST /api/ideas/{id}/convert` maakt in één transactie een project (titel en beschrijving van het idee,
  status Gepland, prioriteit Normaal) en koppelt het via `project_id`. Het idee blijft bestaan met status
  `converted`, zodat de herkomst zichtbaar blijft. Eén project per idee: een tweede keer omzetten is 409
  `already_converted`, ook bij gelijktijdige verzoeken (rijvergrendeling). Een gearchiveerd idee omzetten is 409
  `archived`.
- `converted` is niet met de hand te zetten (422), en een omgezet idee houdt die status. Titel en beschrijving
  blijven bewerkbaar. Een CHECK-constraint dwingt af dat `status = converted` precies samengaat met een
  `project_id` en een `converted_at`.
- `project_id` is uniek en de foreign key is `RESTRICT`: projecten worden nooit verwijderd (archiveren), en mocht
  dat ooit wel gebeuren, dan mag de koppeling niet stil verdwijnen. Een gearchiveerd project blijft gekoppeld.
- API zoals bij projecten: `GET/POST /api/ideas`, `GET/PATCH /api/ideas/{id}`, archiveren met
  `POST`/`DELETE /api/ideas/{id}/archive`. De lijst is nieuwste eerst, standaard zonder archief (`?archived=1`,
  `?status=`), bovengrens 500. Het gekoppelde project (`id`, `code`, `name`) komt mee in één extra query.
- Afhankelijkheid gaat één kant op: het domein Idea gebruikt de service `ProjectLinks` (aanmaken, en id/code/naam
  voor een lijst project-id's in één query). Idea raakt het Project-model niet aan (backend/CLAUDE.md), Project weet
  niets van ideeën.

## Schermen

- `/ideeen` volgt ontwerp **"Ideeën A"** (canvas, rij Ideeën; gekozen door Claude bij afwezigheid Daniël,
  herzienbaar). Bovenaan één veld om een idee met alleen een titel vast te leggen (Enter, de focus blijft staan),
  daaronder de lijst nieuwste eerst met statusfilter, en het zijpaneel `/ideeen/:id` zoals bij projecten
  ("Bewerken A") voor titel, omschrijving, status, omzetten en archiveren. Archief met terugzetten en ongedaan maken.
- Afgewezen: B (bord per status, te zwaar voor korte notities en een kolom Omgezet die alleen groeit) en
  C (tabel met eigen pagina per idee, meer klikken en slecht op 375 px).
- Na omzetten toont het paneel een link naar het nieuwe project; de status is dan niet meer te kiezen.

## Gevolgen

- Een omgezet idee terugdraaien kan niet via de API. Dat kan bewust pas als er een echte behoefte is
  (het project archiveren is nu de weg terug).
- Labels en notities (P4) kunnen aan zowel projecten als ideeën hangen.
